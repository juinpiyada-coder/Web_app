<?php

namespace FluentForm\App\Services\ModernAdmin;

/**
 * Loader for the self-contained modern-admin Vite build.
 *
 * Serves from the Vite dev server when admin-app/vite.json has env=dev and the server
 * is reachable; otherwise resolves hashed filenames from the committed manifest
 * (config/vite_config.php). Coexists with the legacy Laravel Mix build — different
 * output dir (assets/admin-app), different handles — and never alters it.
 */
class Vite
{
    protected static $config = null;
    protected static $manifest = null;
    protected static $devServerUp = null;

    protected static function config()
    {
        if (null === static::$config) {
            $path = FLUENTFORM_DIR_PATH . 'admin-app/vite.json';
            static::$config = file_exists($path)
                ? (array) json_decode(file_get_contents($path), true) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file
                : [];
        }
        return static::$config;
    }

    /**
     * Serve from the dev server: env=dev and the server answers. A stopped server falls
     * back to the build, so a dev-mode vite.json left behind does not blank the admin.
     *
     * @return bool
     */
    public static function isDev()
    {
        $cfg = static::config();

        if (!isset($cfg['env']) || 'dev' !== $cfg['env']) {
            return false;
        }

        if (null === static::$devServerUp) {
            $response = wp_remote_get(static::devBase() . '@vite/client', ['timeout' => 1, 'sslverify' => false]);

            static::$devServerUp = !is_wp_error($response) && 200 === wp_remote_retrieve_response_code($response);
        }

        return static::$devServerUp;
    }

    /**
     * Is a built (or dev-served) app loadable for this entry? assets/admin-app is gitignored,
     * so a fresh clone can have the manifest but no files; callers fall back to the legacy UI.
     */
    public static function isAvailable($entry = 'src/main.js')
    {
        if (static::isDev()) {
            return true;
        }
        $manifest = static::manifest();
        if (empty($manifest[$entry]['file'])) {
            return false;
        }
        return file_exists(FLUENTFORM_DIR_PATH . 'assets/admin-app/' . ltrim($manifest[$entry]['file'], '/'));
    }

    protected static function devBase()
    {
        $cfg = static::config();
        return $cfg['protocol'] . $cfg['host'] . ':' . $cfg['port'] . '/';
    }

    protected static function manifest()
    {
        if (null === static::$manifest) {
            $path = FLUENTFORM_DIR_PATH . 'config/vite_config.php';
            static::$manifest = file_exists($path) ? (array) require $path : [];
        }
        return static::$manifest;
    }

    /**
     * Public URL of an entry, for the add-on import map. Empty when unbuilt.
     * In dev it must be the dev server, or add-ons load a second Vue and hook store.
     *
     * @param string $entry
     * @return string
     */
    public static function entryUrl($entry)
    {
        if (static::isDev()) {
            return static::devBase() . $entry;
        }

        $manifest = static::manifest();
        $file = isset($manifest[$entry]['file']) ? $manifest[$entry]['file'] : '';

        // Same ?ver ffVersionPlugin stamps on chunk imports, so an import-map URL and an internal
        // chunk reference resolve to one module, not two.
        return $file ? add_query_arg('ver', FLUENTFORM_VERSION, static::assetUrl($file)) : '';
    }

    protected static function assetUrl($file)
    {
        return plugins_url('assets/admin-app/' . ltrim($file, '/'), FLUENTFORM_DIR_PATH . 'fluentform.php');
    }

    /**
     * Enqueue the modern-admin app for a mount point. `$entry` is the manifest key
     * relative to the modern-admin root, e.g. 'src/main.js'.
     */
    public static function enqueue($handle, $entry = 'src/main.js', $localize = [])
    {
        if (static::isDev()) {
            static::enqueueDev($handle, $entry);
        } else {
            static::enqueueProd($handle, $entry);
        }

        if ($localize) {
            wp_add_inline_script(
                $handle,
                // HEX flags keep a literal </script> in filter-supplied add-on data
                // (fluentform/global_addons) from breaking out of the inline tag.
                'window.ffModernVars = ' . wp_json_encode($localize, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
                'before'
            );
        }

        add_filter('script_loader_tag', function ($tag, $h) use ($handle) {
            if ($h !== $handle) {
                return $tag;
            }
            // WP may pass the localized inline script and the src script as one tag; only src-bearing
            // tags carry import.meta, so convert every one of them, not just the first <script>.
            return preg_replace_callback('#<script\b[^>]*>#', function ($m) {
                $s = $m[0];
                if (strpos($s, 'src=') === false || strpos($s, 'type="module"') !== false) {
                    return $s;
                }
                $s = preg_replace('/\stype=([\'"])[^\'"]*\1/', '', $s);
                return preg_replace('/^<script\b/', '<script type="module"', $s);
            }, $tag);
        }, 10, 2);
    }

    protected static function enqueueDev($handle, $entry)
    {
        $base = static::devBase();
        wp_enqueue_script($handle . '-client', $base . '@vite/client', [], null, true);
        wp_enqueue_script($handle, $base . $entry, [], null, true);
    }

    protected static function enqueueProd($handle, $entry)
    {
        $manifest = static::manifest();
        if (empty($manifest[$entry])) {
            return;
        }
        $chunk = $manifest[$entry];

        // Per-entry CSS (code-split builds).
        if (!empty($chunk['css'])) {
            foreach ($chunk['css'] as $i => $css) {
                wp_enqueue_style($handle . '-css-' . $i, static::assetUrl($css), [], FLUENTFORM_VERSION);
            }
        }

        // Single combined stylesheet (cssCodeSplit:false emits a top-level style.css).
        if (!empty($manifest['style.css']['file'])) {
            wp_enqueue_style($handle . '-style', static::assetUrl($manifest['style.css']['file']), [], FLUENTFORM_VERSION);
        }

        wp_enqueue_script($handle, static::assetUrl($chunk['file']), [], FLUENTFORM_VERSION, true);
    }
}
