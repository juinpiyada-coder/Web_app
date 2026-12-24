<?php

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Modern Transactions host view.
 *
 * Mirrors admin/modern_entries.php. The legacy `<global-search>` element is still
 * not echoed — the modern shell mounts a search dialog of its own and two would
 * render one on top of the other.
 *
 * `fluentform/global_menu` DOES fire, minus the nav renderer. This view used to
 * skip it wholesale to avoid a second navigation bar, which also dropped the
 * priority-99 notices, the scheduled-actions migration and two cron
 * registrations that ride on the same hook. The legacy branch of
 * PaymentEntries::loadApp() fires it too (PaymentEntries.php:41-46).
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<?php \FluentForm\App\Services\ModernAdmin\ModernAdmin::missingBuildNotice(); ?>
<div id="fluentform_modern_mount"></div>
