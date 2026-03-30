<?php
return [
    'admin' => (function () {
        $raw = $_ENV['ADMIN_ROUTE_HASH'] ?? '';
        $normalized = strtolower(trim($raw));
        return $normalized !== '' && $normalized !== 'admin' ? $normalized : 'admin';
    })(),
    'public' => $_ENV['PUBLIC_ROUTE_HASH'] ?? 'd8e1f4a7',
    
    'routes' => [
        'home' => '/',
        'login' => '/login',
        'logout' => '/logout',
        'dashboard' => '/dashboard',
        'users' => '/users',
        'activities' => '/activities',
        'mail' => '/mail',
        'chatbot' => '/chatbot',
        'excel' => '/excel',
        'documents' => '/documents',
        'news' => '/news'
    ]
];

