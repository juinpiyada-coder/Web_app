<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Registerer\TranslationString;
use FluentForm\Framework\Helpers\ArrayHelper;

/**
 * Builds the Reports screen's localized payload.
 *
 * Carries no report figures deliberately: every number comes from the
 * policy-gated `report/*` routes at runtime, not from page load.
 */
class ReportsPage
{
    /**
     * A route rather than a bare `/reports`, so Back between tabs works.
     */
    public static function initialRoute()
    {
        return '/reports/overview';
    }

    /**
     * @return array
     */
    public static function payload()
    {
        // `false` — cross-form screen; the client-side form picker does not
        // change the page's currency scope, which is the site's.
        return array_merge(Shell::vars(false), [
            'i18n'              => static::i18n(),

            // Shipped by every host because the vue-router instance is shared.

            // Does this SITE take payments — the Payments tab's existence.
            'has_payment'       => static::hasPayment(),

            // May THIS USER read financial aggregates — the separate question
            // ReportPolicy enforces; conflating the two yields a 403-only tab.
            'can_view_payments' => Acl::hasPermission('fluentform_view_payments'),

            'has_pdf'           => static::hasPdf(),
            'pdf_url'           => static::pdfUrl(),

            // Same helpers the legacy handler localized (ReportHandler.php:67-68).
            'payment_methods'   => apply_filters('fluentform/available_payment_methods', []),
        ]);
    }

    /**
     * Read and compared exactly as `ReportHandler.php:55-58` does, so the modern tab
     * appears under the same conditions the legacy tab did.
     *
     * @return bool
     */
    protected static function hasPayment()
    {
        $settings = get_option('__fluentform_payment_module_settings');

        // The option is user-writable, so a malformed value must read as OFF
        // rather than fatal in ArrayHelper.
        if (!is_array($settings)) {
            return false;
        }

        return 'yes' === ArrayHelper::get($settings, 'status');
    }

    /**
     * @return bool
     */
    protected static function hasPdf()
    {
        return defined('FLUENTFORM_PDF_VERSION');
    }

    /**
     * The PDF export endpoint, or '' when the add-on is absent so the button is
     * not rendered at all rather than pointing at a URL that 404s.
     *
     * @return string
     */
    protected static function pdfUrl()
    {
        if (!static::hasPdf() || !Acl::hasPermission('fluentform_entries_viewer')) {
            return '';
        }

        return static::pdfEndpoint();
    }

    /**
     * Ungated endpoint, split out so it stays assertable where the add-on is not
     * installed and `pdfUrl()` therefore always answers ''.
     *
     * @return string
     */
    protected static function pdfEndpoint()
    {
        return add_query_arg([
            'action'                   => 'fluentform_report_download_pdf',
            // The key Acl::verifyNonce() reads (Acl.php:301). Minted here because
            // this screen does not enqueue the legacy bundle that localizes it.
            'fluent_forms_admin_nonce' => wp_create_nonce('fluent_forms_admin_nonce'),
        ], admin_url('admin-ajax.php'));
    }

    /**
     * Generated modern bundle first for coverage, legacy bundles last because their
     * deliberate rewordings of shared keys should win.
     *
     * @return array
     */
    protected static function i18n()
    {
        return array_merge(
            TranslationString::getModernAdminI18n(),
            TranslationString::getReportsI18n(),
            TranslationString::getPaymentsI18n()
        );
    }
}
