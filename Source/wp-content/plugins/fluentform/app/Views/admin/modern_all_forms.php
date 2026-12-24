<?php

defined('ABSPATH') or die;

/**
 * Modern host view for the all-forms list.
 *
 * Mirrors admin/all_forms.php minus the legacy mount and `<global-search>`
 * (the modern shell renders its own). The wrapper divs stay OUTSIDE the mount:
 * render-hook subscribers scope CSS to them, and the modern scoped reset
 * (admin-app/src/styles/app.css) would strip their link colour, margins and borders.
 *
 * Both the deprecated and current render hooks fire exactly as the legacy view
 * fires them — third parties inject notices here, and a re-skin must not cut
 * them out.
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<div class="ff_form_wrap">
    <div class="ff_form_wrap_area">
        <?php
        do_action_deprecated(
            'fluentform_before_all_forms_render',
            [
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/before_all_forms_render',
            'Use fluentform/before_all_forms_render instead of fluentform_before_all_forms_render.'
        );
        do_action('fluentform/before_all_forms_render');
        ?>
        <?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
        <div id="fluentform_modern_mount"></div>
        <?php
        do_action_deprecated(
            'fluentform_after_all_forms_render',
            [
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/after_all_forms_render',
            'Use fluentform/after_all_forms_render instead of fluentform_after_all_forms_render.'
        );
        do_action('fluentform/after_all_forms_render');
        ?>
    </div>
</div>
<?php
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
