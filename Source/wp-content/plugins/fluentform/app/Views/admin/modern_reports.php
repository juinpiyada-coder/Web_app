<?php

defined('ABSPATH') or die;

/**
 * Modern Reports host view. Mirrors admin/reports/index.php minus the legacy mount
 * and `<global-search>` (the modern shell mounts its own).
 *
 * The wrapper divs must stay OUTSIDE the mount: render-hook subscribers scope
 * CSS to them, and the modern scoped reset (admin-app/src/styles/app.css:129-146) would
 * strip their link colour, margins and borders.
 *
 * The dashboard-notices block is reproduced verbatim because Pro and third
 * parties filter it (e.g. licence expiry) and Reports is a frequent screen.
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<div class="ff_form_wrap">
    <div class="ff_form_wrap_area">
        <?php
        do_action('fluentform/before_form_reports_render');
        ?>
        <?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
        <div id="fluentform_modern_mount"></div>
        <?php
        do_action('fluentform/after_form_reports_render');
        ?>
    </div>
</div>
<?php
$notices = apply_filters('fluentform/dashboard_notices', []);

if ($notices) {
    echo '<div class="ff_global_notices">';
    foreach ($notices as $noticeKey => $notice) :
        ?>
        <div class="ff_global_notice ff_notice_<?php
        echo esc_attr($notice['type']); ?>">
            <?php
            echo esc_html($notice['message']); ?>
        </div>
    <?php
    endforeach;
    echo '</div>';
}
