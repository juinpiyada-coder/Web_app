<?php

defined('ABSPATH') or die;

/**
 * Modern Support host view.
 *
 * `fluentform/global_menu` FIRES here, minus one subscriber. The hook is not
 * navigation-only — it also carries notices at priority 99 (MigrationNotice,
 * CaptchaKeyNotice, StripeKeyNotice, ReviewQuery, Pro's licence notices), the
 * scheduled-actions migration, two cron registrations, and any third party
 * that attached to it. ModernAdmin::fireGlobalMenu() keeps every subscriber and only
 * the nav renderer skips drawing; every modern host uses it.
 *
 * Fired before the wrapper, which is where the legacy view fires it.
 *
 * The two documentation-wrapper hooks DO still fire, at render time, inside
 * the same containers the legacy view wraps them in — subscribers scope CSS to
 * `#ff_documentation_app` and `.ff_documentaion_wrapper`, and they must stay
 * outside `#fluentform_modern` or the modern reset strips their link colour, margins and
 * borders.
 *
 * One deviation from legacy order remains: it fires `global_menu` before
 * `.ff_form_wrap`, so its before-hook lands under the nav. Here the nav is a
 * component INSIDE `#fluentform_modern`, and this markup has to stay outside that
 * element, so the before-hook renders above it. Nav and content are siblings
 * under the app root — "after the nav" and "outside the scoped reset" cannot
 * both hold without lifting AppNav out of the shared shell (tasks.md 4.2).
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<div class="ff_form_wrap" id="ff_documentation_app">
    <div class="ff_form_wrap_area">
        <div class="ff_documentaion_wrapper">
            <?php
            do_action_deprecated(
                'fluentform_before_documentation_wrapper',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/before_documentation_wrapper',
                'Use fluentform/before_documentation_wrapper instead of fluentform_before_documentation_wrapper.'
            );
            do_action('fluentform/before_documentation_wrapper');
            ?>
            <?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
            <div id="fluentform_modern_mount"></div>
            <?php
            do_action_deprecated(
                'fluentform_after_documentation_wrapper',
                [],
                FLUENTFORM_FRAMEWORK_UPGRADE,
                'fluentform/after_documentation_wrapper',
                'Use fluentform/after_documentation_wrapper instead of fluentform_after_documentation_wrapper.'
            );
            do_action('fluentform/after_documentation_wrapper');
            ?>
        </div>
    </div>
</div>
