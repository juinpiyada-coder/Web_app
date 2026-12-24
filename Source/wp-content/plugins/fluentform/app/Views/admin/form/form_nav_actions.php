<?php

defined('ABSPATH') or die;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables in view files
?>
<div class="ff-navigation-right">
    <?php
        do_action_deprecated(
            'fluentform_after_form_navigation',
            [
                $form_id,
                $route
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/after_form_navigation',
            'Use fluentform/after_form_navigation instead of fluentform_after_form_navigation.'
        );
        do_action('fluentform/after_form_navigation', $form_id, $route);
    ?>
    <?php
    do_action_deprecated(
        'fluentform_after_form_navigation_' . $route,
        [
            $form_id
        ],
        FLUENTFORM_FRAMEWORK_UPGRADE,
        'fluentform/after_form_navigation_' . $route,
        'Use fluentform/after_form_navigation_' . $route . ' instead of fluentform_after_form_navigation_' . $route
    );
        do_action('fluentform/after_form_navigation_' . $route, $form_id);
    ?>

    <div id="more-menu">
        <more-menu />
    </div>
</div>
