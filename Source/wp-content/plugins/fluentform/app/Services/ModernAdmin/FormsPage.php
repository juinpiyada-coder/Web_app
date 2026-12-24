<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\App\Services\Form\FormService;

/**
 * Builds the Forms list screen's localized payload.
 *
 * The list is paginated, searched and filtered at runtime through the
 * policy-gated `forms` route. The one exception is `forms_seed`: the default
 * first page, built by the same FormService call under the same permission,
 * so a fresh load does not wait on a second WordPress bootstrap.
 */
class FormsPage
{
    // Must equal FormsList.vue's first-load buildFormsQuery() with no saved preferences, key order included.
    const SEED_QUERY = [
        'search'      => '',
        'filter_by'   => 'all',
        'sort_column' => 'id',
        'sort_by'     => 'DESC',
        'per_page'    => 10,
        'page'        => 1,
        'date_range'  => [],
    ];

    public static function initialRoute()
    {
        return '/forms';
    }

    /**
     * The Forms list payload.
     *
     * @return array
     */
    public static function payload()
    {
        // `false` — this is a cross-form screen; the site currency applies.
        $payload = array_merge(Shell::vars(false), [
            'i18n'                  => static::i18n(),

            'add_form_url'          => static::addFormUrl(),
            'import_forms_url'      => static::importFormsUrl(),
            'can_manage_forms'      => Acl::hasPermission('fluentform_forms_manager'),
            'can_view_entries'      => Acl::hasPermission('fluentform_entries_viewer'),

            // Fetched into the browser cache when the pointer rests on a form title (core/preload/editorPrefetch.js).
            'editor_prefetch'       => static::editorPrefetchUrls(),

            // Same value the legacy list reads to hide its Views and
            // Conversion columns (Menu.php:966-975). Defaults to DISABLED, so
            // reading an absent key as "analytics on" would show two columns
            // the site has switched off.
            'is_disable_analytics'  => static::isDisabledAnalytics(),

            // Which forms may offer the row menu's Share action. Pro-only:
            // absent on a free site, and the action is not rendered at all
            // rather than linking at a page that does not exist.
            'landing_page_forms'    => static::landingPageForms(),

            // home_url(), not admin_url(): the landing page is public and Share hands it out.
            'share_url_base'        => home_url('/?ff_landing='),
        ]);

        $seed = static::formsSeed();

        if ($seed) {
            $payload['forms_seed'] = $seed;
        }

        // Legacy's catch-all extension point; Pro adds its New Form keys here.
        $payload = apply_filters_deprecated(
            'fluent_all_forms_vars',
            [$payload],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/all_forms_vars',
            'Use fluentform/all_forms_vars instead of fluent_all_forms_vars.'
        );

        return apply_filters('fluentform/all_forms_vars', $payload);
    }

    // Called directly, never via rest_do_request(): route params would merge into the shared Request and overwrite `page`.
    protected static function formsSeed()
    {
        if (!Acl::hasPermission('fluentform_dashboard_access')) {
            return null;
        }

        if (!apply_filters('fluentform/admin_app_preload_forms', true)) {
            return null;
        }

        try {
            $body = (new FormService())->get(static::SEED_QUERY);
        } catch (\Throwable $e) {
            return null;
        }

        return [
            'id'    => wp_generate_uuid4(),
            'query' => static::SEED_QUERY,
            'body'  => $body,
        ];
    }

    /**
     * The legacy template picker, opened through the hash the legacy list
     * itself honours (AllForms.vue:695-699).
     *
     * The picker is not re-implemented in this pass: it is its own screen with
     * its own Figma frame, and linking out keeps this page to the list.
     *
     * @return string
     */
    protected static function addFormUrl()
    {
        return admin_url('admin.php?page=fluent_forms#add=1');
    }

    protected static function importFormsUrl()
    {
        return admin_url('admin.php?page=fluent_forms_transfer') . '#/tools/import-forms';
    }

    /**
     * Whether this site has switched the analytics columns off.
     *
     * @return bool
     */
    protected static function isDisabledAnalytics()
    {
        $disabled = apply_filters_deprecated(
            'fluentform-disabled_analytics',
            [
                true,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/disabled_analytics',
            'Use fluentform/disabled_analytics instead of fluentform-disabled_analytics.'
        );

        return (bool) apply_filters('fluentform/disabled_analytics', $disabled);
    }

    /**
     * The form ids with a Pro landing page.
     *
     * @return array<int, int|string>
     */
    protected static function landingPageForms()
    {
        if (!defined('FLUENTFORMPRO')) {
            return [];
        }

        $forms = Helper::getLandingPageEnabledForms();

        return is_array($forms) ? array_values($forms) : [];
    }

    /**
     * Generated modern bundle first for coverage, the legacy admin bundle last
     * because its deliberate rewordings of shared keys should win.
     *
     * @return array
     */
    protected static function i18n()
    {
        return array_merge(
            TranslationString::getModernAdminI18n(),
            TranslationString::getAdminI18n()
        );
    }

    // Built like WP_Scripts::do_item() builds the editor's <script src>, so the prefetch fills the cache entry the editor reads.
    protected static function editorPrefetchUrls()
    {
        if (!Acl::hasPermission('fluentform_forms_manager')) {
            return [];
        }

        $src = add_query_arg('ver', FLUENTFORM_VERSION, fluentFormMix('js/fluent-forms-editor.js'));
        $src = apply_filters('script_loader_src', $src, 'fluentform_editor_script');

        return $src ? [esc_url_raw($src)] : [];
    }
}
