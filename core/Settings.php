<?php

require_once __DIR__ . '/Database.php';

class Settings
{
    private static array $cache = [];
    private static bool $loaded = false;

    protected static function load(): void
    {
        if (self::$loaded) {
            return;
        }

        $db = Database::getInstance()->getConnection();
        $stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
        $items = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        if (is_array($items)) {
            self::$cache = $items;
        }
        self::$loaded = true;
    }

    public static function get(string $key, $default = null)
    {
        self::load();
        return array_key_exists($key, self::$cache) ? self::$cache[$key] : $default;
    }

    public static function getMultiple(array $keys, array $defaults = []): array
    {
        self::load();
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = array_key_exists($key, self::$cache)
                ? self::$cache[$key]
                : ($defaults[$key] ?? null);
        }
        return $result;
    }

    public static function set(string $key, $value): void
    {
        self::setMultiple([$key => $value]);
    }

    public static function setMultiple(array $data): void
    {
        if (empty($data)) {
            return;
        }

        $db = Database::getInstance()->getConnection();
        $stmt = $db->prepare("
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (:key, :value)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");

        foreach ($data as $key => $value) {
            $stmt->execute([
                ':key' => $key,
                ':value' => is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE)
            ]);
            self::$cache[$key] = is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        self::$loaded = true;
    }
}


