<?php

namespace Services;

/**
 * Service de cache simple pour améliorer les performances
 * Utilise un cache en mémoire (APCu si disponible, sinon fichier)
 */
class CacheService
{
    private static $runtime_cache = [];
    private static $cache_dir = null;
    private static $use_apcu = false;

    /**
     * Initialiser le service de cache
     */
    public static function init()
    {
        // Vérifier si APCu est disponible
        self::$use_apcu = function_exists('apcu_fetch') && ini_get('apc.enabled');

        // Définir le répertoire de cache
        if (!self::$use_apcu) {
            self::$cache_dir = sys_get_temp_dir() . '/helios_cache';
            if (!is_dir(self::$cache_dir)) {
                @mkdir(self::$cache_dir, 0777, true);
            }
        }
    }

    /**
     * Récupérer une valeur du cache ou la calculer
     *
     * @param string $key Clé du cache
     * @param callable $callback Fonction à exécuter si le cache est vide
     * @param int $ttl Durée de vie en secondes (default 300 = 5 minutes)
     * @return mixed
     */
    public static function remember($key, $callback, $ttl = 300)
    {
        // Vérifier le cache runtime d'abord
        if (isset(self::$runtime_cache[$key])) {
            $cached = self::$runtime_cache[$key];
            if ($cached['expires'] > time()) {
                return $cached['data'];
            }
        }

        // Vérifier le cache persistent
        $value = self::get($key);
        if ($value !== null) {
            // Stocker dans le runtime cache
            self::$runtime_cache[$key] = [
                'data' => $value,
                'expires' => time() + $ttl
            ];
            return $value;
        }

        // Calculer la valeur
        $value = $callback();

        // Stocker dans les caches
        self::set($key, $value, $ttl);
        self::$runtime_cache[$key] = [
            'data' => $value,
            'expires' => time() + $ttl
        ];

        return $value;
    }

    /**
     * Récupérer une valeur du cache
     *
     * @param string $key
     * @return mixed|null
     */
    public static function get($key)
    {
        if (self::$use_apcu) {
            $value = apcu_fetch($key, $success);
            return $success ? $value : null;
        }

        // Cache fichier
        if (self::$cache_dir) {
            $file = self::$cache_dir . '/' . md5($key) . '.cache';
            if (file_exists($file)) {
                $content = @file_get_contents($file);
                if ($content) {
                    $data = @unserialize($content);
                    if ($data && $data['expires'] > time()) {
                        return $data['value'];
                    }
                    // Cache expiré, supprimer le fichier
                    @unlink($file);
                }
            }
        }

        return null;
    }

    /**
     * Stocker une valeur dans le cache
     *
     * @param string $key
     * @param mixed $value
     * @param int $ttl Durée de vie en secondes
     * @return bool
     */
    public static function set($key, $value, $ttl = 300)
    {
        if (self::$use_apcu) {
            return apcu_store($key, $value, $ttl);
        }

        // Cache fichier
        if (self::$cache_dir) {
            $file = self::$cache_dir . '/' . md5($key) . '.cache';
            $data = [
                'value' => $value,
                'expires' => time() + $ttl
            ];
            return @file_put_contents($file, serialize($data)) !== false;
        }

        return false;
    }

    /**
     * Supprimer une clé du cache
     *
     * @param string $key
     * @return bool
     */
    public static function forget($key)
    {
        // Supprimer du runtime cache
        unset(self::$runtime_cache[$key]);

        if (self::$use_apcu) {
            return apcu_delete($key);
        }

        // Cache fichier
        if (self::$cache_dir) {
            $file = self::$cache_dir . '/' . md5($key) . '.cache';
            if (file_exists($file)) {
                return @unlink($file);
            }
        }

        return true;
    }

    /**
     * Invalider tous les caches commençant par un préfixe
     *
     * @param string $prefix
     * @return bool
     */
    public static function invalidateByPrefix($prefix)
    {
        // Runtime cache
        foreach (array_keys(self::$runtime_cache) as $key) {
            if (strpos($key, $prefix) === 0) {
                unset(self::$runtime_cache[$key]);
            }
        }

        if (self::$use_apcu) {
            // APCu iterator
            if (class_exists('APCuIterator')) {
                $iterator = new \APCuIterator('/^' . preg_quote($prefix, '/') . '/');
                foreach ($iterator as $entry) {
                    apcu_delete($entry['key']);
                }
            }
            return true;
        }

        // Cache fichier - supprimer tous les fichiers
        if (self::$cache_dir && is_dir(self::$cache_dir)) {
            $files = glob(self::$cache_dir . '/*.cache');
            foreach ($files as $file) {
                $content = @file_get_contents($file);
                if ($content) {
                    // On ne peut pas vérifier le préfixe facilement avec le hash MD5
                    // Donc on supprime tous les fichiers pour être sûr
                    @unlink($file);
                }
            }
            return true;
        }

        return true;
    }

    /**
     * Vider tout le cache
     *
     * @return bool
     */
    public static function flush()
    {
        // Runtime cache
        self::$runtime_cache = [];

        if (self::$use_apcu) {
            return apcu_clear_cache();
        }

        // Cache fichier
        if (self::$cache_dir && is_dir(self::$cache_dir)) {
            $files = glob(self::$cache_dir . '/*.cache');
            foreach ($files as $file) {
                @unlink($file);
            }
            return true;
        }

        return true;
    }
}

// Initialiser le service au chargement
CacheService::init();
