<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Form;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Payments\PaymentHelper;
use FluentForm\App\Services\Manager\FormManagerService;

/**
 * The payload keys every modern admin screen needs, whichever module is mounted.
 *
 * Extracted rather than copied per presenter: a second screen assembling its
 * own currency/permissions block is the drift this exists to stop. Adds no new
 * server contract — every value is the same helper the legacy admin reads.
 */
class Shell
{
    /**
     * The shell payload, resolved for the form in scope.
     *
     * @param int|false $formId The form in scope, or false on a cross-form
     *                          screen. Load-bearing: a form can override the
     *                          site currency, and Pro's entry statuses are only
     *                          added when a form id is passed.
     *
     * @return array
     */
    public static function vars($formId = false)
    {
        return [
            'all_forms_url'     => admin_url('admin.php?page=fluent_forms'),
            'all_entries_url'   => admin_url('admin.php?page=fluent_forms_all_entries'),
            'entries_url_base'  => admin_url('admin.php?page=fluent_forms&route=entries&form_id='),
            'has_pro'           => defined('FLUENTFORMPRO'),
            'can_toggle_modules' => ModuleStates::canToggle(),
            'is_conversion_form' => $formId ? Helper::isConversionForm($formId) : false,
            // Component.php refuses to render an unpublished form, so the editor warns.
            'form_inactive'     => $formId ? static::isInactive($formId) : false,
            'disable_time_diff' => Helper::isDefaultWPDateEnabled(),

            // The site's own formats, used when the setting above asks for absolute dates.
            'date_format'       => get_option('date_format'),
            'time_format'       => get_option('time_format'),
            'server_time'       => current_time('mysql'),
            // UI affordances only; every route re-verifies server-side.
            'permissions'       => Acl::getCurrentUserPermissions(),
            // Amounts are stored in cents; without these, money renders bare.
            'currency_config'   => PaymentHelper::getCurrencyConfig($formId),
            'currency_symbols'  => PaymentHelper::getCurrencySymbols(),
            'payment_statuses'  => PaymentHelper::getPaymentStatuses(),
            'upgrade_url'       => fluentform_upgrade_url(),

            // The Ace editor the Custom CSS/JS and form-styler screens mount. Legacy
            // localizes the same URL onto its own handles (Menu.php:988,
            // GlobalSettings/Settings.php:59); those handles are not enqueued on a modern page,
            // so the path has to travel with the modern payload or the editor has nothing to
            // load. The library itself already ships at assets/libs/ace.
            'ace_path_url'      => fluentformMix('libs/ace'),

            // Everything the /entries/:id route reads lives HERE, beside the
            // flag that makes that route reachable, so a screen cannot ship one
            // without the other. Keeping these in the entries presenter let the
            // Transactions page enable the route without them: FormSubNav
            // rendered `<a href="125">` and the status control fell back to
            // {read, unread}, silently dropping Pro's statuses.
            'form_editor_url_base'   => admin_url('admin.php?page=fluent_forms&route=editor&form_id='),
            'form_settings_url_base' => admin_url('admin.php?page=fluent_forms&route=settings&sub_route=form_settings&form_id='),
            'entry_statuses'         => Helper::getEntryStatuses($formId),
            'available_countries'    => getFluentFormCountryList(),
        ];
    }

    protected static function isInactive($formId)
    {
        return 'unpublished' === Form::where('id', $formId)->value('status');
    }

    /**
     * The forms the current user may open, id + title only, for the Entries form switcher.
     * A manager limited to specific forms sees only those, and none when none are assigned.
     *
     * @return array<int, object>
     */
    public static function formChoices()
    {
        $formsQuery = wpFluent()
            ->table('fluentform_forms')
            ->select(['id', 'title'])
            ->orderBy('id', 'DESC');

        $allowedFormIds = FormManagerService::getUserAllowedFormsScope();
        if (false !== $allowedFormIds) {
            $formsQuery->whereIn('id', $allowedFormIds ? $allowedFormIds : [0]);
        }

        return $formsQuery->get();
    }
}
