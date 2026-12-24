<?php

namespace FluentForm\App\Modules\Registerer;

defined('ABSPATH') || die;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Http\Controllers\AdminNoticeController;

class WpmlAddonNotice
{
    const ADDON_SLUG = 'multilingual-forms-fluent-forms-wpml';
    const ADDON_PLUGIN_FILE = self::ADDON_SLUG . '/multilingual-forms-for-fluent-forms-with-wpml.php';

    public static function register()
    {
        if (static::shouldRegister()) {
            add_action('fluentform/global_menu', [static::class, 'show'], 99);
        }
    }

    protected static function shouldRegister()
    {
        return Helper::isFluentAdminPage() && !wp_doing_ajax() && static::isEligible();
    }

    public static function isEligible()
    {
        // Dismiss is stored site-wide: only a user who can install or activate the add-on gets the notice.
        return defined('ICL_SITEPRESS_VERSION') && !defined('MFFFWPML_VERSION') && static::canSetUpAddon();
    }

    public static function show()
    {
        $notice = new AdminNoticeController();
        $notice->addNotice(self::getMessage());
        $notice->showNotice();
    }

    protected static function isAddonInstalled()
    {
        return file_exists(WP_PLUGIN_DIR . '/' . static::ADDON_PLUGIN_FILE);
    }

    protected static function canSetUpAddon()
    {
        return current_user_can(static::isAddonInstalled() ? 'activate_plugins' : 'install_plugins');
    }

    // Not wp_nonce_url(): it HTML-escapes the `&`, and the modern admin app uses this URL as a raw href.
    protected static function getNonceUrl($adminPath, $action)
    {
        return add_query_arg('_wpnonce', wp_create_nonce($action), self_admin_url($adminPath));
    }

    protected static function getSetupLink($adminPath, $nonceAction, $label)
    {
        return [
            'type'     => 'link',
            'href'     => static::getNonceUrl($adminPath, $nonceAction),
            'btn_text' => $label,
            'btn_atts' => 'class="mr-1 el-button--success el-button--mini"',
        ];
    }

    protected static function getInstallOrActivateLink()
    {
        if (static::isAddonInstalled()) {
            return static::getSetupLink(
                'plugins.php?action=activate&plugin=' . rawurlencode(static::ADDON_PLUGIN_FILE),
                'activate-plugin_' . static::ADDON_PLUGIN_FILE,
                __('Activate', 'fluentform')
            );
        }

        return static::getSetupLink(
            'update.php?action=install-plugin&plugin=' . static::ADDON_SLUG,
            'install-plugin_' . static::ADDON_SLUG,
            __('Install', 'fluentform')
        );
    }

    public static function getMessage()
    {
        $message = __(
            'WPML is active, but the Multilingual Forms for Fluent Forms with WPML add-on is not. Without it, your form fields, messages and notifications cannot be translated with WPML.',
            'fluentform'
        );

        $dismiss = [
            'type'     => 'dismiss',
            'href'     => admin_url('admin.php?page=fluent_forms'),
            'btn_text' => __('Dismiss', 'fluentform'),
            'btn_atts' => 'class="text-button el-button--mini ff_nag_cross" data-notice_type="permanent" data-notice_name="wpml_addon_missing"',
        ];

        $links = [];
        // No links also refuses this user's dismiss request, which would hide the notice site-wide.
        if (static::canSetUpAddon()) {
            $links = [static::getInstallOrActivateLink(), $dismiss];
        }

        return [
            'name'    => 'wpml_addon_missing',
            'title'   => '',
            'message' => $message,
            'links'   => $links,
        ];
    }
}
