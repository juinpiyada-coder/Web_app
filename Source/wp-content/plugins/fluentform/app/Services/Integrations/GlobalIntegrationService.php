<?php

namespace FluentForm\App\Services\Integrations;

use Exception;
use FluentForm\App\Modules\AddOnModule;
use FluentForm\Framework\Support\Arr;
class GlobalIntegrationService
{
    // Sentinel written over connected credential values on read (FINDING-16) and
    // detected again on save so a re-posted mask never overwrites a live secret.
    const REDACTION_MASK = '********';

    /**
     * An integration's stored global settings, unmasked; read without building its field schema.
     *
     * @param string $settingsKey
     * @return mixed
     */
    public function settings($settingsKey)
    {
        $settings = apply_filters_deprecated(
            'fluentform_global_integration_settings_' . $settingsKey,
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_integration_settings_' . $settingsKey,
            'Use fluentform/global_integration_settings_' . $settingsKey . ' instead of fluentform_global_integration_settings_' . $settingsKey
        );

        return apply_filters('fluentform/global_integration_settings_' . $settingsKey, $settings);
    }

    public function get($attr)
    {
        $settingsKey = sanitize_text_field(Arr::get($attr, 'settings_key'));
        $settings = $this->settings($settingsKey);

        // OAuth tokens and legacy credentials may not have a UI field declaration.
        // Mask the response only, including failed connections that retain secrets.
        // unmaskCredentials() restores posted masks before a provider saves settings.
        if (is_array($settings)) {
            $credentialKeys = [
                'access_token', 'refresh_token', 'wrapped_refresh_token', 'client_secret',
                'apiKey', 'apiSecret', 'apiToken', 'api_key', 'secret_key',
                'accessToken', 'authToken', 'appKey', 'apiPassword', 'bot_token',
            ];
            // Add-on integrations can append their own top-level credential names.
            $credentialKeys = apply_filters('fluentform/integration_credential_keys', $credentialKeys, $settingsKey);
            foreach ((array) $credentialKeys as $credentialKey) {
                if (is_string($credentialKey) && isset($settings[$credentialKey]) && is_string($settings[$credentialKey]) && '' !== $settings[$credentialKey]) {
                    $settings[$credentialKey] = self::REDACTION_MASK;
                }
            }
        }

        $fieldSettings = apply_filters_deprecated(
            'fluentform_global_integration_fields_' . $settingsKey,
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_integration_fields_' . $settingsKey,
            'Use fluentform/global_integration_fields_' . $settingsKey . ' instead of fluentform_global_integration_fields_' . $settingsKey
        );
        $fieldSettings = apply_filters('fluentform/global_integration_fields_' . $settingsKey, $fieldSettings);
        if (!$fieldSettings) {
            $message = __('Sorry! No integration failed found with: ', 'fluentform') . $settingsKey;
            return [
                'status' => false,
                'message'=> $message,
                'integration' => $settings,
                'settings'    => $fieldSettings,
            ];
        }

        if (!Arr::exists($fieldSettings, 'save_button_text')) {
            $fieldSettings['save_button_text'] = __('Save Settings', 'fluentform');
        }

        if (!Arr::exists($fieldSettings, 'valid_message')) {
            $fieldSettings['valid_message'] = __('Your API Key is valid', 'fluentform');
        }

        if (!Arr::exists($fieldSettings, 'invalid_message')) {
            $fieldSettings['invalid_message'] = __('Your API Key is not valid', 'fluentform');
        }

        // SECURITY (FINDING-16): this read endpoint is reachable by delegated roles and
        // returned stored credentials verbatim — hide_on_valid only hid the field in the
        // UI, not in the response. Masked here whenever the screen renders the connected
        // card instead of the fields, and unmaskCredentials() restores anything posted
        // back still masked, so a re-save cannot overwrite a live secret with the mask.
        // EVERY stored string, not just the declared fields: Amocrm/Zoho/Salesforce keep
        // `access_token` and `refresh_token` beside the fields they declare.
        if (is_array($settings) && !empty($fieldSettings['hide_on_valid']) && !empty($settings['status'])) {
            $readAsData = $this->keysReadAsData($fieldSettings);

            foreach ($settings as $key => $value) {
                if (!in_array($key, $readAsData, true) && !empty($value) && is_string($value)) {
                    $settings[$key] = self::REDACTION_MASK;
                }
            }
        }

        $settings = $this->deriveModuleStatus($settingsKey, $settings, $fieldSettings);

        return [
            'status' => true,
            'integration' => $settings,
            'settings'    => $fieldSettings,
        ];
    }

    /**
     * Masking `status` or a `depends_on` target strands the screen.
     *
     * @return array<int, string>
     */
    protected function keysReadAsData($fieldSettings)
    {
        $keys = ['status'];

        foreach ((array) Arr::get($fieldSettings, 'fields', []) as $field) {
            foreach ((array) Arr::get($field, 'dependency', []) as $rule) {
                $dependsOn = Arr::get($rule, 'depends_on');

                if ($dependsOn) {
                    $keys[] = $dependsOn;
                }
            }
        }

        return $keys;
    }

    /**
     * `hide_on_valid: false` means there is no credential to verify, so "active"
     * can only mean the module is on. Elsewhere `status` is the provider's own
     * verdict on its API key and must not be overwritten.
     */
    protected function deriveModuleStatus($settingsKey, $settings, $fieldSettings)
    {
        if (!is_array($settings) || false !== Arr::get($fieldSettings, 'hide_on_valid')) {
            return $settings;
        }

        $moduleKey = $this->moduleKeyFor($settingsKey);

        if ($moduleKey) {
            $settings['status'] = $this->isEnabled($moduleKey);
        }

        return $settings;
    }

    /**
     * Empty unless the module registry tracks this key: Google Maps is also
     * `hide_on_valid: false` but absent from it, so its own status stands.
     */
    protected function moduleKeyFor($settingsKey)
    {
        $modules = get_option('fluentform_global_modules_status');

        if (!is_array($modules)) {
            return '';
        }

        $components = apply_filters_deprecated(
            'fluentform_global_settings_components',
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/global_settings_components',
            'Use fluentform/global_settings_components instead of fluentform_global_settings_components.'
        );
        $components = apply_filters('fluentform/global_settings_components', $components);

        foreach ((array) $components as $key => $component) {
            if (Arr::get($component, 'settings_key') === $settingsKey && array_key_exists($key, $modules)) {
                return $key;
            }
        }

        return '';
    }

    /**
     * Restore credentials posted back as REDACTION_MASK, so re-saving a connected
     * integration ("Verify Connection Again") keeps the live key. Refused when any
     * other field differs from the stored settings.
     *
     * @param string $settingsKey
     * @param mixed  $integration
     * @return mixed
     * @throws Exception When a masked credential comes with changed settings.
     */
    public function unmaskCredentials($settingsKey, $integration)
    {
        if (!is_array($integration) || !in_array(self::REDACTION_MASK, $integration, true)) {
            return $integration;
        }

        // The same read get() masks, deprecated hook included, or a posted mask overwrites the live credential.
        $stored = $this->settings($settingsKey);
        if (!is_array($stored)) {
            return $integration;
        }

        $restoredKeys = [];
        foreach ($integration as $key => $value) {
            if (self::REDACTION_MASK === $value && isset($stored[$key]) && is_string($stored[$key])) {
                $integration[$key] = $stored[$key];
                $restoredKeys[] = $key;
            }
        }

        if (!$restoredKeys) {
            return $integration;
        }

        // A restored secret may only go back to the endpoint it was saved with
        foreach ($integration as $key => $value) {
            if ('status' === $key || in_array($key, $restoredKeys, true)) {
                continue;
            }

            $storedValue = array_key_exists($key, $stored) ? $stored[$key] : null;
            if ($this->comparableValue($value) !== $this->comparableValue($storedValue)) {
                throw new Exception(esc_html__('To change these settings, enter the API key again.', 'fluentform'));
            }
        }

        return $integration;
    }

    /**
     * A setting as the admin form posts it back, so a stored value matches its posted copy.
     *
     * @param mixed $value
     * @return mixed
     */
    private function comparableValue($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'comparableValue'], $value);
        }

        if (true === $value || 'true' === $value) {
            return '1';
        }

        if (false === $value || 'false' === $value || null === $value) {
            return '';
        }

        return is_scalar($value) ? (string) $value : wp_json_encode($value);
    }

    public function isEnabled($integrationKey)
    {
        $globalModules = get_option('fluentform_global_modules_status');
        $isEnabled = $globalModules && isset($globalModules[$integrationKey]) && 'yes' == $globalModules[$integrationKey];

        return apply_filters('fluentform/is_integration_enabled_' . $integrationKey, $isEnabled);
    }

    /**
     * Turn a registered module on or off.
     *
     * @param array $args module_key and module_status (yes|no)
     * @throws Exception
     * @return void
     */
    public function updateModuleStatus($args) {
        $moduleKey = sanitize_text_field(Arr::get($args, 'module_key'));
        $moduleStatus = sanitize_text_field(Arr::get($args, 'module_status'));
        if (!$moduleKey || !in_array($moduleStatus, ['yes', 'no'], true)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output
            throw new Exception(__('Status update failed. Not valid module or status', 'fluentform'));
        }
        $modules = (array) get_option('fluentform_global_modules_status');

        if (!$this->isTogglableModuleKey($moduleKey, $modules)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output
            throw new Exception(__('Status update failed. Not valid module or status', 'fluentform'));
        }

        try {
            $modules[$moduleKey] = $moduleStatus;
            update_option('fluentform_global_modules_status', $modules, 'no');
        } catch (Exception $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not output
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Read from the live registry, never a second list here, so a newly registered add-on stays togglable.
     * Administrators bypass it: this REST request misses add-ons that register only in wp-admin context.
     */
    private function isTogglableModuleKey($moduleKey, array $storedModules)
    {
        if (current_user_can('manage_options') || array_key_exists($moduleKey, $storedModules)) {
            return true;
        }

        return array_key_exists($moduleKey, (array) (new AddOnModule())->getRegisteredAddOns());
    }
}
