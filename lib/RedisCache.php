<?php
/**
 * Redis 缓存与 Session 管理
 * 
 * 使用方式：
 *   require_once __DIR__ . '/lib/RedisCache.php';
 *   $redis = RedisCache::instance();
 *   $redis->set('key', $data, 300);
 *   $data = $redis->get('key');
 * 
 * Session 存储（config.php 中配置）：
 *   RedisCache::initSession();
 */

class RedisCache
{
    private static ?self $instance = null;
    private ?\Redis $redis = null;
    private bool $available = false;

    private function __construct()
    {
        if (!extension_loaded('redis') && !class_exists('Redis')) {
            return;
        }
        try {
            $this->redis = new \Redis();
            $host = defined('REDIS_HOST') ? REDIS_HOST : '127.0.0.1';
            $port = defined('REDIS_PORT') ? REDIS_PORT : 6379;
            $auth = defined('REDIS_PASS') ? REDIS_PASS : '';
            $db   = defined('REDIS_DB')   ? REDIS_DB   : 0;

            $this->redis->connect($host, (int)$port, 1.5);
            if ($auth !== '') {
                $this->redis->auth($auth);
            }
            $this->redis->select((int)$db);
            $this->redis->ping();
            $this->available = true;
        } catch (\Throwable $e) {
            error_log('[RedisCache] 连接失败: ' . $e->getMessage());
            $this->available = false;
        }
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public static function initSession(): void
    {
        $self = self::instance();
        if (!$self->available) {
            return;
        }
        ini_set('session.save_handler', 'redis');
        $host = defined('REDIS_HOST') ? REDIS_HOST : '127.0.0.1';
        $port = defined('REDIS_PORT') ? REDIS_PORT : 6379;
        $auth = defined('REDIS_PASS') ? REDIS_PASS : '';
        $path = 'tcp://' . $host . ':' . $port;
        if ($auth !== '') {
            $path .= '?auth=' . $auth;
        }
        ini_set('session.save_path', $path);
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function get(string $key): mixed
    {
        if (!$this->available) return null;
        $val = $this->redis->get($key);
        if ($val === false) return null;
        $decoded = json_decode($val, true);
        return $decoded !== null ? $decoded : $val;
    }

    public function set(string $key, mixed $value, int $ttl = 3600): bool
    {
        if (!$this->available) return false;
        $encoded = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        return $this->redis->setex($key, $ttl, $encoded);
    }

    public function delete(string $key): bool
    {
        if (!$this->available) return false;
        return (bool)$this->redis->del($key);
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $cached = $this->get($key);
        if ($cached !== null) {
            return $cached;
        }
        $value = $callback();
        $this->set($key, $value, $ttl);
        return $value;
    }

    public function flush(): bool
    {
        if (!$this->available) return false;
        return $this->redis->flushDB();
    }

    public function deleteByPrefix(string $prefix): int
    {
        if (!$this->available) return 0;
        $count = 0;
        $iterator = null;
        while (($keys = $this->redis->scan($iterator, $prefix . '*', 100)) !== false) {
            if (!empty($keys)) {
                $count += $this->redis->del($keys);
            }
        }
        return $count;
    }

    private function __clone() {}
    public function __wakeup() { throw new \Exception('不可反序列化单例'); }
}
