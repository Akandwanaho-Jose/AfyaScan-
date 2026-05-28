<?php
/**
 * Mail configuration for AfyaScan AI.
 *
 * Keep secrets out of source control. Put real credentials in environment
 * variables or config/mail.local.php.
 */

if (!function_exists('env_value')) {
    function env_value(string $key, $default = '') {
        $value = getenv($key);
        return $value === false || $value === '' ? $default : $value;
    }
}

if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'AfyaScan AI');
}

if (!defined('SITE_EMAIL')) {
    define('SITE_EMAIL', 'no-reply@afyascan.local');
}

// SMTP email settings.
defined('SMTP_ENABLED') || define('SMTP_ENABLED', filter_var(env_value('SMTP_ENABLED', 'false'), FILTER_VALIDATE_BOOLEAN));
defined('SMTP_HOST') || define('SMTP_HOST', env_value('SMTP_HOST', 'smtp-relay.brevo.com'));
defined('SMTP_PORT') || define('SMTP_PORT', (int) env_value('SMTP_PORT', 587));
defined('SMTP_USER') || define('SMTP_USER', env_value('SMTP_USER', env_value('SMTP_USERNAME', '')));
defined('SMTP_PASS') || define('SMTP_PASS', env_value('SMTP_PASS', env_value('SMTP_PASSWORD', '')));
defined('SMTP_ENCRYPTION') || define('SMTP_ENCRYPTION', strtolower((string) env_value('SMTP_ENCRYPTION', 'tls')));
defined('SMTP_FROM') || define('SMTP_FROM', env_value('SMTP_FROM', env_value('MAIL_FROM_ADDRESS', SITE_EMAIL)));
defined('SMTP_FROM_NAME') || define('SMTP_FROM_NAME', env_value('SMTP_FROM_NAME', env_value('MAIL_FROM_NAME', SITE_NAME . ' Support')));
defined('NOTIFICATION_EMAIL') || define('NOTIFICATION_EMAIL', env_value('NOTIFICATION_EMAIL', SMTP_FROM));

$mailConfig = [
    'enabled' => SMTP_ENABLED,
    'host' => SMTP_HOST,
    'port' => SMTP_PORT,
    'username' => SMTP_USER,
    'password' => SMTP_PASS,
    'encryption' => SMTP_ENCRYPTION,
    'from_email' => SMTP_FROM,
    'from_name' => SMTP_FROM_NAME,
    'notification_email' => NOTIFICATION_EMAIL,
    'timeout' => 30,
];

$localConfigPath = __DIR__ . '/mail.local.php';
if (is_file($localConfigPath)) {
    $localConfig = require $localConfigPath;
    if (is_array($localConfig)) {
        $mailConfig = array_merge($mailConfig, $localConfig);
    }
}

return $mailConfig;
