<?php
/**
 * Helper pour accéder à la configuration
 */

if (!function_exists('config')) {
    function config($key = null, $default = null) {
        static $config = null;

        if ($config === null) {
            $config = require dirname(__DIR__) . '/config/app.php';
        }

        if ($key === null) {
            return $config;
        }

        // Support de la notation avec points (ex: 'websocket.url')
        $keys = explode('.', $key);
        $value = $config;

        foreach ($keys as $k) {
            if (isset($value[$k])) {
                $value = $value[$k];
            } else {
                return $default;
            }
        }

        return $value;
    }
}

if (!function_exists('asset')) {
    function asset($path) {
        return config('assets_url') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('upload_url')) {
    function upload_url($path) {
        return config('uploads_url') . ltrim($path, '/');
    }
}

if (!function_exists('api_url')) {
    function api_url($endpoint = '') {
        return config('api_url') . '/' . ltrim($endpoint, '/');
    }
}

if (!function_exists('module_url')) {
    function module_url($module) {
        return config('modules.' . $module, '/' . $module);
    }
}