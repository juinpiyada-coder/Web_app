<?php

namespace FluentForm\App\Modules\Payments;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Form;
use FluentForm\App\Models\Submission;
use FluentForm\App\Models\Subscription;
use FluentForm\App\Models\Transaction;
use FluentForm\App\Modules\Form\FormFieldsParser;
use FluentForm\App\Modules\Payments\PaymentMethods\BaseProcessor;
use FluentForm\Database\Migrations\Submissions;
use FluentForm\Framework\Helpers\ArrayHelper;
use FluentForm\App\Modules\Payments\Classes\PaymentManagement;
use FluentForm\App\Modules\Payments\Migrations\Migration;
use FluentForm\App\Services\ModernAdmin\SettingsPage;
use FluentForm\App\Modules\Payments\PaymentMethods\Stripe\ConnectConfig;

class AjaxEndpoints
{
    const SET_UP_METHODS_OPTION = 'fluentform_payment_methods_set_up';

    public function handleEndpoint($route)
    {
        $validRoutes = [
            'enable_payment'               => 'enablePaymentModule',
            'update_global_settings'       => 'updateGlobalSettings',
            'get_payment_method_settings'  => 'getPaymentMethodSettings',
            'save_payment_method_settings' => 'savePaymentMethodSettings',
            'set_payment_method_status'    => 'setPaymentMethodStatus',
            'get_payment_method_states'    => 'getPaymentMethodStates',
            'get_payment_methods'          => 'getPaymentMethods',
            'get_form_settings'            => 'getFormSettings',
            'save_form_settings'           => 'saveFormSettings',
            'update_transaction'           => 'updateTransaction',
            'get_stripe_connect_config'    => 'getStripeConnectConfig',
            'disconnect_stripe_connection' => 'disconnectStripeConnect',
            'get_pages'                    => 'getWpPages',
            'cancel_subscription'          => 'cancelSubscription',
        ];

        if (isset($validRoutes[$route])) {
            $this->{$validRoutes[$route]}();
        } else {
            do_action('fluentform/handle_payment_ajax_endpoint', $route);
        }

        die();
    }

    public function enablePaymentModule()
    {
        $this->upgradeDb();
        // Update settings
        $settings = PaymentHelper::updatePaymentSettings([
            'status' => 'yes',
        ]);
        // send response to reload the page

        wp_send_json_success([
            'message'  => __('Payment Module successfully enabled!', 'fluentform'),
            'settings' => $settings,
            'reload'   => 'yes',
        ]);
    }

    private function upgradeDB()
    {
        global $wpdb;
        $table = $wpdb->prefix . 'fluentform_transactions';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder -- Checking table structure, %1s is for identifier
        $cols = $wpdb->get_col($wpdb->prepare('DESC %1s', $table), 0);

        $isCurrent = $cols && in_array('subscription_id', $cols, true) && in_array('transaction_hash', $cols, true);

        if (!$isCurrent) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder -- Migration, dropping table to recreate, %1s is for identifier
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %1s', $table));
            Migration::migrate();
            // Migrate the database
            Submissions::migrate(true); // Add payment_total
        }
    }

    public function updateGlobalSettings()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in route registration, sanitized in updatePaymentSettings()
        $request = wpFluentForm()->request;
        $settings = wp_unslash($request->get('settings', []));

        $sanitizeMap = [
            'status'   => 'sanitize_text_field',
            'currency' => 'sanitize_text_field',
        ];
        $settings = fluentform_backend_sanitizer($settings, $sanitizeMap);

        // Modern posts the whole settings object, so this is true on every save once
        // payments are on. Migration::migrate() only creates what is missing.
        $enabling = 'yes' === ArrayHelper::get($settings, 'status');

        // Free's activation never creates the payment tables — only the legacy
        // "Enable Payment Module" button did, and modern saves through here instead.
        // Migrate BEFORE persisting, as enablePaymentModule() does, so a failure
        // cannot leave the module advertised as on with nowhere to record a
        // payment. upgradeDb() is NOT reused because it DROPs the table first.
        if ($enabling) {
            global $wpdb;

            Migration::migrate();

            // All three, because Migration::migrate() creates them independently
            // and a partial failure would still satisfy a single-table check.
            foreach (['fluentform_transactions', 'fluentform_order_items', 'fluentform_subscriptions'] as $name) {
                $table = $wpdb->prefix . $name;

                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verifying the migration above actually landed
                if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
                    wp_send_json_error([
                        'message' => __('Payments were not enabled: the payment tables could not be created.', 'fluentform'),
                    ], 500);
                }
            }
        }

        // Update settings
        $settings = PaymentHelper::updatePaymentSettings($settings);

        // send response to reload the page
        wp_send_json_success([
            'message'  => __('Settings successfully updated!', 'fluentform'),
            'settings' => $settings,
            'reload'   => 'yes',
        ]);
    }

    public function getPaymentMethodSettings()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $method = sanitize_text_field($request->get('method', ''));

        $settings = $this->getStoredMethodSettings($method);

        // Admins can read the keys anyway; delegated managers only get the mask
        if (!current_user_can('manage_options')) {
            $settings = $this->maskSecrets($method, $settings);
        }

        wp_send_json_success([
            'settings' => ($settings) ? $settings : false,
        ]);
    }

    /**
     * Replace every non-empty secret with ENCRYPTED_KEY.
     *
     * @param string $method
     * @param mixed  $settings
     * @return mixed
     */
    private function maskSecrets($method, $settings)
    {
        if (!is_array($settings) && !is_object($settings)) {
            return $settings;
        }

        $settings = $this->settingsAsArray($settings);

        foreach ($this->secretSettingFields($method) as $field) {
            if (isset($settings[$field]) && '' !== $settings[$field]) {
                $settings[$field] = 'ENCRYPTED_KEY';
            }
        }

        return $settings;
    }

    /**
     * Gateway settings as the key/value map the settings screen receives.
     * Objects go through their JSON form, so ArrayObject and JsonSerializable keep their fields.
     *
     * @param mixed $settings
     * @return array
     */
    private function settingsAsArray($settings)
    {
        if (is_object($settings)) {
            $settings = json_decode(wp_json_encode($settings), true);
        }

        return is_array($settings) ? $settings : [];
    }

    /**
     * Settings of a payment method as its gateway filter provides them, secrets included.
     *
     * @param string $method
     * @return array|object|false
     */
    private function getStoredMethodSettings($method)
    {
        $paymentSettings = apply_filters_deprecated(
            'fluentform_payment_settings_' . $method,
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_settings_' . $method,
            'Use fluentform/payment_settings_' . $method . ' instead of fluentform_payment_settings_' . $method
        );

        return apply_filters('fluentform/payment_settings_' . $method, $paymentSettings);
    }

    /**
     * Setting keys that hold a gateway secret, sent to non-admins as ENCRYPTED_KEY.
     * Includes every field the gateway declares as a password input or through the filter.
     *
     * @param string $method
     * @return string[]
     */
    private function secretSettingFields($method)
    {
        $fields = [
            'test_secret_key', 'live_secret_key',
            'test_api_secret', 'live_api_secret',
            'test_access_key', 'live_access_key',
            'webhook_signature_key', 'client_token',
        ];

        $declaredMethods = apply_filters_deprecated(
            'fluentformpro_payment_methods_global_settings',
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_methods_global_settings',
            'Use fluentform/payment_methods_global_settings instead of fluentformpro_payment_methods_global_settings.'
        );
        $declaredMethods = apply_filters('fluentform/payment_methods_global_settings', $declaredMethods);

        foreach ((array) ArrayHelper::get($declaredMethods, $method . '.fields', []) as $field) {
            if ('password' === ArrayHelper::get($field, 'data_type') && ArrayHelper::get($field, 'settings_key')) {
                $fields[] = $field['settings_key'];
            }
        }

        /**
         * Setting keys a payment method stores secrets in, masked for non-admins and restored on save.
         *
         * @param string[] $fields
         * @param string   $method
         */
        $fields = apply_filters('fluentform/payment_method_secret_fields', $fields, $method);

        return array_unique((array) $fields);
    }

    /**
     * Swap the ENCRYPTED_KEY a non-admin sent back in a secret field for the stored secret.
     * When the gateway's settings filter is not registered (add-on deactivated), its
     * fields are unknown, so any masked field is restored from the stored option.
     *
     * @param string $method
     * @param array  $settings
     * @return array
     */
    private function restoreMaskedSecrets($method, $settings)
    {
        if (!in_array('ENCRYPTED_KEY', $settings, true)) {
            return $settings;
        }

        $isRegistered = has_filter('fluentform/payment_settings_' . $method)
            || has_filter('fluentform_payment_settings_' . $method);

        if ($isRegistered) {
            $storedSettings = $this->getStoredMethodSettings($method);
            $secretFields = $this->secretSettingFields($method);
        } else {
            $storedSettings = get_option('fluentform_payment_settings_' . $method, []);
            $secretFields = array_keys($settings);
        }
        $storedSettings = $this->settingsAsArray($storedSettings);

        foreach ($secretFields as $field) {
            if (isset($settings[$field]) && 'ENCRYPTED_KEY' === $settings[$field]) {
                $settings[$field] = ArrayHelper::get($storedSettings, $field, '');
            }
        }

        return $settings;
    }

    /**
     * Switch one gateway on or off, without the client sending its settings.
     *
     * The methods list used to do this as a read-modify-write: GET the whole
     * `fluentform_payment_settings_<method>` option, change `is_active`, POST
     * the entire object back. That option holds API keys and gateway
     * configuration, so anything written between the two requests — by another
     * tab, or another administrator — was overwritten by the stale snapshot. A
     * routine status toggle could silently revert a colleague's key change.
     *
     * Reading and writing inside ONE request narrows that window from seconds
     * to microseconds. It does not close it — nothing in the options API is
     * atomic — and a compare-and-swap was tried here to close it properly. It
     * was reverted: the swap re-ran the gateway save filters once per attempt
     * (two outbound Stripe calls each), its create path used add_option(),
     * which overwrites rather than failing, its comparand was matched under a
     * case-insensitive collation, and the direct UPDATE bypassed
     * `updated_option`, which WPML subscribes to. Two live save filters also
     * write the option from inside the callback, so the first attempt always
     * lost. It removed microseconds of risk and added four defects.
     *
     * @return void
     */
    public function setPaymentMethodStatus()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $method = sanitize_text_field($request->get('method', ''));

        if (!$method) {
            wp_send_json_error([
                'message' => __('No payment method was named.', 'fluentform'),
            ], 423);
        }

        // Only the exact string enables. A boolean posted by a client encodes
        // as "true", and treating that as truthy is how a gateway gets switched
        // on by a value the rest of the stack never matches against 'yes'.
        $isActive = 'yes' === sanitize_text_field($request->get('is_active', '')) ? 'yes' : 'no';

        // ENABLING is a claim that the gateway is ready to take money, and each
        // handler's validator is what checks that — RazorPayHandler wants
        // test_api_key, StripeHandler wants the active mode's pair. This route
        // was added so the toggle stops round-tripping a whole settings object
        // it never read, and it must not take the validation out with it: a
        // gateway switched on with no credentials does not fail here, it fails
        // at somebody's checkout.
        $errors = static::paymentMethodUnavailableErrors($method, $isActive);

        if (!$errors) {
            $errors = static::paymentMethodStatusErrors($method, $isActive);
        }

        if ($errors) {
            wp_send_json_error([
                'message' => __('Failed to save settings', 'fluentform'),
                'errors'  => $errors,
            ], 423);
        }

        static::applyPaymentMethodStatus($method, $isActive);

        wp_send_json_success([
            'message'   => __('Settings successfully updated', 'fluentform'),
            'is_active' => $isActive,
        ]);
    }

    /**
     * What the gateway's own validator says about the settings this status
     * change would produce.
     *
     * Split from the response because `wp_send_json_*` ends in `die()`, which
     * takes the test runner with it.
     *
     * @param string $method
     * @param string $isActive 'yes' or 'no'
     * @return array Validation errors, empty when the change is allowed.
     */
    /**
     * Refuses switching on a gateway whose handler is not loaded: payments are off, or it needs Pro.
     * Without a handler its validator never runs, so empty credentials would pass.
     *
     * @param string $method
     * @param string $isActive 'yes' or 'no'
     * @return array Errors, empty when the change is allowed.
     */
    public static function paymentMethodUnavailableErrors($method, $isActive)
    {
        if ('yes' !== $isActive) {
            return [];
        }

        if ('yes' !== ArrayHelper::get(PaymentHelper::getPaymentSettings(), 'status')) {
            return [
                'payments' => __('Turn on payments before switching on a payment method.', 'fluentform'),
            ];
        }

        if (!static::paymentMethodAvailable($method)) {
            return [
                'method' => __('This payment method is not available on this site.', 'fluentform'),
            ];
        }

        return [];
    }

    /**
     * Whether the gateway's handler is loaded on this request.
     *
     * @param string $method
     * @return bool
     */
    public static function paymentMethodAvailable($method)
    {
        return has_filter('fluentform/payment_settings_' . $method) || has_filter('fluentform_payment_settings_' . $method);
    }

    public static function paymentMethodStatusErrors($method, $isActive)
    {
        // Disabling is never refused. Most handlers return early on
        // `is_active == 'no'` themselves, but one that does not would make its
        // gateway impossible to switch OFF — worse than one switched on by
        // mistake, and unrecoverable from this screen.
        if ('yes' !== $isActive) {
            return [];
        }

        $settings = self::paymentMethodSettingsForWrite($method);
        $settings['is_active'] = 'yes';

        return static::paymentMethodValidationErrors($method, $settings);
    }

    /**
     * The gateway's own validator on these settings, deprecated filter name first.
     *
     * Anything registered only on the underscore-style name is still a supported
     * subscriber; running just the slash-style filter let one route accept what
     * another refused.
     *
     * @param string $method
     * @param array  $settings
     * @return array Validation errors, empty when the gateway accepts them.
     */
    public static function paymentMethodValidationErrors($method, $settings)
    {
        $errors = apply_filters_deprecated(
            'fluentform_payment_method_settings_validation_' . $method,
            [
                [],
                $settings,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_method_settings_validation_' . $method,
            'Use fluentform/payment_method_settings_validation_' . $method . ' instead of fluentform_payment_method_settings_validation_' . $method
        );

        $errors = apply_filters(
            'fluentform/payment_method_settings_validation_' . $method,
            $errors,
            $settings
        );

        return is_array($errors) ? $errors : [];
    }

    /**
     * Whether the gateway's validator would accept these settings switched on.
     *
     * @param string $method
     * @param array  $settings
     * @return bool
     */
    public static function isPaymentMethodConfigured($method, $settings)
    {
        $settings = is_array($settings) ? $settings : [];
        $settings['is_active'] = 'yes';

        return !static::paymentMethodValidationErrors($method, $settings);
    }

    /**
     * What the Payment Methods list shows for one gateway. No credentials leave the server.
     *
     * @param string $method
     * @return array{enabled: bool, mode: string, configured: bool, available: bool}
     */
    public static function paymentMethodState($method)
    {
        $settings = self::paymentMethodSettingsForWrite($method);

        return [
            'enabled'    => 'yes' === ArrayHelper::get($settings, 'is_active'),
            'mode'       => sanitize_text_field((string) ArrayHelper::get($settings, 'payment_mode', '')),
            'configured' => static::isPaymentMethodConfigured($method, $settings),
            'available'  => static::paymentMethodAvailable($method),
        ];
    }

    /**
     * The payment vars the settings screen loads with, read again on a new request.
     * Gateways register only on a request after payments are turned on, so the screen asks for them here.
     *
     * @return void
     */
    public function getPaymentMethods()
    {
        wp_send_json_success([
            'payment_vars' => SettingsPage::paymentVars(),
        ]);
    }

    public function getPaymentMethodStates()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $methods = $request->get('methods', []);
        $states = [];

        foreach ((array) $methods as $method) {
            $method = sanitize_text_field((string) $method);

            if ($method) {
                $states[$method] = static::paymentMethodState($method);
            }
        }

        wp_send_json_success(['states' => $states]);
    }

    /**
     * Status for a save from a Manage screen, which has no enable control of its own.
     *
     * The stored status is kept, so a stale flag on the screen cannot switch the
     * gateway off. The one exception is the save that completes the gateway's
     * first setup ever. That save switches it on.
     *
     * @param string $method
     * @param array  $settings Posted settings.
     * @return array{0: array, 1: bool} The settings to validate and write, and whether this save switched the gateway on.
     */
    public static function applyManageScreenStatus($method, $settings)
    {
        $stored = self::paymentMethodSettingsForWrite($method);
        $settings['is_active'] = 'yes' === ArrayHelper::get($stored, 'is_active') ? 'yes' : 'no';

        if (static::wasSetUpBefore($method, $stored)) {
            static::rememberSetUp($method);

            return [$settings, false];
        }

        $completesSetup = static::isPaymentMethodConfigured($method, $settings);

        if ($completesSetup) {
            $settings['is_active'] = 'yes';
        }

        return [$settings, $completesSetup];
    }

    /**
     * Whether the gateway finished a setup before: recorded, switched on, or set up now.
     *
     * A set-up gateway can drop back to "needs setup" (a new mode saved without
     * its keys), so the stored settings alone cannot tell a first setup apart.
     *
     * @param string $method
     * @param array  $stored The gateway's current settings.
     * @return bool
     */
    public static function wasSetUpBefore($method, $stored)
    {
        if (in_array($method, self::setUpPaymentMethods(), true)) {
            return true;
        }

        return 'yes' === ArrayHelper::get($stored, 'is_active')
            || static::isPaymentMethodConfigured($method, $stored);
    }

    /**
     * Record that the gateway has been set up, so no later save switches it on by itself.
     *
     * @param string $method
     * @return void
     */
    public static function rememberSetUp($method)
    {
        $methods = self::setUpPaymentMethods();

        if (in_array($method, $methods, true)) {
            return;
        }

        $methods[] = $method;

        update_option(static::SET_UP_METHODS_OPTION, $methods, 'no');
    }

    /**
     * Gateways recorded as set up.
     *
     * @return string[]
     */
    private static function setUpPaymentMethods()
    {
        $methods = get_option(static::SET_UP_METHODS_OPTION, []);

        return is_array($methods) ? $methods : [];
    }

    /**
     * Switch one gateway on or off without the client sending its settings.
     *
     * @param string $method
     * @param string $isActive 'yes' or 'no'
     * @return array The settings as written.
     */
    public static function applyPaymentMethodStatus($method, $isActive)
    {
        $settings = self::paymentMethodSettingsForWrite($method);

        $settings['is_active'] = 'yes' === $isActive ? 'yes' : 'no';

        $settings = self::runPaymentSaveFilters($method, $settings);

        update_option(self::paymentOptionName($method), $settings, 'yes');

        if ('yes' === $isActive) {
            static::rememberSetUp($method);
        }

        return $settings;
    }

    /**
     * A gateway's settings in the shape its SAVE filters expect.
     *
     * Read through `fluentform/payment_settings_<method>` — the same filter
     * `getPaymentMethodSettings()` serves the settings screen from — and not
     * straight out of the option row.
     *
     * The distinction destroys credentials if you get it wrong. Every save
     * filter is written against what the settings SCREEN posts, where a secret
     * arrives as the mask the read filter substituted for it; Stripe's is the
     * literal 'ENCRYPTED_KEY' (StripeHandler.php:21-34), and
     * `sanitizeGlobalSettings()` restores the stored key only on exactly that
     * string (:237-243). Hand it the option row instead and it sees `v2:…`
     * ciphertext, which matches no mask, so `StripeSettings::encryptKeys()`
     * encrypts an already-encrypted value — and `PaymentHelper::encryptKey()`
     * has no idempotence guard (:1124-1147). One click on the enable switch
     * then wrote doubly-encrypted secrets behind a success toast, every charge
     * failed at the gateway, and the read endpoint returns the mask so it could
     * not even be seen, let alone undone, from this screen.
     *
     * Falls back to the stored row when a gateway publishes no read filter:
     * such a gateway stores no masked values either, so there is nothing to
     * mismatch — and writing the empty array would erase it.
     *
     * @param string $method
     * @return array
     */
    private static function paymentMethodSettingsForWrite($method)
    {
        $filtered = apply_filters_deprecated(
            'fluentform_payment_settings_' . $method,
            [
                [],
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_settings_' . $method,
            'Use fluentform/payment_settings_' . $method . ' instead of fluentform_payment_settings_' . $method
        );

        $filtered = apply_filters('fluentform/payment_settings_' . $method, $filtered);

        if (is_array($filtered) && $filtered) {
            return $filtered;
        }

        $stored = get_option(self::paymentOptionName($method), []);

        return is_array($stored) ? $stored : [];
    }

    /**
     * Option name holding a gateway's settings.
     *
     * @param string $method
     * @return string
     */
    private static function paymentOptionName($method)
    {
        return 'fluentform_payment_settings_' . $method;
    }

    /**
     * The gateway's own save filters, deprecated name first.
     *
     * Stripe restores masked secrets and encrypts keys through this hook, so every
     * write path has to run it. The underscore-style name is still a supported subscriber.
     *
     * @param string $method
     * @param array  $settings
     * @return array
     */
    private static function runPaymentSaveFilters($method, $settings)
    {
        $settings = apply_filters_deprecated(
            'fluentform_payment_method_settings_save_' . $method,
            [
                $settings,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_method_settings_save_' . $method,
            'Use fluentform/payment_method_settings_save_' . $method . ' instead of fluentform_payment_method_settings_save_' . $method
        );

        $settings = apply_filters('fluentform/payment_method_settings_save_' . $method, $settings);

        return is_array($settings) ? $settings : [];
    }

    public function savePaymentMethodSettings()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $method = sanitize_text_field($request->get('method', ''));
        $settings = wp_unslash($request->get('settings', []));

        $sanitizeMap = [
            'status' => 'sanitize_text_field',
        ];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in route registration, sanitized in validation filter
        $settings = fluentform_backend_sanitizer($settings, $sanitizeMap);

        // Stripe restores its own masked keys in its save filter
        if ('stripe' !== $method && is_array($settings)) {
            $settings = $this->restoreMaskedSecrets($method, $settings);
        }

        $autoEnabled = false;

        if ('1' === (string) $request->get('manage_screen', '')) {
            list($settings, $autoEnabled) = static::applyManageScreenStatus($method, $settings);
        }

        $unavailable = static::paymentMethodUnavailableErrors($method, (string) ArrayHelper::get($settings, 'is_active', ''));

        if ($unavailable) {
            wp_send_json_error([
                'message' => __('Failed to save settings', 'fluentform'),
                'errors'  => $unavailable,
            ], 423);
        }

        $settingsValidation = apply_filters_deprecated(
            'fluentform_payment_method_settings_validation_' . $method,
            [
                [],
                $settings,
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/payment_method_settings_validation_' . $method,
            'Use fluentform/payment_method_settings_validation_' . $method . ' instead of fluentform_payment_method_settings_validation_' . $method
        );

        $validationErrors = apply_filters('fluentform/payment_method_settings_validation_' . $method, $settingsValidation, $settings);

        if ($validationErrors) {
            wp_send_json_error([
                'message' => __('Failed to save settings', 'fluentform'),
                'errors'  => $validationErrors,
            ], 423);
        }

        // The POSTED object, written whole — deliberately not merged onto the
        // stored row. A merge looks safer and is not: validation above runs on
        // `$settings`, so a client that simply omits `is_active` takes
        // StripeHandler::validateSettings()'s `is_active != 'yes'` early return
        // (:150), skips validation entirely, and then has `is_active => 'yes'`
        // merged back in from storage — an active gateway with credentials
        // nobody checked. Validating one object and writing another is the
        // divergence; writing exactly what was validated is the fix.
        $settings = self::runPaymentSaveFilters($method, $settings);

        update_option(self::paymentOptionName($method), $settings, 'yes');

        if ('yes' === ArrayHelper::get($settings, 'is_active')) {
            static::rememberSetUp($method);
        }

        wp_send_json_success([
            'message'      => __('Settings successfully updated', 'fluentform'),
            'auto_enabled' => $autoEnabled,
        ]);
    }

    public function getFormSettings()
    {
        $request = wpFluentForm()->request;
        $formId = intval($request->get('form_id', 0));
        $settings = PaymentHelper::getFormSettings($formId, 'admin');
        $form = Form::find($formId);
        $addressFields = array_values(FormFieldsParser::getAddressFields($form));

        $paymentSettings = [
            'settings'        => $settings,
            'currencies'      => PaymentHelper::getCurrencies(),
            'payment_methods' => PaymentHelper::getFormPaymentMethods($formId),
            'addressFields'   => array_filter($addressFields),
        ];

        $paymentSettings = apply_filters('fluentform/form_payment_settings', $paymentSettings, $formId);

        wp_send_json_success($paymentSettings, 200);
    }

    public function saveFormSettings()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in route registration, sanitized in setFormMeta()
        $formId = intval($request->get('form_id', 0));
        $settings = wp_unslash($request->get('settings', []));

        $sanitizeMap = [
            'enabled'  => 'rest_sanitize_boolean',
            'currency' => 'sanitize_text_field',
        ];
        $settings = fluentform_backend_sanitizer($settings, $sanitizeMap);

        Helper::setFormMeta($formId, '_payment_settings', $settings);

        wp_send_json_success([
            'message' => __('Settings successfully saved', 'fluentform'),
        ], 200);
    }

    public function updateTransaction()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Nonce verified in route registration, data sanitized below
        $request = wpFluentForm()->request;
        $transactionData = $request->get('transaction', []);
        if (is_array($transactionData)) {
            $transactionData['id'] = intval(ArrayHelper::get($transactionData, 'id'));
            $transactionData['status'] = sanitize_text_field(ArrayHelper::get($transactionData, 'status'));
            $transactionData['payer_name'] = sanitize_text_field(ArrayHelper::get($transactionData, 'payer_name'));
            $transactionData['payer_email'] = sanitize_email(ArrayHelper::get($transactionData, 'payer_email'));
            $transactionData['charge_id'] = sanitize_text_field(ArrayHelper::get($transactionData, 'charge_id'));
            $transactionData['refund_amount'] = floatval(ArrayHelper::get($transactionData, 'refund_amount'));
            $transactionData['refund_note'] = sanitize_text_field(ArrayHelper::get($transactionData, 'refund_note'));
            $transactionData['should_run_actions'] = sanitize_text_field(ArrayHelper::get($transactionData, 'should_run_actions'));

            // Handle billing_address and shipping_address
            if (isset($transactionData['billing_address'])) {
                $transactionData['billing_address'] = is_array($transactionData['billing_address'])
                    ? array_map('sanitize_text_field', $transactionData['billing_address'])
                    : sanitize_text_field($transactionData['billing_address']);
            }
            if (isset($transactionData['shipping_address'])) {
                $transactionData['shipping_address'] = is_array($transactionData['shipping_address'])
                    ? array_map('sanitize_text_field', $transactionData['shipping_address'])
                    : sanitize_text_field($transactionData['shipping_address']);
            }
        }

        // Sanitize subscription_id separately
        $subscriptionId = intval($request->get('subscription_id', 0));

        $transactionId = $transactionData['id'];
        $oldTransaction = Transaction::find($transactionId);

        if (!$oldTransaction) {
            wp_send_json_error(['message' => __('Transaction not found.', 'fluentform')], 404);
        }

        $changingStatus = (string) $oldTransaction->status !== (string) $transactionData['status'];

        // Only a *changed* status is validated; a row may already hold one this build does not
        // register, e.g. Pro's 'requires_review', and editing other fields must not be blocked.
        if ($changingStatus && !isset(PaymentHelper::getPaymentStatuses()[$transactionData['status']])) {
            wp_send_json_error(['message' => __('Invalid payment status.', 'fluentform')], 422);
        }

        $updateData = ArrayHelper::only($transactionData, [
            'payer_name',
            'payer_email',
            'billing_address',
            'shipping_address',
            'charge_id',
            'status',
        ]);

        $updateData['updated_at'] = current_time('mysql');

        Transaction::where('id', $transactionId)->update($updateData);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        if ($subscriptionId) {
            // Bind to the transaction's submission; submission_id comes from the row, not the request.
            $existingSubscription = Subscription::where('id', $subscriptionId)
                ->where('submission_id', $oldTransaction->submission_id)
                ->first();

            $changedStatus = ArrayHelper::get($transactionData, 'status');

            // Only mirror real subscription statuses; 'paid' here would block cancellation forever.
            $isMappable = $existingSubscription
                && isset(PaymentHelper::getSubscriptionStatuses()[$changedStatus])
                && (string) $existingSubscription->status !== (string) $changedStatus;

            if ($isMappable) {
                Subscription::where('id', $subscriptionId)
                    ->update([
                        'status' => $changedStatus,
                        'updated_at' => current_time('mysql'),
                    ]);
            }
        }

        $newStatus = $transactionData['status'];

        // No need abstract method, only need defined method, empty implementation
        $baseProcessor = new class() extends BaseProcessor {
            public function handlePaymentAction($submissionId, $submissionData, $form, $methodSettings, $hasSubscriptions, $totalPayable) {
            }
        };

        if (
            ($changingStatus && ('refunded' === $newStatus || 'partially-refunded' === $newStatus)) ||
            ('partially-refunded' === $newStatus && ArrayHelper::get($transactionData, 'refund_amount'))
        ) {
            $refundAmount = 0;
            $refundNote = 'Refunded by Admin';

            if ('refunded' === $newStatus) {
                // Handle refund here
                $refundAmount = $oldTransaction->payment_total;
            } elseif ('partially-refunded' === $newStatus) {
                $refundAmount = ArrayHelper::get($transactionData, 'refund_amount') * 100;
                $postedNote = ArrayHelper::get($transactionData, 'refund_note');

                if ($postedNote) {
                    $refundNote = $postedNote;
                }
            }

            if ($refundAmount) {
                $baseProcessor->setSubmissionId($oldTransaction->submission_id);

                $submission = $baseProcessor->getSubmission();
                $baseProcessor->refund($refundAmount, $oldTransaction, $submission, $oldTransaction->payment_method, 'refund_' . time(), $refundNote);

                // refund() derives the real status from the refunded total: an amount covering
                // the whole charge is a full refund, whatever status was requested.
                $newStatus = Transaction::find($transactionId)->status;
            }

        }

        if ($changingStatus) {

            if ('paid' === $newStatus || 'pending' === $newStatus || 'processing' === $newStatus) {
                // Delete All Refunds, recording them first
                $this->recordAndRemoveRefundLedger($oldTransaction, $newStatus);
            }

            $baseProcessor->setSubmissionId($oldTransaction->submission_id);
            $baseProcessor->changeSubmissionPaymentStatus($newStatus);
            $baseProcessor->changeTransactionStatus($transactionId, $newStatus);
            $baseProcessor->recalculatePaidTotal();
        }

        $shouldRunActions = ArrayHelper::get($transactionData, 'should_run_actions', 'no');

        if (
            $changingStatus &&
            'paid' === $newStatus &&
            'yes' === $shouldRunActions
        ) {
            do_action(
                'fluentform/run_actions_after_update_transaction_as_paid',
                $newStatus,
                $oldTransaction
            );
        }

        wp_send_json_success([
            'message' => __('Successfully updated data', 'fluentform'),
        ], 200);
    }

    /**
     * The record is the compensating control for an irreversible delete, so if it cannot be written the rows must survive.
     */
    private function recordAndRemoveRefundLedger($oldTransaction, $newStatus)
    {
        $refunds = Transaction::bySubmission($oldTransaction->submission_id)->refunds()->get();

        if (!count($refunds)) {
            return;
        }

        $ids = [];
        $total = 0;
        $records = [];

        foreach ($refunds as $refund) {
            $ids[] = $refund->id;
            $total += $refund->payment_total;
            $records[] = '#' . $refund->id . ' (' . PaymentHelper::formatMoney($refund->payment_total, $refund->currency) . ')';
        }

        $description = sprintf(
            /* translators: 1: previous status, 2: new status, 3: number of refund records, 4: formatted total, 5: the deleted records */
            __(
                'Payment status changed from %1$s to %2$s, which removed %3$d refund record(s) totalling %4$s: %5$s',
                'fluentform'
            ),
            $oldTransaction->status,
            $newStatus,
            count($refunds),
            PaymentHelper::formatMoney($total, $oldTransaction->currency),
            implode(', ', $records)
        );

        // Record first: if this write fails the rows are still here to try again.
        do_action('fluentform/log_data', [
            'parent_source_id' => $oldTransaction->form_id,
            'source_type'      => 'submission_item',
            'source_id'        => $oldTransaction->submission_id,
            'component'        => 'Payment',
            'status'           => 'info',
            'title'            => __('Refund records deleted', 'fluentform'),
            'description'      => $description,
        ]);

        // Only the rows just recorded, so a refund added meanwhile is not destroyed unrecorded.
        Transaction::whereIn('id', $ids)->delete();
    }

    public function getStripeConnectConfig()
    {
        wp_send_json_success(ConnectConfig::getConnectConfig());
    }

    public function disconnectStripeConnect()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $attributes = $request->all();

        $sanitizeMap = [
            'mode' => 'sanitize_text_field',
        ];
        $attributes = fluentform_backend_sanitizer($attributes, $sanitizeMap);

        return ConnectConfig::disconnect($attributes, true);
    }

    public function getWpPages()
    {
        $pages = wpFluent()->table('posts')
            ->select(['ID', 'post_title'])
            ->where('post_status', 'publish')
            ->where('post_type', 'page')
            ->orderBy('ID', 'ASC')
            ->get();

        wp_send_json_success([
            'pages' => $pages,
        ]);
    }

    public function cancelSubscription()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $request = wpFluentForm()->request;
        $attributes = $request->all();

        $sanitizeMap = [
            'subscription_id' => 'intval',
            'transaction_id' => 'intval',
            'submission_id' => 'intval',
        ];
        $attributes = fluentform_backend_sanitizer($attributes, $sanitizeMap);

        $subscriptionId = ArrayHelper::get($attributes, 'subscription_id');

        $subscription = fluentFormApi('submissions')->getSubscription($subscriptionId);

        if (!$subscription) {
            wp_send_json_error([
                'message' => __('Subscription could not be found', 'fluentform'),
            ], 423);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified in route registration
        $transactionId = ArrayHelper::get($attributes, 'transaction_id', 0);

        // SECURITY (FINDING-29): bind the cancelled records to the AUTHORIZED SUBSCRIPTION itself,
        // not merely its form. The submission is derived from the subscription (not the request), and
        // the transaction must belong to that submission AND this subscription — so a per-form
        // payment manager cannot flip an unrelated subscription's transaction/submission from the
        // same form to cancelled. subscription_id is null on some legacy rows, so it is matched with
        // a null-safe fallback while submission_id (1:1 with the subscription) does the hard binding.
        $subscriptionSubmissionId = (int) $subscription->submission_id;

        $subscriptionTxnScope = function ($query) use ($subscription, $subscriptionSubmissionId) {
            return $query
                ->where('submission_id', $subscriptionSubmissionId)
                ->where(function ($q) use ($subscription) {
                    $q->where('subscription_id', $subscription->id)
                        ->orWhereNull('subscription_id')
                        ->orWhere('subscription_id', 0);
                });
        };

        // FINDING-29 + review #243: derive the subscription's OWN transaction from the authorized
        // scope. Prefer the request's transaction_id only when it resolves inside that scope; the id
        // is optional in the admin UI, so a missing/stale/mismatched value must not leave the local
        // transaction active while the submission and gateway are cancelled — fall back to the
        // subscription's transaction.
        $oldTransaction = $subscriptionTxnScope(
            $transactionId ? Transaction::where('id', $transactionId) : Transaction::query()
        )->first();

        if (!$oldTransaction) {
            $oldTransaction = $subscriptionTxnScope(Transaction::query())->first();
        }

        $oldSubmission = Submission::where('id', $subscriptionSubmissionId)->first();

        // CORRECTNESS (review #243): cancel at the gateway FIRST — it holds the authoritative state.
        // Only touch local records after it confirms, so a gateway failure never leaves us showing
        // "cancelled" locally while the subscription keeps charging.
        $response = (new PaymentManagement())->cancelSubscription($subscription);

        if (is_wp_error($response)) {
            wp_send_json_error([
                'message' => $response->get_error_code() . ' - ' . $response->get_error_message(),
            ], 423);
        }

        // Gateway cancelled: reconcile each local record independently (so a partially-cancelled
        // state is completed rather than skipped) and atomically. The transaction stays scoped to
        // this subscription (FINDING-29), so an unrelated same-form transaction cannot be flipped.
        $now = current_time('mysql');
        wpFluent()->transaction(function () use ($subscriptionTxnScope, $subscriptionSubmissionId, $oldTransaction, $oldSubmission, $now) {
            if ($oldTransaction && 'cancelled' !== $oldTransaction->status) {
                $subscriptionTxnScope(Transaction::where('id', $oldTransaction->id))
                    ->update([
                        'status'     => 'cancelled',
                        'updated_at' => $now,
                    ]);
            }

            if ($oldSubmission && 'cancelled' !== $oldSubmission->payment_status) {
                Submission::where('id', $subscriptionSubmissionId)
                    ->update([
                        'payment_status' => 'cancelled',
                        'updated_at'     => $now,
                    ]);
            }
        });

        wp_send_json_success([
            'message' => $response,
        ]);
    }
}
