<?php
class Encrypt {
    private static $key = 'CDKTKT_SECRET_KEY_2024';
    
    public static function encryptPath($path) {
        $hash = hash('sha256', $path . self::$key);
        $encoded = base64_encode($path);
        return substr($hash, 0, 8) . '_' . str_replace(['/', '+', '='], ['-', '_', ''], $encoded);
    }
    
    public static function decryptPath($encryptedPath) {
        if (strpos($encryptedPath, '_') === false) {
            return $encryptedPath;
        }
        
        $parts = explode('_', $encryptedPath, 2);
        if (count($parts) !== 2) {
            return $encryptedPath;
        }
        
        $encoded = str_replace(['-', '_'], ['/', '+'], $parts[1]);
        $path = base64_decode($encoded);
        
        $hash = hash('sha256', $path . self::$key);
        if (substr($hash, 0, 8) === $parts[0]) {
            return $path;
        }
        
        return $encryptedPath;
    }
    
    public static function generateToken($length = 32) {
        return bin2hex(random_bytes($length));
    }
    
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_BCRYPT);
    }
    
    public static function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
}

