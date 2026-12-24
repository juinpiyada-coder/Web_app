<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * The bridge an add-on registers a Vue 3 admin screen through, on either rail.
 *
 * Opt-in: a key with no registered component keeps the legacy link. See
 * docs/MODERN-ADMIN-ADDON-SCREENS.md.
 */
class Extensions
{
    /** Bumped only when the props a screen receives change. */
    const API_VERSION = 1;

    /**
     * Bare specifiers an add-on may import. Each is a façade over the chunk our own app
     * already uses, so an add-on runs on ONE instance of Vue and of Element Plus. A second
     * copy of either breaks every <el-*> the add-on renders, because Element Plus is
     * installed on our app instance and reaches components through inject.
     *
     * `@fluentform/ui` is the component kit. Nothing here is fetched unless an add-on
     * imports it.
     *
     * Import maps need Safari 16.4 / Firefox 108, above the floor our own bundle needs; on an
     * older browser an add-on screen's bare imports fail to resolve.
     */
    public static function printAddonImportMap()
    {
        // Every modern shell, not only settings: an in-app add-on route has no page load of its own.
        if (!ModernAdmin::isModernScreen()) {
            return;
        }

        $imports = array_filter(apply_filters('fluentform/admin_app_import_map', [
            '@fluentform/vue'                => Vite::entryUrl('src/runtime/vue.js'),
            '@fluentform/hooks'              => Vite::entryUrl('src/runtime/hooks.js'),
            '@fluentform/ui'                 => Vite::entryUrl('src/runtime/ui.js'),
            '@fluentform/element-plus'       => Vite::entryUrl('src/runtime/element-plus.js'),
            '@fluentform/element-plus-icons' => Vite::entryUrl('src/runtime/element-plus-icons.js'),
        ]));

        if (!$imports) {
            return;
        }

        // Element content, not an attribute: JSON_HEX_TAG keeps "</script" out of it. Printed
        // through core so `wp_inline_script_attributes` can add a CSP nonce.
        wp_print_inline_script_tag(
            wp_json_encode(['imports' => $imports], JSON_HEX_TAG | JSON_UNESCAPED_SLASHES),
            ['type' => 'importmap']
        );
    }
}
