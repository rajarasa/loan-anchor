<?php
/**
 * Zero-dependency RFC-5322 MIME Builder & Native PHP SMTP Mailer
 * Supports SSL (465) and STARTTLS (587) with AUTH LOGIN / AUTH PLAIN,
 * plus multiple To / CC / BCC recipients.
 */

if (!function_exists('loananchor_sanitize_header')) {
    function loananchor_sanitize_header($value) {
        return trim(str_replace(["\r", "\n", "\0"], '', (string)$value));
    }
}

if (!function_exists('loananchor_encode_header_text')) {
    function loananchor_encode_header_text($text) {
        $text = loananchor_sanitize_header($text);
        if ($text === '' || preg_match('/^[\x20-\x7E]+$/', $text)) {
            return $text;
        }
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }
}

if (!function_exists('loananchor_format_address')) {
    function loananchor_format_address($email, $name = '') {
        $email = loananchor_sanitize_header($email);
        $name  = loananchor_sanitize_header($name);
        if ($name === '') {
            return '<' . $email . '>';
        }
        $safeName = str_replace(['"', '\\'], '', $name);
        if (preg_match('/^[\x20-\x7E]+$/', $safeName)) {
            return '"' . $safeName . '" <' . $email . '>';
        }
        return loananchor_encode_header_text($safeName) . ' <' . $email . '>';
    }
}

if (!function_exists('loananchor_parse_recipients')) {
    /**
     * Parse a string (comma/semicolon separated) or array into validated unique email addresses.
     */
    function loananchor_parse_recipients($input) {
        if (is_string($input)) {
            $items = preg_split('/[,;]+/', $input);
        } elseif (is_array($input)) {
            $items = $input;
        } else {
            return [];
        }

        $emails = [];
        foreach ($items as $item) {
            $clean = loananchor_sanitize_header($item);
            if ($clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                $emails[strtolower($clean)] = $clean;
            }
        }
        return array_values($emails);
    }
}

if (!function_exists('loananchor_build_mime_message')) {
    /**
     * Build clean multipart/alternative MIME message (text/plain + text/html).
     */
    function loananchor_build_mime_message(array $params) {
        $fromEmail    = loananchor_sanitize_header($params['from_email']);
        $fromName     = loananchor_sanitize_header($params['from_name'] ?? 'Loan Anchor Website');
        $toList       = loananchor_parse_recipients($params['to_email'] ?? '');
        $toName       = loananchor_sanitize_header($params['to_name'] ?? '');
        $ccList       = loananchor_parse_recipients($params['cc_email'] ?? '');
        $bccList      = loananchor_parse_recipients($params['bcc_email'] ?? '');
        $replyToEmail = loananchor_sanitize_header($params['reply_to_email'] ?? '');
        $replyToName  = loananchor_sanitize_header($params['reply_to_name'] ?? '');
        $subject      = loananchor_sanitize_header($params['subject']);
        $textBody     = (string)($params['text_body'] ?? '');
        $htmlBody     = (string)($params['html_body'] ?? '');

        $domainParts = explode('@', $fromEmail);
        $domain = isset($domainParts[1]) && $domainParts[1] !== '' ? $domainParts[1] : 'loananchor.ae';

        try {
            $rand = bin2hex(random_bytes(12));
        } catch (Exception $e) {
            $rand = uniqid('', true);
        }

        $boundary = '=_la_' . $rand;
        $messageId = '<' . $rand . '@' . $domain . '>';
        $dateHeader = gmdate('D, d M Y H:i:s +0000');

        $commonHeaders = [
            'Date: ' . $dateHeader,
            'From: ' . loananchor_format_address($fromEmail, $fromName),
            'Message-ID: ' . $messageId,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        if (!empty($ccList)) {
            $ccFormatted = array_map(function ($addr) {
                return '<' . $addr . '>';
            }, $ccList);
            $commonHeaders[] = 'Cc: ' . implode(', ', $ccFormatted);
        }

        if ($replyToEmail !== '' && filter_var($replyToEmail, FILTER_VALIDATE_EMAIL)) {
            $commonHeaders[] = 'Reply-To: ' . loananchor_format_address($replyToEmail, $replyToName);
        }

        // Headers for PHP mail() (do not include To: or Subject:, but include Bcc: if present)
        $mailHeaders = $commonHeaders;
        if (!empty($bccList)) {
            $bccFormatted = array_map(function ($addr) {
                return '<' . $addr . '>';
            }, $bccList);
            $mailHeaders[] = 'Bcc: ' . implode(', ', $bccFormatted);
        }

        $mimeBody  = "This is a multi-part message in MIME format.\r\n\r\n";
        $mimeBody .= "--" . $boundary . "\r\n";
        $mimeBody .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $mimeBody .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $mimeBody .= chunk_split(base64_encode($textBody), 76, "\r\n") . "\r\n";

        $mimeBody .= "--" . $boundary . "\r\n";
        $mimeBody .= "Content-Type: text/html; charset=UTF-8\r\n";
        $mimeBody .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $mimeBody .= chunk_split(base64_encode($htmlBody), 76, "\r\n") . "\r\n";

        $mimeBody .= "--" . $boundary . "--\r\n";

        $encodedSubject = loananchor_encode_header_text($subject);

        if (count($toList) === 1 && $toName !== '') {
            $toHeaderVal = loananchor_format_address($toList[0], $toName);
        } else {
            $toHeaderVal = implode(', ', array_map(function ($addr) {
                return '<' . $addr . '>';
            }, $toList));
        }

        $smtpHeaders = array_merge(
            [
                'To: ' . $toHeaderVal,
                'Subject: ' . $encodedSubject,
            ],
            $commonHeaders
        );

        // Unique envelope recipients for SMTP RCPT TO (To + Cc + Bcc)
        $allRecipients = [];
        foreach (array_merge($toList, $ccList, $bccList) as $addr) {
            $allRecipients[strtolower($addr)] = $addr;
        }

        return [
            'from_email'      => $fromEmail,
            'to_email'        => implode(', ', $toList),
            'rcpt_list'       => array_values($allRecipients),
            'subject_encoded' => $encodedSubject,
            'mail_headers'    => implode("\r\n", $mailHeaders),
            'smtp_data'       => implode("\r\n", $smtpHeaders) . "\r\n\r\n" . $mimeBody,
            'mime_body'       => $mimeBody,
        ];
    }
}

if (!function_exists('loananchor_smtp_read')) {
    function loananchor_smtp_read($socket) {
        $response = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }
}

if (!function_exists('loananchor_smtp_cmd')) {
    function loananchor_smtp_cmd($socket, $command, array $expectedCodes, &$error) {
        if ($command !== null) {
            if (@fwrite($socket, $command . "\r\n") === false) {
                $error = 'Failed to write SMTP command.';
                return false;
            }
        }
        $resp = loananchor_smtp_read($socket);
        if ($resp === '') {
            $error = 'Empty response from SMTP server.';
            return false;
        }
        $code = (int)substr($resp, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            $error = 'SMTP error (' . $code . '): ' . trim($resp);
            return false;
        }
        return $resp;
    }
}

if (!function_exists('loananchor_send_smtp')) {
    /**
     * Send email via authenticated SMTP (SSL/STARTTLS).
     */
    function loananchor_send_smtp(array $config, array $messageData, &$error = '') {
        $host       = trim((string)($config['smtp_host'] ?? ''));
        $port       = (int)($config['smtp_port'] ?? 465);
        $encryption = strtolower(trim((string)($config['smtp_encryption'] ?? 'ssl')));
        $username   = trim((string)($config['smtp_username'] ?? ''));
        $password   = (string)($config['smtp_password'] ?? '');
        $timeout    = max(5, (int)($config['smtp_timeout'] ?? 12));

        if ($host === '' || $username === '' || $password === '') {
            $error = 'SMTP credentials are incomplete.';
            return false;
        }

        $rcptList = !empty($messageData['rcpt_list'])
            ? $messageData['rcpt_list']
            : loananchor_parse_recipients($messageData['to_email'] ?? '');

        if (empty($rcptList)) {
            $error = 'No valid recipient email address configured.';
            return false;
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            $error = "SMTP connection failed ($errno): $errstr";
            return false;
        }

        stream_set_timeout($socket, $timeout);

        $ehloHost = $_SERVER['SERVER_NAME'] ?? 'loananchor.ae';
        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)$ehloHost) ?: 'loananchor.ae';

        try {
            if (loananchor_smtp_cmd($socket, null, [220], $error) === false) {
                fclose($socket);
                return false;
            }

            if (loananchor_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], $error) === false) {
                fclose($socket);
                return false;
            }

            if ($encryption === 'tls') {
                if (loananchor_smtp_cmd($socket, 'STARTTLS', [220], $error) === false) {
                    fclose($socket);
                    return false;
                }
                $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
                if ($crypto !== true) {
                    $error = 'Failed to establish STARTTLS encryption.';
                    fclose($socket);
                    return false;
                }
                if (loananchor_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], $error) === false) {
                    fclose($socket);
                    return false;
                }
            }

            // Try AUTH LOGIN
            if (loananchor_smtp_cmd($socket, 'AUTH LOGIN', [334], $error) === false) {
                // Fallback to AUTH PLAIN
                $plainToken = base64_encode("\0" . $username . "\0" . $password);
                if (loananchor_smtp_cmd($socket, 'AUTH PLAIN ' . $plainToken, [235], $error) === false) {
                    fclose($socket);
                    return false;
                }
            } else {
                if (loananchor_smtp_cmd($socket, base64_encode($username), [334], $error) === false) {
                    fclose($socket);
                    return false;
                }
                if (loananchor_smtp_cmd($socket, base64_encode($password), [235], $error) === false) {
                    fclose($socket);
                    return false;
                }
            }

            if (loananchor_smtp_cmd($socket, 'MAIL FROM:<' . $messageData['from_email'] . '>', [250], $error) === false) {
                fclose($socket);
                return false;
            }

            foreach ($rcptList as $rcpt) {
                if (loananchor_smtp_cmd($socket, 'RCPT TO:<' . $rcpt . '>', [250, 251], $error) === false) {
                    fclose($socket);
                    return false;
                }
            }

            if (loananchor_smtp_cmd($socket, 'DATA', [354], $error) === false) {
                fclose($socket);
                return false;
            }

            // Dot-stuff lines beginning with a dot per RFC 5321
            $rawData = str_replace(["\r\n", "\r"], "\n", $messageData['smtp_data']);
            $lines = explode("\n", $rawData);
            foreach ($lines as &$line) {
                if (isset($line[0]) && $line[0] === '.') {
                    $line = '.' . $line;
                }
            }
            unset($line);
            $stuffedData = implode("\r\n", $lines) . "\r\n.\r\n";

            if (@fwrite($socket, $stuffedData) === false) {
                $error = 'Failed writing email body to SMTP socket.';
                fclose($socket);
                return false;
            }

            if (loananchor_smtp_cmd($socket, null, [250], $error) === false) {
                fclose($socket);
                return false;
            }

            @fwrite($socket, "QUIT\r\n");
            fclose($socket);
            return true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            @fclose($socket);
            return false;
        }
    }
}
