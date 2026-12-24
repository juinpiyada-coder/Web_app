<?php

namespace FluentForm\App\Modules\Registerer;

defined('ABSPATH') || die;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Hooks\Handlers\ActivationHandler;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\AddOnModule;
use FluentForm\App\Modules\Payments\PaymentHelper;
use FluentForm\App\Modules\Payments\PaymentLogos;
use FluentForm\App\Services\FluentConversational\Classes\Converter\Converter;
use FluentForm\App\Services\Form\Fields;
use FluentForm\App\Services\Manager\FormManagerService;
use FluentForm\Framework\Foundation\Application;
use FluentForm\Framework\Helpers\ArrayHelper;

class Menu
{
    /**
     * App instance
     *
     * @var \FluentForm\Framework\Foundation\Application
     */
    protected $app;

    /**
     * Whether this request's editor shows the modern top bar; null until first checked.
     *
     * @var bool|null
     */
    private $hasEditorTopbar;

    /**
     * Menu constructor.
     *
     * @param \FluentForm\Framework\Foundation\Application $application
     */
    public function __construct(Application $application)
    {
        $this->app = $application;

        $this->app->addFilter('fluentform/form_settings_menu', [
            $this, 'filterFormSettingsMenu',
        ], 10, 2);
    }

    public function reisterScripts()
    {
        if (!$this->isFluentPages()) {
            return;
        }

        $app = $this->app;

        wp_register_script(
            'fluent_forms_global',
            fluentFormMix('js/fluent_forms_global.js'),
            ['jquery'],
            FLUENTFORM_VERSION,
            true
        );

        $settingsGlobalStyle = fluentFormMix('css/settings_global.css');
        $fluentFormAdminEditorStyles = fluentFormMix('css/fluent-forms-admin-sass.css');
        $fluentFormAdminCSS = fluentFormMix('css/fluent-forms-admin.css');
        $addOnsCss = fluentFormMix('css/add-ons.css');
        if (is_rtl()) {
            $settingsGlobalStyle = fluentFormMix('css/settings_global_rtl.css');
            $fluentFormAdminEditorStyles = fluentFormMix('css/fluent-forms-admin-sass-rtl.css');
            $fluentFormAdminCSS = fluentFormMix('css/fluent-forms-admin-rtl.css');
            $addOnsCss = fluentFormMix('css/add-ons-rtl.css');
        }

        wp_register_style(
            'fluentform_settings_global',
            $settingsGlobalStyle,
            [],
            FLUENTFORM_VERSION,
            'all'
        );

        wp_register_script(
            'copier',
            fluentFormMix('js/copier.js'),
            [],
            FLUENTFORM_VERSION,
            true
        );

        wp_register_script(
            'fluentform_form_settings',
            fluentFormMix('js/form_settings_app.js'),
            ['jquery'],
            FLUENTFORM_VERSION,
            true
        );

        wp_register_script(
            'fluentform_editor_script',
            fluentFormMix('js/fluent-forms-editor.js'),
            ['jquery'],
            FLUENTFORM_VERSION,
            true
        );

        wp_register_style(
            'fluentform_editor_style',
            $fluentFormAdminEditorStyles,
            [],
            FLUENTFORM_VERSION,
            'all'
        );

        wp_register_style(
            'fluentform_editor_sass',
            $fluentFormAdminCSS,
            [],
            FLUENTFORM_VERSION,
            'all'
        );

        wp_register_script(
            'fluentform-global-settings-js',
            fluentFormMix('js/fluentform-global-settings.js'),
            ['jquery'],
            FLUENTFORM_VERSION,
            true
        );

        wp_register_script(
            'fluentform-modules',
            fluentFormMix('js/modules.js'),
            ['jquery'],
            FLUENTFORM_VERSION,
            true
        );

        wp_register_style(
            'fluentform-add-ons',
            $addOnsCss,
            [],
            FLUENTFORM_VERSION,
            'all'
        );

        add_filter('admin_footer_text', function () {
            // Inline, not left to app.css: that rule applies only once the large modern stylesheet loads,
            // so the plain footer text would flash first; AppFooter.vue renders the real copy.
            $hidden = \FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernScreen() ? ' style="display:none"' : '';

            return '<span id="footer-thankyou"' . $hidden . '>If you like the plugin please rate Fluent Forms <a target="_blank" rel="nofollow" href="https://wordpress.org/support/plugin/fluentform/reviews/#new-post">★★★★★ </a> on  <a target="_blank" rel="nofollow" href="https://wordpress.org/support/plugin/fluentform/reviews/#new-post">WordPress.org</a> to help us spread the word ♥ from the Fluent Forms team. </span>';
        });

        add_filter('update_footer', function () {
            $footerContent = 'Version ' . FLUENTFORM_VERSION;
            if (defined('FLUENTFORMPRO')) {
                $footerContent .= ' & Pro ' . FLUENTFORMPRO_VERSION;
            }
            return $footerContent;
        });

        // Element UI 2 shares class names with Element Plus and, loaded later, breaks modern controls.
        // Gated on the modern mount, not the module; no other stylesheet depends on this handle.
        if (!\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernScreen()) {
            $elementUIStyle = fluentFormMix('css/element-ui-css.css');
            if (is_rtl()) {
                $elementUIStyle = fluentFormMix('css/element-ui-css-rtl.css');
            }
            wp_enqueue_style(
                'fluentform_global_elements',
                $elementUIStyle,
                [],
                FLUENTFORM_VERSION,
                'all'
            );
        }
    }

    public function isFluentPages()
    {
        return Helper::isFluentAdminPage();
    }

    public function enqueuePageScripts()
    {
        if (!$this->isFluentPages()) {
            return;
        }

        $allowForms = FormManagerService::getUserAllowedFormsScope();

        $forms = wpFluent()->table('fluentform_forms')
                            ->orderBy('id', 'desc')
                            ->select(['id', 'title'])
                            ->when(false !== $allowForms, function ($q) use ($allowForms) {
                                return $q->whereIn('id', $allowForms ? $allowForms : [0]);
                            })
                            ->get();

        wp_enqueue_script('fluent_forms_global');

        $defaultTemplate = get_option('_fluentform_default_style_template');
        $hasDefaultStyle = false;
        if ($defaultTemplate && is_array($defaultTemplate)) {
            $hasDefaultStyle = \FluentForm\Framework\Helpers\ArrayHelper::get($defaultTemplate, 'enabled') === 'yes';
        }

        $globalVars = [
            'ajaxurl'              => Helper::getAjaxUrl(),
            'admin_i18n'           => TranslationString::getAdminI18n(),
            // The editor's modern top bar brings the modern search; the legacy one would open over it.
            'global_search_active' => $this->hasEditorTopbar() ? 'no' : apply_filters('fluentform/global_search_active', 'yes'),
            'payments_str'         => TranslationString::getPaymentsI18n(),
            'permissions'          => Acl::getCurrentUserPermissions(),
            'rest'                 => Helper::getRestInfo(),
            /**
             * Card-brand marks, keyed by the brand string a gateway stores.
             *
             * Filterable because the shipped set is only the four brands this
             * plugin has artwork for, while gateways report many more (Discover,
             * JCB, UnionPay...). Without a hook an add-on cannot supply the mark
             * for a brand it introduces, and the UI falls back to brand text.
             *
             * @since 6.2.6
             *
             * @param array $cardBrands [brand => image URL]
             */
            'card_brands'          => apply_filters('fluentform/card_brand_icons', [
                'visa'       => fluentformMix('img/card-brand/visa.svg'),
                'paypal'     => fluentformMix('img/card-brand/paypal.svg'),
                'mastercard' => fluentformMix('img/card-brand/mastercard.svg'),
                'amex'       => fluentformMix('img/card-brand/amex.svg'),
                'discover'   => fluentformMix('img/card-brand/discover.svg'),
                'jcb'        => fluentformMix('img/card-brand/jcb.svg'),
            ]),
            /**
             * Payment-gateway marks, keyed by the `payment_method` slug.
             * A gateway with no mark here can register its own.
             *
             * @since 6.2.6
             *
             * @param array $paymentIcons [method => image URL]
             */
            'payment_icons'        => apply_filters('fluentform/payment_method_icons', [
                'offline'      => PaymentLogos::url('offline.svg'),
                'paypal'       => PaymentLogos::url('paypal.svg'),
                'stripe'       => PaymentLogos::url('stripe.svg'),
                'square'       => PaymentLogos::url('square.svg'),
                'razorpay'     => PaymentLogos::url('razorpay.svg'),
                'paddle'       => PaymentLogos::url('paddle.svg'),
                'mollie'       => PaymentLogos::url('mollie.svg'),
                'paystack'     => PaymentLogos::url('paystack.svg'),
                'authorizenet' => PaymentLogos::url('authorizenet.svg'),
            ]),
            'forms'                => $forms,
            'hasPro'               => defined('FLUENTFORMPRO'),
            'has_entries_import'   => defined('FLUENTFORMPRO') && version_compare(FLUENTFORMPRO_VERSION, '5.1.7', '>='),
            'disable_time_diff'    => Helper::isDefaultWPDateEnabled(),
            'wp_date_time_format'  => Helper::getDefaultDateTimeFormatForMoment(),
            'server_time'          => current_time('mysql'),
            'has_default_style'    => $hasDefaultStyle,
            'entry_image_hosts'    => $this->getEntryImageHosts(),
        ];

        if (Acl::hasAnyFormPermission()) {
            $globalVars['fluent_forms_admin_nonce'] = wp_create_nonce('fluent_forms_admin_nonce');
        }

        $globalVars['i18n_rest_404'] = __('Fluent Forms REST endpoints are unreachable on this site. This sometimes happens after a plugin update — try reloading the page, clearing your site cache, or asking your host to clear PHP OpCache. If the issue persists, check whether a security plugin is blocking REST requests.', 'fluentform');

        wp_localize_script('fluent_forms_global', 'fluent_forms_global_var', $globalVars);

        $page = Helper::getAdminPageSlug();
        $route = sanitize_text_field($this->app->request->get('route'));
        $formId = intval($this->app->request->get('form_id'));

        if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernScreen()) {
            // On every shell so in-app add-on routes resolve; admin_head:1 prints it before add-on scripts.
            add_action('admin_head', [
                '\FluentForm\App\Services\ModernAdmin\Extensions', 'printAddonImportMap',
            ], 1);

            // Before the app's own enqueue below: createAdminApp() collects add-on routes at boot.
            do_action('fluentform/admin_app_enqueue_scripts');
        }

        if ('fluent_forms' === $page && $route && $formId) {
            // No modern screen may load the legacy stylesheet: its !important utilities share Tailwind's
            // names and beat the `#fluentform_modern` scoping.
            if (!\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernScreen()) {
                wp_enqueue_style('fluentform_settings_global');
                wp_enqueue_script('clipboard');
                wp_enqueue_script('copier');
            }

            if (Acl::hasPermission('fluentform_forms_manager', $formId)) {
                if ('settings' === $route) {
                    if (function_exists('wp_enqueue_editor')) {
                        add_filter('user_can_richedit', '__return_true');

                        wp_enqueue_editor();
                        wp_enqueue_media();
                    }

                    // Fired for BOTH UIs. Third parties enqueue their custom settings
                    // components here (window.fluentformCustomComponents); skipping it on modern
                    // would leave their bundle unloaded and the fallback unable to detect it.
                    do_action('fluentform/loading_settings_assets', $formId);

                    if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernFormSettingsScreen()) {
                        \FluentForm\App\Services\ModernAdmin\Vite::enqueue(
                            'ff-modern-admin',
                            'src/main.js',
                            array_merge(
                                [
                                    'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                                    'initialRoute' => \FluentForm\App\Services\ModernAdmin\FormSettingsPage::initialRoute(),
                                ],
                                \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                                \FluentForm\App\Services\ModernAdmin\FormSettingsPage::payload($formId)
                            )
                        );
                    } else {
                        wp_enqueue_script('fluentform_form_settings');
                    }
                } elseif ('editor' === $route) {
                    $this->enqueueEditorAssets();
                }
            }
        } elseif ('fluent_forms' === $page) {
            $formsPayload = \FluentForm\App\Services\ModernAdmin\FormsPage::payload();

            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => \FluentForm\App\Services\ModernAdmin\FormsPage::initialRoute(),
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(), $formsPayload));

            // Documented: `fluentform/all_forms_vars` data is readable as window.FluentFormApp on All Forms.
            // The forms list and the ~140 KB translation map stay in ffModernVars only.
            unset($formsPayload['forms_seed'], $formsPayload['i18n']);
            // Localized, as on the classic page, so add-ons get the same string-typed values.
            wp_localize_script('ff-modern-admin', 'FluentFormApp', $formsPayload);
        } elseif ('fluent_forms_transfer' === $page) {
            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => '/tools',
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                \FluentForm\App\Services\ModernAdmin\ToolsPage::payload()));
        } elseif ('fluent_forms_all_entries' === $page) {
            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => '/entries',
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                \FluentForm\App\Services\ModernAdmin\EntriesPage::listPayload()));
        } elseif ('fluent_forms_payment_entries' === $page) {
            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => '/transactions',
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                \FluentForm\App\Services\ModernAdmin\TransactionsPage::payload()));
        } elseif ('fluent_forms_settings' === $page) {
            // The legacy stylesheet collides with Tailwind and the legacy bundle is a second Vue 2 app.
            // Both this branch and renderGlobalSettings() ask isModernSettingsScreen() so they cannot drift apart.
            if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernSettingsScreen()) {
                // Legacy fires this from a view a modern page never renders; add-on bundles need it at enqueue time.
                // Its printed markup is kept for the page body.
                ob_start();
                try {
                    do_action('fluentform/global_settings_custom_component');
                } finally {
                    \FluentForm\App\Services\ModernAdmin\SettingsPage::storeCustomComponentMarkup(ob_get_clean());
                }

                // Admin Approval and Double Opt-in email bodies need `wp.editor`, else a raw-HTML textarea;
                // renderGlobalSettings() returns before its own enqueue on modern.
                if (function_exists('wp_enqueue_editor')) {
                    add_filter('user_can_richedit', '__return_true');
                    wp_enqueue_editor();
                }

                // The Business Logo control opens `wp.media.editor`, which is
                // dead without this while Remove still works.
                wp_enqueue_media();

                \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                    'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                    'initialRoute' => \FluentForm\App\Services\ModernAdmin\SettingsPage::initialRoute(),
                    'hasPro'       => defined('FLUENTFORMPRO'),
                ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                    \FluentForm\App\Services\ModernAdmin\SettingsPage::payload()));
            } else {
                wp_enqueue_style('fluentform_settings_global');
            }
        } elseif ('fluent_forms_add_ons' === $page) {
            // fluentform-add-ons must NOT load on the modern screen, and the modern
            // bundle must NOT load over a legacy `sub_page` tab. Both branches
            // ask isModernIntegrationsScreen() so they cannot drift apart.
            if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernIntegrationsScreen()) {
                // Admin Approval's settings open here; without the editor its Email Body is a plain textarea.
                if (function_exists('wp_enqueue_editor')) {
                    add_filter('user_can_richedit', '__return_true');
                    wp_enqueue_editor();
                }

                \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                    'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                    'initialRoute' => \FluentForm\App\Services\ModernAdmin\IntegrationsPage::initialRoute(),
                    // A whole-page hop, not a route — PDF settings lives on the
                    // Global Settings page now. See IntegrationsPage::redirectUrl().
                    'redirectUrl'  => \FluentForm\App\Services\ModernAdmin\IntegrationsPage::redirectUrl(),
                    'hasPro'       => defined('FLUENTFORMPRO'),
                ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                    \FluentForm\App\Services\ModernAdmin\IntegrationsPage::payload()));
            } else {
                wp_enqueue_style('fluentform-add-ons');
            }
        } elseif ('fluent_forms_docs' === $page) {
            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => '/support',
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                \FluentForm\App\Services\ModernAdmin\SupportPage::payload()));
        } elseif ('fluent_forms_reports' === $page) {
            \FluentForm\App\Services\ModernAdmin\Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
                'rest'         => \FluentForm\App\Helpers\Helper::getRestInfo(),
                'initialRoute' => \FluentForm\App\Services\ModernAdmin\ReportsPage::initialRoute(),
                'hasPro'       => defined('FLUENTFORMPRO'),
            ], \FluentForm\App\Services\ModernAdmin\Nav::payload(),
                \FluentForm\App\Services\ModernAdmin\ReportsPage::payload()));
        }
    }

    /**
     * Register menu and sub-menus.
     */
    public function register()
    {
        $dashBoardCapability = apply_filters_deprecated(
            'fluentform_dashboard_capability',
            [
                'fluentform_dashboard_access',
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/dashboard_capability',
            'Use fluentform/dashboard_capability instead of fluentform_dashboard_capability.'
        );

        $dashBoardCapability = $this->app->applyFilters(
            'fluentform/dashboard_capability',
            $dashBoardCapability
        );

        $settingManager = apply_filters_deprecated(
            'fluentform_settings_capability',
            [
                'fluentform_settings_manager',
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/settings_capability',
            'Use fluentform/settings_capability instead of fluentform_settings_capability.'
        );

        $settingsCapability = $this->app->applyFilters(
            'fluentform/settings_capability',
            $settingManager
        );

        $fromRole = false;
        if (!current_user_can($dashBoardCapability) && !current_user_can($settingsCapability)) {
            $currentUserCapability = Acl::getCurrentUserCapability();

            if (!$currentUserCapability) {
                return;
            } else {
                $fromRole = true;
                $dashBoardCapability = $settingsCapability = $currentUserCapability;
            }
        }

        if (Acl::isSuperMan()) {
            $fromRole = true;
        }

        if (defined('FLUENTFORMPRO')) {
            $title = __('Fluent Forms Pro', 'fluentform');
        } else {
            $title = __('Fluent Forms', 'fluentform');
        }

        $menuPriority = 25;

        if (defined('FLUENTCRM')) {
            $menuPriority = 3;
        }

        add_menu_page(
            $title,
            $title,
            $dashBoardCapability,
            'fluent_forms',
            [$this, 'renderFormAdminRoute'],
            $this->getMenuIcon(),
            $menuPriority
        );

        add_submenu_page(
            'fluent_forms',
            __('Forms', 'fluentform'),
            __('Forms', 'fluentform'),
            $dashBoardCapability,
            'fluent_forms',
            [$this, 'renderFormAdminRoute']
        );

        if ($settingsCapability) {
            add_submenu_page(
                'fluent_forms',
                __('New Form', 'fluentform'),
                __('New Form', 'fluentform'),
                $fromRole ? $settingsCapability : 'fluentform_forms_manager',
                'fluent_forms#add=1',
                [$this, 'renderAddNewFormRoute']
            );

            $entriesTitle = __('Entries', 'fluentform');

            if (Helper::isFluentAdminPage()) {
                $allowForms = FormManagerService::getUserAllowedFormsScope();
                $entriesCount = wpFluent()->table('fluentform_submissions')
                    ->where('status', 'unread')
                    ->when(false !== $allowForms, function ($q) use ($allowForms) {
                        return $q->whereIn('form_id', $allowForms ? $allowForms : [0]);
                    })
                    ->count();

                if ($entriesCount) {
                    $entriesTitle .= ' <span class="ff_unread_count" style="background: #197efb;color: white;border-radius: 8px;padding: 1px 8px;">' . $entriesCount . '</span>';
                }
            }

            add_submenu_page(
                'fluent_forms',
                $entriesTitle,
                $entriesTitle,
                $fromRole ? $settingsCapability : 'fluentform_entries_viewer',
                'fluent_forms_all_entries',
                [$this, 'renderAllEntriesAdminRoute']
            );

            add_submenu_page(
                'fluent_forms',
                __('Reports', 'fluentform'),
                __('Reports', 'fluentform'),
                $fromRole ?  $settingsCapability : 'fluentform_entries_viewer',
                'fluent_forms_reports',
                [$this, 'renderReports']
            );

            $isShowPaymentSubmission = apply_filters_deprecated(
                'fluentform_show_payment_entries',
                [
                    false,
                ],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/show_payment_entries',
                'Use fluentform/show_payment_entries instead of fluentform_show_payment_entries.'
            );

            if (apply_filters('fluentform/show_payment_entries', $isShowPaymentSubmission)) {
                add_submenu_page(
                    'fluent_forms',
                    __('Payments', 'fluentform'),
                    __('Payments', 'fluentform'),
                    $fromRole ? $settingsCapability : 'fluentform_view_payments',
                    'fluent_forms_payment_entries',
                    [$this, 'renderPaymentEntries']
                );
            }

            add_submenu_page(
                'fluent_forms',
                __('Global Settings', 'fluentform'),
                __('Global Settings', 'fluentform'),
                $fromRole ? $settingsCapability : 'fluentform_settings_manager',
                'fluent_forms_settings',
                [$this, 'renderGlobalSettings']
            );

            add_submenu_page(
                'fluent_forms',
                __('Tools', 'fluentform'),
                __('Tools', 'fluentform'),
                $fromRole ? $settingsCapability : 'fluentform_settings_manager',
                'fluent_forms_transfer',
                [$this, 'renderTransfer']
            );

            add_submenu_page(
                'fluent_forms',
                __('Integrations', 'fluentform'),
                __('Integrations', 'fluentform'),
                $fromRole ? $settingsCapability : 'fluentform_settings_manager',
                'fluent_forms_add_ons',
                [$this, 'renderAddOns']
            );
        }

        add_submenu_page(
            'fluent_forms',
            __('Support', 'fluentform'),
            __('Support', 'fluentform'),
            $dashBoardCapability,
            'fluent_forms_docs',
            [$this, 'renderDocs']
        );

        $this->commonAction();
    }

    /**
     * Hosts the entry view may load a submitted image from.
     *
     * A submitted image value is any URL the submitter typed, so an image from another host is shown as a
     * link instead of loading in the admin's browser. Cloud-storage add-ons can add their host.
     *
     * @return string[]
     */
    private function getEntryImageHosts()
    {
        $ownUrls = [wp_upload_dir()['baseurl'], home_url(), site_url()];
        $hosts = array_map(function ($url) {
            return strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        }, $ownUrls);

        $hosts = (array) apply_filters('fluentform/entry_image_hosts', $hosts);

        return array_values(array_unique(array_filter($hosts)));
    }

    private function getMenuIcon()
    {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon
        return 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><defs><style>.cls-1{fill:#fff;}</style></defs><title>dashboard_icon</title><g id="Layer_2" data-name="Layer 2"><g id="Layer_1-2" data-name="Layer 1"><path class="cls-1" d="M15.57,0H4.43A4.43,4.43,0,0,0,0,4.43V15.57A4.43,4.43,0,0,0,4.43,20H15.57A4.43,4.43,0,0,0,20,15.57V4.43A4.43,4.43,0,0,0,15.57,0ZM12.82,14a2.36,2.36,0,0,1-1.66.68H6.5A2.31,2.31,0,0,1,7.18,13a2.36,2.36,0,0,1,1.66-.68l4.66,0A2.34,2.34,0,0,1,12.82,14Zm3.3-3.46a2.36,2.36,0,0,1-1.66.68H3.21a2.25,2.25,0,0,1,.68-1.64,2.36,2.36,0,0,1,1.66-.68H16.79A2.25,2.25,0,0,1,16.12,10.53Zm0-3.73a2.36,2.36,0,0,1-1.66.68H3.21a2.25,2.25,0,0,1,.68-1.64,2.36,2.36,0,0,1,1.66-.68H16.79A2.25,2.25,0,0,1,16.12,6.81Z"/></g></g></svg>');
    }

    public function renderFormAdminRoute()
    {
        $formId = intval($this->app->request->get('form_id'));
        $route = sanitize_key($this->app->request->get('route'));

        if ($route && $formId) {
            if (\FluentForm\App\Services\ModernAdmin\Screens::canViewFormRoute($route, $formId)) {
                return $this->renderFormInnerPages();
            } else {
                return $this->app->view->render('admin.no_permission');
            }
        }

        $this->renderForms();
    }

    public function renderAllEntriesAdminRoute()
    {
        $this->app->view->render('admin.modern_entries', []);
    }

    public function renderFormInnerPages()
    {
        $form_id = intval($this->app->request->get('form_id'));

        $form = wpFluent()->table('fluentform_forms')->find($form_id);

        if (!$form) {
            echo '<h2>' . esc_html__('No form found', 'fluentform') . '</h2>';
            return;
        }

        $hasTopbar = $this->hasEditorTopbar();

        $this->app->view->render('admin.form.form_wrapper', [
            'route'         => sanitize_key($this->app->request->get('route')),
            'form_id'       => $form_id,
            'form'          => $form,
            'menu_items'    => $hasTopbar ? [] : $this->formAdminMenus($form_id, $form),
            'is_modern_bar' => $this->isModernEditorRoute(),
            'has_topbar'    => $hasTopbar,
        ]);
    }

    private function formAdminMenus($form_id, $form)
    {
        $formAdminMenus = \FluentForm\App\Services\ModernAdmin\FormSettingsPage::filteredFormAdminMenus($form_id, $form);

        if ($this->isModernEditorRoute()) {
            return $this->modernEditorMenu($form_id, $form, $formAdminMenus);
        }

        return $formAdminMenus;
    }

    public function renderSettings($form_id)
    {
        $settingsMenus = [
            'form_settings' => [
                'title' => __('Form Settings', 'fluentform'),
                'slug'  => 'form_settings',
                'hash'  => 'basic_settings',
                'route' => '/',
            ],
            'email_notifications' => [
                'title' => __('Email Notifications', 'fluentform'),
                'slug'  => 'form_settings',
                'hash'  => 'email_notifications',
                'route' => '/email-settings',
            ],
            'conditional_confirmations' => [
                'title' => __('Conditional Confirmations', 'fluentform'),
                'slug'  => 'form_settings',
                'hash'  => 'conditional_confirmations',
                'route' => '/conditional-confirmations',
            ],
            'all_integrations' => [
                'title' => __('Configure Integrations', 'fluentform'),
                'slug'  => 'form_settings',
                'route' => '/all-integrations',
            ],
        ];

        if (Helper::isSlackEnabled()) {
            $settingsMenus['slack'] = [
                'title' => __('Slack', 'fluentform'),
                'slug'  => 'form_settings',
                'hash'  => 'slack',
                'route' => '/slack',
            ];
        }

        $settingsMenus = apply_filters_deprecated('fluentform_form_settings_menu', [
            $settingsMenus,
            $form_id,
        ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/form_settings_menu',
            'Use fluentform/form_settings_menu instead of fluentform_form_settings_menu.'
        );

        $settingsMenus = apply_filters('fluentform/form_settings_menu', $settingsMenus, $form_id);

        $externalMenuItems = [];
        foreach ($settingsMenus as $key => $menu) {
            if (empty($menu['hash'])) {
                unset($settingsMenus[$key]);
                $externalMenuItems[$key] = $menu;
            }
        }

        $settingsMenus['custom_css_js'] = [
            'title' => __('Custom CSS/JS', 'fluentform'),
            'slug'  => 'form_settings',
            'hash'  => 'custom_css_js',
            'route' => '/custom-css-js',
        ];

        $settingsMenus = array_filter(array_merge($settingsMenus, $externalMenuItems));

        $currentRoute = sanitize_key($this->app->request->get('sub_route', ''));

        $hasDoubleOptinEnable = 'yes' === ArrayHelper::get(get_option('_fluentform_double_optin_settings'), 'enabled');

        // The predicate folds in Vite::isAvailable(), so a missing build falls through to the
        // legacy rail rather than rendering an empty mount.
        if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernFormSettingsScreen()) {
            $this->app->view->render('admin.modern_form_settings', [
                'form_id' => $form_id,
            ]);

            return;
        }

        $this->app->view->render('admin.form.settings_wrapper', [
            'form_id'           => $form_id,
            'settings_menus'    => $settingsMenus,
            'current_sub_route' => $currentRoute,
            'has_double_opt_in' => $hasDoubleOptinEnable,
        ]);
    }

    /**
     * Remove the inactive addOn menu items
     *
     * @param string $addOn
     *
     * @return boolean
     */
    public function filterFormSettingsMenu($settingsMenus, $form_id)
    {
        if (array_key_exists('mailchimp_integration', $settingsMenus)) {
            $option = (array) get_option('_fluentform_mailchimp_details');
            if (!isset($option['status']) || !$option['status']) {
                unset($settingsMenus['mailchimp_integration']);
            }
        }

        return $settingsMenus;
    }

    public function renderFormSettings($form_id)
    {
        wp_localize_script('fluentform_form_settings', 'FluentFormApp', [
            'form_id'              => $form_id,
            'plugin'               => $this->app->config->get('app.slug'),
            'hasPro'               => defined('FLUENTFORMPRO'),
            'hasPDF'               => defined('FLUENTFORM_PDF_VERSION'),
            'hasFluentCRM'         => defined('FLUENTCRM'),
            'upgrade_url'          => fluentform_upgrade_url(),
            'ace_path_url'         => fluentformMix('libs/ace'),
            'is_conversion_form'   => Helper::isConversionForm($form_id),
            'has_fluent_smtp'      => defined('FLUENTMAIL'),
            'fluent_smtp_url'      => defined('FLUENTMAIL')
                ? admin_url('options-general.php?page=fluent-mail#/connections')
                : admin_url('admin.php?page=fluent_forms_add_ons&sub_page=suggested_plugins'),
            'form_settings_str'    => TranslationString::getSettingsI18n(),
            'integrationsResource' => [
                'asset_url'   => fluentformMix('img/integrations.png'),
                'list_url'    => fluentform_integrations_url(),
                'instruction' => __("Fluent Forms Pro has tons of integrations to take your forms to the next level. From payment gateways to quiz building, SMS notifications to email marketing - you'll get integrations for various purposes. Even if you don't find your favorite tools, you can integrate them easily with Zapier.", 'fluentform'),
            ],
            'countries'            => getFluentFormCountryList(),
            'getIpInfo'            => Helper::getIpinfo(),
            'has_conv_form_save_and_resume' => defined('FLUENTFORMPRO') && version_compare(FLUENTFORMPRO_VERSION, '5.1.12', '>='),
        ]);

        $this->app->view->render('admin.form.settings', [
            'form_id' => $form_id,
        ]);
    }

    public function renderForms()
    {
        if (!get_option('_fluentform_installed_version')) {
            (new ActivationHandler())->migrate();
        }

        $this->app->view->render('admin.modern_all_forms', []);
    }

    public function renderEditor($form_id)
    {
        $this->app->view->render('admin.form.editor', [
            'plugin'  => $this->app->config->get('app.slug'),
            'form_id' => $form_id,
        ]);
    }

    /**
     * The legacy top bar, as a REMOVABLE callable.
     *
     * Not a closure, so a modern host can unhook just this subscriber from `fluentform/global_menu`
     * and still fire the rest of the hook. See ModernAdmin::fireGlobalMenu().
     */
    public static function renderGlobalMenuHook()
    {
        // A modern host draws its own nav; only the hooks the bar fires run, in this slot.
        if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isFiringGlobalMenu()) {
            \FluentForm\App\Services\ModernAdmin\ModernAdmin::fireAfterGlobalMenuHooks();

            return;
        }

        (new static(wpFluentForm()))->renderGlobalMenu();
    }

    public function renderDocs()
    {
        // The view documents which hooks it fires and why, like admin/modern_entries.php.
        $this->app->view->render('admin.modern_support', []);
    }

    public function renderAddOns()
    {
        // Also checks Vite::isAvailable() and `sub_page`, so a missing build or an add-on tab
        // from `fluentform/addons_extra_menu` keeps the legacy renderer.
        if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernIntegrationsScreen()) {
            $this->app->view->render('admin.modern_integrations', []);
            return;
        }
        (new AddOnModule())->render();
    }

    private function isModernEditorRoute()
    {
        return 'editor' === sanitize_key($this->app->request->get('route'))
            && \FluentForm\App\Services\ModernAdmin\ModernAdmin::isActive();
    }

    /**
     * Every tab of the modern form nav (FormSettingsPage::formNav), so add-on tabs link their modern screen,
     * plus legacy tabs it lacks, so tabs from the deprecated fluentform_form_admin_menu hook survive.
     */
    private function modernEditorMenu($formId, $form, $legacyMenus)
    {
        $items = [];
        $settingsUrl = admin_url('admin.php?page=fluent_forms&form_id=' . (int) $formId . '&route=settings&sub_route=form_settings');

        foreach (\FluentForm\App\Services\ModernAdmin\FormSettingsPage::formNav($formId, $form) as $tab) {
            $url = ArrayHelper::get($tab, 'url');

            $items[$tab['key']] = [
                'slug'  => $tab['key'],
                'title' => $tab['title'],
                // Configuration is an in-app route on the modern settings page; from here it is that page.
                'url'   => $url ? $url : $settingsUrl,
            ];
        }

        // `conversational_design` is the classic Design page, which Appearance now is.
        return $items + \FluentForm\App\Services\ModernAdmin\FormSettingsPage::injectedNav($legacyMenus);
    }

    /** A build that predates the top bar entry keeps the PHP bar rather than an empty header. */
    private function hasEditorTopbar()
    {
        if (null === $this->hasEditorTopbar) {
            $this->hasEditorTopbar = $this->isModernEditorRoute()
                && \FluentForm\App\Services\ModernAdmin\Vite::isAvailable('src/editorTopbar.js');
        }

        return $this->hasEditorTopbar;
    }

    private function enqueueEditorTopbar($form)
    {
        $formId = (int) $form->id;
        $formNav = [];

        foreach ($this->formAdminMenus($formId, $form) as $key => $tab) {
            $formNav[] = [
                'key'      => $key,
                'title'    => $tab['title'],
                'url'      => $tab['url'] . (isset($tab['hash']) ? '#' . $tab['hash'] : ''),
                'external' => true,
            ];
        }

        // Scoped copy of the SPA styles: the SPA's own style.css restyles Element UI 2 classes the editor shares.
        wp_enqueue_style(
            'fluentform_editor_topbar_css',
            fluentFormMix('admin-app/editor/editor-topbar.css'),
            ['fluentform_editor_modern'],
            FLUENTFORM_VERSION
        );

        \FluentForm\App\Services\ModernAdmin\Vite::enqueue('fluentform_editor_topbar', 'src/editorTopbar.js', array_merge(
            \FluentForm\App\Services\ModernAdmin\Shell::vars($formId),
            \FluentForm\App\Services\ModernAdmin\Nav::payload(),
            [
                'rest'       => Helper::getRestInfo(),
                'form_id'    => $formId,
                'form_title' => $form->title,
                'is_conversion_form' => Helper::isConversionForm($formId),
                'form_nav'   => $formNav,
                'preview_url' => Helper::getPreviewUrl($formId),
                'i18n'       => TranslationString::getModernAdminI18n(),
                // No SPA router here: search results and links load their page.
                'single_page' => false,
            ]
        ));
        wp_dequeue_style('fluentform_editor_topbar-style');
    }

    /** Flag-gated modern look for the legacy Vue 2 editor: one stylesheet scoped to a body class. */
    private function enqueueModernEditorSkin()
    {
        wp_enqueue_style(
            'fluentform_editor_modern',
            fluentFormMix('admin-app/editor/editor-skin.css'),
            ['fluentform_editor_sass', 'fluentform_editor_style'],
            FLUENTFORM_VERSION
        );

        add_filter('admin_body_class', function ($classes) {
            return $classes . ' ff_editor_modern';
        });
    }

    private function enqueueEditorAssets()
    {
        $formId = (int) $this->app->request->get('form_id');

        $form = wpFluent()->table('fluentform_forms')->find($formId);

        if (!$form) {
            return;
        }

        do_action_deprecated(
            'fluentform_loading_editor_assets',
            [
                $form,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/loading_editor_assets',
            'Use fluentform/loading_editor_assets instead of fluentform_loading_editor_assets'
        );

        do_action('fluentform/loading_editor_assets', $form);

        wp_enqueue_style('fluentform_editor_sass');
        wp_enqueue_style('fluentform_editor_style');

        if ($this->isModernEditorRoute()) {
            $this->enqueueModernEditorSkin();
        }

        if ($this->hasEditorTopbar()) {
            $this->enqueueEditorTopbar($form);
        }

        $pluginSlug = $this->app->config->get('app.slug');

        if (function_exists('wp_enqueue_editor')) {
            add_filter('user_can_richedit', '__return_true');
            wp_enqueue_editor();
            wp_enqueue_media();
        }

        wp_enqueue_script('fluentform_editor_script');

        $jsonData = $form->form_fields;

        if (!defined('FLUENTFORM_DISABLE_EDITOR_FILED_HOOOK')) {
            $formFields = $form->form_fields;

            if ($formFields) {
                $formFields = json_decode($formFields, true);

                foreach ($formFields['fields'] as $index => $formField) {
                    $formField = apply_filters_deprecated(
                        'fluentform_editor_init_element_' . $formField['element'],
                        [
                            $formField,
                            $form,
                        ],
                        FLUENTFORM_FRAMEWORK_UPGRADE,
                        'fluentform/editor_init_element_' . $formField['element'],
                        'Use fluentform/editor_init_element_' . $formField['element'] . ' instead of fluentform_editor_init_element_' . $formField['element']
                    );

                    $formField = $formFields['fields'][$index] = apply_filters(
                        'fluentform/editor_init_element_' . $formField['element'],
                        $formField,
                        $form
                    );

                    // Shape check, not truthiness: a later listener writing into a false item auto-vivifies
                    // it into a truthy array with no element.
                    if (!is_array($formField) || !isset($formField['element'])) {
                        unset($formFields['fields'][$index]);
                        continue;
                    }

                    if ('container' === $formField['element']) {
                        $columns = $formField['columns'];
                        foreach ($columns as $columnIndex => $column) {
                            foreach ($column['fields'] as $fieldIndex => $columnField) {
                                $columnField = apply_filters_deprecated(
                                    'fluentform_editor_init_element_' . $columnField['element'],
                                    [
                                        $columnField,
                                        $form,
                                    ],
                                    FLUENTFORM_FRAMEWORK_UPGRADE,
                                    'fluentform/editor_init_element_' . $columnField['element'],
                                    'Use fluentform/editor_init_element_' . $columnField['element'] . ' instead of fluentform_editor_init_element_' . $columnField['element']
                                );

                                $columns[$columnIndex]['fields'][$fieldIndex] = apply_filters(
                                    'fluentform/editor_init_element_' . $columnField['element'],
                                    $columnField,
                                    $form
                                );

                                $columnField = $columns[$columnIndex]['fields'][$fieldIndex];

                                if (!is_array($columnField) || !isset($columnField['element'])) {
                                    unset($columns[$columnIndex]['fields'][$fieldIndex]);
                                }
                            }

                            // Reindex after any removal: array_values() below only
                            // reindexes the COLUMNS, so a gap left here would encode
                            // as a JSON object and the editor iterates a list.
                            $columns[$columnIndex]['fields'] = array_values($columns[$columnIndex]['fields']);
                        }

                        $formFields['fields'][$index]['columns'] = array_values($columns);
                    }
                }

                if (!empty($formFields['stepsWrapper']['stepStart'])) {
                    $stepStart = $formFields['stepsWrapper']['stepStart'];

                    $formFields['stepsWrapper']['stepStart'] = apply_filters(
                        'fluentform/editor_init_element_' . $stepStart['element'],
                        $stepStart,
                        $form
                    );
                }

                $formFields['fields'] = array_values($formFields['fields']);
                $formFields = wp_json_encode($formFields, JSON_HEX_TAG);
            }

            $form->form_fields = $formFields;
        }

        $searchTags = fluentformLoadFile('Services/FormBuilder/ElementSearchTags.php');

        $searchTags = apply_filters_deprecated(
            'fluentform_editor_element_search_tags',
            [
                $searchTags,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/editor_element_search_tags',
            'Use fluentform/editor_element_search_tags instead of fluent_editor_element_search_tags.'
        );
        $searchTags = apply_filters('fluentform/editor_element_search_tags', $searchTags, $form);

        $elementPlacements = fluentformLoadFile('Services/FormBuilder/ElementSettingsPlacement.php');
        $elementPlacements = apply_filters_deprecated(
            'fluentform_editor_element_settings_placement',
            [
                $elementPlacements,
                $form,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/editor_element_settings_placement',
            'Use fluentform/editor_element_settings_placement instead of fluent_editor_element_settings_placement.'
        );

        $elementPlacements = apply_filters(
            'fluentform/editor_element_settings_placement',
            $elementPlacements,
            $form
        );
        $data = [
            'plugin'                         => $pluginSlug,
            'form_id'                        => $formId,
            'plugin_public_url'              => fluentformMix(),
            'preview_url'                    => Helper::getPreviewUrl($formId),
            'form'                           => $form,
            'hasPro'                         => defined('FLUENTFORMPRO'),
            'countries'                      => getFluentFormCountryList(),
            'element_customization_settings' => fluentformLoadFile('Services/FormBuilder/ElementCustomization.php'),
            'validation_rule_settings'       => fluentformLoadFile('Services/FormBuilder/ValidationRuleSettings.php'),
            'supported_conditional_fields'   => (new Fields())->supportedConditionalFields(),
            'conversational_form_fields'     => array_keys(Converter::fieldTypes()),
            'form_editor_str'                => TranslationString::getEditorI18n(),
            'element_search_tags'            => $searchTags,
            'element_settings_placement'     => $elementPlacements,
            'all_forms_url'                  => admin_url('admin.php?page=fluent_forms'),
            'has_payment_features'           => true,
            'upgrade_url'                    => fluentform_upgrade_url(),
            'is_conversion_form'             => Helper::isConversionForm($formId),
            'is_autoload_captcha'            => Helper::isAutoloadCaptchaEnabled(),
            'autosave_enabled'               => Helper::isAutosaveEnabled(),
            'used_name_attributes'           => $this->usedNameAttributes($formId),
            'bulk_options_json'              => '{"Countries":["Afghanistan","Albania","Algeria","American Samoa","Andorra","Angola","Anguilla","Antarctica","Antigua and Barbuda","Argentina","Armenia","Aruba","Australia","Austria","Azerbaijan","Bahamas","Bahrain","Bangladesh","Barbados","Belarus","Belgium","Belize","Benin","Bermuda","Bhutan","Bolivia","Bonaire, Sint Eustatius and Saba","Bosnia and Herzegovina","Botswana","Bouvet Island","Brazil","British Indian Ocean Territory","Brunei Darussalam","Bulgaria","Burkina Faso","Burundi","Cambodia","Cameroon","Canada","Cape Verde","Cayman Islands","Central African Republic","Chad","Chile","China","Christmas Island","Cocos Islands","Colombia","Comoros","Congo, Democratic Republic of the","Congo, Republic of the","Cook Islands","Costa Rica","Croatia","Cuba","Cura\u00e7ao","Cyprus","Czech Republic","C\u00f4te d\'Ivoire","Denmark","Djibouti","Dominica","Dominican Republic","Ecuador","Egypt","El Salvador","Equatorial Guinea","Eritrea","Estonia","Eswatini (Swaziland)","Ethiopia","Falkland Islands","Faroe Islands","Fiji","Finland","France","French Guiana","French Polynesia","French Southern Territories","Gabon","Gambia","Georgia","Germany","Ghana","Gibraltar","Greece","Greenland","Grenada","Guadeloupe","Guam","Guatemala","Guernsey","Guinea","Guinea-Bissau","Guyana","Haiti","Heard and McDonald Islands","Holy See","Honduras","Hong Kong","Hungary","Iceland","India","Indonesia","Iran","Iraq","Ireland","Isle of Man","Israel","Italy","Jamaica","Japan","Jersey","Jordan","Kazakhstan","Kenya","Kiribati","Kuwait","Kyrgyzstan","Lao People\'s Democratic Republic","Latvia","Lebanon","Lesotho","Liberia","Libya","Liechtenstein","Lithuania","Luxembourg","Macau","Macedonia","Madagascar","Malawi","Malaysia","Maldives","Mali","Malta","Marshall Islands","Martinique","Mauritania","Mauritius","Mayotte","Mexico","Micronesia","Moldova","Monaco","Mongolia","Montenegro","Montserrat","Morocco","Mozambique","Myanmar","Namibia","Nauru","Nepal","Netherlands","New Caledonia","New Zealand","Nicaragua","Niger","Nigeria","Niue","Norfolk Island","North Korea","Northern Mariana Islands","Norway","Oman","Pakistan","Palau","Palestine, State of","Panama","Papua New Guinea","Paraguay","Peru","Philippines","Pitcairn","Poland","Portugal","Puerto Rico","Qatar","Romania","Russia","Rwanda","R\u00e9union","Saint Barth\u00e9lemy","Saint Helena","Saint Kitts and Nevis","Saint Lucia","Saint Martin","Saint Pierre and Miquelon","Saint Vincent and the Grenadines","Samoa","San Marino","Sao Tome and Principe","Saudi Arabia","Senegal","Serbia","Seychelles","Sierra Leone","Singapore","Sint Maarten","Slovakia","Slovenia","Solomon Islands","Somalia","South Africa","South Georgia","South Korea","South Sudan","Spain","Sri Lanka","Sudan","Suriname","Svalbard and Jan Mayen Islands","Sweden","Switzerland","Syria","Taiwan","Tajikistan","Tanzania","Thailand","Timor-Leste","Togo","Tokelau","Tonga","Trinidad and Tobago","Tunisia","Türkiye","Turkmenistan","Turks and Caicos Islands","Tuvalu","US Minor Outlying Islands","Uganda","Ukraine","United Arab Emirates","United Kingdom","United States","Uruguay","Uzbekistan","Vanuatu","Venezuela","Vietnam","Virgin Islands, British","Virgin Islands, U.S.","Wallis and Futuna","Western Sahara","Yemen","Zambia","Zimbabwe","\u00c5land Islands"],"U.S. States":["Alabama","Alaska","Arizona","Arkansas","California","Colorado","Connecticut","Delaware","District of Columbia","Florida","Georgia","Hawaii","Idaho","Illinois","Indiana","Iowa","Kansas","Kentucky","Louisiana","Maine","Maryland","Massachusetts","Michigan","Minnesota","Mississippi","Missouri","Montana","Nebraska","Nevada","New Hampshire","New Jersey","New Mexico","New York","North Carolina","North Dakota","Ohio","Oklahoma","Oregon","Pennsylvania","Rhode Island","South Carolina","South Dakota","Tennessee","Texas","Utah","Vermont","Virginia","Washington","West Virginia","Wisconsin","Wyoming","Armed Forces Americas","Armed Forces Europe","Armed Forces Pacific"],"Canadian Province\/Territory":["Alberta","British Columbia","Manitoba","New Brunswick","Newfoundland and Labrador","Northwest Territories","Nova Scotia","Nunavut","Ontario","Prince Edward Island","Quebec","Saskatchewan","Yukon"],"Continents":["Africa","Antarctica","Asia","Australia","Europe","North America","South America"],"Gender":["Male","Female","Prefer Not to Answer"],"Age":["Under 18","18-24","25-34","35-44","45-54","55-64","65 or Above","Prefer Not to Answer"],"Marital Status":["Single","Married","Divorced","Widowed"],"Employment":["Employed Full-Time","Employed Part-Time","Self-employed","Not employed but looking for work","Not employed and not looking for work","Homemaker","Retired","Student","Prefer Not to Answer"],"Job Type":["Full-Time","Part-Time","Per Diem","Employee","Temporary","Contract","Intern","Seasonal"],"Industry":["Accounting\/Finance","Advertising\/Public Relations","Aerospace\/Aviation","Arts\/Entertainment\/Publishing","Automotive","Banking\/Mortgage","Business Development","Business Opportunity","Clerical\/Administrative","Construction\/Facilities","Consumer Goods","Customer Service","Education\/Training","Energy\/Utilities","Engineering","Government\/Military","Green","Healthcare","Hospitality\/Travel","Human Resources","Installation\/Maintenance","Insurance","Internet","Job Search Aids","Law Enforcement\/Security","Legal","Management\/Executive","Manufacturing\/Operations","Marketing","Non-Profit\/Volunteer","Pharmaceutical\/Biotech","Professional Services","QA\/Quality Control","Real Estate","Restaurant\/Food Service","Retail","Sales","Science\/Research","Skilled Labor","Technology","Telecommunications","Transportation\/Logistics","Other"],"Education":["High School","Associate Degree","Bachelor\'s Degree","Graduate or Professional Degree","Some College","Other","Prefer Not to Answer"],"Days of the Week":["Sunday","Monday","Tuesday","Wednesday","Thursday","Friday","Saturday"],"Months of the Year":["January","February","March","April","May","June","July","August","September","October","November","December"],"How Often":["Every day","Once a week","2 to 3 times a week","Once a month","2 to 3 times a month","Less than once a month"],"How Long":["Less than a month","1-6 months","1-3 years","Over 3 years","Never used"],"Satisfaction":["Very Satisfied","Satisfied","Neutral","Unsatisfied","Very Unsatisfied"],"Importance":["Very Important","Important","Somewhat Important","Not Important"],"Agreement":["Strongly Agree","Agree","Disagree","Strongly Disagree"],"Comparison":["Much Better","Somewhat Better","About the Same","Somewhat Worse","Much Worse"],"Would You":["Definitely","Probably","Not Sure","Probably Not","Definitely Not"],"Size":["Extra Small","Small","Medium","Large","Extra Large"],"Timezone":["(GMT -12-00) Eniwetok, Kwajalein:-12","(GMT -11-00) Midway Island, Samoa:-11","(GMT -10-00) Hawaii:-10","(GMT -9-00) Alaska:-9","(GMT -8-00) Pacific Time (US & Canada):-8","(GMT -7-00) Mountain Time (US & Canada):-7","(GMT -6-00) Central Time (US & Canada), Mexico City:-6","(GMT -5-00) Eastern Time (US & Canada), Bogota, Lima:-5","(GMT -4-00) Atlantic Time (Canada), Caracas, La Paz:-4","(GMT -3-30) Newfoundland:-3.5","(GMT -3-00) Brazil, Buenos Aires, Georgetown:-3","(GMT -2-00) Mid-Atlantic:-2","(GMT -1-00) Azores, Cape Verde Islands:-1","(GMT) Western Europe Time, London, Lisbon, Casablanca:0","(GMT +1-00) Brussels, Copenhagen, Madrid, Paris:1","(GMT +2-00) Kaliningrad, South Africa:2","(GMT +3-00) Baghdad, Riyadh, Moscow, St. Petersburg:3","(GMT +3-30) Tehran:3.5","(GMT +4-00) Abu Dhabi, Muscat, Baku, Tbilisi:4","(GMT +4-30) Kabul:4.5","(GMT +5-00) Ekaterinburg, Islamabad, Karachi, Tashkent:5","(GMT +5-30) Bombay, Calcutta, Madras, New Delhi:5.5","(GMT +5-45) Kathmandu:5.75","(GMT +6-00) Almaty, Dhaka, Colombo:6","(GMT +7-00) Bangkok, Hanoi, Jakarta:7","(GMT +8-00) Beijing, Perth, Singapore, Hong Kong:8","(GMT +9-00) Tokyo, Seoul, Osaka, Sapporo, Yakutsk:9","(GMT +9-30) Adelaide, Darwin:9.5","(GMT +10-00) Eastern Australia, Guam, Vladivostok:10","(GMT +11-00) Magadan, Solomon Islands, New Caledonia:11","(GMT +12-00) Auckland, Wellington, Fiji, Kamchatka:12"]}',
        ];

        // if has pro and payment enable. We will use this filter hook to push custom elements
        if (defined('FLUENTFORMPRO')) {
            $data['calc_items'] = [
                'paymentElements' => [
                    'multi_payment_component',
                    'input_number',
                    'repeater_field',
                    'net_promoter_score',
                    'rangeslider',
                    'custom_payment_component',
                    'item_quantity_component',
                    'subscription_payment_component',
                ],
            ];
        }

        $data = apply_filters_deprecated(
            'fluentform_editor_vars',
            [
                $data,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/editor_vars',
            'Use fluentform/editor_vars instead of fluentform_editor_vars.'
        );

        wp_localize_script('fluentform_editor_script', 'FluentFormApp', apply_filters('fluentform/editor_vars', $data));

        do_action('fluentform/editor_script_loaded', $form);
    }

    /**
     * Render global settings page.
     *
     * @throws \Exception
     */
    public function renderGlobalSettings()
    {
        if (\FluentForm\App\Services\ModernAdmin\ModernAdmin::isModernSettingsScreen()) {
            // No FluentFormApp localization and no editor enqueue: the modern
            // payload ships from the enqueue branch above, against a handle
            // this path deliberately does not register.
            $this->app->view->render('admin.modern_settings');

            return;
        }

        if (function_exists('wp_enqueue_editor')) {
            add_filter('user_can_richedit', '__return_true');
            wp_enqueue_editor();
            wp_enqueue_media();
        }

        // Lets add-ons load their own components on the global settings page; native ones use 'settings'.
        $currentComponent =  $this->app->request->get('component', 'settings');

        $currentComponent = apply_filters_deprecated('fluentform_global_settings_current_component', [
            $currentComponent,
        ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_current_component',
            'Use fluentform/global_settings_current_component instead of fluentform_global_settings_current_component.'
        );

        $currentComponent = apply_filters(
            'fluentform/global_settings_current_component',
            $currentComponent
        );

        $currentComponent = sanitize_key($currentComponent);
        $components = [];
        $components = apply_filters_deprecated('fluentform_global_settings_components', [
            $components,
        ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components.'
        );

        $components = apply_filters('fluentform/global_settings_components', $components);

        $components['reCAPTCHA'] = [
            'hash'  => 're_captcha',
            'title' => 'reCAPTCHA',
        ];

        $components['hCAPTCHA'] = [
            'hash'  => 'h_captcha',
            'title' => 'hCaptcha',
        ];

        $components['Turnstile'] = [
            'hash'  => 'turnstile',
            'title' => 'Turnstile',
        ];

        $components['CleanTalk'] = [
            'hash'  => 'cleantalk',
            'title' => 'CleanTalk',
        ];

        $customLinks = apply_filters('fluentform/global_settings_menu', []);
        $this->app->view->render('admin.globalSettings.menu', [
            'components'       => $components,
            'customLinks'      => $customLinks,
            'currentComponent' => $currentComponent,
        ]);
    }

    public function renderTransfer()
    {
        $this->app->view->render('admin.modern_tools');
    }

    public function addPreviewButton($formId)
    {
        // The modern top bar has its own preview button.
        if ($this->hasEditorTopbar()) {
            return;
        }

        $previewUrl = Helper::getPreviewUrl($formId);
        $previewText = __('Preview & Design', 'fluentform');
        if ($this->isModernEditorRoute()) {
            $previewUrl = remove_query_arg('design_mode', $previewUrl);
            $previewText = __('Preview saved form', 'fluentform');
        }
        $formId = (int) $formId;
        if (Helper::isConversionForm($formId)) {
            $previewText = __('Preview', 'fluentform');
        }
        echo '<a target="_blank" rel="noopener" class="el-button el-button--info is-plain" href="' . esc_url($previewUrl) . '"><i class="ff-icon ff-icon-eye-filled fs-15"></i> <span>' . esc_attr($previewText) . '</span></a>';
    }

    public function addCopyShortcodeButton($formId)
    {
        // The modern top bar has its own copy-shortcode button.
        if ($this->hasEditorTopbar()) {
            return;
        }

        $formId = (int) $formId;
        $shortcode = '[fluentform id="' . $formId . '"]';
        if (Helper::isConversionForm($formId)) {
            $shortcode = '[fluentform type="conversational" id="' . $formId . '"]';
        }
        echo '<button title="' . esc_attr__('Click to Copy', 'fluentform') . '" class="ff_shortcode_btn ff_shortcode_btn_md copy truncate" data-clipboard-text=\'' . $shortcode . '\'><i class="el-icon el-icon-document-copy"></i> ' . $shortcode . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $shortcode is escaped before being passed in.
    }

    public function commonAction()
    {
        $fluentFormPages = [
            'fluent_forms',
            'fluent_forms_transfer',
            'fluent_forms_settings',
            'fluent_forms_add_ons',
            'fluent_forms_docs',
        ];

        $page = Helper::getAdminPageSlug();

        if ($page && in_array($page, $fluentFormPages, true)) {
            // Other plugins' Vue builds clash with ours on these pages.
            add_action('admin_print_scripts', function () {
                wp_dequeue_script('vuejs');
                wp_dequeue_script('vue');
                wp_deregister_script('elementor-admin-app');
            });
        }
    }

    public function renderGlobalMenu()
    {
        $showPayment = !PaymentHelper::hasPaymentSettings();
        if ($showPayment) {
            $formCount = wpFluent()->table('fluentform_forms')
                ->count();
            $showPayment = $formCount > 2;
        }
        $showPaymentEntry = apply_filters_deprecated('fluentform_show_payment_entries', [
            false,
        ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/show_payment_entries',
            'Use fluentform/show_payment_entries instead of fluentform/show_payment_entries.'
        );

        $this->app->view->render('admin.global_menu', [
            'logo' => fluentformMix('img/fluentform-logo.svg'),
            'show_payment'         => $showPayment,
            'show_payment_entries' => apply_filters('fluentform/show_payment_entries', $showPaymentEntry),
        ]);
    }

    public function renderPaymentEntries()
    {
        do_action_deprecated(
            'flunetform_render_payment_entries', [],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/render_payment_entries',
            'Use fluentform/render_payment_entries instead of flunetform/render_payment_entries'
        );

        do_action('fluentform/render_payment_entries');
    }

    public function renderReports()
    {
        do_action('fluentform/render_report');
    }

    private function usedNameAttributes($formId)
    {
        return wpFluent()->table('fluentform_entry_details')
            ->select(['field_name'])
            ->where('form_id', $formId)
            ->orderBy('submission_id', 'desc')
            ->groupBy('field_name')
            ->get();
    }
}
