<?php

defined('ABSPATH') or die;

/**
 * Modern per-form Settings host view.
 *
 * Mirrors admin/form/settings_wrapper.php minus the legacy rail and the Vue 2 mount - the modern
 * app renders its own sidebar. The outer wrappers stay OUTSIDE the mount because render-hook
 * subscribers scope CSS to them and the modern scoped reset (admin-app/src/styles/app.css:129-146)
 * would strip their link colour, margins and borders.
 *
 * @var int $form_id
 */
?>
<?php
/*
 * `ff_form_wrap_modern_flush` drops .ff_form_wrap's legacy 24px gutter: Figma 1320:34902 sits the
 * topbar directly under the WP admin bar and 450:13682 sits the rail against the WP menu, with
 * no inset. See admin-app/src/styles/app.css.
 */
?>
<div class="ff_form_wrap ff_form_wrap_modern_flush">
    <div class="ff_form_wrap_area">
        <?php
        /**
         * Fired for both UIs so add-ons that print above the settings body keep working.
         * Their markup lands outside the mount, exactly as it does on the legacy screen.
         */
        do_action('fluentform/before_form_settings_render', $form_id);

        do_action_deprecated(
            'fluentform_before_form_settings_app',
            [$form_id],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/before_form_settings_app',
            'Use fluentform/before_form_settings_app instead of fluentform_before_form_settings_app.'
        );
        do_action('fluentform/before_form_settings_app', $form_id);
        ?>
        <div id="fluentform_modern_mount"></div>
        <?php
        do_action_deprecated(
            'fluentform_after_form_settings_app',
            [$form_id],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/after_form_settings_app',
            'Use fluentform/after_form_settings_app instead of fluentform_after_form_settings_app.'
        );
        do_action('fluentform/after_form_settings_app', $form_id);

        do_action('fluentform/after_form_settings_render', $form_id);
        ?>
    </div>
</div>
