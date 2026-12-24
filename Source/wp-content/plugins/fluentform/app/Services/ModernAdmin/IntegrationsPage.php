<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\AddOnModule;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\App\Services\Integrations\GlobalIntegrationService;
use FluentForm\App\Services\Manager\FormManagerService;

/**
 * Builds the normalized Integration rows the modern Integrations page renders: a
 * suggested plugin or a global add-on module reshaped into one vocabulary
 * (type, group, learn_more_url, settings_key).
 *
 * One home for "what an Integration row is": a suggested plugin or a global
 * add-on module reshaped into a single vocabulary (type, group, learn_more_url).
 * Producing the shape here — where the raw data originates — keeps the Vue page
 * a pass-through and makes the mapping testable without a browser.
 *
 * Pro-safe and contract-safe: reuses getSuggestedPlugins()/getRegisteredAddOns() (so
 * Pro's `fluentform/global_addons` modules still flow through), only ADDS keys,
 * and touches only the modern-only ffModernVars payload — no REST route, DB column, or
 * meta_key, and nothing Pro's own add-ons screen reads.
 */
class IntegrationsPage
{
    /**
     * Legacy add-on tabs the modern page answers for itself. Offering either as a
     * tab would send the user to a legacy page showing what they are already
     * looking at.
     */
    const NATIVE_TABS = ['suggested_plugins', 'fluentform_pdf'];

    /** The suggested-plugin row whose Manage opens the modern PDF settings screen. */
    const PDF_PLUGIN_KEY = 'fluent-pdf';

    /**
     * PDF's settings are a GLOBAL SETTINGS screen, not an Integrations one.
     *
     * The add-on registers `pdf_settings` through
     * `fluentform/global_settings_components`, and its address has always been
     * `page=fluent_forms_settings#pdf_settings`. modern first rebuilt it under this
     * app, which moved it off the page it had always lived on; it now renders
     * in Global Settings and this page links across to it.
     */
    /**
     * Where the Fluent PDF add-on's settings actually live.
     *
     * `#pdf_settings`, NOT the modern router path. `settings` and `integrations` are
     * independent flags, so "integrations modern on, settings modern off" is a reachable
     * install — and there `#/settings/other/pdf` means nothing to the legacy
     * page's jQuery hash router, which drops the reader on the default tab.
     * `#pdf_settings` is the address the screen has always had: legacy renders
     * it natively, and modern maps it in `core/legacySettingsHash.js`.
     *
     * A method rather than a const because `admin_url()` is runtime, and the
     * URL has to be absolute: `window.location.replace()` resolves a relative
     * one against the current path, which is not the document root.
     *
     * @return string
     */
    public static function pdfSettingsUrl()
    {
        return admin_url('admin.php?page=fluent_forms_settings') . '#pdf_settings';
    }

    /**
     * Extensions OF this plugin, as opposed to the standalone Fluent products.
     *
     * By KEY, not by title: titles are `__()` strings, so matching on one puts
     * every row on the wrong tab on a localised site.
     */
    const FORMS_PLUGIN_KEYS = [
        'fluent-pdf',
        'multilingual-forms-fluent-forms-wpml',
        'cloud-storage-manager',
    ];

    /**
     * Global add-ons that are features of the form builder itself, listed under Modules.
     * Both Post/CPT keys: Free's upgrade promo is `PostFeeds`, Pro's module is `postFeeds`.
     */
    const MODULE_KEYS = [
        'admin_approval',
        'inventory_module',
        'quiz_addon',
        'sharePages',
        'UserRegistration',
        'postFeeds',
        'PostFeeds',
        'openai',
    ];

    const INVENTORY_MODULE_KEY = 'inventory_module';

    /** Inventory has no generic schema, so its Manage opens the Inventory list in place. */
    const INVENTORY_SETTINGS_ROUTE = '/integrations/inventory/settings';

    /** Built-in modules whose settings screen is an account connection; every CRM service is one too. */
    const ACCOUNT_MODULE_KEYS = ['openai'];

    /**
     * The Integrations screen's data.
     *
     * @param int   $formId  Unused; every screen payload shares this signature.
     * @param array $options `light` leaves out connection status and usage.
     * @return array
     */
    public static function payload($formId = 0, array $options = [])
    {
        $addon = new AddOnModule();
        $plugins = static::plugins($addon);
        // Light (global search): no connection reads and no usage query; only opening the screen pays for them.
        $withStatus = empty($options['light']);

        return [
            'i18n'            => TranslationString::getModernAdminI18n(),
            'has_pro'         => defined('FLUENTFORMPRO'),
            // UI affordances only; GlobalIntegrationPolicy and
            // SuggestedPluginsController re-verify every read and write.
            'permissions'     => Acl::getCurrentUserPermissions(),
            'upgrade_url'     => fluentform_upgrade_url('settings_addons'),
            // Two capabilities, not one: installPlugin() checks `install_plugins`
            // (SuggestedPluginsController.php:44) and activatePlugin() checks
            // `activate_plugins` (:109). Conflating them hides Activate from
            // everyone who may activate but not install.
            'can_install_plugins'  => current_user_can('install_plugins'),
            'can_activate_plugins' => current_user_can('activate_plugins'),
            'can_toggle_modules'   => ModuleStates::canToggle(),
            // Usage counts only the forms the user may manage; the screen says so when that is not all of them.
            'forms_scoped'    => false !== FormManagerService::getUserAllowedFormsScope(),
            'plugins'         => $plugins,
            'modules'         => static::modules($addon, $plugins, $withStatus),
            'extra_tabs'      => static::extraTabs(),
        ];
    }

    /**
     * Where the modern app should open on this request.
     *
     * `sub_page=fluentform_pdf` is a live deep link — the PDF row's `setup_url`
     * (AddOnModule.php:540) and the admin search (GlobalSearchService.php:384)
     * both point at it — so it must land on the PDF settings screen.
     *
     * Only while the add-on is active: its ajax transport does not exist
     * otherwise, and the list is where the Install button is.
     *
     * @return string
     */
    public static function initialRoute()
    {
        return '/integrations';
    }

    /**
     * A whole-page navigation this screen should perform instead of mounting.
     *
     * Separate from `initialRoute()` on purpose. That value is handed straight
     * to `router.replace()` (admin-app/src/main.js:70), which cannot reach another
     * WordPress page: vue-router parses an admin URL as the path `admin.php`,
     * matches no route, and the `.catch()` swallows the failure — so returning
     * one there blanked the content area instead of opening PDF settings.
     *
     * `sub_page=fluentform_pdf` is a LIVE deep link: the PDF plugin row's own
     * `setup_url` (AddOnModule.php:540) and the admin search
     * (GlobalSearchService.php:384) both point at it, and PDF settings has
     * since moved to the Global Settings page.
     *
     * @return string '' when this request should render normally.
     */
    public static function redirectUrl()
    {
        if ('fluentform_pdf' === static::subPage() && static::pdfSettingsAvailable()) {
            return static::pdfSettingsUrl();
        }

        $licenseScreen = static::licenseScreenKeyFor(static::subPage());

        if ($licenseScreen && !ModernAdmin::forcedLegacy()) {
            return SettingsPage::addonLicenseUrl($licenseScreen);
        }

        return '';
    }

    /**
     * Whether the Fluent PDF add-on is active.
     *
     * @return bool
     */
    protected static function pdfSettingsAvailable()
    {
        $plugins = (new AddOnModule())->getSuggestedPlugins();
        $plugin = isset($plugins[static::PDF_PLUGIN_KEY]) ? $plugins[static::PDF_PLUGIN_KEY] : [];

        return 'active' === (isset($plugin['status']) ? $plugin['status'] : '');
    }

    protected static function plugins(AddOnModule $addon)
    {
        $assetsUrl = fluentFormMix('img/suggested-plugins/');
        $rows = [];
        foreach ($addon->getSuggestedPlugins() as $key => $p) {
            $p['key'] = $key;
            $p['type'] = 'plugin';
            // '' when the row declares no logo, so the twin-logo guard below can
            // reject it. Defaulting to the bare directory URL made that guard
            // always-true and would have handed a module an <img src> pointing
            // at a directory.
            $p['logo_url'] = empty($p['logo']) ? '' : $assetsUrl . $p['logo'];
            $p['group'] = in_array($key, static::FORMS_PLUGIN_KEYS, true) ? 'addons' : 'fluent';
            $p['learn_more_url'] = isset($p['wporg_url']) ? $p['wporg_url'] : '';

            // Configure sends the reader to Global Settings, where the screen
            // lives. A URL rather than an in-app route, because it is another
            // WordPress page. Only once the add-on is actually active — its
            // ajax route does not exist otherwise, and the screen would load
            // into a dead transport.
            if (static::PDF_PLUGIN_KEY === $key && 'active' === (isset($p['status']) ? $p['status'] : '')) {
                $p['settings_url'] = static::pdfSettingsUrl();
            }

            $rows[] = $p;
        }

        return $rows;
    }

    protected static function modules(AddOnModule $addon, array $plugins, $withStatus = true)
    {
        // A product can appear twice in one list — as a plugin to install and
        // as the module to switch on. A module has no doc URL of its own, and
        // its logo is whatever that plugin registered for itself, so both are
        // inherited from the twin plugin row's curated asset.
        //
        // Matched on the normalised KEY, never the title: the two titles are
        // independently translated `__()` strings (free's and Pro's), so on a
        // localised site they stop colliding. `fluent-crm` and `fluentcrm` both
        // normalise to `fluentcrm`.
        $wporgByKey = [];
        $logoByKey = [];
        foreach ($plugins as $p) {
            if (empty($p['key'])) {
                continue;
            }

            $pluginKey = static::normalize($p['key']);

            if (!empty($p['learn_more_url'])) {
                $wporgByKey[$pluginKey] = $p['learn_more_url'];
            }

            if (!empty($p['logo'])) {
                $logoByKey[$pluginKey] = $p['logo_url'];
            }
        }

        $settingsKeys = static::settingsKeys();
        // The status is read through the same route the settings screen calls, under the same rule.
        $readsConnections = $withStatus && ModuleStates::canToggle();
        // Who turns a module off needs to know which forms rely on it; the same users, their own forms only.
        $usage = $readsConnections ? IntegrationUsage::forCurrentUser() : [];

        $rows = [];
        foreach ($addon->getRegisteredAddOns() as $key => $m) {
            $m['key'] = $key;
            $m['type'] = 'module';
            $category = isset($m['category']) ? $m['category'] : '';
            $m['group'] = static::moduleGroup($key, $category);
            $twin = static::normalize($key);
            $m['learn_more_url'] = isset($wporgByKey[$twin]) ? $wporgByKey[$twin] : '';

            // Only when there IS a twin. Most modules have none, and blanking
            // their own logo would leave the CRM tab drawing initials.
            if (isset($logoByKey[$twin])) {
                $m['logo_url'] = $logoByKey[$twin];
            }

            if (static::offersSettings($key, $m, $settingsKeys)) {
                $settingsKey = $settingsKeys[$key];
                $m['settings_key'] = $settingsKey;
                $m['settings_route'] = '/integrations/' . rawurlencode($settingsKey) . '/settings';

                $holdsAccount = 'crm' === $m['group'] || in_array($key, static::ACCOUNT_MODULE_KEYS, true);

                if ($readsConnections && $holdsAccount && 'yes' === (isset($m['enabled']) ? $m['enabled'] : '')) {
                    $m['connection'] = static::connection($settingsKey);
                }
            }

            // Off at load, an account has no registered screen yet; its settings key is its module key.
            // 'unknown' lets the list fetch the status once it is switched on.
            if ($readsConnections && empty($m['settings_key']) && static::accountWhileOff($key, $m)) {
                $m['settings_key'] = $key;
                $m['settings_route'] = '/integrations/' . rawurlencode($key) . '/settings';
                $m['connection'] = 'unknown';
            }

            if (static::INVENTORY_MODULE_KEY === $key && empty($m['purchase_url'])) {
                $m['settings_route'] = static::INVENTORY_SETTINGS_ROUTE;
            }

            // Pro registers the screen only while on; the route lets Manage appear as soon as the list switches it on.
            $offSettingsKey = isset(ModuleStates::OFF_SCREENS[$key]) ? ModuleStates::OFF_SCREENS[$key] : '';
            if (empty($m['settings_route']) && $offSettingsKey && empty($m['purchase_url'])) {
                $m['settings_route'] = '/integrations/' . rawurlencode($offSettingsKey) . '/settings';
            }

            // An upgrade promo runs nothing, so settings left on forms from Pro are not "use".
            if (isset($usage[$key]) && empty($m['purchase_url'])) {
                $m['used_in'] = $usage[$key];
            }

            $rows[] = $m;
        }

        return $rows;
    }

    /**
     * An account service that is switched off, so Pro has not registered its settings screen.
     * IntegrationManagerController services mark a screen with `disable_global_settings: no`.
     *
     * @param string $key
     * @param array  $row
     * @return bool
     */
    protected static function accountWhileOff($key, array $row)
    {
        if ('yes' === (isset($row['enabled']) ? $row['enabled'] : '') || !empty($row['purchase_url'])) {
            return false;
        }

        if (in_array($key, static::ACCOUNT_MODULE_KEYS, true)) {
            return true;
        }

        return 'crm' === $row['group'] && 'no' === (isset($row['disable_global_settings']) ? $row['disable_global_settings'] : '');
    }

    /**
     * Whether the account behind a settings screen is connected.
     * Reads the stored settings only: building the field schema can call the service's API.
     *
     * @param string $settingsKey
     * @return string 'connected' or 'not_connected'
     */
    protected static function connection($settingsKey)
    {
        $settings = (new GlobalIntegrationService())->settings($settingsKey);

        return is_array($settings) && !empty($settings['status']) ? 'connected' : 'not_connected';
    }

    /**
     * The tab a global add-on row belongs to.
     * Third-party `wp_core` add-ons extend this plugin, so they sit under Add-ons.
     *
     * @param string $key
     * @param string $category
     * @return string
     */
    protected static function moduleGroup($key, $category)
    {
        if (in_array($key, static::MODULE_KEYS, true)) {
            return 'modules';
        }

        if ('crm' === $category) {
            return 'crm';
        }

        return 'wp_core' === $category ? 'addons' : 'other';
    }

    /**
     * Row key => settings_key, for every add-on that declares a GENERIC global
     * settings schema.
     *
     * `fluentform/global_settings_components` is the authoritative registry, the
     * same one the legacy settings sidebar uses (Menu.php:1291). Only entries
     * whose `component` is `general-integration-settings` can be served by
     * GlobalIntegrationController.
     *
     * The registry key and `settings_key` differ (Admin Approval is keyed by
     * module name but stores under `ff_admin_approval`), so both are needed.
     *
     * @return array<string, string>
     */
    protected static function settingsKeys()
    {
        $components = [];

        // The deprecated twin too, as the registry's own reader does
        // (Menu.php:1283-1291): an add-on still on the underscore name has a
        // working legacy tab and would otherwise get no Manage button here.
        $components = apply_filters_deprecated(
            'fluentform_global_settings_components',
            [
                $components,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components'
        );

        $components = apply_filters('fluentform/global_settings_components', $components);

        $keys = [];
        foreach ((array) $components as $rowKey => $component) {
            if (!is_array($component)) {
                continue;
            }

            $isGeneric = isset($component['component'])
                && 'general-integration-settings' === $component['component'];

            if ($isGeneric && !empty($component['settings_key'])) {
                $keys[$rowKey] = sanitize_text_field($component['settings_key']);
            }
        }

        return $keys;
    }

    /**
     * Does this row get a "Manage" that opens the modern settings screen?
     *
     * The registry is the primary signal; the `config_url` clause below is
     * belt-and-braces, and the distinction between the two is worth stating
     * because it is easy to get backwards:
     *
     *   - Admin Approval declares a real generic schema but never sets
     *     `config_url` at all (AdminApproval.php:59-69; the schema itself is
     *     in AdminApproval/GlobalSettings.php:22-33), so an ABSENT key
     *     cannot mean "no settings" — it has to defer to the registry, or a
     *     working screen disappears.
     *   - An EXPLICIT empty `config_url` is a refusal, and reproduces the
     *     legacy card's own rule: the legacy card showed the gear only for
     *     `config_url && enabled == 'yes'` (AddonModules.vue:59). The `enabled`
     *     half is enforced upstream — registerAdminHooks() returns early on a
     *     disabled integration, so it registers no component at all.
     *
     * No integration currently lands on the shape where the two disagree:
     * Discord, Mailster and UserRegistration blank `config_url` but each
     * overrides `addGlobalMenu()` to a no-op, so none registers a component.
     * The clause matches legacy exactly rather than fixing a live bug.
     *
     * @param  string               $key
     * @param  array                $row
     * @param  array<string,string> $settingsKeys
     * @return bool
     */
    protected static function offersSettings($key, array $row, array $settingsKeys)
    {
        if (!isset($settingsKeys[$key])) {
            return false;
        }

        if (array_key_exists('config_url', $row) && '' === trim((string) $row['config_url'])) {
            return false;
        }

        return true;
    }

    /**
     * Memoized extraTabs() result.
     *
     * @var array<int, array{key: string, label: string, url: string}>|null
     */
    protected static $extraTabs = null;

    /**
     * Legacy add-on tabs registered by OTHER PLUGINS, kept reachable.
     *
     * `fluentform/addons_extra_menu` is a public extension point — Fluent Forms
     * Signature registers its LICENSE screen through it
     * (FluentFormSignatureAddOnChecker.php:15-16), plus any third party.
     *
     * None can be re-rendered here, for TRANSPORT reasons rather than
     * ownership: that screen echoes markup from a vendored updater library and
     * submits through a form POST handled at `admin_init` (:11-14), so there is
     * no JSON endpoint to drive a modern screen from. Each keeps its legacy URL,
     * which `Menu::renderAddOns()` hands to the legacy page whole.
     *
     * @return array<int, array{key: string, label: string, url: string}>
     */
    protected static function extraTabs()
    {
        // Memoized. This is reached from four independent call sites per
        // request — reisterScripts(), enqueuePageScripts(), renderAddOns() and
        // the payload — and each firing re-runs a PUBLIC filter plus an
        // apply_filters_deprecated that emits a _deprecated_hook() notice.
        // Before this page existed the filter fired once.
        if (null !== static::$extraTabs) {
            return static::$extraTabs;
        }

        $menus = [];

        $menus = apply_filters_deprecated(
            'fluentform_addons_extra_menu',
            [
                $menus,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/addons_extra_menu',
            'Use fluentform/addons_extra_menu instead of fluentform_addons_extra_menu'
        );

        // Registered before the filter in AddOnModule::render() (:41, filter at :43), so a
        // subscriber that rewrites the whole array still sees it.
        $menus['suggested_plugins'] = __('Suggested Plugins', 'fluentform');

        $menus = apply_filters('fluentform/addons_extra_menu', $menus);

        $base = admin_url('admin.php?page=fluent_forms_add_ons');
        $licenseScreens = static::licenseScreensBySubPage();
        $tabs = [];
        foreach ((array) $menus as $key => $label) {
            $key = sanitize_key($key);

            if (!$key || in_array($key, static::NATIVE_TABS, true)) {
                continue;
            }

            $tabs[] = [
                'key'   => $key,
                'label' => (string) $label,
                'url'   => isset($licenseScreens[$key])
                    ? SettingsPage::addonLicenseUrl($licenseScreens[$key])
                    : $base . '&sub_page=' . $key,
            ];
        }

        static::$extraTabs = $tabs;

        return $tabs;
    }

    /**
     * Is this request asking for a legacy tab rather than the modern page?
     *
     * `Menu::renderAddOns()` asks before choosing which UI to render.
     *
     * The extension point is a PAIR of hooks and they register independently:
     * `fluentform/addons_extra_menu` puts a tab in the strip, and
     * `fluentform/addons_page_render_<key>` draws the screen. Answering from
     * the menu filter alone swallowed any add-on that registers only the
     * renderer — Fluent Forms PDF does exactly that for
     * `fluentform_pdf_settings`
     * (fluentforms-pdf/Modules/FluentForms/FluentFormsIntegration.php:59), so
     * its font downloader and system-status screen was replaced by the modern list.
     *
     * A registered renderer is therefore authoritative on its own, under either
     * hook name — the legacy view fires both (admin/addons/index.php:63, :70).
     * Keying off "sub_page is set" instead would drop a mistyped URL onto a
     * legacy page for a tab nobody registered.
     *
     * @return bool
     */
    public static function wantsLegacyTab()
    {
        $subPage = static::subPage();

        if (!$subPage || in_array($subPage, static::NATIVE_TABS, true)) {
            return false;
        }

        // Mount the modern page so redirectUrl() can send this tab to Global Settings.
        if (static::licenseScreenKeyFor($subPage) && !ModernAdmin::forcedLegacy()) {
            return false;
        }

        if (in_array($subPage, array_column(static::extraTabs(), 'key'), true)) {
            return true;
        }

        return has_action('fluentform/addons_page_render_' . $subPage)
            || has_action('fluentform_addons_page_render_' . $subPage);
    }

    /**
     * Add-on tabs that a declared modern license screen replaces.
     *
     * @return array<string, string> legacy sub_page => license screen key
     */
    protected static function licenseScreensBySubPage()
    {
        $screens = array_column(SettingsPage::addonLicenseScreens(), 'key', 'legacy_sub_page');
        unset($screens['']);

        return $screens;
    }

    /**
     * The license screen that replaces a legacy add-on tab.
     *
     * @param string $subPage
     * @return string '' when no declared license screen replaces this tab.
     */
    protected static function licenseScreenKeyFor($subPage)
    {
        return static::licenseScreensBySubPage()[$subPage] ?? '';
    }

    /**
     * `sub_page`, sanitized.
     *
     * `?sub_page[]=x` makes the request value an ARRAY, and casting that to
     * string is a PHP notice on a public URL parameter.
     *
     * @return string
     */
    protected static function subPage()
    {
        $raw = wpFluentForm('request')->get('sub_page');

        return is_string($raw) ? sanitize_key($raw) : '';
    }

    /**
     * Drop the memoized tab list.
     *
     * For tests: the cache is a static, so a case that registers an
     * `addons_extra_menu` subscriber would otherwise be answered from the
     * previous case's result — and, worse, would leak its own tabs into every
     * case after it. `ModernAdmin::$flags` has exactly this shape and exactly this
     * hazard.
     *
     * @return void
     */
    public static function flushCache()
    {
        static::$extraTabs = null;
    }

    protected static function normalize($value)
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower((string) $value));
    }
}
