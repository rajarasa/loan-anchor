<?php
/**
 * Loan Anchor Financing Brokers LLC - Form Submission Handler
 *
 * 1. Validates and sanitizes form inputs (with honeypot anti-spam trap).
 * 2. Saves every enquiry locally to enquiries.log, storage/enquiries.json, and storage/enquiries.csv.
 * 3. Sends clean multipart (text + HTML) email to info@loananchor.ae via authenticated SMTP
 *    (when configured in mail-config.php) or domain-aligned PHP mail() fallback.
 */

$configFile = __DIR__ . '/mail-config.php';
$config = file_exists($configFile) ? require $configFile : [];

require_once __DIR__ . '/includes/smtp-mailer.php';

$TO          = $config['to_email']    ?? 'info@loananchor.ae';
$TO_NAME     = $config['to_name']     ?? 'Loan Anchor Team';
$CC          = $config['cc_email']    ?? '';
$BCC         = $config['bcc_email']   ?? '';
$MAIL_FROM   = $config['mail_from']   ?? 'info@loananchor.ae';
$FROM_NAME   = $config['from_name']   ?? 'Loan Anchor Website';
$LOG_FILE    = $config['log_file']    ?? (__DIR__ . '/enquiries.log');
$STORAGE_DIR = $config['storage_dir'] ?? (__DIR__ . '/storage');

// Allow env override for SMTP password so secrets never have to live in git
$envSmtpPass = getenv('LOANANCHOR_SMTP_PASSWORD');
if ($envSmtpPass !== false && $envSmtpPass !== '') {
    $config['smtp_password'] = $envSmtpPass;
    $config['smtp_enabled']  = true;
}

// Enable CORS for same-site / cross-origin AJAX requests
if (isset($_SERVER['HTTP_ORIGIN'])) {
    header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Max-Age: 86400');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD'])) {
        header('Access-Control-Allow-Methods: POST, OPTIONS');
    }
    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'])) {
        header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");
    }
    exit(0);
}

header('Content-Type: application/json; charset=utf-8');

function respond($code, $ok, $message = '', array $extra = []) {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if (!$isAjax && !empty($_SERVER['HTTP_REFERER'])) {
        $referer = strtok($_SERVER['HTTP_REFERER'], '?');
        $statusParam = $ok ? 'submitted=true' : 'submitted=error';
        header('Location: ' . $referer . '?' . $statusParam);
        exit;
    }

    http_response_code($code);
    echo json_encode(array_merge([
        'ok'        => $ok,
        'message'   => $message,
        'timestamp' => date('c'),
    ], $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, false, 'Method not allowed. Please submit via POST.');
}

// Parse input (supports multipart/form-data, application/x-www-form-urlencoded, and JSON)
$input = $_POST;
$raw = file_get_contents('php://input');
if (!empty($raw)) {
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $input = array_merge($input, $json);
    }
}

// Honeypot spam trap (bots fill hidden 'website' input)
if (!empty($input['website'])) {
    respond(200, true, 'Thank you! Your enquiry has been received. Our team will contact you shortly.');
}

function clean_text($value) {
    $value = strip_tags((string)$value);
    $value = preg_replace('/[\r\n\t]+/', ' ', $value);
    return trim(preg_replace('/\s+/', ' ', $value));
}

function clean_multiline($value) {
    $value = strip_tags((string)$value);
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    return trim($value);
}

$name     = clean_text($input['name'] ?? '');
$emailRaw = trim((string)($input['email'] ?? ''));
$email    = $emailRaw !== '' ? filter_var($emailRaw, FILTER_VALIDATE_EMAIL) : false;
$phone    = clean_text($input['phone'] ?? '');
$salary   = clean_text($input['salary'] ?? '');
$service  = clean_text($input['service'] ?? '');
if ($service === '') {
    $service = 'General Financing Inquiry';
}
$message  = clean_multiline($input['message'] ?? '');

// Validation: Name and Phone are required on all forms
if ($name === '' || $phone === '') {
    respond(422, false, 'Please fill in all required fields (Full Name and Phone Number).');
}

// Phone must contain at least 7 digits
$phoneDigits = preg_replace('/\D+/', '', $phone);
if (strlen($phoneDigits) < 7) {
    respond(422, false, 'Please enter a valid Phone Number (at least 7 digits).');
}

// If email was submitted (e.g. contact page), it must be valid
if ($emailRaw !== '' && !$email) {
    respond(422, false, 'Please enter a valid Email Address.');
}

if (strlen($name) > 120 || strlen($phone) > 40 || strlen($salary) > 80 || strlen($service) > 120 || strlen($message) > 2000) {
    respond(422, false, 'Invalid input: one or more fields exceed maximum length.');
}

// Metadata
try {
    $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
} catch (Exception $e) {
    $suffix = strtoupper(substr(md5(uniqid('', true)), 0, 6));
}
$enquiryId  = 'LA-' . date('Ymd-His') . '-' . $suffix;
$date       = date('d M Y, H:i:s T');
$isoDate    = date('c');
$ip         = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
$sourcePage = clean_text($_SERVER['HTTP_REFERER'] ?? 'Direct');

$subject = "Website Enquiry: $service - $name";

// Build clean Plain-Text body (avoid spam triggers like ALL CAPS banners or ==== lines)
$textLines = [
    "New enquiry received from the Loan Anchor website.",
    "",
    "Enquiry Reference: $enquiryId",
    "Full Name: $name",
    "Phone Number: $phone",
];
if ($email) {
    $textLines[] = "Email Address: $email";
}
if ($salary !== '') {
    $textLines[] = "Salary / Income: $salary";
}
$textLines[] = "Service Inquiry: $service";
if ($message !== '') {
    $textLines[] = "";
    $textLines[] = "Message:";
    $textLines[] = $message;
}
$textLines[] = "";
$textLines[] = "Submitted: $date";
$textLines[] = "Source Page: $sourcePage";
$textLines[] = "IP Address: $ip";
$textBody = implode("\r\n", $textLines);

// Build clean transactional HTML body
$esc = function ($val) {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$rowsHtml = '';
$addRow = function ($label, $valueHtml) use (&$rowsHtml, $esc) {
    $rowsHtml .= '<tr>'
        . '<td style="padding:10px 14px;border-bottom:1px solid #e7e5e4;color:#57534e;font-weight:600;width:170px;vertical-align:top;">' . $esc($label) . '</td>'
        . '<td style="padding:10px 14px;border-bottom:1px solid #e7e5e4;color:#1c1917;vertical-align:top;">' . $valueHtml . '</td>'
        . '</tr>';
};

$addRow('Enquiry Reference', $esc($enquiryId));
$addRow('Full Name', $esc($name));
$addRow('Phone Number', '<a href="tel:' . $esc(preg_replace('/\s+/', '', $phone)) . '" style="color:#0b2343;text-decoration:none;font-weight:600;">' . $esc($phone) . '</a>');
if ($email) {
    $addRow('Email Address', '<a href="mailto:' . $esc($email) . '" style="color:#0b2343;text-decoration:none;">' . $esc($email) . '</a>');
}
if ($salary !== '') {
    $addRow('Salary / Income', $esc($salary));
}
$addRow('Service Inquiry', $esc($service));
if ($message !== '') {
    $addRow('Message', nl2br($esc($message)));
}
$addRow('Submitted At', $esc($date));
$addRow('IP Address', $esc($ip));

$htmlBody = '<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>' . $esc($subject) . '</title></head>
<body style="margin:0;padding:24px;background-color:#f5f5f4;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1c1917;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#ffffff;border:1px solid #e7e5e4;border-radius:8px;overflow:hidden;">
    <tr>
      <td style="background:#0b2343;color:#ffffff;padding:18px 24px;">
        <div style="font-size:18px;font-weight:700;letter-spacing:0.3px;">Loan Anchor Financing Brokers LLC</div>
        <div style="font-size:13px;color:#e2c675;margin-top:2px;">New Website Consultation Enquiry</div>
      </td>
    </tr>
    <tr>
      <td style="padding:20px 24px;">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:14px;">
          ' . $rowsHtml . '
        </table>
      </td>
    </tr>
    <tr>
      <td style="padding:14px 24px;background:#fafaf9;color:#78716c;font-size:12px;border-top:1px solid #e7e5e4;">
        Sent from the enquiry form on loananchor.ae (' . $esc($sourcePage) . ').
      </td>
    </tr>
  </table>
</body>
</html>';

// Dispatch email to info@loananchor.ae
$mailSent   = false;
$mailMethod = 'none';
$mailError  = '';

$smtpEnabled  = !empty($config['smtp_enabled']) && !empty($config['smtp_password']);
if ($smtpEnabled) {
    $smtpFrom = !empty($config['smtp_from']) ? $config['smtp_from'] : ($config['smtp_username'] ?? $MAIL_FROM);
    $smtpMime = loananchor_build_mime_message([
        'from_email'     => $smtpFrom,
        'from_name'      => $FROM_NAME,
        'to_email'       => $TO,
        'to_name'        => $TO_NAME,
        'cc_email'       => $CC,
        'bcc_email'      => $BCC,
        'reply_to_email' => $email ?: '',
        'reply_to_name'  => $email ? $name : '',
        'subject'        => $subject,
        'text_body'      => $textBody,
        'html_body'      => $htmlBody,
    ]);

    if (loananchor_send_smtp($config, $smtpMime, $smtpErr)) {
        $mailSent   = true;
        $mailMethod = 'smtp';
    } else {
        $mailError = 'SMTP: ' . $smtpErr;
    }
}

// Fallback to PHP native mail() if SMTP is not enabled or failed
if (!$mailSent) {
    $phpMime = loananchor_build_mime_message([
        'from_email'     => $MAIL_FROM,
        'from_name'      => $FROM_NAME,
        'to_email'       => $TO,
        'to_name'        => $TO_NAME,
        'cc_email'       => $CC,
        'bcc_email'      => $BCC,
        'reply_to_email' => $email ?: '',
        'reply_to_name'  => $email ? $name : '',
        'subject'        => $subject,
        'text_body'      => $textBody,
        'html_body'      => $htmlBody,
    ]);

    $mailTo = $phpMime['to_email'] !== '' ? $phpMime['to_email'] : 'info@loananchor.ae';
    $sent = false;
    if (function_exists('mail')) {
        // Set envelope sender (-f) so Return-Path aligns with loananchor.ae SPF
        $safeFrom = filter_var($MAIL_FROM, FILTER_VALIDATE_EMAIL);
        if ($safeFrom && preg_match('/^[a-zA-Z0-9._+-]+@[a-zA-Z0-9.-]+$/', $safeFrom)) {
            $sent = @mail($mailTo, $phpMime['subject_encoded'], $phpMime['mime_body'], $phpMime['mail_headers'], '-f' . $safeFrom);
        }
        if (!$sent) {
            // Some shared hosts block the 5th parameter; retry without -f
            $sent = @mail($mailTo, $phpMime['subject_encoded'], $phpMime['mime_body'], $phpMime['mail_headers']);
        }
    }

    if ($sent) {
        $mailSent   = true;
        $mailMethod = 'php_mail';
    } else {
        $lastErr = error_get_last();
        $phpErr  = $lastErr['message'] ?? 'PHP mail() returned false (check server mail/SMTP configuration).';
        $mailError = trim(($mailError !== '' ? $mailError . ' | ' : '') . 'PHP mail(): ' . $phpErr);
        $mailMethod = 'failed';
    }
}

// Persist entry locally (enquiries.log + storage/enquiries.json + storage/enquiries.csv)
if (!is_dir($STORAGE_DIR)) {
    @mkdir($STORAGE_DIR, 0755, true);
}

$logEntry = [
    'id'          => $enquiryId,
    'date'        => $date,
    'iso_date'    => $isoDate,
    'name'        => $name,
    'salary'      => $salary,
    'email'       => $email ? $email : 'Not provided',
    'phone'       => $phone,
    'service'     => $service,
    'message'     => $message,
    'source'      => $sourcePage,
    'ip'          => $ip,
    'mail_sent'   => $mailSent,
    'mail_method' => $mailMethod,
];

$savedLog = @file_put_contents($LOG_FILE, json_encode($logEntry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . ",\n", FILE_APPEND | LOCK_EX) !== false;

// Valid JSON array file: storage/enquiries.json
$jsonPath = $STORAGE_DIR . '/enquiries.json';
$savedJson = false;
$fpJson = @fopen($jsonPath, 'c+');
if ($fpJson) {
    if (flock($fpJson, LOCK_EX)) {
        $existingRaw = stream_get_contents($fpJson);
        $existingArr = $existingRaw ? json_decode($existingRaw, true) : [];
        if (!is_array($existingArr)) {
            $existingArr = [];
        }
        $existingArr[] = $logEntry;
        ftruncate($fpJson, 0);
        rewind($fpJson);
        $savedJson = fwrite($fpJson, json_encode($existingArr, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n") !== false;
        fflush($fpJson);
        flock($fpJson, LOCK_UN);
    }
    fclose($fpJson);
}

// Excel-friendly CSV file: storage/enquiries.csv
$csvPath = $STORAGE_DIR . '/enquiries.csv';
$savedCsv = false;
$isNewCsv = !file_exists($csvPath) || filesize($csvPath) === 0;
$fpCsv = @fopen($csvPath, 'a');
if ($fpCsv) {
    if (flock($fpCsv, LOCK_EX)) {
        if ($isNewCsv) {
            fwrite($fpCsv, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($fpCsv, ['ID', 'Date', 'Name', 'Email', 'Phone', 'Salary / Income', 'Service', 'Message', 'Source Page', 'IP', 'Mail Sent', 'Mail Method']);
        }
        $savedCsv = fputcsv($fpCsv, [
            $enquiryId,
            $date,
            $name,
            $email ? $email : 'Not provided',
            $phone,
            $salary,
            $service,
            $message,
            $sourcePage,
            $ip,
            $mailSent ? 'Yes' : 'No',
            $mailMethod,
        ]) !== false;
        fflush($fpCsv);
        flock($fpCsv, LOCK_UN);
    }
    fclose($fpCsv);
}

$savedLocally = $savedLog || $savedJson || $savedCsv;

if (!$mailSent && $mailError !== '') {
    @file_put_contents(
        $STORAGE_DIR . '/mail-error.log',
        '[' . $isoDate . '] [' . $enquiryId . '] ' . $mailError . "\n",
        FILE_APPEND | LOCK_EX
    );
}

if ($mailSent) {
    respond(200, true, 'Thank you! Your enquiry has been received. Our team will contact you shortly.', [
        'id'    => $enquiryId,
        'saved' => $savedLocally,
    ]);
}

respond(500, false, 'Your enquiry was saved, but the email notification could not be delivered right now. Please call +971 52 522 1369 or email info@loananchor.ae directly.', [
    'id'    => $enquiryId,
    'saved' => $savedLocally,
]);
