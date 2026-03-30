<?php
class SecureAccess {
    private static $adminHash = null;

    private static function normalizeHash($hash): string {
        $hash = strtolower(trim((string)$hash));
        if ($hash === '' || $hash === 'admin') {
            return '';
        }
        return $hash;
    }
    
    public static function getAdminHash(): string {
        if (self::$adminHash === null) {
            $raw = $_ENV['ADMIN_ROUTE_HASH'] ?? '';
            self::$adminHash = self::normalizeHash($raw);
        }
        return self::$adminHash;
    }

    public static function setAdminHash($hash): void {
        self::$adminHash = self::normalizeHash($hash);
    }

    public static function isHashEnabled(): bool {
        return self::getAdminHash() !== '';
    }

    public static function getAdminBasePath(): string {
        $hash = self::getAdminHash();
        if ($hash === '') {
            return 'admin/';
        }
        return $hash . '/';
    }

    public static function getAdminBaseUrl(): string {
        // Ensure there is exactly one slash between BASE_URL and admin path
        return rtrim(BASE_URL, '/') . '/' . self::getAdminBasePath();
    }

    public static function buildUrl(string $path = '', array $query = []): string {
        $path = ltrim($path, '/');
        $url = self::getAdminBaseUrl();
        if ($path !== '') {
            $url .= $path;
        }
        if (!empty($query)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }
        return $url;
    }
    
    public static function getAdminUrl($page = '') {
        if ($page === '' || $page === null) {
            return self::getAdminBaseUrl();
        }
        
        $pageHash = self::encryptPage($page);
        return self::buildUrl('dashboard.php', ['p' => $pageHash]);
    }
    
    public static function encryptPage($page) {
        return substr(md5($page . self::getAdminHash()), 0, 8);
    }
    
    public static function decryptPage($hash) {
        $pages = [
            'dashboard', 'users', 'khoa', 'lop', 'diem', 'activities', 'thamgia', 'khenthuong',
            'news', 'documents', 'doanphi', 'banch', 'chatbot', 'settings', 'thungrac'
        ];
        
        foreach ($pages as $page) {
            if (self::encryptPage($page) === $hash) {
                return $page;
            }
        }
        
        return 'dashboard';
    }
    
    public static function getCurrentPage() {
        $pageHash = $_GET['p'] ?? '';
        
        if (empty($pageHash)) {
            return $_GET['page'] ?? 'dashboard';
        }
        
        return self::decryptPage($pageHash);
    }
}

