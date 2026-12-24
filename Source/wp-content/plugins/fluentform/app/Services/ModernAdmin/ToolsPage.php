<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\App\Services\Manager\FormManagerService;

/**
 * The Tools (Transfer) screen's localized payload.
 *
 * NOT built on Shell::vars(): that carries the currency config, payment
 * statuses and the ~250-entry country list Entries and Transactions share.
 * Tools needs none of it, and this is inlined into the page on every load.
 *
 * Contract map: openspec/changes/admin-ui-redesign-v2/tools-contract-map.md
 */
class ToolsPage
{
    /**
     * Below this, Pro is installed but `wp_ajax_fluentform-import-entries` is
     * not registered, so the screen must say "update needed" rather than show a
     * form whose submit returns 0. Same constant as Menu.php:362.
     */
    const ENTRIES_IMPORT_MIN_PRO = '5.1.7';

    /**
     * @return array
     */
    public static function payload()
    {
        $hasPro = defined('FLUENTFORMPRO');

        return [
            'i18n'               => TranslationString::getModernAdminI18n(),
            'has_pro'            => $hasPro,
            // UI affordances only; every ajax handler and REST route behind
            // this screen re-verifies server-side.
            'permissions'        => Acl::getCurrentUserPermissions(),
            'upgrade_url'        => fluentform_upgrade_url('tools'),
            'forms'              => static::forms(),
            'has_entries_import' => static::hasEntriesImport(),
            // The banner quotes this. Hardcoding it in the component put the
            // threshold in a third place, so bumping the constant would leave
            // the user reading a version that no longer applies.
            'entries_import_min_pro' => static::ENTRIES_IMPORT_MIN_PRO,
            'has_default_style'  => static::hasDefaultStyle(),
            // The legacy screen accepts these four on the query string so the
            // failed-integration email can deep-link into a filtered API log
            // (email/failedIntegration/body.php:188). Dropping them would turn
            // every such link already sitting in somebody's inbox into an
            // unfiltered list.
            'log_query'          => static::logQuery(),
        ];
    }

    /**
     * NOT `fluent_forms_global_var.forms`: that list is built without
     * getUserAllowedFormsScope() (Menu.php:294-297), so reusing it would show a
     * restricted manager every form title on the site.
     *
     * @return array<int, object>
     */
    protected static function forms()
    {
        $allowForms = FormManagerService::getUserAllowedFormsScope();

        return wpFluent()->table('fluentform_forms')
            ->orderBy('id', 'desc')
            ->select(['id', 'title'])
            ->when(false !== $allowForms, function ($q) use ($allowForms) {
                return $q->whereIn('id', $allowForms ? $allowForms : [0]);
            })
            ->get();
    }

    /** @return bool */
    protected static function hasEntriesImport()
    {
        return defined('FLUENTFORMPRO')
            && version_compare(FLUENTFORMPRO_VERSION, static::ENTRIES_IMPORT_MIN_PRO, '>=');
    }

    /**
     * The checkbox is hidden, not disabled, when there is nothing to apply.
     *
     * @return bool
     */
    protected static function hasDefaultStyle()
    {
        $template = get_option('_fluentform_default_style_template');

        if (!$template || !is_array($template)) {
            return false;
        }

        return 'yes' === \FluentForm\Framework\Helpers\ArrayHelper::get($template, 'enabled');
    }

    /** @return array{source: string, status: string, start_date: string, end_date: string} */
    protected static function logQuery()
    {
        $request = wpFluentForm()->request;

        return [
            'source'     => sanitize_text_field($request->get('source')),
            'status'     => sanitize_text_field($request->get('status')),
            'start_date' => sanitize_text_field($request->get('start_date')),
            'end_date'   => sanitize_text_field($request->get('end_date')),
        ];
    }
}
