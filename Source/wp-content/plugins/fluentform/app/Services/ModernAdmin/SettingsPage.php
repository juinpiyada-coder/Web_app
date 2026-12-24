<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Payments\PaymentLogos;
use FluentForm\App\Modules\Registerer\TranslationString;

/**
 * The modern Global Settings payload, and the modern/legacy choice for one request.
 *
 * Figma 57:2417 restructures this page: legacy renders the General group as six
 * scroll anchors on ONE screen (menu.php:52-108 gives every sub-item
 * `ff-page-scroll` and the same `data-hash="settings"`), while the modern rail gives
 * each its own route. The nav model itself lives in admin-app/src/core/settingsNav.js.
 *
 * The important asymmetry: PHP never sees `location.hash`. Legacy navigation is
 * hash-driven, so the server can only decide from the `component` query arg —
 * which is why the client sets `ff_legacy=1` and reloads when a hash resolves
 * to no modern route. Without that, a bookmarked `#mcp_settings` would mount the modern
 * shell with an empty content area and nothing to report it.
 *
 * Contract map: openspec/changes/admin-ui-redesign-v2/settings-contract-map.md
 */
class SettingsPage
{
    /**
     * The only `component` value this stack answers for.
     *
     * Menu.php:1276 defaults it to 'settings', and that IS the General screen.
     * Everything else — MCP, Inventory Manager, Admin Approval, payment
     * settings, every per-integration credential screen and any tab a third
     * party registered — belongs to legacy for now.
     */
    const NATIVE_COMPONENT = 'settings';

    /**
     * Registry entries that are modern screens rather than foreign tabs.
     *
     * Menu.php:1292-1310 pushes all four into
     * `fluentform/global_settings_components` unconditionally, but Figma 72:4716
     * makes them TABS of one Security screen. Reporting them as foreign would
     * send Security to legacy on every install.
     */
    const CAPTCHA_TABS = ['re_captcha', 'h_captcha', 'turnstile', 'cleantalk'];

    /**
     * Markup printed by `fluentform/global_settings_custom_component`.
     *
     * @var string
     */
    private static $customComponentMarkup = '';

    /**
     * Whether `fluentform/global_settings_menu` returned anything, as last read by customLinks().
     *
     * @var bool
     */
    private static $hasRawCustomLinks = false;

    /**
     * Hashes modern renders itself, so they are not "foreign" even though they
     * carry no `component` in the registry.
     */
    const OWNED_HASHES = [
        'inventory_manager', 'mcp_settings', 'managers', 'double_optin_settings', 'admin_approval',
        // The rail owns License as a top-level group. Legacy excludes it from
        // the foreign submenu for the same reason (menu.php:314); without this
        // the `query.component` fallback below admits it and the rail grows a
        // SECOND License row.
        'license_page',
        // Same treatment, same reason: an outdated-Pro install registers this
        // through the `initOld()` path and legacy excludes it at menu.php:314.
        'payment_settings',
    ];

    /**
     * The FREE version at which Pro exposes its licence REST API.
     *
     * Pro 6.2.13 moved licensing to `FluentLicensing` and registers
     * `GET/POST/DELETE license` only when this plugin is at least this version
     * (LicenseSettings::register) — its comment says so outright: "New Free owns
     * the Vue renderer; Pro supplies its protected REST API." Below it, Pro
     * registers `LegacyLicensePage` instead and no route exists.
     */
    const LICENSE_API_SINCE = '6.2.13';

    /**
     * Does this build render the License screen itself?
     *
     * The SAME comparison Pro makes, so the two cannot disagree. This PR does
     * declare `/settings/license` and ship its renderer, so the only remaining
     * question is whether Pro's REST API is there to answer it — below the gate
     * Pro renders the page itself and claiming the component would replace a
     * working screen with one that can only report "no route was found".
     *
     * @return bool
     */
    public static function ownsLicenseScreen()
    {
        return static::versionOwnsLicenseScreen(
            defined('FLUENTFORM_VERSION') ? FLUENTFORM_VERSION : ''
        );
    }

    /**
     * The gate itself, with the version passed in.
     *
     * Separated so BOTH answers can be exercised. Read from the constant it
     * cannot fail: this plugin declares 6.2.12, so the true branch — the one
     * that actually ships the screen — never ran in any test, and the test that
     * covered it compared `version_compare(FLUENTFORM_VERSION, …)` against the
     * implementation's own `version_compare(FLUENTFORM_VERSION, …)`, which
     * cannot disagree with itself.
     *
     * @param string $freeVersion
     * @return bool
     */
    public static function versionOwnsLicenseScreen($freeVersion, $proHasRoutes = null)
    {
        // Injectable, and not merely for tidiness: Pro is not installed in the
        // integration lab, so a detected value is ALWAYS false there and every
        // assertion over this function collapses to false-equals-false. The
        // first version of this test proved nothing for exactly that reason —
        // deleting the version floor below left it green.
        if (null === $proHasRoutes) {
            $proHasRoutes = method_exists('FluentFormPro\\FluentUpdater\\LicenseSettings', 'registerLicenseRoutes');
        }

        if (!$freeVersion || version_compare($freeVersion, static::LICENSE_API_SINCE, '<')) {
            return false;
        }

        // Free's version is what Pro's OWN condition tests
        // (LicenseSettings::register), so mirroring it is right — but only if
        // the installed Pro contains that condition at all. Free auto-updates
        // more often than Pro, and Free 6.2.13 beside Pro 6.2.12 is an ordinary
        // state mid-upgrade: old Pro registers LegacyLicensePage and no REST
        // route, so claiming the screen would replace a working page with one
        // that can only report "no route was found".
        //
        // Asking whether the method exists, rather than comparing Pro's version
        // number, because the method IS the capability being depended on.
        return (bool) $proHasRoutes;
    }

    public static function ownedComponents()
    {
        return static::ownsLicenseScreen()
            ? ['license_page' => '/settings/license']
            : [];
    }

    /**
     * Vars for the Global Settings page.
     *
     * @return array<string, mixed>
     */
    public static function payload()
    {
        return array_merge([
            'i18n'                  => TranslationString::getModernAdminI18n(),
            // UI affordances only; GlobalSettingsPolicy re-verifies every read
            // and write behind `global-settings` and `mcp` (api.php:120,127).
            'permissions'           => Acl::getCurrentUserPermissions(),
            'upgrade_url'           => fluentform_upgrade_url('global_settings'),
            // The Ace editor the Default Style Template's Custom CSS field mounts. Declared
            // here as well as on Shell::vars() because this page deliberately does not build
            // on Shell - the same split legacy has, which localizes the path once per host
            // (Menu.php:988 for per-form, GlobalSettings/Settings.php:59 for this one).
            // Without it the field silently degrades to a plain textarea.
            'ace_path_url'          => fluentformMix('libs/ace'),
            'initialRoute'          => static::initialRoute(),
            // Gates the CleanTalk spam-validation toggle, matching
            // Settings.php:54 — without the plugin the integration is inert.
            'cleantalk_available'   => static::cleantalkAvailable(),
            // AdminBar::isDisabled() never shows the top nav on multisite, whatever is saved.
            'is_multisite'          => is_multisite(),
            // The same vars the legacy payment screens read, through the same
            // filter (PaymentHandler::getGlobalSettingsPaymentVars via
            // `fluentform/global_settings_component_settings_data`), so every
            // gateway Pro registers is present here too.
            'payment_vars'              => static::paymentVars(),
            'legacy_integration_routes' => static::legacyIntegrationRoutes(),
        ], static::navVars());
    }

    /**
     * What `core/settingsNav.js` buildNav() reads; global search builds the same rail from it on any page.
     *
     * @return array<string, mixed>
     */
    public static function navVars()
    {
        $moduleStates = ModuleStates::states();

        return [
            'has_pro'               => defined('FLUENTFORMPRO'),
            // Gates the Payment Settings group, matching menu.php:112 — the
            // legacy group is behind the same check.
            'is_payment_compatible' => Helper::isPaymentCompatible(),
            // The License rail item exists only when Pro registers
            // `license_page` in the components registry (menu.php:338).
            'has_license_page'      => static::hasLicensePage(),
            // Whether the rail ROUTES to the modern licence screen or links out to
            // the page Pro still renders. See ownsLicenseScreen().
            'owns_license_screen'   => static::ownsLicenseScreen(),
            // No `license` key. The screen fetches its own state from Pro's
            // REST routes (GET/POST/DELETE `license`, behind LicensePolicy), so
            // nothing licence-related is serialised into the page — which also
            // means no licence key and no nonces sit in `ffModernVars` on every
            // other settings screen, as they did while this was a payload.
            // Gates the MCP rail leaf exactly as menu.php:265 gates the legacy
            // entry: the adapter install requires manage_options, so a settings
            // manager would only be offered a switch that always errors.
            'can_manage_options'    => current_user_can('manage_options'),
            // Pro registers `InventoryManager` only while on; the screen still shows its enable switch.
            'has_inventory'         => static::hasRegistryEntry('InventoryManager') || isset($moduleStates['inventory_module']),
            'generic_settings'      => static::withOffModuleScreens(static::genericSettings(), $moduleStates),
            'module_states'         => $moduleStates,
            'can_toggle_modules'    => ModuleStates::canToggle(),
            'foreign_screens'       => static::foreignScreens(),
            'custom_links'          => static::customLinks(),
            'addon_license_screens' => static::addonLicenseScreenPayload(),
        ];
    }

    /**
     * Whether the CleanTalk plugin is active.
     *
     * @return bool
     */
    protected static function cleantalkAvailable()
    {
        $handler = '\FluentForm\App\Modules\Form\CleanTalkHandler';

        return class_exists($handler) && $handler::isPluginEnabled();
    }

    /**
     * Whether Pro registered its License screen.
     *
     * @return bool
     */
    protected static function hasLicensePage()
    {
        return static::hasRegistryEntry('license_page');
    }

    /**
     * Whether a Global Settings component is registered under this key.
     *
     * @param  string $key
     * @return bool
     */
    protected static function hasRegistryEntry($key)
    {
        $components = [];

        $components = apply_filters_deprecated(
            'fluentform_global_settings_components',
            [
                $components,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components.'
        );

        $components = apply_filters('fluentform/global_settings_components', $components);

        return !empty($components[$key]);
    }

    /**
     * The payment screens' vars, as the legacy page receives them.
     *
     * @return array<string, mixed>
     */
    public static function paymentVars()
    {
        if (!Helper::isPaymentCompatible()) {
            return [];
        }

        $vars = apply_filters('fluentform/global_settings_component_settings_data', []);
        $payment = isset($vars['payment_vars']) && is_array($vars['payment_vars']) ? $vars['payment_vars'] : [];

        if ($payment) {
            $payment['method_logos'] = static::methodLogos();
        }

        return $payment;
    }

    /**
     * Brand marks for the payment methods list, keyed by gateway.
     * Only shipped files are mapped; a missing one falls back to the gateway's name.
     *
     * @return array<string, string>
     */
    protected static function methodLogos()
    {
        $files = [
            'stripe'       => 'stripe.svg',
            'paypal'       => 'paypal.svg',
            'razorpay'     => 'razorpay.svg',
            'square'       => 'square.svg',
            'paddle'       => 'paddle.svg',
            'mollie'       => 'mollie.svg',
            'paystack'     => 'paystack.svg',
            'authorizenet' => 'authorizenet.svg',
            // The "Offline Payment" method is keyed `test`.
            'test'         => 'offline.svg',
        ];

        $logos = [];
        foreach ($files as $key => $file) {
            if (file_exists(FLUENTFORM_DIR_PATH . 'assets/img/payment/' . $file)) {
                $logos[$key] = PaymentLogos::url($file);
            }
        }

        return $logos;
    }

    /**
     * Where the modern app opens on this request.
     *
     * The General screen, unless the request names a component modern owns. Any
     * request that should NOT open in modern is caught by wantsLegacy() before the
     * app is mounted at all, and for everything else the exact leaf is resolved
     * client-side from `location.hash` by admin-app/src/core/legacySettingsHash.js
     * — which is precisely why ownedComponents() exists: those arrive with no
     * hash for the client to read.
     *
     * @return string
     */
    public static function initialRoute()
    {
        $component = static::currentComponent();

        $owned = static::ownedComponents();

        if (isset($owned[$component])) {
            return $owned[$component];
        }

        return '/settings/general/layout';
    }

    /**
     * Should this request render the whole legacy page?
     *
     * @return bool
     */
    public static function wantsLegacy()
    {
        if (static::forcedLegacy()) {
            return true;
        }

        $component = static::currentComponent();

        // Checked AFTER forcedLegacy: `ff_legacy=1` is the client saying "this
        // one is not mine", and it has to outrank the map or the escape hatch
        // stops working for the screen most likely to need it.
        if (isset(static::ownedComponents()[$component])) {
            return false;
        }

        return static::NATIVE_COMPONENT !== $component;
    }

    /**
     * The client's explicit escape, set when a legacy hash resolves to no modern
     * route. Compared against the exact string '1': a loose check would let a
     * stray `ff_legacy=0` switch the whole page back to legacy.
     *
     * @return bool
     */
    protected static function forcedLegacy()
    {
        $flag = wpFluentForm()->request->get('ff_legacy');

        return is_scalar($flag) && '1' === (string) $flag;
    }

    /**
     * Keeps what the custom component hook printed at enqueue time, for the page body.
     *
     * @param string $markup
     * @return void
     */
    public static function storeCustomComponentMarkup($markup)
    {
        self::$customComponentMarkup = (string) $markup;
    }

    /**
     * Markup kept by storeCustomComponentMarkup().
     *
     * @return string
     */
    public static function customComponentMarkup()
    {
        return self::$customComponentMarkup;
    }

    /**
     * Did `fluentform/global_settings_menu` return anything, as last read by customLinks()?
     * Legacy prints the custom component only then, judged on the unfiltered list.
     *
     * @return bool
     */
    public static function hasRawCustomLinks()
    {
        return self::$hasRawCustomLinks;
    }

    /**
     * The component legacy would render, filters included.
     *
     * Reproduces Menu.php:1270-1288 rather than calling it: the render method
     * also enqueues the editor and fires view rendering, and this has to be
     * answerable before either happens.
     *
     * @return string
     */
    public static function currentComponent()
    {
        $component = wpFluentForm()->request->get('component', static::NATIVE_COMPONENT);

        if (!is_scalar($component) || '' === (string) $component) {
            $component = static::NATIVE_COMPONENT;
        }

        $component = apply_filters_deprecated(
            'fluentform_global_settings_current_component',
            [
                $component,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_current_component',
            'Use fluentform/global_settings_current_component instead of fluentform_global_settings_current_component.'
        );

        $component = apply_filters('fluentform/global_settings_current_component', $component);

        return sanitize_key($component);
    }


    /**
     * Global settings screens that use the GENERIC schema renderer.
     *
     * `fluentform/global_settings_components` is the authoritative registry. An
     * entry declaring `component => 'general-integration-settings'` exposes its
     * fields through `fluentform/global_integration_fields_<settings_key>` and
     * saves through `fluentform/save_global_integration_settings_<key>` — the
     * same three hooks the modern Integrations screen already renders blind.
     *
     * Most such entries ARE global add-ons and get a row on the Integrations
     * page. Some are not: Google Maps (AddressAutoComplete.php:88-96) and
     * ChatGPT (Chat/ChatFieldController.php:150-157) are FIELD features, so
     * the add-on registry never yields them and the Integrations page cannot
     * list them. Without this they had no home in modern at all — reachable only by
     * dropping back to the legacy page.
     *
     * Read from the registry rather than hardcoded, so a Pro release that adds
     * another one gets a screen without a change here.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function genericSettings()
    {
        $screens = [];
        foreach (static::genericComponents() as $component) {
            // A global add-on already gets an Integrations row with a Manage
            // button (IntegrationsPage::offersSettings), so repeating it here
            // would be two rail entries writing one option — and there are 13
            // of them. Only services WITHOUT such a row belong under Other
            // Settings: Google Maps and ChatGPT are field features, so
            // getGlobalAddOns() never yields them.
            //
            // `top_level_menu` overrides: Pro setting it (Admin Approval) is a
            // request for a rail entry, not an Integrations row.
            if (!$component['top_level'] && $component['is_addon']) {
                continue;
            }

            $screens[] = [
                'key'          => $component['key'],
                'settings_key' => $component['settings_key'],
                'title'        => $component['title'],
                'top_level'    => $component['top_level'],
            ];
        }

        return $screens;
    }

    /**
     * Keep Admin Approval in the rail while its module is off; Pro registers the screen only while on.
     *
     * @param array<int, array<string, mixed>> $screens
     * @param array<string, string>            $moduleStates
     * @return array<int, array<string, mixed>>
     */
    protected static function withOffModuleScreens(array $screens, array $moduleStates)
    {
        $listed = in_array('admin_approval', array_column($screens, 'key'), true);

        if (!$listed && 'no' === ($moduleStates['admin_approval'] ?? '')) {
            $screens[] = [
                'key'          => 'admin_approval',
                'settings_key' => ModuleStates::OFF_SCREENS['admin_approval'],
                'title'        => __('Admin Approval', 'fluentform'),
                'top_level'    => true,
            ];
        }

        return $screens;
    }

    /**
     * Integration notices and `config_url`s still link `#general-<key>-settings`.
     *
     * @return array<string, string>
     */
    public static function legacyIntegrationRoutes()
    {
        $routes = [];
        foreach (static::genericComponents() as $component) {
            if ('' === $component['hash']) {
                continue;
            }

            $routes[$component['hash']] = static::genericComponentRoute($component);
        }

        return $routes;
    }

    /**
     * Modern route that draws a generic settings component.
     *
     * @param array<string, mixed> $component one genericComponents() row
     * @return string
     */
    protected static function genericComponentRoute(array $component)
    {
        if ($component['top_level']) {
            return '/settings/service/' . $component['key'];
        }

        if ($component['is_addon']) {
            return '/integrations/' . rawurlencode($component['settings_key']) . '/settings';
        }

        return '/settings/other/service/' . $component['key'];
    }

    /**
     * Registry entries drawn by the generic integration-settings schema.
     *
     * @return array<int, array{key: string, hash: string, settings_key: string, title: string, top_level: bool, is_addon: bool}>
     */
    protected static function genericComponents()
    {
        $components = [];

        $components = apply_filters_deprecated(
            'fluentform_global_settings_components',
            [
                $components,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components.'
        );

        $components = apply_filters('fluentform/global_settings_components', $components);

        $addons = [];
        if (class_exists('\FluentForm\App\Modules\AddOnModule')) {
            $module = new \FluentForm\App\Modules\AddOnModule();
            // getRegisteredAddOns(), not getGlobalAddOns(): the latter returns nothing, and
            // on the way it enqueues the legacy Modules bundle and echoes its view into this
            // page — a second Vue 2 app rendering over the modern shell.
            foreach ((array) $module->getRegisteredAddOns() as $addonKey => $addon) {
                $addons[sanitize_key($addonKey)] = true;
            }
        }

        $generic = [];
        foreach ((array) $components as $key => $component) {
            if (!is_array($component) || empty($component['settings_key'])) {
                continue;
            }

            $isGeneric = isset($component['component'])
                && 'general-integration-settings' === $component['component'];

            if (!$isGeneric) {
                continue;
            }

            $generic[] = [
                'key'          => sanitize_key($key),
                'hash'         => isset($component['hash']) && is_string($component['hash']) ? sanitize_text_field($component['hash']) : '',
                'settings_key' => sanitize_text_field($component['settings_key']),
                'title'        => isset($component['title']) ? (string) $component['title'] : sanitize_key($key),
                // Pro sets this on Admin Approval (AdminApproval/GlobalSettings.php:29).
                // It earns its own rail entry rather than a leaf under Other Settings.
                'top_level'    => !empty($component['top_level_menu']),
                'is_addon'     => isset($addons[sanitize_key($key)]),
            ];
        }

        return $generic;
    }

    /**
     * Registered screens modern cannot render, so the rail can still link to them.
     *
     * A registry entry with a hash but NO `component` is drawn by the add-on
     * itself through `fluentform/global_settings_component_<hash>` — the PDF
     * plugin is the live example (fluentforms-pdf
     * FluentFormsIntegration.php:122-130). modern has no way to draw it, but
     * dropping it from the rail makes it unreachable: the legacy page is the
     * only thing that renders it, and once the rail stops linking there,
     * nothing does.
     *
     * Entries declaring `general-integration-settings` are excluded — those are
     * served by genericSettings() or by the Integrations page, and a third rail
     * entry for one option is worse than none.
     *
     * @return array<int, array<string, string>>
     */
    public static function foreignScreens()
    {
        $screens = [];

        foreach (static::registryComponents() as $key => $component) {
            if (!is_array($component)) {
                continue;
            }

            // Declares a renderer we already serve elsewhere.
            if (!empty($component['component'])) {
                continue;
            }

            // A `hash`, or the `component` query arg legacy builds its href
            // from when there is none (Helper::makeMenuUrl). Pro's own
            // `license_page` uses the second shape, so requiring a hash meant
            // an add-on registering the same way got a working legacy tab and
            // no rail entry at all.
            $hash = '';
            $queryComponent = '';

            if (!empty($component['hash'])) {
                $hash = sanitize_text_field($component['hash']);
            } elseif (isset($component['query']['component']) && is_scalar($component['query']['component'])) {
                $queryComponent = sanitize_text_field((string) $component['query']['component']);
                $hash = $queryComponent;
            }

            if ('' === $hash) {
                continue;
            }

            if (in_array($hash, static::CAPTCHA_TABS, true) || in_array($hash, static::OWNED_HASHES, true)) {
                continue;
            }

            $screens[] = [
                'hash'      => $hash,
                'title'     => isset($component['title']) ? (string) $component['title'] : $hash,
                // Addressed by query arg, not hash: the server renders it from `?component=`.
                'component' => $queryComponent,
            ];
        }

        return $screens;
    }

    /**
     * Declared on `fluentform/admin_app_addon_license_screens` as `key => [title, rest, legacy_sub_page]`;
     * `rest` is the add-on's fluentform/v1 prefix answering in Pro's license contract.
     *
     * @return array<int, array{key: string, title: string, rest: string, legacy_sub_page: string}>
     */
    public static function addonLicenseScreens()
    {
        if (!Acl::hasPermission('fluentform_full_access')) {
            return [];
        }

        $screens = [];

        foreach ((array) apply_filters('fluentform/admin_app_addon_license_screens', []) as $key => $screen) {
            $key = sanitize_key($key);

            if (!$key || !is_array($screen)) {
                continue;
            }

            $title = isset($screen['title']) && is_string($screen['title']) ? sanitize_text_field($screen['title']) : '';
            $rest = isset($screen['rest']) && is_string($screen['rest']) ? $screen['rest'] : '';

            if (!$title || !preg_match('/^[a-z0-9-]+$/', $rest)) {
                continue;
            }

            $screens[$key] = [
                'key'             => $key,
                'title'           => $title,
                'rest'            => $rest,
                'legacy_sub_page' => isset($screen['legacy_sub_page']) && is_string($screen['legacy_sub_page'])
                    ? sanitize_key($screen['legacy_sub_page'])
                    : '',
            ];
        }

        return array_values($screens);
    }

    /**
     * The declared screens as the browser gets them: `legacy_sub_page` stays server-side.
     *
     * @return array<int, array{key: string, title: string, rest: string}>
     */
    protected static function addonLicenseScreenPayload()
    {
        return array_map(function ($screen) {
            return ['key' => $screen['key'], 'title' => $screen['title'], 'rest' => $screen['rest']];
        }, static::addonLicenseScreens());
    }

    /**
     * Absolute Global Settings URL of a declared add-on's license screen.
     *
     * @param string $key
     * @return string
     */
    public static function addonLicenseUrl($key)
    {
        return admin_url('admin.php?page=fluent_forms_settings') . '#/settings/other/license/' . $key;
    }

    /**
     * Third-party links added through `fluentform/global_settings_menu`.
     *
     * A documented extension point with no in-repo producers (Menu.php:1335,
     * rendered at menu.php:353-408), which is exactly why its absence went
     * unnoticed: nothing here produces one, so nothing here missed it. An
     * add-on that registers a link had it silently dropped from the modern rail.
     *
     * A link with no title is dropped rather than rendered as a blank row.
     *
     * @return array<int, array<string, string>>
     */
    public static function customLinks()
    {
        $links = apply_filters('fluentform/global_settings_menu', []);
        self::$hasRawCustomLinks = !empty($links);

        $clean = [];
        foreach ((array) $links as $link) {
            if (!is_array($link) || empty($link['title'])) {
                continue;
            }

            $children = [];

            // `sub_links` is rendered as a submenu by legacy (menu.php:355-382).
            // Flattening it lost every child and left the parent on the
            // `custom_component` default hash, which draws nothing.
            if (!empty($link['sub_links']) && is_array($link['sub_links'])) {
                foreach ($link['sub_links'] as $child) {
                    if (!is_array($child) || empty($child['title'])) {
                        continue;
                    }

                    $children[] = [
                        'title' => (string) $child['title'],
                        'hash'  => sanitize_text_field(isset($child['hash']) ? $child['hash'] : 'custom_component'),
                    ];
                }
            }

            $clean[] = [
                'title'    => (string) $link['title'],
                // menu.php:391 defaults the hash the same way.
                'hash'     => sanitize_text_field(isset($link['hash']) ? $link['hash'] : 'custom_component'),
                'children' => $children,
            ];
        }

        return $clean;
    }

    /**
     * The registry, read once the way Menu.php:1305-1313 reads it.
     *
     * @return array<string, mixed>
     */
    protected static function registryComponents()
    {
        $components = [];

        $components = apply_filters_deprecated(
            'fluentform_global_settings_components',
            [
                $components,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components.'
        );

        return (array) apply_filters('fluentform/global_settings_components', $components);
    }
}
