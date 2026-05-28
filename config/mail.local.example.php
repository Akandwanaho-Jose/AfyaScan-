<?php
/**
 * Copy this file to config/mail.local.php and add your real Brevo SMTP key.
 * Do not commit config/mail.local.php.
 */

return [
    'enabled' => true,
    'host' => 'smtp-relay.brevo.com',
    'port' => 587,
    'username' => 'your-brevo-smtp-login@smtp-brevo.com',
    'password' => 'your-brevo-smtp-key',
    'encryption' => 'tls',
    'from_email' => 'no-reply@example.org',
    'from_name' => 'AfyaScan AI Support',
    'notification_email' => 'admin@example.org',
];
