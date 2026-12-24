<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Helpers\Helper;

/**
 * Whether the admin renders the modern design, per screen.
 *
 * Classic is retired as a site-wide user choice; a screen falls back to its
 * own legacy render only when the modern build is missing (see isActive()).
 */
class ModernAdmin
{
    /**
     * True while fireGlobalMenu() runs, so the nav renderer skips the legacy bar.
     *
     * @var bool
     */
    private static $firingModernGlobalMenu = false;

    /** Loadable: assets/admin-app is gitignored, so a build can be missing. */
    public static function isActive()
    {
        return Vite::isAvailable();
    }

    // On for team testing; must be finished (tasks.md "Turning single-page mode on") or set back to false before a release.
    public static function isSinglePage()
    {
        return static::isActive() && (bool) apply_filters('fluentform/admin_app_single_page', true);
    }

    /** Printed before the mount on screens with no classic fallback left, so a missing build says why. */
    public static function missingBuildNotice()
    {
        if (static::isActive()) {
            return;
        }

        $message = (defined('WP_DEBUG') && WP_DEBUG)
            ? __(
                'The modern admin assets are missing or out of date. Run npm run build (or re-deploy the plugin build) to restore this screen.',
                'fluentform'
            )
            : __(
                'This page could not load. Please reinstall or update the plugin, then reload this page.',
                'fluentform'
            );

        echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
    }

    /**
     * Is the CURRENT request rendering the modern app at all, any module?
     *
     * Asset gates belong here, not on a per-module check: the #fluentform_modern mount is what
     * makes a legacy stylesheet harmful, and a per-module gate goes stale when another module flips on.
     * Add a case here when a new page starts mounting the modern app.
     *
     * @return bool
     */
    public static function isModernScreen()
    {
        return static::isModernEntriesScreen()
            || static::isModernTransactionsScreen()
            || static::isModernSupportScreen()
            || static::isModernToolsScreen()
            || static::isModernIntegrationsScreen()
            // app.css scopes every rule under `#fluentform_modern`, so a page can look right while
            // element-ui-css.css still styles every class app.css does not name.
            || static::isModernSettingsScreen()
            || static::isModernReportsScreen()
            || static::isModernFormSettingsScreen()
            || static::isModernFormsScreen();
    }

    /**
     * Is the CURRENT request one of the modern entries screens?
     *
     * Covers both URLs that render it, the cross-form list (`?page=fluent_forms_all_entries`)
     * and the per-form one (`?page=fluent_forms&route=entries&form_id=N`), so legacy
     * `settings_global` (Tailwind-named !important utilities) and `element-ui-css`
     * (Element UI 2, shares class names with Element Plus) stay off both.
     *
     * @return bool
     */
    public static function isModernEntriesScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $request = wpFluentForm()->request;
        $page = Helper::getAdminPageSlug();

        if ('fluent_forms_all_entries' === $page) {
            return true;
        }

        return 'fluent_forms' === $page
            && 'entries' === sanitize_text_field($request->get('route'))
            && intval($request->get('form_id'));
    }

    /**
     * Is the CURRENT request the modern Transactions (Payments) screen?
     *
     * Shared by the asset gate and both render branches so they answer the same way.
     *
     * @return bool
     */
    public static function isModernTransactionsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        return 'fluent_forms_payment_entries' === $page;
    }

    /**
     * Is the CURRENT request the modern Support (Docs) screen?
     *
     * Keeps `fluentform_doc_style` and `element-ui-css` off it: the first styles `.ff_card`,
     * `.el-col` and `.ff_list`, which the surrounding WordPress admin may use.
     *
     * @return bool
     */
    public static function isModernSupportScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        return 'fluent_forms_docs' === $page;
    }

    /**
     * Keeps `fluentform_settings_global` (collides with Tailwind) and `fluentform-transfer-js`
     * (a second Vue 2 app pulling in Element UI 2) off the modern Tools screen.
     *
     * Matched on the page slug alone: the sub-screen is a client-side route that never reaches PHP.
     *
     * @return bool
     */
    public static function isModernToolsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        return 'fluent_forms_transfer' === $page;
    }

    /**
     * Fire `fluentform/global_menu` on a modern host, minus the legacy nav bar,
     * then the after-global-menu hooks that the nav view fires on classic.
     *
     * The hook also carries notices, the scheduled-actions migration, cron registrations and
     * third-party subscribers, so a modern host must fire it rather than skip it. The flag
     * clears in a `finally`, so a legacy screen rendered later in the request still gets its bar.
     * GlobalMenuOnModernScreensTest catches a modern host that forgets to call this.
     */
    public static function fireGlobalMenu()
    {
        // The nav renderer stays in its slot and, while this is set, fires only the after-menu hooks.
        self::$firingModernGlobalMenu = true;

        try {
            do_action_deprecated(
                'fluentform_global_menu',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/global_menu',
                'Use fluentform/global_menu instead of fluentform_global_menu.'
            );
            do_action('fluentform/global_menu');
        } finally {
            self::$firingModernGlobalMenu = false;
        }
    }

    /**
     * Is fireGlobalMenu() running, so the nav renderer must not draw the legacy bar?
     *
     * @return bool
     */
    public static function isFiringGlobalMenu()
    {
        return self::$firingModernGlobalMenu;
    }

    /**
     * What the legacy nav view fires after drawing the bar.
     *
     * @return void
     */
    public static function fireAfterGlobalMenuHooks()
    {
        do_action_deprecated(
            'fluentform_after_global_menu',
            [],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/after_global_menu',
            'Use fluentform/after_global_menu instead of fluentform_after_global_menu.'
        );
        do_action('fluentform/after_global_menu');
        $page = Helper::getAdminPageSlug();
        do_action('fluentform/after_global_menu_render', $page);
    }

    /**
     * Is the CURRENT request the modern Integrations screen?
     *
     * The flag and the host are not the whole answer here, because
     * `?page=fluent_forms_add_ons` serves TWO uis. `sub_page` selects a tab
     * registered through `fluentform/addons_extra_menu` by ANOTHER PLUGIN —
     * Fluent Forms Signature's licence screen, and anything else attached to
     * it — and those keep their legacy renderer and their legacy stylesheet.
     * See IntegrationsPage::extraTabs() for why they cannot be re-rendered.
     *
     * Centralised here because `Menu::renderAddOns()` and
     * `Menu::enqueuePageScripts()` decide independently. Split the rule between
     * them and they drift into a legacy tab with no stylesheet, or a modern bundle
     * booting on top of one.
     *
     * @return bool
     */
    public static function isModernIntegrationsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        if ('fluent_forms_add_ons' !== $page) {
            return false;
        }

        return !IntegrationsPage::wantsLegacyTab();
    }

    /**
     * The legacy assets at stake are `fluentform_settings_global` and the
     * `global_settings.js` bundle — a second Vue 2 app that pulls Element UI 2
     * in with it, plus a jQuery hash router bound to the server-rendered rail.
     *
     * Centralised here because `Menu::renderGlobalSettings()` and
     * `Menu::enqueuePageScripts()` decide independently. Split the rule between
     * them and the page renders modern markup with legacy assets, or the reverse.
     *
     * @return bool
     */
    public static function isModernSettingsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        if ('fluent_forms_settings' !== $page) {
            return false;
        }

        return !SettingsPage::wantsLegacy();
    }

    /**
     * Is the CURRENT request the modern Reports screen?
     *
     * Consulted from two places — ReportHandler::renderReport(), which enqueues
     * the legacy `fluentform_reports` script+style at RENDER time rather than
     * from enqueuePageScripts(), and Menu::enqueuePageScripts(), which ships
     * the modern bundle. Split the rule between them and the page renders modern markup
     * with legacy assets, or the reverse.
     *
     * @return bool
     */
    public static function isModernReportsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $page = Helper::getAdminPageSlug();

        return 'fluent_forms_reports' === $page;
    }

    /**
     * Does this per-form route draw its own nav, so the classic form bar stays hidden?
     *
     * @param string $route
     * @return bool
     */
    public static function hidesClassicFormMenu($route)
    {
        return ('entries' === $route && static::isActive()) || static::isModernFormSettingsScreen();
    }

    /**
     * Per-form Settings, e.g. ?page=fluent_forms&form_id=N&route=settings&sub_route=form_settings
     *
     * Checks the sub_route too: `route=settings` alone also covers screens this flag does not
     * own, and flipping those to a modern app that has no route for them would blank the page.
     */
    public static function isModernFormSettingsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        // The rail links every unbuilt screen out with this flag; unhonoured, those URLs
        // re-mounted modern, which has no route for them, and rendered blank.
        if (static::forcedLegacy()) {
            return false;
        }

        $request = wpFluentForm()->request;

        if ('fluent_forms' !== Helper::getAdminPageSlug()) {
            return false;
        }

        if ('settings' !== sanitize_text_field($request->get('route'))) {
            return false;
        }

        return 'form_settings' === sanitize_text_field($request->get('sub_route'));
    }

    /** Exact '1', as SettingsPage does: a loose check lets a stray `ff_legacy=0` flip the page. */
    public static function forcedLegacy()
    {
        $flag = wpFluentForm()->request->get('ff_legacy');

        return is_scalar($flag) && '1' === (string) $flag;
    }

    /**
     * The all-forms LIST, which shares its page slug with the form editor,
     * form settings and the per-form entries screen.
     *
     * The `route`+`form_id` test must match Menu::enqueuePageScripts(): the legacy list renders
     * unless both are present, so `&route=editor` with no form id is still the list.
     *
     * @return bool
     */
    public static function isModernFormsScreen()
    {
        if (!static::isActive()) {
            return false;
        }

        $request = wpFluentForm()->request;
        $page = Helper::getAdminPageSlug();

        if ('fluent_forms' !== $page) {
            return false;
        }

        $route = sanitize_text_field($request->get('route'));
        $formId = intval($request->get('form_id'));

        return !($route && $formId);
    }
}
