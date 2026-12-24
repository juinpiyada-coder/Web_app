<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Http\Controllers\AdminNoticeController;
use FluentForm\App\Modules\Registerer\CaptchaKeyNotice;
use FluentForm\App\Modules\Registerer\MigrationNotice;
use FluentForm\App\Modules\Registerer\ReviewQuery;
use FluentForm\App\Modules\Registerer\StripeKeyNotice;
use FluentForm\App\Modules\Registerer\WpmlAddonNotice;

defined('ABSPATH') || die;

class OwnedNotices
{
    // Keyspace: AdminNoticeController notice name = `_fluentform_notice_pref` key = `ff_notice_{key}` id (NoticeSlot.vue).
    const NOTICES = [
        'review_query'                  => ['notice' => ReviewQuery::class, 'capability' => 'fluentform_dashboard_access'],
        'migration_notice'              => ['notice' => MigrationNotice::class, 'capability' => 'fluentform_settings_manager', 'hide_on' => ['tools']],
        'stripe_key_decrypt_failed'     => ['notice' => StripeKeyNotice::class, 'capability' => 'fluentform_settings_manager'],
        'autoload_captcha_keys_missing' => ['notice' => CaptchaKeyNotice::class, 'capability' => 'fluentform_settings_manager'],
        'wpml_addon_missing'            => ['notice' => WpmlAddonNotice::class, 'capability' => 'fluentform_dashboard_access'],
    ];

    // Link `type` => the `action_type` POST notice stores for it.
    const STORED_ACTIONS = [
        'snooze'  => 'temp',
        'dismiss' => 'permanent',
        'review'  => 'permanent',
    ];

    // Key => message raised by showErrorNotice() during this request.
    protected static $errorNotices = [];

    protected static $payloadBuilt = false;

    /**
     * Error with no actions: drawn by the app on modern screens, printed on the menu hooks elsewhere.
     * Raised after payload() has run, it falls back to the print rather than being lost.
     *
     * @param string $key
     * @param string $message Trusted HTML.
     * @return void
     */
    public static function showErrorNotice($key, $message)
    {
        if (ModernAdmin::isModernScreen() && !static::$payloadBuilt) {
            static::$errorNotices[$key] = $message;

            return;
        }

        $render = function () use ($message) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin notice with HTML links
            printf('<div class="fluentform-admin-notice notice notice-error"><div style="padding: 15px 10px;">%1$s</div></div>', $message);
        };
        add_action('fluentform/global_menu', $render);
        add_action('fluentform/after_form_menu', $render);
    }

    // `fluentform/admin_app_notices`: key => [notice: class with static isEligible()/getMessage(), capability, hide_on]; core keys can't be replaced.
    public static function notices()
    {
        $notices = apply_filters('fluentform/admin_app_notices', static::NOTICES);

        return static::NOTICES + array_filter(is_array($notices) ? $notices : [], [static::class, 'isValid'], ARRAY_FILTER_USE_BOTH);
    }

    protected static function isValid($definition, $key)
    {
        return is_string($key) && sanitize_key($key) === $key
            && is_array($definition)
            && isset($definition['notice'], $definition['capability'])
            && is_string($definition['capability'])
            && is_callable([$definition['notice'], 'isEligible'])
            && is_callable([$definition['notice'], 'getMessage']);
    }

    public static function payload()
    {
        static::$payloadBuilt = true;
        $checked = [];
        $items = [];
        $prefs = new AdminNoticeController();

        foreach (static::notices() as $key => $definition) {
            try {
                $item = static::item($key, $definition, $prefs);
            } catch (\Throwable $e) {
                continue;
            }

            $checked[] = $key;

            if ($item) {
                $items[] = $item;
            }
        }

        // Ungated, like the menu-hook print it replaces: whoever can open the screen sees it.
        foreach (static::$errorNotices as $key => $message) {
            $items[] = ['key' => $key, 'title' => '', 'message' => wp_kses_post($message), 'actions' => [], 'type' => 'error'];
        }

        return ['checked' => $checked, 'items' => $items];
    }

    public static function isOwned($key)
    {
        return isset(static::notices()[$key]);
    }

    // The app draws these from data on modern screens, so printing them too would show them twice.
    public static function drawnByApp($key)
    {
        return static::isOwned($key) && ModernAdmin::isModernScreen();
    }

    public static function capability($key)
    {
        return static::notices()[$key]['capability'];
    }

    public static function allowedActions($key)
    {
        $notice = static::notices()[$key]['notice'];
        $types = array_column($notice::getMessage()['links'], 'type');

        return array_values(array_unique(array_intersect_key(static::STORED_ACTIONS, array_flip($types))));
    }

    protected static function item($key, $definition, AdminNoticeController $prefs)
    {
        $notice = $definition['notice'];

        // Same viewer check AdminNoticeController::renderNotice() applies.
        if (!current_user_can('fluentform_dashboard_access') || !$prefs->shouldShowNotice($key) || !$notice::isEligible()) {
            return null;
        }

        $message = $notice::getMessage();

        $item = [
            'key'     => $key,
            'title'   => $message['title'],
            'message' => wp_kses_post($message['message']),
            'actions' => array_map([static::class, 'action'], $message['links']),
        ];

        if (!empty($definition['hide_on'])) {
            $item['hideOn'] = array_values((array) $definition['hide_on']);
        }

        return $item;
    }

    public static function action($link)
    {
        $action = ['type' => $link['type'], 'label' => $link['btn_text']];

        if (isset(static::STORED_ACTIONS[$link['type']])) {
            $action['stores'] = static::STORED_ACTIONS[$link['type']];
        }
        $opensUrl = !isset(static::STORED_ACTIONS[$link['type']]) || 'review' === $link['type'];
        $url = esc_url_raw($link['href'], ['http', 'https']);

        if ($opensUrl && $url) {
            $action['url'] = $url;
        }

        return $action;
    }
}
