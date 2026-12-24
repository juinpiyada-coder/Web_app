<?php

namespace FluentForm\App\Services\Settings;

use FluentForm\App\Models\Form;
use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\FormMeta;
use FluentForm\Framework\Support\Arr;
use FluentForm\App\Services\FluentConversational\Classes\Form as FluentConversational;
use FluentForm\App\Services\ModernAdmin\FormSettingsPage;

class SettingsService
{
    public function get($attributes = [])
    {
        $metaKey = sanitize_text_field(Arr::get($attributes, 'meta_key'));

        $formId = (int) Arr::get($attributes, 'form_id');

        $result = FormMeta::where(['meta_key' => $metaKey, 'form_id' => $formId])->get(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- fluentform_form_meta column, indexed

        foreach ($result as $item) {
            $value = Helper::isJson($item->value) ? json_decode($item->value, true) : $item->value;

            if ('notifications' === $metaKey) {
                if (!$value) {
                    $value = ['name' => ''];
                }
            }

            if (isset($value['layout']) && !isset($value['layout']['asteriskPlacement'])) {
                $value['layout']['asteriskPlacement'] = 'asterisk-right';
            }

            $item->value = $value;
        }

        $result = apply_filters_deprecated(
            'fluentform_get_meta_key_settings_response',
            [
                $result,
                $formId,
                $metaKey,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/get_meta_key_settings_response',
            'Use fluentform/get_meta_key_settings_response instead of fluentform_get_meta_key_settings_response'
        );

        return apply_filters('fluentform/get_meta_key_settings_response', $result, $formId, $metaKey);
    }

    public function general($formId)
    {
        $settings = [
            'generalSettings'            => Form::getFormsDefaultSettings($formId),
            'advancedValidationSettings' => Form::getAdvancedValidationSettings($formId),
        ];

        $settings = apply_filters_deprecated(
            'fluentform_form_settings_ajax',
            [
                $settings,
                $formId,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/form_settings_ajax',
            'Use fluentform/form_settings_ajax instead of fluentform/form_settings_ajax'
        );

        $settings = apply_filters('fluentform/form_settings_ajax', $settings, $formId);

        return $settings;
    }

    public function saveGeneral($attributes = [])
    {
        $formId = (int) Arr::get($attributes, 'form_id');

        $formSettings = json_decode(Arr::get($attributes, 'formSettings'), true);

        $formSettings = $this->sanitizeData($formSettings);

        $advancedValidationSettings = json_decode(Arr::get($attributes, 'advancedValidationSettings'), true);

        $advancedValidationSettings = $this->sanitizeData($advancedValidationSettings);

        // Modern saves one screen at a time. Without scoping, each screen would overwrite the
        // whole blob and drop the sections it does not render. No owned_paths = legacy behaviour.
        $ownedPaths = Arr::get($attributes, 'owned_paths');

        if (is_string($ownedPaths)) {
            $ownedPaths = json_decode($ownedPaths, true);
        }

        // An explicit empty array means "scoped, and I own nothing in formSettings" - the blob
        // must survive untouched. Only an ABSENT owned_paths is the legacy whole-document write.
        $isScoped = is_array($ownedPaths) && !in_array('*', $ownedPaths, true);

        if ($isScoped) {
            $formSettings = $this->scopedReplace(
                $this->readStoredMeta($formId, 'formSettings'),
                $formSettings,
                $ownedPaths
            );
        }

        Validator::validate(
            'confirmations',
            Arr::get($formSettings, 'confirmation', [])
        );

        FormMeta::persist($formId, 'formSettings', $formSettings);

        // A scoped save that never rendered the field must not blank it - this is the path
        // that wiped Pro's advancedValidationSettings on a free-plugin save.
        if (!$isScoped || Arr::exists($attributes, 'advancedValidationSettings')) {
            FormMeta::persist($formId, 'advancedValidationSettings', $advancedValidationSettings);
        }

        $deleteAfterXDaysStatus = Arr::get($formSettings, 'delete_after_x_days');
        $deleteDaysCount = Arr::get($formSettings, 'auto_delete_days');
        $deleteOnSubmission = Arr::get($formSettings, 'delete_entry_on_submission');

        // Migrated Ninja Forms store true rather than 'yes'.
        $isOn = function ($flag) {
            return in_array($flag, ['yes', true], true);
        };
        if (!$isOn($deleteOnSubmission) && $deleteDaysCount && $isOn($deleteAfterXDaysStatus)) {
            // We have to set meta values
            FormMeta::persist($formId, 'auto_delete_days', $deleteDaysCount);
        } else {
            // we have to delete meta values
            FormMeta::remove($formId, 'auto_delete_days');
        }

        $convFormPerStepSave = Arr::get($formSettings, 'conv_form_per_step_save') && Helper::isConversionForm($formId);

        if ($convFormPerStepSave) {
            FormMeta::persist($formId, 'conv_form_per_step_save', true);
        } else {
            FormMeta::remove($formId, 'conv_form_per_step_save');
        }

        $convFormResumeFromLastStep = $convFormPerStepSave && Arr::get($formSettings, 'conv_form_resume_from_last_step');
        if ($convFormResumeFromLastStep) {
            FormMeta::persist($formId, 'conv_form_resume_from_last_step', true);
        } else {
            FormMeta::remove($formId, 'conv_form_resume_from_last_step');
        }

        do_action('fluentform/after_save_form_settings', $formId, $attributes);
    }

    private function readStoredMeta($formId, $metaKey)
    {
        $row = FormMeta::where(['form_id' => $formId, 'meta_key' => $metaKey])->first(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- fluentform_form_meta column, indexed

        if (!$row) {
            return [];
        }

        $value = json_decode($row->value, true);

        return is_array($value) ? $value : [];
    }

    private function scopedReplace($stored, $incoming, $ownedPaths)
    {
        if (!is_array($stored)) {
            $stored = [];
        }

        foreach ($ownedPaths as $path) {
            if (Arr::has($incoming, $path)) {
                Arr::set($stored, $path, Arr::get($incoming, $path));
            } else {
                Arr::forget($stored, $path);
            }
        }

        return $stored;
    }

    private function sanitizeData($settings)
    {
        // A scoped modern save omits the sections it does not render, so this arrives null.
        if (!is_array($settings)) {
            return $settings;
        }

        if (fluentformCanUnfilteredHTML()) {
            return $settings;
        }

        $sanitizerMap = [
            'redirectTo'                 => 'sanitize_text_field',
            'redirectMessage'            => 'fluentform_sanitize_html',
            'messageToShow'              => 'fluentform_sanitize_html',
            'customPage'                 => 'sanitize_text_field',
            'samePageFormBehavior'       => 'sanitize_text_field',
            'customUrl'                  => 'sanitize_url',
            'enabled'                    => 'rest_sanitize_boolean',
            'numberOfEntries'            => 'intval',
            'period'                     => 'sanitize_text_field',
            'limitReachedMsg'            => 'sanitize_text_field',
            'start'                      => 'sanitize_text_field',
            'end'                        => 'sanitize_text_field',
            'pendingMsg'                 => 'sanitize_text_field',
            'expiredMsg'                 => 'sanitize_text_field',
            'requireLoginMsg'            => 'sanitize_text_field',
            'labelPlacement'             => 'sanitize_text_field',
            'helpMessagePlacement'       => 'sanitize_text_field',
            'errorMessagePlacement'      => 'sanitize_text_field',
            'asteriskPlacement'          => 'sanitize_text_field',
            'delete_entry_on_submission' => 'sanitize_text_field',
            'id'                         => 'intval',
            'showLabel'                  => 'rest_sanitize_boolean',
            'showCount'                  => 'rest_sanitize_boolean',
            'status'                     => 'rest_sanitize_boolean',
            'type'                       => 'sanitize_text_field',
            'field'                      => 'sanitize_text_field',
            'operator'                   => 'sanitize_text_field',
            'value'                      => 'sanitize_text_field',
            'error_message'              => 'sanitize_text_field',
            'validation_type'            => 'sanitize_text_field',
            'name'                       => 'sanitize_text_field',
            'email'                      => 'sanitize_text_field',
            'fromName'                   => 'sanitize_text_field',
            'fromEmail'                  => 'sanitize_text_field',
            'replyTo'                    => 'sanitize_text_field',
            'bcc'                        => 'sanitize_text_field',
            'subject'                    => 'sanitize_text_field',
            'message'                    => 'fluentform_sanitize_html',
            'url'                        => 'sanitize_url',
            'webhook'                    => 'sanitize_url',
            'textTitle'                  => 'sanitize_text_field',
            'conv_form_per_step_save'    => 'rest_sanitize_boolean',
        ];

        return fluentform_backend_sanitizer($settings, $sanitizerMap);
    }

    public function store($attributes = [])
    {
        $formId = (int) Arr::get($attributes, 'form_id');

        $value = Arr::get($attributes, 'value', '');

        $valueArray = $value ? json_decode($value, true) : [];

        $key = sanitize_text_field(Arr::get($attributes, 'meta_key'));

        $id = (int) Arr::get($attributes, 'meta_id');

        $settings = null;
        if ($id) {
            // Match the key too, so an id can't repurpose another meta row of the form.
            $settings = FormMeta::where('form_id', $formId)->where('meta_key', $key)->find($id);
        }

        // The key match above uses the column collation, so a case or accent variant
        // of a protected key still finds its row: check the stored key as well.
        $storedKey = $settings ? $settings->meta_key : $key;

        if (!$this->isStorableMetaKey($key) || !$this->isStorableMetaKey($storedKey) || !static::isCanonicalMetaKey($key)) {
            throw new \FluentForm\Framework\Validator\ValidationException('', 422, null, [
                'errors' => [
                    'meta_key' => [__('This settings key cannot be modified from this endpoint.', 'fluentform')], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.Security.EscapeOutput.ExceptionNotEscaped -- error payload key; returned as JSON, not echoed
                ],
            ]);
        }

        if ('formSettings' === $key) {
            Validator::validate(
                'confirmations',
                Arr::get(
                    $valueArray,
                    'confirmation',
                    []
                )
            );
        } else {
            Validator::validate($key, $valueArray);
        }

        $valueArray = $this->sanitizeData($valueArray);

        /*
         * Runs on the value exactly as stored. A capability-gated key (e.g. Pro post feeds) can
         * reject it by throwing, or return it changed (e.g. signed for its saver) to be stored.
         * A gated key must be registered on fluentform/canonical_form_meta_keys, or a case variant
         * of it can reach this filter as a form's first row.
         */
        $valueArray = apply_filters('fluentform/before_store_form_meta', $valueArray, $key, $formId, (int) Arr::get($attributes, 'meta_id'));

        $value = wp_json_encode($valueArray);

        $data = [
            'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- column name in an insert
            'value'    => $value,
            'form_id'  => $formId,
        ];

        $settingsQuery = FormMeta::where('form_id', $formId);

        // The key collation ignores case and accents, so a variant key would rename the row.
        if ($settings && $settings->meta_key !== $key) {
            $settings = null;
        }

        if (!empty($settings)) {
            $settingsQuery->where('id', $settings->id)->update($data);
            $insertId = $settings->id;
        } else {
            $insertId = $settingsQuery->insertGetId($data);
        }

        return [
            $insertId,
            $valueArray,
        ];
    }

    /**
     * Delete one generic meta row of the form.
     *
     * @param array $attributes form_id and meta_id.
     * @throws \FluentForm\Framework\Validator\ValidationException When a hooked key refuses the removal.
     */
    public function remove($attributes = [])
    {
        $formId = intval(Arr::get($attributes, 'form_id'));
        $id = intval(Arr::get($attributes, 'meta_id'));

        $meta = FormMeta::where('form_id', $formId)->where('id', $id)->first();

        if ($meta && $this->isStorableMetaKey($meta->meta_key)) {
            // A capability-gated key (e.g. Pro post settings) can refuse by throwing a ValidationException.
            do_action('fluentform/before_remove_form_meta', $meta->meta_key, $formId, $meta);

            FormMeta::where('form_id', $formId)->where('id', $id)->delete();
        }
    }

    /**
     * Whether a meta key may be stored without aliasing another key.
     * The key column ignores case and accents, so a variant would be read back for the key it imitates
     * while a listener that matches keys exactly never saw it.
     *
     * @param string $key
     * @return bool False for a non-ASCII key, a case variant of a canonical key, or a key whose
     *              stored equivalents on any form all spell it differently.
     */
    public static function isCanonicalMetaKey($key)
    {
        $key = (string) $key;
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            return false;
        }

        /**
         * Exact spellings of form meta keys that listeners of fluentform/before_store_form_meta gate.
         *
         * @param string[] $canonicalKeys
         */
        $canonicalKeys = array_merge(
            (array) apply_filters('fluentform/canonical_form_meta_keys', ['postFeeds', 'post_settings']),
            static::protectedMetaKeys()
        );
        foreach ($canonicalKeys as $canonicalKey) {
            if (0 === strcasecmp((string) $canonicalKey, $key)) {
                return $canonicalKey === $key;
            }
        }

        $storedKeys = FormMeta::where('meta_key', $key)->distinct()->pluck('meta_key')->all();

        return !$storedKeys || in_array($key, $storedKeys, true);
    }

    /**
     * False for keys owned by their own routes.
     *
     * @param string $key
     * @return bool
     */
    private function isStorableMetaKey($key)
    {
        return !in_array($key, static::protectedMetaKeys(), true);
    }

    /**
     * Keys only their own capability-gated routes may write.
     *
     * @return string[]
     */
    protected static function protectedMetaKeys()
    {
        return (array) apply_filters('fluentform/protected_form_meta_keys', [
            '_custom_form_js',
            '_custom_form_css',
            '_payment_settings',
            'is_conversion_form',
            '_primary_email_field',
            'user_registration_feeds',
            'fluentform_webhook_feed',
            '_pdf_feeds',
            'double_optin_settings',
            'ffc_form_settings',
            'ffc_form_settings_meta',
            'ffc_form_settings_design',
            'ffc_form_settings_generated_css',
        ]);
    }

    public function conversationalDesign($formId)
    {
        $conversationalForm = new FluentConversational();

        return [
            'design_settings'     => $conversationalForm->getDesignSettings($formId),
            'meta_settings'       => $conversationalForm->getMetaSettings($formId),
            'form_settings'       => Form::getFormsDefaultSettings($formId),
            'pretty_url'          => $this->getPrettyUrlSettings($formId),
            'preview_url'         => FormSettingsPage::conversationalPreviewUrl($formId),
            'has_pro'             => defined('FLUENTFORMPRO'),
            'has_pro_share_page'  => $this->hasProSharePage(),
        ];
    }

    public function storeConversationalDesign($attributes, $formId)
    {
        $metaKey = 'ffc_form_settings';
        $formId = intval($formId);

        // Captured before fluentFormSanitizer(), which strips the <b> three shipped i18n
        // defaults carry (FluentConversational\Classes\Form.php:151,155,161).
        $rawMeta = Arr::get($attributes, 'meta_settings');
        $rawI18n = is_array($rawMeta) ? Arr::get($rawMeta, 'i18n') : null;

        $attributes = fluentFormSanitizer($attributes);
        $settings = Arr::get($attributes, 'design_settings');

        // persist() is an unconditional updateOrCreate: unguarded, a payload without
        // design_settings wrote NULL over the whole conversational design.
        if (is_array($settings)) {
            FormMeta::persist($formId, $metaKey . '_design', $settings);
        }

        $generatedCss = wp_strip_all_tags(Arr::get($attributes, 'generated_css'));
        if ($generatedCss) {
            FormMeta::persist($formId, $metaKey . '_generated_css', $generatedCss);
        }

        $meta = Arr::get($attributes, 'meta_settings', []);
        $metaSanitizationMap = [
            'title'             =>  'sanitize_text_field',
            'description'       =>  [$this, 'secureMetaDescription'],
            'featured_image'    =>  'esc_url_raw',
            'share_key'         =>  'sanitize_text_field',
            'share_link_only'   =>  'sanitize_text_field',
            'google_font_href'  =>  'esc_url_raw',
            'font_css'          =>  'wp_kses_post',
        ];
        foreach ($metaSanitizationMap as $key => $sanitizer) {
            if (isset($meta[$key])) {
                $meta[$key] = call_user_func($sanitizer, $meta[$key]);
            }
        }

        // wp_kses_post keeps the authored formatting while dropping anything executable;
        // these values are rendered as markup on the public form.
        if (is_array($rawI18n)) {
            $i18n = [];

            foreach ($rawI18n as $key => $value) {
                // Not sanitize_key: it would lowercase `errorMaxLength` into a dead key.
                // A non-scalar (array) value skipped sanitizing and reached v-html raw, so drop it.
                $i18n[sanitize_text_field($key)] = is_scalar($value) ? wp_kses_post((string) $value) : '';
            }

            $meta['i18n'] = $i18n;
        }

        if ($meta) {
            FormMeta::persist($formId, $metaKey . '_meta', $meta);
        }

        $prettyUrl = $this->savePrettyUrlSettings(Arr::get($attributes, 'pretty_url'), $formId);

        $formSettings = Arr::get($attributes, 'form_settings');
        if (is_array($formSettings) && isset($formSettings['restrictions'])) {
            $this->saveFormRestrictions($formId, Arr::get($formSettings, 'restrictions', []));
        }

        $params = [
            'fluent-form' => $formId,
        ];
        if (isset($meta['share_key']) && !empty($meta['share_key'])) {
            $params['form'] = $meta['share_key'];
        }

        $shareUrl = add_query_arg($params, Helper::getFrontendFacingUrl());
        return [
            'message'   => __('Settings successfully updated', 'fluentform'),
            'share_url' => $shareUrl,
            'pretty_url' => $prettyUrl,
        ];
    }

    public function saveFormRestrictions($formId, $restrictions)
    {
        $formId = intval($formId);

        if (!is_array($restrictions)) {
            return Form::getFormsDefaultSettings($formId);
        }

        $existingFormSettings = Form::getFormsDefaultSettings($formId);
        $existingFormSettings['restrictions'] = $restrictions;
        $existingFormSettings = $this->sanitizeData($existingFormSettings);

        FormMeta::persist($formId, 'formSettings', $existingFormSettings);

        return $existingFormSettings;
    }

    public function getPreset($formId)
    {
        $formId = intval($formId);
        $selectedPreset = Helper::getFormMeta($formId, '_ff_selected_style', 'ffs_default');
        $selectedPreset = $selectedPreset ? $selectedPreset : 'ffs_default';

        // Use Pro FormStyler presets if available
        if (class_exists('\FluentFormPro\classes\FormStyler')) {
            $formStyler = new \FluentFormPro\classes\FormStyler();
            $presets = $formStyler->getPresets();
        } else {
            $presets = [
                'ffs_default' => [
                    'label' => __('Default', 'fluentform'),
                    'style' => '[]',
                ],
                'ffs_inherit_theme' => [
                    'label' => __('Inherit Theme Style', 'fluentform'),
                    'style' => '{}',
                ],
            ];
        }

        return [
            'selected_preset'=> $selectedPreset,
            'presets' => $presets,
        ];
    }

    /**
     * Save the form's selected style preset.
     *
     * @param array $attributes
     * @return array
     * @throws \Exception
     */
    public function savePreset($attributes)
    {
        $formId = intval(Arr::get($attributes, 'form_id'));
        $selectedPreset = Arr::get($attributes, 'selected_preset');
        if ($selectedPreset && Helper::setFormMeta($formId, '_ff_selected_style', $selectedPreset)) {
            return [
                'message' => __('Settings save successfully', 'fluentform'),
            ];
        }
        throw new \Exception(esc_html__('Settings save failed', 'fluentform'));
    }

    public function secureMetaDescription($description) {
        $clean = preg_replace(
            [
                '/url\s*=/',          // Remove URL assignments
                '/http-equiv\s*=/',   // Remove HTTP equiv
                '/refresh/',          // Remove refresh attempts
            ],
            '',
            $description
        );

        $clean = wp_strip_all_tags($clean);
        $clean = sanitize_text_field($clean);

        return trim($clean);
    }

    private function hasProSharePage()
    {
        return defined('FLUENTFORMPRO') && class_exists('\FluentFormPro\classes\SharePage\SharePage');
    }

    private function hasProPrettyUrl()
    {
        return defined('FLUENTFORMPRO') && class_exists('\FluentFormPro\classes\SharePage\FormPrettyUrlService');
    }

    private function getPrettyUrlSettings($formId)
    {
        if (!$this->hasProPrettyUrl()) {
            return [
                'available'  => false,
                'slug'       => '',
                'enabled'    => false,
                'pretty_url' => '',
                'base_slug'  => 'form',
            ];
        }

        $service = '\FluentFormPro\classes\SharePage\FormPrettyUrlService';
        $slug = $service::getSlug($formId);
        if (!$slug) {
            $form = Form::find($formId);
            $slug = $form ? $service::generateSlug($form->title, $formId) : '';
        }

        return [
            'available'  => true,
            'slug'       => $slug,
            'enabled'    => $service::isEnabled($formId),
            'pretty_url' => $service::getFormPrettyUrl($formId),
            'base_slug'  => $service::getBaseSlug(),
        ];
    }

    private function savePrettyUrlSettings($prettyUrl, $formId)
    {
        if (!is_array($prettyUrl) || !$this->hasProPrettyUrl()) {
            return $this->getPrettyUrlSettings($formId);
        }

        $service = '\FluentFormPro\classes\SharePage\FormPrettyUrlService';
        $slug = sanitize_text_field(Arr::get($prettyUrl, 'slug', ''));
        $enabled = Arr::isTrue($prettyUrl, 'enabled');
        $savedSlug = $service::saveSlug($formId, $slug, $enabled);

        return [
            'available'  => true,
            'slug'       => $savedSlug,
            'enabled'    => $service::isEnabled($formId),
            'pretty_url' => $service::getFormPrettyUrl($formId),
            'base_slug'  => $service::getBaseSlug(),
        ];
    }
}
