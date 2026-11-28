<?php
/**
 * AL MAHABAH - High-Performance File Caching Architecture
 * 
 * Provides fast, zero-dependency, concurrency-safe file caching
 * with automatic expiration (TTL), atomic writes, and automated
 * cache invalidation on financial mutation events.
 */

if (!defined('MAHABHA_CACHE_DIR')) {
    define('MAHABHA_CACHE_DIR', __DIR__ . '/cache');
}

/**
 * Initialize cache directory with strict security guards
 */
function mahabha_cache_init() {
    $dir = MAHABHA_CACHE_DIR;
    if (!is_dir($dir)) {
        if (!@mkdir($dir, 0755, true)) {
            return false;
        }
    }

    // Secure the cache directory against direct web requests
    $htaccess = $dir . '/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n");
    }

    $indexHtml = $dir . '/index.html';
    if (!file_exists($indexHtml)) {
        @file_put_contents($indexHtml, "<!DOCTYPE html><html><head><title>Access Denied</title></head><body><h1>Access Denied</h1></body></html>");
    }

    return true;
}

/**
 * Retrieve cached item by key
 *
 * @param string $key Unique cache key
 * @param mixed $default Fallback value if cache misses or expired
 * @return mixed
 */
function mahabha_cache_get($key, $default = null) {
    $filePath = MAHABHA_CACHE_DIR . '/' . md5($key) . '.cache';
    if (!is_file($filePath)) {
        return $default;
    }

    $content = @file_get_contents($filePath);
    if ($content === false || strlen($content) < 14) {
        return $default;
    }

    // First 10 bytes: Unix expiration timestamp
    $expires = (int)substr($content, 0, 10);
    if ($expires > 0 && time() > $expires) {
        @unlink($filePath);
        return $default;
    }

    $serialized = substr($content, 11);
    $data = @json_decode($serialized, true);
    if ($data === null && $serialized !== 'null') {
        // Fallback for non-JSON serialization if any
        $data = @unserialize($serialized);
        if ($data === false && $serialized !== serialize(false)) {
            return $default;
        }
    }

    return $data;
}

/**
 * Store item in cache with TTL
 *
 * @param string $key Unique cache key
 * @param mixed $data Data to store
 * @param int $ttl Seconds until expiration (default 120s)
 * @return bool
 */
function mahabha_cache_set($key, $data, $ttl = 120) {
    if (!mahabha_cache_init()) {
        return false;
    }

    $filePath = MAHABHA_CACHE_DIR . '/' . md5($key) . '.cache';
    $expires = time() + (int)$ttl;
    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        $encoded = serialize($data);
    }

    $payload = sprintf("%010d\n%s", $expires, $encoded);

    // Concurrency-safe atomic write using temp file and rename
    $tempFile = MAHABHA_CACHE_DIR . '/tmp_' . uniqid('', true) . '.tmp';
    if (@file_put_contents($tempFile, $payload, LOCK_EX) !== false) {
        if (@rename($tempFile, $filePath)) {
            return true;
        }
        @unlink($tempFile);
    }

    return false;
}

/**
 * Delete a specific cached key
 *
 * @param string $key
 * @return bool
 */
function mahabha_cache_delete($key) {
    $filePath = MAHABHA_CACHE_DIR . '/' . md5($key) . '.cache';
    if (is_file($filePath)) {
        return @unlink($filePath);
    }
    return true;
}

/**
 * Flush all cached items
 *
 * @return void
 */
function mahabha_cache_flush() {
    $dir = MAHABHA_CACHE_DIR;
    if (!is_dir($dir)) return;

    $files = @glob($dir . '/*.cache');
    if ($files) {
        foreach ($files as $file) {
            @unlink($file);
        }
    }
}

/**
 * Invalidate financial & aggregate caches whenever a donation
 * is inserted, verified, edited, or removed.
 * Guarantees that financial totals and rankings are immediately accurate.
 *
 * @param string|null $class_name Optional class name to clear specific class caches
 * @return void
 */
function mahabha_invalidate_donation_cache($class_name = null) {
    $keys = [
        'landing_stats',
        'landing_top_classes',
        'landing_top_students',
        'landing_today_leaders',
        'admin_overview_stats',
        'admin_class_rankings',
        'admin_chart_30days',
        'admin_class_collections',
        'class_rankings_all'
    ];

    if ($class_name) {
        $keys[] = 'class_stats_' . $class_name;
        $keys[] = 'class_rankings_' . $class_name;
    }

    foreach ($keys as $k) {
        mahabha_cache_delete($k);
    }

    // Also remove any wildcards or glob temp files
    $dir = MAHABHA_CACHE_DIR;
    if (is_dir($dir)) {
        $files = @glob($dir . '/*.cache');
        if ($files && count($files) > 200) {
            // Self-clean old expired files if cache grows
            $now = time();
            foreach ($files as $f) {
                $handle = @fopen($f, 'r');
                if ($handle) {
                    $ts = (int)@fread($handle, 10);
                    @fclose($handle);
                    if ($ts > 0 && $now > $ts) {
                        @unlink($f);
                    }
                }
            }
        }
    }
}
