<?php

defined('ABSPATH') or die;

/**
 * Modern Entries host view.
 *
 * `fluentform/global_menu` FIRES here, minus one subscriber. This view used to
 * skip the hook entirely to avoid painting a second navigation bar beside the
 * modern <AppNav> — but the hook is not navigation-only. It also carries notices at
 * priority 99 (MigrationNotice, CaptchaKeyNotice, StripeKeyNotice, ReviewQuery,
 * Pro's licence notices), the scheduled-actions migration, two cron
 * registrations, and any third-party subscriber. On a site whose admin only
 * visits this screen, none of that ever ran.
 *
 * ModernAdmin::fireGlobalMenu() keeps every subscriber; only the nav renderer skips drawing.
 * The legacy view fires the hook in the same position (all_entries.php:6-13).
 *
 * The two entries-specific render hooks DO still fire — third parties use them
 * to inject notices, and dropping them would be a silent contract break for a
 * page that merely changed its skin.
 *
 * fluentform/dashboard_notices also fires here now (Pro's license-renewal
 * banner depends on it); the legacy view fired it but this one never had it.
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();

do_action_deprecated(
    'fluentform_before_all_entries_render',
    [],
    FLUENTFORM_FRAMEWORK_UPGRADE,
    'fluentform/before_all_entries_render',
    'Use fluentform/before_all_entries_render instead of fluentform_before_all_entries_render.'
);
do_action('fluentform/before_all_entries_render');
?>
<?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
<div id="fluentform_modern_mount"></div>
<?php
do_action_deprecated(
    'fluentform_after_all_entries_render',
    [],
    FLUENTFORM_FRAMEWORK_UPGRADE,
    'fluentform/after_all_entries_render',
    'Use fluentform/after_all_entries_render instead of fluentform_after_all_entries_render.'
);
do_action('fluentform/after_all_entries_render');

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable
$dashboard_notices = apply_filters_deprecated(
    'fluentform_dashboard_notices',
    [
        []
    ],
    FLUENTFORM_FRAMEWORK_UPGRADE,
    'fluentform/dashboard_notices',
    'Use fluentform/dashboard_notices instead of fluentform_dashboard_notices.'
);
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable
$notices = apply_filters('fluentform/dashboard_notices', $dashboard_notices);

if ($notices) {
    echo '<div class="ff_global_notices">';
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables in foreach loop
    foreach ($notices as $noticeKey => $notice) :
        ?>
        <div class="ff_global_notice ff_notice_<?php echo esc_attr($notice['type']); ?>">
            <?php echo wp_kses_post($notice['message']); ?>
        </div>
    <?php
    endforeach;
    echo '</div>';
}
