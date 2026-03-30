<?php

class PublicAccess
{
    private const DEFAULT_SALT = 'cdktkt_public_salt';

    private static array $pageMap = [
        'home' => 'home',
        'login' => 'login',
        'forgot-password' => 'forgot-password',
        'news' => 'news',
        'activities' => 'activities',
        'documents' => 'documents',
        'profile' => 'profile',
        'dashboard' => 'dashboard',
        'diem' => 'diem',
        'khenthuong' => 'khenthuong',
        'bch' => 'bch',
        'doanphi' => 'doanphi',
        'document-detail' => 'documents',
        'activity-register' => 'activities',
        'news-detail' => 'news'
    ];

    private static ?array $hashCache = null;

    private static function getSalt(): string
    {
        $salt = $_ENV['PUBLIC_ROUTE_KEY'] ?? '';
        $salt = trim($salt);
        if ($salt === '') {
            $salt = self::DEFAULT_SALT;
        }
        return $salt;
    }

    private static function getHashCache(): array
    {
        if (self::$hashCache !== null) {
            return self::$hashCache;
        }
        $salt = self::getSalt();
        $cache = [];
        foreach (array_keys(self::$pageMap) as $page) {
            $hash = substr(hash('sha256', $salt . '::' . $page), 0, 10);
            $cache[$hash] = $page;
        }
        self::$hashCache = $cache;
        return self::$hashCache;
    }

    public static function encryptPage(string $page): string
    {
        $page = strtolower(trim($page));
        if (!isset(self::$pageMap[$page])) {
            $page = 'home';
        }
        $salt = self::getSalt();
        return substr(hash('sha256', $salt . '::' . $page), 0, 10);
    }

    public static function decryptPage(string $hash): string
    {
        $hash = strtolower(trim($hash));
        if ($hash === '') {
            return 'home';
        }
        $cache = self::getHashCache();
        if (isset($cache[$hash])) {
            return self::$pageMap[$cache[$hash]] ?? 'home';
        }
        return 'home';
    }

    public static function encryptId(int $id): string
    {
        $salt = self::getSalt();
        $data = (string)$id;
        $encrypted = base64_encode($data . '::' . hash('sha256', $salt . '::' . $data));
        return str_replace(['+', '/', '='], ['-', '_', ''], $encrypted);
    }

    public static function decryptId(string $encryptedId): ?int
    {
        if (empty($encryptedId)) {
            return null;
        }

        try {
            $encryptedId = str_replace(['-', '_'], ['+', '/'], $encryptedId);
            $decoded = base64_decode($encryptedId, true);
            
            if ($decoded === false) {
                return null;
            }

            $parts = explode('::', $decoded, 2);
            if (count($parts) !== 2) {
                return null;
            }

            $id = $parts[0];
            $hash = $parts[1];
            $salt = self::getSalt();
            $expectedHash = hash('sha256', $salt . '::' . $id);

            if (!hash_equals($expectedHash, $hash)) {
                return null;
            }

            $idInt = (int)$id;
            return $idInt > 0 ? $idInt : null;
        } catch (Exception $e) {
            return null;
        }
    }

    public static function getIdFromUrl(?string $paramName = 'id'): ?int
    {
        $encryptedId = $_GET[$paramName] ?? null;
        if ($encryptedId === null) {
            return null;
        }
        return self::decryptId($encryptedId);
    }

    public static function buildUrl(string $page, array $params = []): string
    {
        $hash = self::encryptPage($page);
        $query = ['p' => $hash];
        
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            
            if ($key === 'id') {
                if (is_numeric($value) && (int)$value > 0) {
                    $query[$key] = self::encryptId((int)$value);
                } else {
                    $query[$key] = $value;
                }
            } else {
                $query[$key] = $value;
            }
        }
        
        return 'index.php?' . http_build_query($query);
    }

    public static function getCurrentPage(): string
    {
        $hash = $_GET['p'] ?? '';
        if ($hash !== '') {
            return self::decryptPage($hash);
        }

        $legacy = $_GET['page'] ?? '';
        $legacy = strtolower(trim($legacy));
        if ($legacy !== '') {
            return self::$pageMap[$legacy] ?? $legacy;
        }

        return 'home';
    }
}
