<?php

defined('ABSPATH') or die;

/**
 * Modern Tools (Transfer) host view.
 *
 * Four wrapper actions plus their deprecated `export_import` aliases all fire
 * here, at render time, in legacy order and inside the legacy containers.
 *
 * Those container divs are ancestry, not decoration: subscribers scope CSS to
 * `.ff_tools_wrap`, `.ff_admin_menu_wrapper` and `.ff_admin_menu_container`,
 * and they must stay OUTSIDE `#fluentform_modern` or the scoped reset
 * (admin-app/src/styles/app.css:129-146) strips their link colour, margins and
 * borders. NOT reproduced: `#ff_transfer_app` (the legacy mount id, kept
 * distinct so render tests can tell the two apps apart), the sidebar markup,
 * `#global-overlay` and `<global-search>`.
 *
 * `fluentform/global_menu` fires minus the nav renderer — the hook also carries
 * priority-99 notices, the scheduled-actions migration and two cron
 * registrations. MigrationNotice matters most here: it suppresses itself on
 * this page (MigrationNotice.php:23) and links back to `#migrator` (:85).
 *
 * One deviation from legacy order: legacy fires `global_menu` before
 * `.ff_form_wrap` so its output lands under the nav. Here the nav is a
 * component inside `#fluentform_modern` and this markup must stay outside it, so
 * "after the nav" and "outside the scoped reset" cannot both hold until AppNav
 * is lifted out of the shared shell (tasks.md 4.2).
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<div class="ff_form_wrap ff_tools_wrap">
    <div class="ff_form_wrap_area">
        <div class="ff_admin_menu_wrapper ff_layout_section">
            <?php
            do_action_deprecated(
                'fluentform_before_export_import_wrapper',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/before_tools_wrapper',
                'Use fluentform/before_tools_wrapper instead of fluentform_before_export_import_wrapper.'
            );
            do_action('fluentform/before_tools_wrapper');
            ?>
            <div class="ff_admin_menu_container ff_layout_section_container">
                <?php
                do_action_deprecated(
                    'fluentform_before_export_import_container',
                    [],
                    FLUENTFORM_FRAMEWORK_UPGRADE,
                    'fluentform/before_tools_container',
                    'Use fluentform/before_tools_container instead of fluentform_before_export_import_container.'
                );
                do_action('fluentform/before_tools_container');
                ?>
                <?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
                <div id="fluentform_modern_mount"></div>
                <?php
                do_action_deprecated(
                    'fluentform_after_export_import_container',
                    [],
                    FLUENTFORM_FRAMEWORK_UPGRADE,
                    'fluentform/after_tools_container',
                    'Use fluentform/after_tools_container instead of fluentform_after_export_import_container.'
                );
                do_action('fluentform/after_tools_container');
                ?>
            </div>
            <?php
            do_action_deprecated(
                'fluentform_after_export_import_wrapper',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/after_tools_wrapper',
                'Use fluentform/after_tools_wrapper instead of fluentform_after_export_import_wrapper.'
            );
            do_action('fluentform/after_tools_wrapper');
            ?>
        </div>
    </div>
</div>
