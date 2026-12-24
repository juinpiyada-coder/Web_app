<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Form\FormFieldsParser;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\App\Services\FormBuilder\EditorShortCode;
use FluentForm\App\Services\FormBuilder\ShortCodeParser;
use FluentForm\Framework\Helpers\ArrayHelper;

defined('ABSPATH') or die;

/**
 * Builds the Entries screen's localized payload.
 *
 * This is the single owner of "what the entries screen is given". Both the
 * legacy Vue 2 renderer (EntryViewRenderer) and the modern Vue 3 page read from
 * vars() here, so the two cannot drift — which matters more than it looks:
 * `fluentform/entries_vars` is a public filter that Pro and third parties hook,
 * and a modern page that rebuilt this array independently would drop their
 * additions with nothing failing to warn us.
 *
 * Contract-frozen: no REST route, DB column, meta_key or localized key changes
 * here. payload() only ADDS modern-only keys on top of the same frozen vars,
 * except `enabled_auto_delete`, which it gates on Pro.
 */
class EntriesPage
{
    /**
     * The frozen localized vars for the entries screen.
     *
     * @param object $form A fluentform_forms row.
     *
     * @return array
     */
    public static function vars($form)
    {
        $formId = $form->id;

        $forms = Shell::formChoices();

        $formInputs = FormFieldsParser::getEntryInputs($form, ['admin_label', 'raw']);

        $data = [
            'all_forms_url'       => admin_url('admin.php?page=fluent_forms'),
            'forms'               => $forms,
            'form_id'             => $formId,
            'enabled_auto_delete' => Helper::isEntryAutoDeleteEnabled($formId),
            'current_form_title'  => $form->title,
            'entry_statuses'      => Helper::getEntryStatuses($formId),
            'mutable_entry_statuses' => Helper::getMutableEntryStatuses($formId),
            'entries_url_base'    => admin_url('admin.php?page=fluent_forms&route=entries&form_id='),
            'no_found_text'       => __('Sorry! No entries found. All your entries will be shown here once you start getting form submissions',
                'fluentform'),
            'has_pro'             => defined('FLUENTFORMPRO'),
            'printStyles'         => [fluentformMix('css/settings_global.css')],
            'email_notifications' => static::emailNotifications($formId),
            'available_countries' => getFluentFormCountryList(),
            'upgrade_url'         => fluentform_upgrade_url(),
            'form_entries_str'    => TranslationString::getEntriesI18n(),
            'editor_shortcodes'   => static::submissionShortcodes($form),
            'input_labels'        => FormFieldsParser::getAdminLabels($form, $formInputs),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is just passing URL parameter to frontend for display
            'update_status'       => isset($_REQUEST['update_status']) ? sanitize_text_field(wp_unslash($_REQUEST['update_status'])) : '',
            'address_fields'      => array_keys(FormFieldsParser::getAddressFields($form)),
        ];

        $data = apply_filters_deprecated(
            'fluent_form_entries_vars',
            [
                $data,
                $form
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/entries_vars',
            'Use fluentform/entries_vars instead of fluent_form_entries_vars.'
        );

        return apply_filters('fluentform/entries_vars', $data, $form);
    }

    /**
     * The modern page's payload: the frozen vars plus the keys only modern reads.
     *
     * @param object $form
     *
     * @return array
     */
    public static function payload($form)
    {
        // vars() runs `fluentform/entries_vars` as its LAST act, so whatever it
        // returns IS the frozen contract. The extras therefore have to go first
        // and be overwritten by it.
        //
        // This was the other way round, with a comment claiming the opposite,
        // and array_merge let the extras win: `entry_statuses` fell back to the
        // form-less list (dropping Admin Approval's and Double Optin's statuses
        // — exactly the forms whose workflow needs them) and `currency_config`
        // fell back to the site default (rendering a form with its own currency
        // in the wrong one). Both are Pro capabilities that vanished with
        // nothing failing, which is the failure mode this class exists to stop.
        //
        // Keys present in both and identical (all_forms_url, entries_url_base,
        // no_found_text, has_pro, available_countries) are unaffected either way.
        $vars = static::vars($form);

        return array_merge(static::modernExtras($form), $vars, [
            'form_id'             => $form->id,
            'form_title'          => $form->title,
            // The frozen key ignores Pro, but only Pro deletes entries on submission.
            'enabled_auto_delete' => Helper::hasPro() && !empty($vars['enabled_auto_delete']),
        ]);
    }

    protected static function submissionShortcodes($form)
    {
        $shortcodes = EditorShortCode::getSubmissionShortcodes($form);
        $shortcodes['shortcodes']['{submission.ip}'] = __('Submitter IP', 'fluentform');

        if ($form->has_payment) {
            $shortcodes['shortcodes']['{payment.payment_status}'] = __('Payment Status', 'fluentform');
            $shortcodes['shortcodes']['{payment.payment_total}'] = __('Payment Total', 'fluentform');
        }

        return ArrayHelper::get($shortcodes, 'shortcodes', []);
    }

    /**
     * What the entries module needs beyond Shell::vars(), wherever it is mounted.
     *
     * The form settings page hosts the entries route too, so it localizes these as well — a
     * host missing them renders a list with no field columns and an export picker with no
     * labels. Not the whole of vars(): `available_countries` alone is ~250 entries.
     *
     * @param object|null $form
     * @return array
     */
    public static function screenVars($form = null)
    {
        $shortcodes = [];
        $labels = [];

        if ($form) {
            $shortcodes = static::submissionShortcodes($form);
            $labels = FormFieldsParser::getAdminLabels($form, FormFieldsParser::getEntryInputs($form, ['admin_label', 'raw']));
        }

        return [
            // Generated bundle first; without it 42 of this module's 56 literals rendered English.
            'i18n'              => array_merge(TranslationString::getModernAdminI18n(), TranslationString::getEntriesI18n()),
            'import_url'        => admin_url('admin.php?page=fluent_forms_transfer'),
            'no_found_text'     => __('Sorry! No entries found. All your entries will be shown here once you start getting form submissions',
                'fluentform'),
            'input_labels'      => $labels,
            'editor_shortcodes' => $shortcodes,
            // `email_notifications` (legacy) lists disabled feeds too; bulk resend offers live ones only.
            'enabled_notification_feeds' => $form ? static::enabledNotificationFeeds($form->id) : [],
            // Only Pro deletes entries on submission; free keeps them whatever the setting says.
            'enabled_auto_delete'        => $form && Helper::hasPro() && Helper::isEntryAutoDeleteEnabled($form->id),
            'can_manage_form'            => $form && Screens::canViewFormRoute('settings', (int) $form->id),
        ];
    }

    /**
     * The keys only the modern UI reads, shared by BOTH entries screens.
     *
     * Extracted rather than duplicated: the per-form and cross-form pages need
     * the same theming, money and status data, and a value added to one screen
     * but not the other is exactly the kind of drift this class exists to stop.
     *
     * @param object|null $form The form when there is one; the cross-form
     *                          screen has none and gets the site-wide values.
     *
     * @return array
     */
    protected static function modernExtras($form = null)
    {
        $formId = $form ? $form->id : false;

        // Shell owns the keys every modern screen needs, so a second presenter
        // cannot drift from this one. Same helper calls, same arguments.
        return array_merge(Shell::vars($formId), static::screenVars($form), [
            // The per-form tab row (Editor / Appearance / Configuration / Entries), so the
            // entries screens can draw the SAME shell the form settings screens draw rather
            // than the global nav plus a second, differently worded bar. Empty on the
            // cross-form list, which belongs to no form.
            'form_nav'         => $formId
                ? FormSettingsPage::formNav($formId, null, true)
                : [],
            'preview_url'      => $formId ? Helper::getPreviewUrl($formId) : '',
            // Whether to offer the payment-status filter — the column the
            // legacy screen gates it on (Entries.vue:149). Pro sets this key
            // too, but only on payment forms (PaymentHandler.php:141-149), so
            // this is the answer for the cases it leaves silent: a free site,
            // and a non-payment form. It cannot be `has_pro` — most forms on a
            // Pro site have no payment column to filter.
            //
            // Not in Shell::vars(): that takes a form ID and this needs the row.
            'has_payment'      => $form ? (bool) $form->has_payment : false,
            // Shell::vars() supplies the rest, including everything the
            // /entries/:id route reads — those live beside the flag that makes
            // the route reachable.
            //
            // NOT here: the detail view's feed metadata. It used to be, keyed by
            // form for every form the caller could see, decoding every
            // notification's JSON on a list page that never reads it. It now
            // loads per-form from `submissions/resources`.
        ]);
    }

    /**
     * Payload for the cross-form ("All Entries") screen.
     *
     * That screen has no single form, so it cannot use vars() — and the legacy
     * page localizes nothing at all, reading the global fluent_forms_global_var
     * instead (AllEntries.vue:261). This gives modern the few values it needs
     * without inventing a new contract.
     *
     * @return array
     */
    public static function listPayload()
    {
        return array_merge(static::modernExtras(), [
            // No form context: the list spans every form the user may see.
            'form_id'   => 0,
            'form_title' => '',
        ]);
    }

    /**
     * ENABLED notification feeds for ONE form, as [{id, name}].
     *
     * Only the id and name are exposed — the same two fields the legacy screen
     * gets — so no feed configuration (subject, recipients, conditionals)
     * reaches the browser.
     *
     * Scoped to a single form on purpose. The cross-form version of this ran on
     * every entries page load and decoded every notification's full JSON for
     * every form the caller could see, so its cost tracked the site's total feed
     * count rather than anything on screen. Callers must pass a form id they
     * have already authorized.
     *
     * @param int $formId
     * @return array
     */
    public static function enabledNotificationFeeds($formId)
    {
        $formId = intval($formId);

        if (!$formId) {
            return [];
        }

        $rows = wpFluent()
            ->table('fluentform_form_meta')
            ->where('form_id', $formId)
            ->where('meta_key', 'notifications')
            ->select(['id', 'value'])
            ->get();

        $feeds = [];

        foreach ($rows as $row) {
            $value = \json_decode($row->value, true);

            // Only feeds that are switched ON. A disabled notification is not
            // something to offer a resend for — and the same
            // `ArrayHelper::isTrue($value, 'enabled')` test is what decides
            // whether it sends on submission in the first place
            // (GlobalNotificationManager::getEnabledFeeds():263). Without this
            // the action appeared on forms whose only feed was turned off.
            if (!$value || !ArrayHelper::isTrue($value, 'enabled')) {
                continue;
            }

            $feeds[] = [
                'id'   => $row->id,
                'name' => ArrayHelper::get($value, 'name'),
            ];
        }

        return $feeds;
    }

    /**
     * Every notification of the form (enabled or not) with its subject as sent
     * for this entry, so a log row can be tied to the one notification that wrote it.
     *
     * @param int    $formId
     * @param object $submission
     * @return array [{id, name, enabled, subject}]
     */
    public static function notificationSubjectsForEntry($formId, $submission)
    {
        $formId = intval($formId);
        $form = $formId ? wpFluent()->table('fluentform_forms')->find($formId) : null;

        if (!$form || !$submission) {
            return [];
        }

        $rows = wpFluent()
            ->table('fluentform_form_meta')
            ->where('form_id', $formId)
            ->where('meta_key', 'notifications')
            ->select(['id', 'value'])
            ->get();

        $subjects = [];

        foreach ($rows as $row) {
            $value = \json_decode($row->value, true);

            if (!is_array($value)) {
                continue;
            }

            // A smartcode or subject filter that throws only drops this row's match
            // (the dialog opens); it must not fail the whole entry resources call.
            try {
                $subject = static::notificationSubjectForEntry($value, $submission, $form);
            } catch (\Throwable $e) {
                $subject = '';
            }

            $subjects[] = [
                'id'      => $row->id,
                'name'    => ArrayHelper::get($value, 'name'),
                'enabled' => ArrayHelper::isTrue($value, 'enabled'),
                'subject' => $subject,
            ];
        }

        return $subjects;
    }

    /**
     * The subject EmailNotification logs when it sends for this entry: the same
     * parse and the same two subject filters, in the send path's order.
     * Skipped/failed logs record it before `fluentform/email_subject`, so on a
     * site that filters subjects those rows find no match (the dialog opens).
     *
     * @param array  $notification
     * @param object $submission
     * @param object $form
     * @return string Empty when the subject cannot be parsed.
     */
    protected static function notificationSubjectForEntry($notification, $submission, $form)
    {
        $formData = \json_decode($submission->response, true);
        $formData = is_array($formData) ? $formData : [];

        // Parsed as the send path does, except the body ({all_data} is the costly
        // part): filters still get `message`, unparsed, so reads of it do not warn.
        $settings = $notification;
        unset($settings['conditionals'], $settings['message']);
        $settings['subject'] = (string) ArrayHelper::get($settings, 'subject', '');

        ShortCodeParser::resetData();
        $parsedNotification = ShortCodeParser::parse($settings, $submission->id, $formData, $form, false, 'notifications');

        // parse() answers '' when a smartcode throws.
        if (!is_array($parsedNotification)) {
            return '';
        }

        $parsedNotification['message'] = (string) ArrayHelper::get($notification, 'message', '');

        $parsedNotification['subject'] = apply_filters_deprecated(
            'fluentform_email_subject',
            [$parsedNotification['subject'], $parsedNotification, $formData, $form],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/email_subject',
            'Use fluentform/email_subject instead of fluentform_email_subject.'
        );

        return (string) apply_filters('fluentform/email_subject', $parsedNotification['subject'], $parsedNotification, $formData, $form);
    }

    /**
     * How many integration feeds ONE form has.
     *
     * Lets the detail view decide whether to offer "Entry Actions" before
     * opening a dialog that might have nothing in it. A COUNT, not the rows —
     * the values are never decoded and never leave the server.
     *
     * @param int $formId
     * @return int
     */
    public static function integrationFeedCount($formId)
    {
        $formId = intval($formId);

        if (!$formId || !defined('FLUENTFORMPRO')) {
            return 0;
        }

        $feedKeys = apply_filters('fluentform/global_notification_active_types', [], $formId);

        if (!$feedKeys || !is_array($feedKeys)) {
            return 0;
        }

        unset($feedKeys['user_registration_feeds'], $feedKeys['notifications']);

        $metaKeys = array_keys($feedKeys);
        $metaKeys[] = 'postFeeds';

        return intval(wpFluent()
            ->table('fluentform_form_meta')
            ->where('form_id', $formId)
            ->whereIn('meta_key', $metaKeys)
            ->count());
    }

    protected static function emailNotifications($formId)
    {
        $notifications = wpFluent()
            ->table('fluentform_form_meta')
            ->where('form_id', $formId)
            ->where('meta_key', 'notifications')
            ->get();

        $formatted = [];

        foreach ($notifications as $notification) {
            $value = \json_decode($notification->value, true);
            $formatted[] = [
                'id'   => $notification->id,
                'name' => ArrayHelper::get($value, 'name'),
            ];
        }

        return $formatted;
    }
}
