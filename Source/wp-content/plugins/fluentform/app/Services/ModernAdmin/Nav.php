<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Submission;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Services\Manager\FormManagerService;

defined('ABSPATH') || die;

/**
 * The modern top-bar menu.
 *
 * Mirrors app/Views/admin/global_menu.php, capability checks included. The modern
 * nav previously hard-coded its items in Vue with no gating at all, so a user
 * without `fluentform_settings_manager` was shown Settings/Tools/Integrations
 * links that only lead to a permission error. The pages enforce their own
 * capabilities regardless — this is about not advertising doors that are locked.
 *
 * Each page is a separate WordPress screen, so these are real URLs and full
 * loads, not in-SPA routes (see design.md §6a) — except the item pointing at the
 * page already showing, which also carries the route it opens on.
 */
class Nav
{
    public static function payload()
    {
        $payload = [
            'nav'          => static::items(),
            'settings_url' => admin_url('admin.php?page=fluent_forms_settings'),
            'can_settings' => Acl::hasPermission('fluentform_settings_manager'),
            // Here rather than per page: every modern screen merges this payload.
            'version'      => FLUENTFORM_VERSION,
            'pro_version'  => defined('FLUENTFORMPRO_VERSION') ? constant('FLUENTFORMPRO_VERSION') : '',
            // Same gate the legacy admin reads (Menu.php:296). A site that has
            // filtered global search off must not get it back via the modern bar.
            'global_search_active' => apply_filters('fluentform/global_search_active', 'yes'),
            'single_page'          => ModernAdmin::isSinglePage(),
            // Session-wide: Tools, Integrations and Support localize no `permissions` of their own.
            'permissions'          => Acl::getCurrentUserPermissions(),
            // Page data, not a boot request: per-form pages print none of these notices.
            'notices'              => OwnedNotices::payload(),
        ];

        // Same gate as Menu.php's badge: a site that filters `fluentform/is_admin_page` off gets no count.
        if (Helper::isFluentAdminPage()) {
            $payload['unread_count'] = static::unreadEntriesCount();
        }

        return $payload;
    }

    /**
     * Unread entries across the forms this user may see, as the sidebar badge counts them.
     *
     * @return int
     */
    public static function unreadEntriesCount()
    {
        $allowForms = FormManagerService::getUserAllowedFormsScope();

        return (int) Submission::where('status', 'unread')
            ->when(false !== $allowForms, function ($query) use ($allowForms) {
                return $query->whereIn('form_id', $allowForms ? $allowForms : [0]);
            })
            ->count();
    }

    // Contract: a list of {key, label, page?: admin page slug, route?: in-app hash path, inMore?, capability?: a Fluent Forms permission such as fluentform_forms_manager, checked like core nav items}.
    protected static function items()
    {
        $items = [
            [
                'key'   => 'forms',
                'label' => __('Forms', 'fluentform'),
                'page'  => 'fluent_forms',
            ],
        ];

        if (Acl::hasPermission('fluentform_entries_viewer')) {
            $items[] = [
                'key'   => 'entries',
                'label' => __('Entries', 'fluentform'),
                'page'  => 'fluent_forms_all_entries',
            ];
            $items[] = [
                'key'   => 'reports',
                'label' => __('Reports', 'fluentform'),
                'page'  => 'fluent_forms_reports',
            ];
        }

        if (static::showsPaymentEntries() && Acl::hasPermission('fluentform_view_payments')) {
            $items[] = [
                'key'   => 'transactions',
                'label' => __('Payments', 'fluentform'),
                'page'  => 'fluent_forms_payment_entries',
            ];
        }

        if (Acl::hasPermission('fluentform_settings_manager')) {
            $items[] = [
                'key'   => 'integrations',
                'label' => __('Integrations', 'fluentform'),
                'page'  => 'fluent_forms_add_ons',
            ];
            // Global Settings is NOT listed here: the modern bar has a dedicated
            // gear for it (AppNav, `settings_url` above), so a "More" entry
            // would be a second route to the same screen a few pixels away.
            // Grouped under "More" in the modern bar, same destination as legacy.
            $items[] = [
                'key'    => 'tools',
                'label'  => __('Tools', 'fluentform'),
                'page'   => 'fluent_forms_transfer',
                'inMore' => true,
            ];
        }

        $items[] = [
            'key'    => 'docs',
            'label'  => __('Support', 'fluentform'),
            'page'   => 'fluent_forms_docs',
            'inMore' => true,
        ];

        $filtered = apply_filters('fluentform/admin_app_nav_items', $items);
        $items = is_array($filtered) ? $filtered : $items;

        $current = Helper::getAdminPageSlug();
        $singlePage = ModernAdmin::isSinglePage();
        $shown = [];

        foreach ($items as $item) {
            if (!self::isShownItem($item)) {
                continue;
            }

            $item['inMore'] = !empty($item['inMore']);

            // A route is switched in place; its href opens the same route on the Forms host.
            if (isset($item['route'])) {
                $item['url'] = admin_url('admin.php?page=fluent_forms#' . $item['route']);
            } else {
                $item['url'] = admin_url('admin.php?page=' . $item['page']);
                // Single-page mode serves every screen in place; otherwise only this page's own screen.
                $item['route'] = ($singlePage || $item['page'] === $current) ? static::routeFor($item['page'], $singlePage) : '';
            }

            $shown[] = $item;
        }

        return $shown;
    }

    // Malformed → dropped, so one bad add-on item cannot break the bar.
    private static function isShownItem($item)
    {
        if (!is_array($item)) {
            return false;
        }

        foreach (['key', 'label', 'page', 'route', 'capability'] as $field) {
            if (array_key_exists($field, $item) && (!is_string($item[$field]) || '' === $item[$field])) {
                return false;
            }
        }

        if (!isset($item['key'], $item['label']) || (!isset($item['page']) && !isset($item['route']))) {
            return false;
        }

        // A hidden item is not protection: the screen behind it still checks its own capability.
        return !isset($item['capability']) || Acl::hasPermission($item['capability']);
    }

    /**
     * The route a modern screen opens on, for the one nav item pointing at the page already
     * showing. `fluent_forms` is absent on purpose: that page also hosts the editor and
     * the per-form screens, so its item is not a single route.
     */
    protected static function routeFor($page, $singlePage = false)
    {
        // The forms page also hosts the editor and per-form screens, so it is only a single route in single-page mode.
        if ('fluent_forms' === $page) {
            return $singlePage ? '/forms' : '';
        }

        $routes = [
            'fluent_forms_all_entries'     => '/entries',
            'fluent_forms_payment_entries' => '/transactions',
            'fluent_forms_reports'         => '/reports',
            'fluent_forms_add_ons'         => '/integrations',
            'fluent_forms_transfer'        => '/tools',
            'fluent_forms_docs'            => '/support',
        ];

        return isset($routes[$page]) ? $routes[$page] : '';
    }

    /**
     * Same gate the legacy top bar uses, deprecated alias included so a site
     * filtering the old name still hides the tab.
     */
    protected static function showsPaymentEntries()
    {
        // Base is false and Pro turns it on through the filter — same starting
        // point as Menu::renderGlobalMenu(), so the modern bar shows the tab under
        // exactly the conditions the legacy bar does.
        $show = apply_filters_deprecated(
            'fluentform_show_payment_entries',
            [
                false,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/show_payment_entries',
            'Use fluentform/show_payment_entries instead of fluentform_show_payment_entries.'
        );

        return apply_filters('fluentform/show_payment_entries', $show);
    }
}
