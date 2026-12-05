<?php
/**
 * Mail & Storage Configuration - Loan Anchor Financing Brokers LLC
 *
 * IMPORTANT FOR GMAIL & INBOX DELIVERY (NO SPAM):
 * - Gmail strictly blocks/drops unauthenticated PHP mail() that lacks SPF + DKIM.
 * - Set 'smtp_enabled' => true and enter your SMTP credentials below so emails are
 *   authenticated and signed (SPF + DKIM) and delivered to both info@loananchor.ae
 *   and any Gmail address in Inbox (never Spam).
 * - If using a Gmail SMTP account (smtp.gmail.com, port 465 ssl or 587 tls), you MUST
 *   use a 16-character Google App Password (not your regular Gmail login password)
 *   and set 'smtp_from' to that Gmail address (or a verified Gmail "Send mail as" alias).
 * - Multiple recipients: you can list comma-separated emails in 'to_email', 'cc_email',
 *   or 'bcc_email' (e.g. 'info@loananchor.ae, yourname@gmail.com').
 */

return [
    // Target inbox(es) that receive all website enquiries (string, comma-separated, or array)
    'to_email'   => 'info@loananchor.ae',
    'to_name'    => 'Loan Anchor Team',
    'cc_email'   => '', // Optional: e.g. 'backup@gmail.com'
    'bcc_email'  => '', // Optional: e.g. 'backup@gmail.com'

    // Used for PHP mail() fallback (use a real mailbox on your domain if possible)
    'mail_from'  => 'info@loananchor.ae',
    'from_name'  => 'Loan Anchor Website',

    // Authenticated SMTP settings (REQUIRED for reliable Gmail & zero-spam delivery)
    'smtp_enabled'    => false, // Change to true once smtp_password is set
    'smtp_host'       => 'mail.loananchor.ae', // e.g. mail.loananchor.ae, smtp.hostinger.com, smtp.zoho.com, smtp.office365.com, smtp.gmail.com
    'smtp_port'       => 465,                  // 465 for 'ssl', 587 for 'tls'
    'smtp_encryption' => 'ssl',                // 'ssl', 'tls', or 'none'
    'smtp_username'   => 'info@loananchor.ae',
    'smtp_password'   => '',                   // Enter mailbox password (or Google App Password if using smtp.gmail.com)
    'smtp_from'       => 'info@loananchor.ae', // Should match smtp_username
    'smtp_timeout'    => 12,

    // Local storage paths
    'log_file'     => __DIR__ . '/enquiries.log',
    'storage_dir'  => __DIR__ . '/storage',
];
