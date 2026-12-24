<?php

defined('ABSPATH') or die;

/**
 * Modern host view for the PER-FORM entries screen.
 *
 * Mirrors admin/modern_entries.php: the modern shell renders its own <AppNav>, so the
 * legacy PHP chrome hooks are not fired here — doing so would paint two
 * navigation bars. The form-scoped render hooks DO still fire, because third
 * parties use them to inject notices and a re-skin must not cut them out.
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable
$form_id = isset($form_id) ? intval($form_id) : 0;

do_action('fluentform/before_form_entry_app', $form_id);
?>
<div id="fluentform_modern_mount"></div>
<?php
do_action('fluentform/after_form_entry_app', $form_id);
