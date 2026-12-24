<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\AddOnModule;
use FluentForm\App\Modules\Form\FormFieldsParser;
use FluentForm\App\Models\Form;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\Framework\Helpers\ArrayHelper;

/**
 * Builds the per-form Settings payload. Carries no setting values: the screen reads those
 * through the same REST/ajax contract the legacy screen uses. What it does carry is which
 * sub-routes exist on this form and the two form-type flags that gate controls.
 */
class FormSettingsPage
{
    /** First Pro version that contributes its styler as an Appearance panel. */
    const APPEARANCE_PANEL_MIN_PRO = '7.0.0';

    /** Feed integrations this plugin draws itself; the rest register through IntegrationManagerController. */
    const NATIVE_FEED_MODULES = ['slack', 'zapier', 'webhook'];

    /** Mirrors QuizController::getQuizFields() in Pro. */
    const QUIZ_FIELD_TYPES = [
        'input_text',
        'input_radio',
        'input_checkbox',
        'select',
        'input_number',
        'input_date',
        'rangeslider',
        'input_ranking',
    ];

    /**
     * The sub-route the app opens on. A route rather than a bare `/` so browser Back behaves.
     * `/form-settings`, not `/settings`: the global Settings module owns that prefix.
     */
    public static function initialRoute()
    {
        return '/form-settings/confirmation';
    }

    /**
     * Vars for a form's Settings page.
     *
     * @param int $formId
     * @return array
     */
    public static function payload($formId)
    {
        $formId = (int) $formId;
        $form = Form::find($formId);

        // Shared with the entries page, or the list loses its Import link and empty state here.
        $entries = EntriesPage::screenVars($form);

        return array_merge(Shell::vars($formId), $entries, [
            // Double Opt-in's "skip if subscribed in FluentCRM" checkbox needs FluentCRM installed.
            'has_fluent_crm' => defined('FLUENTCRM'),
            // Who may turn a module on, by the module-status route's own rule.
            'can_toggle_modules' => ModuleStates::canToggle(),
            'module_states'      => ModuleStates::states(),
            // The form's Add Integration drawer offers these with a switch that turns them on.
            'off_integrations'   => static::offIntegrations(),
            'form_id'             => $formId,
            'form_title'          => static::formTitle($formId, $form),
            // Every form, so the topbar title can double as the way out of this form.
            'forms'               => static::formChoices(),
            'i18n'                => array_merge($entries['i18n'], static::i18n()),
            'initialRoute'        => static::initialRoute(),

            // Both change which controls render, not just which screens.
            'is_conversion_form'  => static::isConversational($formId),
            'has_payment'         => static::hasPaymentField($formId, $form),

            // Notifications offers PDF templates as attachments only when the add-on is present.
            'has_pdf'             => defined('FLUENTFORM_PDF_VERSION'),

            // The notifications list suggests FluentSMTP when absent, linking to the add-on page.
            'has_fluent_smtp'     => defined('FLUENTMAIL'),
            'fluent_smtp_url'     => defined('FLUENTMAIL')
                ? admin_url('options-general.php?page=fluent-mail#/connections')
                : admin_url('admin.php?page=fluent_forms_add_ons&sub_page=suggested_plugins'),

            // Handed over plain: the rail appends the legacy sub-route hash and ff_legacy=1 itself.
            'legacy_settings_url' => admin_url(
                'admin.php?page=fluent_forms&form_id=' . $formId . '&route=settings&sub_route=form_settings'
            ),
            'conversational_url'  => admin_url(
                'admin.php?page=fluent_forms&form_id=' . $formId . '&route=conversational_design'
            ),

            // Without the share_key: Share & Embed appends it client-side so the link updates with the field.
            'conversational_preview_url' => static::isConversational($formId)
                ? static::conversationalPreviewUrl($formId)
                : '',

            // Chrome for the Form Layout preview. Presentation only.
            'site_url'            => home_url(),

            // The Integrations screen reads all three; a modern page never defines FluentFormApp.
            'upgrade_url'          => fluentform_upgrade_url(),
            'integrations_resource' => [
                'asset_url'   => fluentformMix('img/integrations.png'),
                'list_url'    => fluentform_integrations_url(),
                'instruction' => __(
                    "Fluent Forms Pro has tons of integrations to take your forms to the next level. From payment gateways to quiz building, SMS notifications to email marketing - you'll get integrations for various purposes. Even if you don't find your favorite tools, you can integrate them easily with Zapier.",
                    'fluentform'
                ),
            ],

            'appearance'          => static::appearance($formId),
            'injected_screens'    => static::injectedScreens($formId),
            'screens'             => static::screens($formId, $form),
            'form_nav'            => static::formNav($formId, $form),
            // The top bar's preview eye; the client strips the design flags to show the live page.
            'preview_url'         => Helper::getPreviewUrl($formId),
            'pages'               => static::pages(),
        ]);
    }

    /**
     * What the Appearance screen needs that the rest of the payload does not already carry.
     * The preview is an iframe of the page the form actually renders on, so what the reader
     * styles is what visitors see.
     */
    /**
     * Whether the active Pro predates the Appearance panel and still needs its own styler page.
     *
     * @return bool
     */
    public static function proNeedsAppearanceUpdate()
    {
        return defined('FLUENTFORMPRO_VERSION')
            && version_compare(FLUENTFORMPRO_VERSION, static::APPEARANCE_PANEL_MIN_PRO, '<');
    }

    public static function appearance($formId)
    {
        $formId = (int) $formId;
        $conversational = static::isConversational($formId);

        return [
            'is_conversational' => $conversational,
            'style_presets' => $conversational ? apply_filters('fluentform/conversational_style_presets', []) : [],
            // With the share key: nothing here appends it, and the button beside the preview
            // opens this URL live. Without it the page is empty for everyone but a manager.
            'preview_url'       => $conversational
                ? Helper::getPreviewUrl($formId, 'conversational')
                : home_url('/?fluent_forms_pages=1&design_mode=1&ff_framed=1&preview_id=' . $formId),
            // Pro owns the element groups; without it the reader still gets the preview and the upgrade path.
            'has_styler'        => defined('FLUENTFORMPRO'),
            'pro_update_needed' => static::proNeedsAppearanceUpdate(),
            'min_pro_version'   => static::APPEARANCE_PANEL_MIN_PRO,
            'pro_update_url'    => admin_url('plugins.php?s=fluentformpro&plugin_status=all&force-check=1'),
            // The host swaps the frame's base theme on a panel's `theme` event; older hosts omit this.
            'live_theme'        => true,
            // Grouped by provider, as the select renders them.
            'fonts'             => $conversational
                ? \FluentForm\App\Services\FluentConversational\Classes\Fonts::getFonts()
                : [],
            'legacy_url'        => static::legacyUrl(
                home_url('/?fluent_forms_pages=1&design_mode=1&preview_id=' . $formId) . '#ff_preview'
            ),
        ];
    }

    /**
     * The conversational page WITHOUT its share key.
     *
     * Share & Embed and the Embed dialog append the key client-side.
     * Anything else wants `Helper::getPreviewUrl($id, 'conversational')`,
     * which carries the key - without it the page is empty for everyone but a form manager.
     */
    public static function conversationalPreviewUrl($formId)
    {
        $slug = apply_filters_deprecated(
            'fluentform_conversational_url_slug',
            ['fluent-form'],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/conversational_url_slug',
            'Use fluentform/conversational_url_slug instead of fluentform_conversational_url_slug.'
        );

        $paramKey = apply_filters('fluentform/conversational_url_slug', $slug);

        if ('form' === $paramKey) {
            $paramKey = 'fluent-form';
        }

        return Helper::getFrontendFacingUrl('?' . $paramKey . '=' . (int) $formId);
    }

    /**
     * Which sub-routes exist on this form. The rail is form-dependent: Payment Settings needs a
     * payment field, Post Feeds an existing row, Slack a globally enabled module. A screen
     * absent here must not be reachable by typing its hash either.
     */
    public static function screens($formId, $form = null)
    {
        $formId = (int) $formId;

        $screens = [
            'confirmation'        => true,
            'email_notifications' => true,
            'layout'              => true,
            'submission_rules'    => true,
            'advanced_validation' => true,
            'integrations'        => true,
            'compliance'          => true,
            'other'               => true,
            // Core, and always available: the screen seeds `formSettings.webmcp` when absent.
            'webmcp'              => true,
        ];

        // Always registered, so the rail item can show its upgrade or enable-globally notice.
        $screens['admin_approval'] = true;
        $screens['double_optin'] = static::hasDoubleOptin();
        // Always registered too: without Pro it shows the upgrade card, as legacy showed Survey Result.
        $screens['survey_analytics'] = true;

        // Pro's FrontEndEntryView injects the settings key; without Pro it never arrives.
        $screens['front_end_entry_view'] = defined('FLUENTFORMPRO');

        // Pro's AffiliateWPFF injects the settings key, and only on its own two conditions.
        $screens['affiliate'] = static::hasAffiliateWp();

        $screens['conversational_steps'] = static::isConversational($formId)
            && static::hasConvFormSaveAndResume();

        $screens['payment_settings'] = static::hasPaymentField($formId, $form);

        // Module off or no Pro: only a form with a quiz-capable field offers the screen, with its switch or the upgrade card.
        $quizOffered = !defined('FLUENTFORMPRO') || isset(ModuleStates::states()['quiz_addon']);
        $screens['quiz_settings'] = static::hasQuizModule()
            || ($quizOffered && static::hasQuizField($formId, $form));

        // The rail hides the group on a classic form, but the route can still be typed.
        $screens['meta_messages'] = static::isConversational($formId);
        $screens['share_embed'] = static::isConversational($formId);

        /**
         * Third parties add per-form settings screens through the same filter the legacy rail
         * uses, so anything injected there is reachable here too.
         */
        return apply_filters('fluentform/admin_app_form_settings_screens', $screens, $formId);
    }

    /**
     * Screens add-ons register through `fluentform/form_settings_menu`, as legacy links.
     * Modern hardcodes its rail and hides the tab bar that used to carry these, so without this a
     * screen registered there would have no row and no link at all.
     *
     * @return array<int, array<string, string>>
     */
    public static function injectedScreens($formId)
    {
        $formId = (int) $formId;
        $menus = static::legacySettingsMenu($formId);
        $owned = static::ownedLegacyKeys();
        $injected = [];

        // Hash-less items move to the end, so a bare route sorts after the rest.
        $tail = [];
        foreach ($menus as $key => $menu) {
            if (is_array($menu) && empty($menu['hash'])) {
                unset($menus[$key]);
                $tail[$key] = $menu;
            }
        }
        $menus = array_merge($menus, $tail);

        foreach ($menus as $key => $menu) {
            if (!is_array($menu) || in_array($key, $owned, true) || empty($menu['title'])) {
                continue;
            }

            $target = static::legacyTarget($menu, $formId);

            if (!$target['hash'] && !$target['url']) {
                continue;
            }

            $injected[] = [
                'key'      => sanitize_key($key),
                'title'    => (string) $menu['title'],
                'hash'     => $target['hash'],
                'url'      => $target['url'],
                // See ownModuleKeys(): first-party screens are grouped, a third party's is not.
                'group'    => in_array($key, static::ownModuleKeys(), true) ? 'integrations' : '',
                'children' => static::injectedChildren($menu, $formId),
            ];
        }

        return $injected;
    }

    protected static function menuHash($route)
    {
        return '/' === substr($route, 0, 1) ? $route : '/' . $route;
    }

    /**
     * Where legacy sends a `form_settings_menu` entry (settings_wrapper.php).
     *
     * A `route` or `hash` is a screen of the legacy form-settings app. Without a `route`, a `slug`
     * other than `form_settings` is its own sub-route, rendered by the server through
     * `fluentform/form_settings_container_{slug}`; a hash on the app would show Basic Settings.
     *
     * @return array{hash: string, url: string}
     */
    protected static function legacyTarget($menu, $formId)
    {
        $slug = sanitize_key((string) ArrayHelper::get($menu, 'slug', ''));

        if (!isset($menu['route']) && $slug && 'form_settings' !== $slug) {
            $hash = (string) ArrayHelper::get($menu, 'hash', '');

            return [
                'hash' => '',
                'url'  => admin_url(
                    'admin.php?page=fluent_forms&form_id=' . (int) $formId . '&route=settings&sub_route=' . $slug
                ) . ('' !== $hash ? '#' . rawurlencode($hash) : ''),
            ];
        }

        $route = (string) ArrayHelper::get($menu, 'route', ArrayHelper::get($menu, 'hash', ''));

        return ['hash' => '' !== $route ? static::menuHash($route) : '', 'url' => ''];
    }

    /** `sub_links` as SettingsPage::customLinks reads them; the legacy form rail renders none. */
    protected static function injectedChildren($menu, $formId)
    {
        $children = [];

        foreach ((array) ArrayHelper::get($menu, 'sub_links', []) as $child) {
            if (!is_array($child) || empty($child['title'])) {
                continue;
            }

            $target = static::legacyTarget($child, $formId);

            if (!$target['hash'] && !$target['url']) {
                continue;
            }

            $children[] = [
                'key'   => sanitize_key(ArrayHelper::get($child, 'hash', $child['title'])),
                'title' => (string) $child['title'],
                'hash'  => $target['hash'],
                'url'   => $target['url'],
            ];
        }

        return $children;
    }

    /** First-party modules join Integrations & Add-ons; a third party's keeps its root row. */
    protected static function ownModuleKeys()
    {
        return ['slack', 'pdf', 'zapier', 'webhook', 'post_creation', 'ff_wpml'];
    }

    /**
     * The legacy seed and both hooks, so an add-on sees the menu it sees on a legacy page.
     * Same keys and order as Menu::renderSettings(): add-ons index `form_settings` and
     * splice after the first entry.
     */
    protected static function legacySettingsMenu($formId)
    {
        $menus = [
            'form_settings'             => ['title' => __('Basic Settings', 'fluentform'), 'slug' => 'form_settings', 'hash' => 'basic_settings', 'route' => '/'],
            'email_notifications'       => ['title' => __('Email Notifications', 'fluentform'), 'slug' => 'form_settings', 'hash' => 'email_notifications', 'route' => '/email-settings'],
            'conditional_confirmations' => ['title' => __('Conditional Confirmations', 'fluentform'), 'slug' => 'form_settings', 'hash' => 'conditional_confirmations', 'route' => '/conditional-confirmations'],
            'all_integrations'          => ['title' => __('Configure Integrations', 'fluentform'), 'slug' => 'form_settings', 'route' => '/all-integrations'],
        ];

        if (Helper::isSlackEnabled()) {
            $menus['slack'] = ['title' => __('Slack', 'fluentform'), 'slug' => 'form_settings', 'hash' => 'slack', 'route' => '/slack'];
        }

        $menus = apply_filters_deprecated(
            'fluentform_form_settings_menu',
            [$menus, $formId],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/form_settings_menu',
            'Use fluentform/form_settings_menu instead of fluentform_form_settings_menu.'
        );

        $menus = apply_filters('fluentform/form_settings_menu', $menus, $formId);

        return is_array($menus) ? $menus : [];
    }

    /**
     * Legacy menu keys modern already owns. Listed rather than inferred from `screens()`: the two
     * vocabularies differ, and legacy's `form_settings` alone is split across three modern screens.
     */
    protected static function ownedLegacyKeys()
    {
        return [
            'form_settings',
            'email_notifications',
            'conditional_confirmations',
            'all_integrations',
            'landing_pages',
            'quiz_settings',
            'payment_settings',
            'custom_css_js',
        ];
    }

    /**
     * The per-form rail: what the legacy `.form_internal_menu` tab bar carried, plus whatever
     * add-ons injected into it. Pro's entries are read from `fluentform/form_admin_menu` rather
     * than hardcoded. `external` items open the legacy screen, which has no modern route yet.
     */
    public static function formNav($formId, $form = null, $onEntriesHost = false)
    {
        $formId = (int) $formId;
        $form = $form ? $form : Form::find($formId);

        if (!$form) {
            return [];
        }

        $items = [];
        $offered = static::coreFormAdminMenus($formId);
        $menus = static::filteredFormAdminMenus($formId, $form);

        // `fluentform/form_admin_menu` keeps its classic contract: a core tab it removes stays hidden and a
        // new title replaces ours. `$offered` is what the user's roles allow, so the filter cannot grant one.
        if (isset($offered['editor'], $menus['editor'])) {
            $items['editor'] = [
                'key'      => 'editor',
                'title'    => static::menuTitle($menus, 'editor', $offered['editor']['title'], __('Editor', 'fluentform')),
                'url'      => admin_url('admin.php?page=fluent_forms&form_id=' . $formId . '&route=editor'),
                'external' => true,
            ];
        }

        if (isset($offered['entries'], $menus['entries'])) {
            // In-app only where this page can serve it: the form-settings host and the per-form entries host.
            $inApp = static::hostsFormScreens() || $onEntriesHost;

            $items['entries'] = [
                'key'      => 'entries',
                'title'    => static::menuTitle($menus, 'entries', $offered['entries']['title'], __('Entries', 'fluentform')),
                'external' => !$inApp,
                'route'    => $inApp ? '/entries' : '',
                'url'      => admin_url('admin.php?page=fluent_forms&form_id=' . $formId . '&route=entries'),
            ];
        }

        if (Acl::hasPermission('fluentform_forms_manager', $formId) && !static::isDesignRemoved($formId, $menus)) {
            $inApp = static::hostsFormScreens();

            $items['appearance'] = [
                'key'      => 'appearance',
                'title'    => static::menuTitle($menus, 'conversational_design', __('Design', 'fluentform'), __('Appearance', 'fluentform')),
                'route'    => $inApp ? '/appearance' : '',
                'external' => !$inApp,
                'url'      => admin_url('admin.php' . static::appearancePath($formId)),
            ];
        }

        foreach (static::injectedNav($menus) as $key => $item) {
            if (isset($items[$key])) {
                continue;
            }

            // An injected screen may have a modern route of its own; it says so with `route`, and
            // the same host rule applies — in-app here, a link to its own page anywhere else.
            $route = (string) ArrayHelper::get($item, 'route', '');
            $inApp = $route && static::hostsFormScreens();

            $items[$key] = [
                'key'      => $key,
                'title'    => ArrayHelper::get($item, 'title', $key),
                // A screen with a modern route is linked on the host that serves it; only a
                // legacy-only item gets `ff_legacy`.
                'url'      => $route
                    ? static::formScreensUrl($formId) . '#' . static::menuHash($route)
                    : static::legacyUrl(ArrayHelper::get($item, 'url', '')),
                'route'    => $inApp ? $route : '',
                'external' => !$inApp,
            ];
        }

        if (!static::isMenuRemoved($offered, $menus, 'settings')) {
            $inApp = static::hostsFormScreens();

            $items['configuration'] = [
                'key'      => 'configuration',
                'title'    => static::menuTitle($menus, 'settings', ArrayHelper::get($offered, 'settings.title', ''), __('Configuration', 'fluentform')),
                'route'    => $inApp ? static::initialRoute() : '',
                'external' => !$inApp,
                'url'      => admin_url(
                    'admin.php?page=fluent_forms&form_id=' . $formId . '&route=settings&sub_route=form_settings'
                ),
                'children' => array_keys(array_filter(static::screens($formId, $form))),
            ];
        }

        // Anything an add-on injected has no designed position, so it trails.
        $order = ['editor', 'appearance', 'configuration', 'entries'];
        uksort($items, function ($a, $b) use ($order) {
            $ia = array_search($a, $order, true);
            $ib = array_search($b, $order, true);
            $ia = false === $ia ? PHP_INT_MAX : $ia;
            $ib = false === $ib ? PHP_INT_MAX : $ib;

            return $ia <=> $ib;
        });

        return array_values($items);
    }

    /**
     * Is THIS request the page that localizes the form screens' payload?
     *
     * The router is shared by every modern screen but the payloads are not: `appearance` and the
     * screens table are localized here and nowhere else, so a tab routed in-app from the
     * entries page mounted against a payload with none of it. Off this page it is a link.
     *
     * @return bool
     */
    protected static function hostsFormScreens()
    {
        return ModernAdmin::isModernFormSettingsScreen();
    }

    /**
     * Tabs add-ons pushed into the legacy bar. The core four are dropped; they are rebuilt
     * above with modern routes where one exists.
     */
    public static function injectedNav($menus)
    {
        // `conversational_design` is the legacy Design page, which Appearance now is.
        return array_diff_key($menus, array_flip(['editor', 'settings', 'entries', 'conversational_design']));
    }

    /** The legacy tab bar's core tabs this user may open, before add-ons filter them. */
    public static function coreFormAdminMenus($formId)
    {
        $menus = [];

        if (Acl::hasPermission('fluentform_forms_manager', $formId)) {
            $menus = [
                'editor' => [
                    'slug'  => 'editor',
                    'title' => __('Editor', 'fluentform'),
                    'url'   => admin_url('admin.php?page=fluent_forms&form_id=' . $formId . '&route=editor'),
                ],
                'settings' => [
                    'slug'      => 'settings',
                    'hash'      => 'basic_settings',
                    'title'     => __('Settings & Integrations', 'fluentform'),
                    'sub_route' => 'form_settings',
                    'url'       => admin_url('admin.php?page=fluent_forms&form_id=' . $formId . '&route=settings&sub_route=form_settings'),
                ],
            ];
        }

        if (Acl::hasPermission('fluentform_entries_viewer', $formId)) {
            $menus['entries'] = [
                'slug'  => 'entries',
                'hash'  => '/',
                'title' => __('Entries', 'fluentform'),
                'url'   => admin_url('admin.php?page=fluent_forms&form_id=' . $formId . '&route=entries'),
            ];
        }

        return $menus;
    }

    /** The legacy tab bar after `fluentform/form_admin_menu` and its deprecated name. */
    public static function filteredFormAdminMenus($formId, $form = null)
    {
        $menus = apply_filters_deprecated(
            'fluentform_form_admin_menu',
            [
                static::coreFormAdminMenus($formId),
                $formId,
                $form,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/form_admin_menu',
            'Use fluentform/form_admin_menu instead of fluentform_form_admin_menu.'
        );

        $menus = apply_filters('fluentform/form_admin_menu', $menus, $formId, $form);

        return is_array($menus) ? $menus : [];
    }

    /** An add-on took this core tab out of the filtered bar after it was offered to the user. */
    protected static function isMenuRemoved($offered, $menus, $key)
    {
        return isset($offered[$key]) && !isset($menus[$key]);
    }

    /** The conversational module adds Design for form managers; an add-on removing it hides Appearance. */
    protected static function isDesignRemoved($formId, $menus)
    {
        $offered = static::isConversational($formId) && Acl::hasPermission('fluentform_forms_manager');

        return $offered && !isset($menus['conversational_design']);
    }

    /** A title an add-on gave a core tab replaces the modern one; the classic default does not. */
    protected static function menuTitle($menus, $key, $classicTitle, $modernTitle)
    {
        $title = ArrayHelper::get($menus, $key . '.title');

        return ($title && $title !== $classicTitle) ? $title : $modernTitle;
    }

    /** Relative to admin.php: global search links are `?page=…` paths the client prefixes. */
    public static function appearancePath($formId)
    {
        return '?page=fluent_forms&form_id=' . (int) $formId . '&route=settings&sub_route=form_settings#/appearance';
    }

    /** Relative to admin.php: the form's Integrations tab. */
    public static function integrationsPath($formId)
    {
        return '?page=fluent_forms&form_id=' . (int) $formId . '&route=settings&sub_route=form_settings#/form-settings/integrations';
    }

    /** Send the user to the legacy screen explicitly, so a modern nav never lands on a blank page. */
    /** The host that serves the per-form modern screens. */
    public static function formScreensUrl($formId)
    {
        return admin_url(
            'admin.php?page=fluent_forms&form_id=' . $formId . '&route=settings&sub_route=form_settings'
        );
    }

    protected static function legacyUrl($url)
    {
        if (!$url) {
            return '';
        }

        return add_query_arg('ff_legacy', 1, $url);
    }

    /** Form id and title only: the picker needs nothing else, and a site can hold hundreds. */
    protected static function formChoices()
    {
        return Shell::formChoices();
    }

    protected static function formTitle($formId, $form = null)
    {
        $form = $form ? $form : Form::find($formId);

        return $form ? $form->title : '';
    }

    protected static function isConversational($formId)
    {
        // The canonical read, memoised per request; SettingsService uses the same one.
        return Helper::isConversionForm($formId);
    }

    /**
     * Mirrors PaymentHandler::maybeAddPaymentSettings: the payment module must be on globally
     * and the form must carry a payment field. `has_payment` is the column
     * FormFieldsParser::hasPaymentFields() maintains, true for six element types.
     *
     * @param int $formId
     * @return bool
     */
    protected static function hasPaymentField($formId, $form = null)
    {
        if (!static::paymentModuleEnabled()) {
            return false;
        }

        $form = $form ? $form : Form::find($formId);

        return (bool) ($form && $form->has_payment);
    }

    protected static function paymentModuleEnabled()
    {
        $settings = get_option('__fluentform_payment_module_settings');

        return is_array($settings) && 'yes' === ArrayHelper::get($settings, 'status');
    }

    /**
     * AffiliateWPFF registers its settings key only when both hold: the AffiliateWP plugin is
     * active, and the module is switched on globally.
     */
    protected static function hasAffiliateWp()
    {
        if (!function_exists('affiliate_wp')) {
            return false;
        }

        $modules = get_option('fluentform_global_modules_status');

        return 'yes' === ArrayHelper::get(is_array($modules) ? $modules : [], 'affiliateWp');
    }

    /** The same version gate the legacy screen applies, so the two cannot drift. */
    protected static function hasConvFormSaveAndResume()
    {
        return defined('FLUENTFORMPRO')
            && defined('FLUENTFORMPRO_VERSION')
            && version_compare(FLUENTFORMPRO_VERSION, '5.1.12', '>=');
    }

    protected static function hasQuizModule()
    {
        // The stored switch outlives Pro, so it alone does not mean the quiz runs.
        if (!defined('FLUENTFORMPRO')) {
            return false;
        }

        $modules = get_option('fluentform_global_modules_status');

        return 'yes' === ArrayHelper::get(is_array($modules) ? $modules : [], 'quiz_addon');
    }

    /**
     * Form-feed integration modules switched off site-wide, which the form's integration list never includes.
     * IntegrationManagerController integrations always register `disable_global_settings`; feature modules do not.
     *
     * @return array<int, array{key: string, title: string, description: string, logo: string}>
     */
    protected static function offIntegrations()
    {
        $rows = [];
        foreach ((new AddOnModule())->getRegisteredAddOns() as $key => $module) {
            $enabled = isset($module['enabled']) ? $module['enabled'] : '';

            if ('yes' === $enabled || !empty($module['purchase_url'])) {
                continue;
            }

            $isFeed = array_key_exists('disable_global_settings', $module)
                || in_array($key, static::NATIVE_FEED_MODULES, true);

            if (!$isFeed) {
                continue;
            }

            $rows[] = [
                'key'         => (string) $key,
                'title'       => wp_strip_all_tags((string) ArrayHelper::get($module, 'title', $key)),
                'description' => wp_strip_all_tags((string) ArrayHelper::get($module, 'description', '')),
                'logo'        => esc_url_raw((string) ArrayHelper::get($module, 'logo', '')),
            ];
        }

        return $rows;
    }

    /**
     * Whether the form has a field the quiz can score, by Pro's own list of supported types.
     *
     * @param int       $formId
     * @param Form|null $form
     * @return bool
     */
    protected static function hasQuizField($formId, $form = null)
    {
        if (!$form) {
            $form = Form::find($formId);
        }

        if (!$form) {
            return false;
        }

        $elements = array_column(FormFieldsParser::getEntryInputs($form, ['element']), 'element');

        return (bool) array_intersect($elements, static::QUIZ_FIELD_TYPES);
    }

    /**
     * Whether the global Double Opt-in module is on.
     * Pro treats a module that was never saved as on, so the same default applies here.
     *
     * @return bool
     */
    protected static function hasDoubleOptin()
    {
        $settings = get_option('_fluentform_double_optin_settings');
        $enabledByDefault = defined('FLUENTFORMPRO');

        if (!$settings) {
            return $enabledByDefault;
        }

        if (!is_array($settings)) {
            return false;
        }

        $defaultStatus = $enabledByDefault ? 'yes' : 'no';

        return 'yes' === ArrayHelper::get($settings, 'enabled', $defaultStatus);
    }

    /** Pages for the "Redirect to a page" confirmation type. */
    protected static function pages()
    {
        $pages = get_pages(['post_status' => ['publish', 'private']]);

        if (!is_array($pages)) {
            return [];
        }

        return array_map(function ($page) {
            return [
                'ID'         => (int) $page->ID,
                'post_title' => $page->post_title,
            ];
        }, $pages);
    }

    protected static function i18n()
    {
        return TranslationString::getModernAdminI18n();
    }
}
