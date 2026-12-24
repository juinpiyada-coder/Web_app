<?php

defined('ABSPATH') or die;

/**
 * Modern Integrations (add-ons) host view.
 *
 * `fluentform/global_menu` fires here minus the nav renderer. The hook is not
 * only navigation: it also carries priority-99 notices, the scheduled-actions
 * migration and two cron registrations (actions.php:120-151, 164-186), so a modern page that
 * simply skipped it would stop scheduling work with nothing to show for it.
 *
 * The container divs are ancestry, not decoration: subscribers scope CSS to
 * `.ff_form_wrap` and `.ff_form_wrap_area`, and they must stay OUTSIDE
 * `#fluentform_modern` or the scoped reset (admin-app/src/styles/app.css:129-146) strips
 * their link colour, margins and borders.
 *
 * NOT reproduced: `#ff_add_ons_app` and `#ff_suggested_plugins_app` (the legacy
 * mount ids, kept distinct so render tests can tell the two apps apart), the
 * `.ff_tab` strip, the free-version upgrade card (the modern shell renders its own),
 * and `<global-search>` — the modern shell mounts a search dialog of its own, and
 * emitting both puts two on the page.
 *
 * `fluentform/addons_page_render_*` is deliberately NOT fired here. A tab that
 * registers through `fluentform/addons_extra_menu` keeps its own `sub_page`
 * URL, and Menu::renderAddOns() hands that URL to the legacy page whole — see
 * IntegrationsPage::wantsLegacyTab(). Firing the action into this view as well
 * would render another plugin's markup twice over, once unstyled.
 */

\FluentForm\App\Services\ModernAdmin\ModernAdmin::fireGlobalMenu();
?>
<div class="ff_form_wrap ff_add_ons_wrap">
    <div class="ff_form_wrap_area">
        <div id="fluentform_modern_mount"></div>
    </div>
</div>
