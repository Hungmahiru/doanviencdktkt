<?php
return [
    'smtp_host' => $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com',
    'smtp_port' => $_ENV['SMTP_PORT'] ?? 587,
    'smtp_username' => $_ENV['SMTP_USERNAME'] ?? '',
    'smtp_password' => $_ENV['SMTP_PASSWORD'] ?? '',
    'smtp_secure' => $_ENV['SMTP_SECURE'] ?? 'tls',
    'from_email' => $_ENV['FROM_EMAIL'] ?? '',
    'from_name' => $_ENV['FROM_NAME'] ?? 'CDKTKT System',
    'charset' => 'UTF-8'
];

