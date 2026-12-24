<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Registerer\TranslationString;

/**
 * Builds the Transactions (Payments) screen's localized payload.
 *
 * Thin by nature: the legacy payments app localizes nothing of its own and
 * there is no `*_vars` filter to preserve, so there is no frozen array to merge
 * with — only the shell facts plus what this screen alone needs. Contract map:
 * openspec/changes/admin-ui-redesign-v2/transactions-contract-map.md
 */
class TransactionsPage
{
    /**
     * The localized payload for the Transactions screen.
     *
     * @return array
     */
    public static function payload()
    {
        // No form in scope; each row carries its own currency code, which
        // utils/money.js resolves against `currency_symbols`.
        return array_merge(Shell::vars(false), [
            'i18n'                 => static::i18n(),
            'payment_settings_url' => static::settingsUrl(),
            // The MESSAGE only — the component supplies the title, so a message
            // repeating it rendered "No transactions yet / No transactions yet…".
            'no_found_text'        => __('Payments taken through your forms will be listed here.', 'fluentform'),
            'form_id'              => 0,
            'form_title'           => '',
        ]);
    }

    /**
     * The generated modern bundle first, then the hand-maintained PHP ones on top.
     *
     * The generated bundle covers every `$t()` literal in admin-app/src, so nothing this
     * screen renders can be missing. The legacy bundles layer over it because
     * a few of their entries are deliberate rewordings of the same key, and
     * those should keep winning.
     *
     * @return array
     */
    protected static function i18n()
    {
        return array_merge(
            TranslationString::getModernAdminI18n(),
            TranslationString::getEntriesI18n(),
            TranslationString::getPaymentsI18n()
        );
    }

    /**
     * '' when the user cannot manage global settings, so the button is not
     * rendered rather than leading to a permission error.
     *
     * The hash route is free's own; Pro's duplicate builds `&component=` which
     * does not resolve against the settings app that ships here.
     *
     * @return string
     */
    protected static function settingsUrl()
    {
        if (!Acl::hasPermission('fluentform_settings_manager')) {
            return '';
        }

        return admin_url('admin.php?page=fluent_forms_settings#payments/general_settings');
    }
}
