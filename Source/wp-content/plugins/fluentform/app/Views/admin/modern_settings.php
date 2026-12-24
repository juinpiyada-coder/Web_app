<?php

defined('ABSPATH') or die;

use FluentForm\App\Services\ModernAdmin\SettingsPage;

/**
 * Modern Global Settings host view.
 *
 * `fluentform/global_menu` fires here minus the nav renderer — the hook also
 * carries priority-99 notices, the scheduled-actions migration and two cron
 * registrations (actions.php:120-151, 164-186), so skipping it wholesale would
 * stop scheduling work with nothing to show for it. See ModernAdmin::fireGlobalMenu().
 *
 * The legacy wrapper and option render hooks fire in legacy order, outside the
 * mount, so customer markup still shows (unstyled by Element UI 2). The option
 * pair fires only for the `settings` component, as legacy's Settings::render() does.
 *
 * NOT reproduced: `#ff_global_settings_option_app` (the legacy mount id, kept
 * distinct so render tests can tell the two apps apart), the server-rendered
 * settings rail from globalSettings/menu.php, and `<global-search>` — the modern
 * shell mounts a search dialog of its own.
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();

$ffRendersSettingsComponent = SettingsPage::NATIVE_COMPONENT === SettingsPage::currentComponent();
$ffCustomComponentMarkup = SettingsPage::customComponentMarkup();
?>
<div class="ff_form_wrap ff_global_settings_wrap">
    <div class="ff_form_wrap_area">
        <?php
        do_action_deprecated(
            'fluentform_before_global_settings_wrapper',
            [],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/before_global_settings_wrapper',
            'Use fluentform/before_global_settings_wrapper instead of fluentform_before_global_settings_wrapper.'
        );
        do_action('fluentform/before_global_settings_wrapper');
        ?>
        <?php // Legacy prints it only after custom rail links, so it shows only when there are some. ?>
        <?php if ('' !== trim($ffCustomComponentMarkup) && SettingsPage::hasRawCustomLinks()) : ?>
            <ul class="ff_settings_list ff_list_button">
                <?php echo $ffCustomComponentMarkup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- add-on markup, printed raw as on the legacy rail ?>
            </ul>
        <?php endif; ?>
        <?php
        if ($ffRendersSettingsComponent) {
            do_action_deprecated(
                'fluentform_before_global_settings_option_render',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/before_global_settings_option_render',
                'Use fluentform/before_global_settings_option_render instead of fluentform_before_global_settings_option_render.'
            );
            do_action('fluentform/before_global_settings_option_render');
        }
        ?>
        <div id="fluentform_modern_mount"></div>
        <?php
        if ($ffRendersSettingsComponent) {
            do_action_deprecated(
                'fluentform_after_global_settings_option_render',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/after_global_settings_option_render',
                'Use fluentform/after_global_settings_option_render instead of fluentform_after_global_settings_option_render.'
            );
            do_action('fluentform/after_global_settings_option_render');
        }

        do_action_deprecated(
            'fluentform_after_global_settings_wrapper',
            [],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/after_global_settings_wrapper',
            'Use fluentform/after_global_settings_wrapper instead of fluentform_after_global_settings_wrapper.'
        );
        do_action('fluentform/after_global_settings_wrapper');
        ?>
    </div>
</div>
