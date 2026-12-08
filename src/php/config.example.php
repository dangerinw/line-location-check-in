<?php
/**
 * Example configuration file.
 * Copy this file to config.php and fill in your actual credentials.
 * Do NOT commit config.php to version control.
 */
return [
    'db_host' => getenv('DB_HOST') ?: 'localhost',
    'db_name' => getenv('DB_NAME') ?: 'your_database_name',
    'db_user' => getenv('DB_USER') ?: 'your_database_user',
    'db_pass' => getenv('DB_PASS') ?: 'your_database_password',
    'db_port' => (int) (getenv('DB_PORT') ?: 3306),
    'line_channel_access_token' => getenv('LINE_CHANNEL_ACCESS_TOKEN') ?: 'YOUR_LINE_CHANNEL_ACCESS_TOKEN',
];
