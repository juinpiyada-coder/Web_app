<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Keyspace: `i18n_base`, `i18n_base_hash`, `i18n_extra` are read by admin-app/src/core/screenData.js.
class ScreenI18n
{
    public static function payload(callable $buildPayload, $clientHash)
    {
        $base = null;
        $record = function ($strings) use (&$base) {
            $base = $strings;

            return $strings;
        };

        add_filter('fluentform/admin_app_i18n', $record, PHP_INT_MAX);

        try {
            $payload = $buildPayload();
        } finally {
            remove_filter('fluentform/admin_app_i18n', $record, PHP_INT_MAX);
        }

        return static::splitOffBase($payload, $base, (string) $clientHash);
    }

    protected static function splitOffBase($payload, $base, $clientHash)
    {
        $i18n = isset($payload['i18n']) ? $payload['i18n'] : null;

        if (!static::isRebuildable($i18n, $base)) {
            return $payload;
        }

        $hash = md5(wp_json_encode($base));

        unset($payload['i18n']);
        $payload['i18n_extra'] = array_diff_assoc($i18n, $base);

        if (!hash_equals($hash, $clientHash)) {
            $payload['i18n_base'] = $base;
            $payload['i18n_base_hash'] = $hash;
        }

        return $payload;
    }

    // Exactly rebuildable as {...base, ...extra}: no base key removed, and string values so array_diff_assoc compares them faithfully.
    protected static function isRebuildable($i18n, $base)
    {
        if (!is_array($i18n) || !is_array($base)) {
            return false;
        }

        if (array_diff_key($base, $i18n)) {
            return false;
        }

        return static::allStrings($i18n) && static::allStrings($base);
    }

    protected static function allStrings(array $strings)
    {
        foreach ($strings as $value) {
            if (!is_string($value)) {
                return false;
            }
        }

        return true;
    }
}
