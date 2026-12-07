<?php
/**
 * Application and MySQL database configuration.
 *
 * Defaults work out-of-the-box for standard XAMPP / WAMP / Laragon local setups.
 * Override values via environment variables or create config/config.local.php.
 */

$defaultConfig = [
    'app_name' => 'EduDesk IMS',
    'institute_name' => getenv('IMS_INSTITUTE_NAME') ?: 'Apex Institute of Technology & Management',
    'institute_address' => '2nd Floor, Academic Block, Main Road, Bhopal, MP',
    'institute_phone' => '+91 98765 00000',
    'institute_email' => 'admissions@apexinstitute.example',
    'currency_symbol' => getenv('IMS_CURRENCY_SYMBOL') ?: '₹',
    'timezone' => 'Asia/Kolkata',
    'db' => [
        'host' => getenv('IMS_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('IMS_DB_PORT') ?: 3306),
        'name' => getenv('IMS_DB_NAME') ?: 'institute_management',
        'user' => getenv('IMS_DB_USER') ?: 'root',
        'pass' => getenv('IMS_DB_PASS') !== false ? getenv('IMS_DB_PASS') : '',
        'charset' => 'utf8mb4',
    ],
];

$localConfigPath = __DIR__ . '/config.local.php';
if (is_file($localConfigPath)) {
    $localOverrides = require $localConfigPath;
    if (is_array($localOverrides)) {
        if (isset($localOverrides['db']) && is_array($localOverrides['db'])) {
            $defaultConfig['db'] = array_merge($defaultConfig['db'], $localOverrides['db']);
            unset($localOverrides['db']);
        }
        $defaultConfig = array_merge($defaultConfig, $localOverrides);
    }
}

if (!empty($defaultConfig['timezone'])) {
    date_default_timezone_set($defaultConfig['timezone']);
}

return $defaultConfig;
