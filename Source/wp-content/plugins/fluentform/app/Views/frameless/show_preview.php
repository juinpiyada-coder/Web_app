<?php

defined('ABSPATH') or die;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in view file
$isModernAppearance = \FluentForm\App\Services\ModernAdmin\ModernAdmin::isActive()
    && !(
        \FluentForm\App\Services\ModernAdmin\ModernAdmin::forcedLegacy()
        && \FluentForm\App\Services\ModernAdmin\FormSettingsPage::proNeedsAppearanceUpdate()
    );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in view file
$isFramed = \FluentForm\App\Helpers\Helper::isFramedPreview();
// Mirrors the device the preview JS stores, so the first paint is already at that width.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in view file
$previewDevice = isset($_COOKIE['ff_window_type']) ? sanitize_key(wp_unslash($_COOKIE['ff_window_type'])) : '';
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in view file
$previewWidths = ['tablet' => '768px', 'mobile' => '375px'];
if (!isset($previewWidths[$previewDevice])) {
    $previewDevice = 'monitor';
}

?>
<?php if ($isFramed) : ?>
<!DOCTYPE html>
<?php else : ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"
    "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<?php endif; ?>
<html xmlns="http://www.w3.org/1999/xhtml" <?php language_attributes(); ?>>
<head>
    <meta http-equiv="Content-type" content="text/html; charset=utf-8"/>
    <meta http-equiv="Imagetoolbar" content="No"/>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $isModernAppearance ? esc_html__('Preview', 'fluentform') . ' · ' . esc_html($form->title) : esc_html__('Preview Form', 'fluentform'); ?></title>
    <?php
    wp_head();
    ?>
    <?php if ($isFramed) : ?>
    <style type="text/css">
        /* Classed: WP's global-styles sheet prints `body { padding: 0 }` after this one. */
        body.ff_preview_framed { margin: 0; padding: 20px 16px; background: transparent; }
        .ff_preview_framed_form { width: 100%; margin: 0 auto; display: flow-root; }
        @media (min-width: 1024px) {
            body.ff_preview_framed { padding: 32px 24px; }
            .ff_preview_framed_form { max-width: 1140px; }
        }
    </style>
    <?php elseif ($isModernAppearance) : ?>
    <style type="text/css">
        .ff_preview_shortcode { appearance: none; -webkit-appearance: none; display: inline-flex; align-items: center; gap: 6px; height: 32px; margin-left: 4px; margin-right: -10px; padding: 0 10px; border: 1px solid transparent; border-radius: 6px; background: transparent; box-shadow: none; color: #525866; font-size: 12px; cursor: pointer; }
        .ff_preview_shortcode code { font: inherit; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; background: none; padding: 0; color: inherit; }
        .ff_preview_shortcode:hover, .ff_preview_shortcode:focus, .ff_preview_shortcode:active { color: #0e121b; border-color: #e1e4ea; background: #fff; box-shadow: none; }
        .ff_preview_shortcode:focus-visible { outline: 2px solid #1a7efb; outline-offset: 1px; }
        .ff_preview_shortcode_done { color: #1a7efb; }
        @media (max-width: 960px) { .ff_preview_hint { display: none; } }
        .ff_preview_label { color: #525866; font-weight: 400; }
        body.ff-form-preview-body { display: flex; flex-direction: column; min-height: 100vh; margin: 0; }
        #ff_preview_top { flex: 1; display: flex; flex-direction: column; }
        #ff_preview_top .ff_preview_body { flex: 1; }
        #ff_preview_header .ff_form_name { max-width: min(480px, 50vw); }
        .ff_preview_edit { display: inline-flex; align-items: center; flex-shrink: 0; height: 32px; margin-left: 16px; padding: 0 12px; border: 1px solid #e1e4ea; border-radius: 8px; background: #fff; color: #0e121b; font-size: 13px; font-weight: 500; text-decoration: none; transition: background-color 180ms ease; }
        .ff_preview_edit:hover { background: #f5f7fa; }
        .ff_preview_edit:focus-visible, .ff_preview_more summary:focus-visible { outline: 2px solid #525866; outline-offset: 2px; }
        .ff_preview_more { position: relative; margin-left: 4px; }
        .ff_preview_more summary { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; color: #525866; cursor: pointer; list-style: none; }
        .ff_preview_more summary::-webkit-details-marker { display: none; }
        .ff_preview_more summary:hover, .ff_preview_more[open] summary { color: #0e121b; background: #f5f7fa; }
        .ff_preview_more_menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 100; min-width: 190px; padding: 8px; border: 1px solid #e1e4ea; border-radius: 8px; background: #fff; box-shadow: 0 20px 40px -12px rgba(14, 18, 27, 0.16); }
        .ff_preview_more_menu a { display: flex; align-items: center; gap: 8px; padding: 8px; border-radius: 8px; color: #0e121b; font-size: 14px; line-height: 20px; text-decoration: none; white-space: nowrap; }
        .ff_preview_more_menu a:hover, .ff_preview_more_menu a:focus-visible { outline: none; background: #f2f5f8; }
        .ff_preview_more_menu svg { flex-shrink: 0; }
        .ff_preview_more[open] .ff_preview_more_menu { transform-origin: center top; animation: ff_preview_menu_in 300ms cubic-bezier(0.23, 1, 0.32, 1); }
        @keyframes ff_preview_menu_in { from { opacity: 0; transform: scaleY(0); } to { opacity: 1; transform: scaleY(1); } }
        @media (prefers-reduced-motion: reduce) { .ff_preview_edit { transition: none; } .ff_preview_more[open] .ff_preview_more_menu { animation: none; } }
    </style>
    <?php endif; ?>
</head>
<?php if ($isFramed) : ?>
<body class="ff-form-preview-body ff_preview_framed">
<div class="ff_preview_framed_form">
    <?php echo do_shortcode('[fluentform id="' . intval($form_id) . '"]'); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
<?php return; endif; ?>
<body class="ff-form-preview-body<?php echo $isModernAppearance ? ' ff_appearance_modern' : ''; ?>">
<div class="ff_preview_text">
    Design Mode
</div>
<div id="ff_preview_top">
    <div id="ff_preview_header">
        <div class="ff_form_name">
            <?php if ($isModernAppearance) : ?>
            <span class="ff_preview_label"><?php esc_html_e('Preview', 'fluentform'); ?> &middot;</span> <?php echo esc_html($form->title); ?>
            <?php else : ?>
            <?php echo intval($form->id) .' - '. esc_attr($form->title);  ?>
            <?php endif; ?>
        </div>
        <?php if (!$isModernAppearance) : ?>
        <ul class="ff_preview_menu">
            <li>
                <a class="ff_preview_menu_link" href="<?php echo esc_url(admin_url('admin.php?page=fluent_forms&form_id=' . intval($form_id) . '&route=editor')) ?>"><?php esc_html_e('Edit Fields', 'fluentform') ?></a>
            </li>
            <li>
                <a class="ff_preview_menu_link" href="<?php echo esc_url(admin_url('admin.php?page=fluent_forms&form_id=' . intval($form_id) . '&route=settings&sub_route=form_settings#/basic_settings' )) ?>"><?php esc_html_e('Settings & Integrations', 'fluentform') ?></a>
            </li>
            <li>
                <a class="ff_preview_menu_link" href="<?php echo esc_url(admin_url('admin.php?page=fluent_forms&form_id=' . intval($form_id) . '&route=entries#/' )) ?>"><?php esc_html_e('Entries', 'fluentform') ?></a>
            </li>
        </ul>
        <?php endif; ?>
        <?php if (!$isModernAppearance) : ?>
        <div class="ff_preview_only_label_wrap">
            <label for="ff_preview_only"><input id="ff_preview_only" type="checkbox" /><?php esc_html_e('Preview Only', 'fluentform') ?></label>
        </div>
        <?php endif; ?>
        <?php if ($isModernAppearance) : ?>
        <button type="button" class="ff_preview_shortcode" data-copy="<?php echo esc_attr('[fluentform id="' . intval($form_id) . '"]'); ?>" title="<?php esc_attr_e('Copy shortcode', 'fluentform'); ?>">
            <code><?php echo esc_html('[fluentform id="' . intval($form_id) . '"]'); ?></code>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
            <span class="ff_preview_shortcode_done" aria-live="polite"></span>
        </button>
        <a class="ff_preview_edit" href="<?php echo esc_url(admin_url('admin.php?page=fluent_forms&form_id=' . intval($form_id) . '&route=editor')); ?>"><?php esc_html_e('Edit form', 'fluentform'); ?></a>
        <?php $appearanceUrl = \FluentForm\App\Helpers\Helper::getFormAppearanceUrl($form); ?>
        <details class="ff_preview_more">
            <summary aria-label="<?php esc_attr_e('More actions', 'fluentform'); ?>" title="<?php esc_attr_e('More actions', 'fluentform'); ?>">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="5" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="12" cy="19" r="1.75"/></svg>
            </summary>
            <div class="ff_preview_more_menu">
                <?php if ($appearanceUrl) : ?>
                <a href="<?php echo esc_url($appearanceUrl); ?>" data-preview-link="appearance"><svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M10 2.5C14.1415 2.5 17.5 5.4835 17.5 9.16675C17.4994 10.2717 17.0602 11.3311 16.2788 12.1123C15.4975 12.8936 14.4379 13.3326 13.333 13.333H11.8585C11.167 13.333 10.6082 13.8918 10.6082 14.5833C10.6082 14.8998 10.7335 15.1915 10.9247 15.4083C11.125 15.6333 11.2502 15.925 11.2502 16.2498C11.2502 16.942 10.675 17.5 10 17.5C5.8585 17.5 2.5 14.1415 2.5 10C2.5 5.8585 5.8585 2.5 10 2.5ZM9.10825 14.5833C9.10795 14.222 9.17889 13.8642 9.317 13.5304C9.45511 13.1966 9.65768 12.8933 9.91312 12.6379C10.1686 12.3824 10.4719 12.1799 10.8057 12.0417C11.1395 11.9036 11.4972 11.8327 11.8585 11.833H13.333C14.04 11.8326 14.7179 11.5517 15.2179 11.0519C15.7179 10.5522 15.9992 9.87445 16 9.1675C16 6.35425 13.351 4 10 4C8.45168 3.99859 6.96276 4.59577 5.84453 5.66669C4.72631 6.73761 4.06537 8.19935 3.99989 9.74628C3.93442 11.2932 4.46949 12.8056 5.49322 13.9671C6.51696 15.1287 7.9501 15.8496 9.493 15.979C9.24188 15.557 9.10898 15.0751 9.10825 14.584V14.5833ZM6.625 10C6.32663 10 6.04048 9.88147 5.8295 9.6705C5.61853 9.45952 5.5 9.17337 5.5 8.875C5.5 8.57663 5.61853 8.29048 5.8295 8.0795C6.04048 7.86853 6.32663 7.75 6.625 7.75C6.92337 7.75 7.20952 7.86853 7.4205 8.0795C7.63147 8.29048 7.75 8.57663 7.75 8.875C7.75 9.17337 7.63147 9.45952 7.4205 9.6705C7.20952 9.88147 6.92337 10 6.625 10V10ZM13.375 10C13.0766 10 12.7905 9.88147 12.5795 9.6705C12.3685 9.45952 12.25 9.17337 12.25 8.875C12.25 8.57663 12.3685 8.29048 12.5795 8.0795C12.7905 7.86853 13.0766 7.75 13.375 7.75C13.6734 7.75 13.9595 7.86853 14.1705 8.0795C14.3815 8.29048 14.5 8.57663 14.5 8.875C14.5 9.17337 14.3815 9.45952 14.1705 9.6705C13.9595 9.88147 13.6734 10 13.375 10ZM10 7.75C9.70163 7.75 9.41548 7.63147 9.2045 7.4205C8.99353 7.20952 8.875 6.92337 8.875 6.625C8.875 6.32663 8.99353 6.04048 9.2045 5.8295C9.41548 5.61853 9.70163 5.5 10 5.5C10.2984 5.5 10.5845 5.61853 10.7955 5.8295C11.0065 6.04048 11.125 6.32663 11.125 6.625C11.125 6.92337 11.0065 7.20952 10.7955 7.4205C10.5845 7.63147 10.2984 7.75 10 7.75Z"/></svg><?php esc_html_e('Appearance', 'fluentform'); ?></a>
                <?php endif; ?>
                <a href="<?php echo esc_url(\FluentForm\App\Helpers\Helper::getFormSettingsUrl($form)); ?>" data-preview-link="settings"><svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M2.6597 11.545C2.4441 10.5263 2.4441 9.4737 2.6597 8.455C3.4922 8.5525 4.2198 8.2773 4.4568 7.7043C4.6945 7.1305 4.3758 6.4218 3.7173 5.902C4.285 5.0292 5.0292 4.285 5.902 3.7173C6.421 4.375 7.1305 4.6945 7.7043 4.4568C8.278 4.219 8.5533 3.4922 8.455 2.6597C9.4737 2.4441 10.5263 2.4441 11.545 2.6597C11.4475 3.4922 11.7228 4.2198 12.2958 4.4568C12.8695 4.6945 13.5783 4.3758 14.098 3.7173C14.9708 4.285 15.715 5.0292 16.2828 5.902C15.625 6.421 15.3055 7.1305 15.5433 7.7043C15.781 8.278 16.5078 8.5533 17.3403 8.455C17.556 9.4737 17.556 10.5263 17.3403 11.545C16.5078 11.4475 15.7803 11.7228 15.5433 12.2958C15.3055 12.8695 15.6243 13.5783 16.2828 14.098C15.715 14.9708 14.9708 15.715 14.098 16.2828C13.579 15.625 12.8695 15.3055 12.2958 15.5433C11.722 15.781 11.4468 16.5078 11.545 17.3403C10.5263 17.556 9.4737 17.556 8.455 17.3403C8.5525 16.5078 8.2773 15.7803 7.7043 15.5433C7.1305 15.3055 6.4218 15.6243 5.902 16.2828C5.0292 15.715 4.285 14.9708 3.7173 14.098C4.375 13.579 4.6945 12.8695 4.4568 12.2958C4.219 11.722 3.4922 11.4468 2.6597 11.545V11.545ZM4 10.1575C4.825 10.3863 5.5053 10.909 5.8428 11.722C6.1795 12.5358 6.0678 13.387 5.6463 14.131C5.7183 14.2075 5.7925 14.2818 5.869 14.3538C6.6138 13.9323 7.4643 13.8213 8.278 14.1573C9.091 14.4948 9.6138 15.175 9.8425 16C9.9475 16.003 10.0525 16.003 10.1575 16C10.3863 15.175 10.909 14.4948 11.722 14.1573C12.5358 13.8205 13.387 13.9323 14.131 14.3538C14.2075 14.2818 14.2818 14.2075 14.3538 14.131C13.9323 13.3863 13.8213 12.5358 14.1573 11.722C14.4948 10.909 15.175 10.3863 16 10.1575C16.003 10.0525 16.003 9.9475 16 9.8425C15.175 9.6138 14.4948 9.091 14.1573 8.278C13.8205 7.4643 13.9323 6.613 14.3538 5.869C14.2815 5.7928 14.2072 5.7185 14.131 5.6463C13.3863 6.0678 12.5358 6.1788 11.722 5.8428C10.909 5.5053 10.3863 4.825 10.1575 4C10.0525 3.9972 9.9475 3.9972 9.8425 4C9.6138 4.825 9.091 5.5053 8.278 5.8428C7.4643 6.1795 6.613 6.0678 5.869 5.6463C5.7925 5.7183 5.7183 5.7925 5.6463 5.869C6.0678 6.6138 6.1788 7.4643 5.8428 8.278C5.5053 9.091 4.825 9.6138 4 9.8425C3.997 9.9475 3.997 10.0525 4 10.1575V10.1575ZM10 12.25C9.4033 12.25 8.831 12.013 8.409 11.591C7.9871 11.169 7.75 10.5967 7.75 10C7.75 9.4033 7.9871 8.831 8.409 8.409C8.831 7.9871 9.4033 7.75 10 7.75C10.5967 7.75 11.169 7.9871 11.591 8.409C12.013 8.831 12.25 9.4033 12.25 10C12.25 10.5967 12.013 11.169 11.591 11.591C11.169 12.013 10.5967 12.25 10 12.25ZM10 10.75C10.1989 10.75 10.3897 10.671 10.5303 10.5303C10.671 10.3897 10.75 10.1989 10.75 10C10.75 9.8011 10.671 9.6103 10.5303 9.4697C10.3897 9.329 10.1989 9.25 10 9.25C9.8011 9.25 9.6103 9.329 9.4697 9.4697C9.329 9.6103 9.25 9.8011 9.25 10C9.25 10.1989 9.329 10.3897 9.4697 10.5303C9.6103 10.671 9.8011 10.75 10 10.75V10.75Z"/></svg><?php echo esc_html(\FluentForm\App\Helpers\Helper::getFormSettingsLabel()); ?></a>
                <?php if (\FluentForm\App\Modules\Acl\Acl::hasPermission('fluentform_entries_viewer', $form->id)) : ?>
                <a href="<?php echo esc_url(\FluentForm\App\Helpers\Helper::getFormAdminPermalink('entries', $form)); ?>" data-preview-link="entries"><svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false"><path d="M16 17.5H4C3.8011 17.5 3.6103 17.421 3.4697 17.2803C3.329 17.1397 3.25 16.9489 3.25 16.75V3.25C3.25 3.0511 3.329 2.8603 3.4697 2.7197C3.6103 2.579 3.8011 2.5 4 2.5H16C16.1989 2.5 16.3897 2.579 16.5303 2.7197C16.671 2.8603 16.75 3.0511 16.75 3.25V16.75C16.75 16.9489 16.671 17.1397 16.5303 17.2803C16.3897 17.421 16.1989 17.5 16 17.5ZM15.25 16V4H4.75V16H15.25ZM7 6.25H13V7.75H7V6.25ZM7 9.25H13V10.75H7V9.25ZM7 12.25H13V13.75H7V12.25Z"/></svg><?php esc_html_e('Entries', 'fluentform'); ?></a>
                <?php endif; ?>
            </div>
        </details>
        <?php else : ?>
        <div class="ff_preview_action" id="copy-toggle">
            <i class="el-icon el-icon-document-copy mr-1"></i>
            <span id="copy">
                [fluentform id="<?php echo intval($form_id); ?>"]
            </span>
        </div>
        <?php endif; ?>
    </div>
    <div class="ff_preview_body">
        <div class="ff_form_preview_wrapper <?php echo esc_attr($previewDevice); ?>" style="width:<?php echo esc_attr(isset($previewWidths[$previewDevice]) ? $previewWidths[$previewDevice] : '100%'); ?>">
            <div class="ff_form_preview_header">
                <div class="ff_dot_wrap">
                    <span class="dot dot-red"></span>
                    <span class="dot dot-yellow"></span>
                    <span class="dot dot-success"></span>
                </div>
                <?php if ($isModernAppearance) : ?>
                <span class="ff_preview_hint">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    <?php esc_html_e('Only admins can see this preview. Add the shortcode to a page to publish it.', 'fluentform'); ?>
                </span>
                <div class="ff-preview-device-host" data-labels="<?php echo esc_attr(wp_json_encode([
                    'Desktop' => __('Desktop', 'fluentform'),
                    'Tablet' => __('Tablet', 'fluentform'),
                    'Mobile' => __('Mobile', 'fluentform'),
                    'Preview device' => __('Preview device', 'fluentform'),
                ])); ?>"></div>
                <?php else : ?>
                <div class="ff_device_control_wrap">
                    <span class="ff_device_control monitor" data-type="monitor">
                        <svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 1024 1024">
                            <path d="M853.35 597.335c0 23.506-19.113 42.665-42.665 42.665h-597.336c-23.552 0-42.666-19.159-42.666-42.665v-341.335c0-23.51 19.114-42.666 42.666-42.666h597.336c23.552 0 42.665 19.157 42.665 42.666v341.335zM810.685 128h-597.336c-70.57 0-128 57.43-128 128v341.335c0 70.569 57.43 128 128 128h256v85.33h-170.666c-23.466 0-42.666 19.2-42.666 42.67 0 23.465 19.2 42.665 42.666 42.665h426.667c23.465 0 42.665-19.2 42.665-42.665 0-23.47-19.2-42.67-42.665-42.67h-170.665v-85.33h256c70.569 0 128-57.431 128-128v-341.335c0-70.57-57.431-128-128-128v0z"/>
                        </svg>
                        <span class="ff_tooltip"><?php esc_html_e('Desktop', 'fluentform') ?></span>
                    </span>
                    <span class="ff_device_control tablet" data-type="tablet">
                        <svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 1024 1024">
                            <path d="M768 170.683c23.562 0 42.665 19.103 42.665 42.666v597.336c0 23.562-19.103 42.665-42.665 42.665h-512c-23.564 0-42.666-19.103-42.666-42.665v-597.336c0-23.564 19.102-42.666 42.666-42.666h512zM256 85.35c-70.692 0-128 57.308-128 128v597.336c0 70.692 57.308 128 128 128h512c70.692 0 128-57.308 128-128v-597.336c0-70.692-57.308-128-128-128h-512z"/>
                            <path d="M554.685 768.015c0 23.567-19.103 42.67-42.67 42.67-23.563 0-42.665-19.103-42.665-42.67 0-23.562 19.103-42.665 42.665-42.665 23.567 0 42.67 19.103 42.67 42.665z"/>
                        </svg>
                        <span class="ff_tooltip"><?php esc_html_e('Tablet', 'fluentform') ?></span>
                    </span>
                    <span class="ff_device_control mobile"  data-type="mobile">
                        <svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 1024 1024">
                            <path d="M384.017 170.683h-42.667c-23.564 0-42.666 19.103-42.666 42.666v597.336c0 23.562 19.103 42.665 42.666 42.665h341.336c23.562 0 42.665-19.103 42.665-42.665v-597.336c0-23.564-19.103-42.666-42.665-42.666h-42.67c0 35.346-28.652 64-64 64h-127.998c-35.346 0-64-28.654-64-64zM682.685 85.35c70.692 0 128 57.308 128 128v597.336c0 70.692-57.308 128-128 128h-341.336c-70.692 0-128-57.308-128-128v-597.336c0-70.692 57.308-128 128-128h341.336z"/>
                        </svg>
                        <span class="ff_tooltip"><?php esc_html_e('Mobile', 'fluentform') ?></span>
                    </span>
                </div>
                <?php endif; ?>
            </div>
            <div class="ff_form_preview">
                <?php echo do_shortcode('[fluentform id="' . intval($form_id) . '"]'); ?>
            </div>
        </div>
        <?php if (!$isModernAppearance) : ?>
        <div class="ff_form_styler_wrapper">
            <?php
            if (!defined('FLUENTFORMPRO')): ?>
                <div class="ff_form_preview_app" id="ff_form_preview_app">
                    <preview-app :form_id="<?php echo intval($form_id); ?>"></preview-app>
                    <global-search></global-search>
                </div>
            <?php endif; ?>
            <?php
            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables in view files
            $isShowPreview = true;

            if(defined('FLUENTFORMPRO')): ?>
            <?php
                do_action_deprecated(
                    'fluentform_form_styler',
                    [
                        $form_id
                    ],
                    FLUENTFORM_FRAMEWORK_UPGRADE,
                    'fluentform/form_styler',
                    'Use fluentform/form_styler instead of fluentform_form_styler.'
                );
                do_action('fluentform/form_styler', $form_id);
            ?>
            <?php
                $isShowPreview = apply_filters_deprecated(
                    'fluentform_show_preview_promo',
                    [
                        true
                    ],
                    FLUENTFORM_FRAMEWORK_UPGRADE,
                    'fluentform/show_preview_promo',
                    'Use fluentform/show_preview_promo instead of fluentform_show_preview_promo.'
                );
                elseif(apply_filters('fluentform/show_preview_promo', $isShowPreview)):
            ?>
                <div class="ff_styler_promo">
                    <div class="ff_promo_header">
                        <?php esc_html_e('Advanced Form Styler (Pro)', 'fluentform'); ?>
                    </div>
                    <div class="ff_promo_body">
                        <p><a target="_blank" href="https://fluentforms.com/docs/official-form-styler-of-fluent-forms/"><?php esc_html_e('Advanced Form styler', 'fluentform'); ?></a> <?php esc_html_e('is available in Pro version of Fluent Forms. You can style every element of the forms including input fields, form container, success / error messages and many more.', 'fluentform'); ?></p>
                        <h5>Other Features</h5>
                        <ul class="ff_feature_list">
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Stripe & PayPal with 6 Payment Integration', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Style Export & Import', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Conditional Email Routing', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Advanced Form Fields', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Quiz & Survey Forms', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Inventory Module', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('40+ Integrations', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Calculated Fields', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Multi-Step Forms', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('File Upload Feature', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('SMS Notifications', 'fluentform'); ?></li>
                            <li><i class="el-icon el-icon-check"></i> <?php esc_html_e('Visual Data Reporting', 'fluentform'); ?></li>
                        </ul>
                        <div style="text-align: center; margin-top: 40px; margin-bottom: 40px;">
                            <a target="_blank" rel="nofollow" class="el-button el-button--primary" href="<?php echo esc_url(fluentform_upgrade_url('feature_lock_advanced_form_styler')); ?>"><?php esc_html_e('Upgrade to Pro', 'fluentform'); ?></a>
                        </div>
                        <?php $addOns = (new \FluentForm\App\Modules\AddOnModule())->getPremiumAddOns(); ?>

                        <h5><?php esc_html_e('Integrations available in Fluent Forms Pro', 'fluentform'); ?></h5>
                        <ul class="ff_addons">
                            <?php
                            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variable in foreach loop
                            foreach ($addOns as $addOn): ?>
                                <li><img title="<?php echo esc_attr($addOn['title']); ?>" src="<?php echo esc_attr($addOn['logo']); ?>" /></li>
                            <?php endforeach; ?>
                        </ul>

                        <div style="text-align: center; margin-top: 40px; margin-bottom: 30px;">
                            <a target="_blank" rel="nofollow" class="el-button el-button--primary" href="<?php echo esc_url(fluentform_upgrade_url('feature_lock_advanced_form_styler')); ?>"><?php esc_html_e('Upgrade to Pro', 'fluentform'); ?></a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php if (!$isModernAppearance) : ?>
<div class="ff_notice">
    <div class="ff_notice_inner">
        <i class="el-icon el-icon-warning"></i>
        <p><?php esc_html_e('You are seeing preview version of Fluent Forms. This form is only accessible for Admin users. Other users may not access this page. To use this for in a page please use the following shortcode: ', 'fluentform') ?>
        <strong>[fluentform id='<?php echo intval($form_id) ?>']</strong>
        </p>
    </div>
</div>
<?php endif; ?>
<?php if ($isModernAppearance) : ?>
<script>
    (function () {
        var shortcode = document.querySelector('.ff_preview_shortcode');
        var done = shortcode.querySelector('.ff_preview_shortcode_done');
        function report(message) {
            done.textContent = message;
            setTimeout(function () { done.textContent = ''; }, 2500);
        }
        function selectForManualCopy() {
            var range = document.createRange();
            range.selectNodeContents(shortcode.querySelector('code'));
            var selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            report(<?php echo wp_json_encode(__('Press Ctrl/Cmd+C to copy', 'fluentform')); ?>);
        }
        shortcode.addEventListener('click', function () {
            // The Clipboard API is missing on plain-HTTP sites.
            if (!navigator.clipboard) {
                selectForManualCopy();
                return;
            }
            navigator.clipboard.writeText(shortcode.getAttribute('data-copy')).then(function () {
                report(<?php echo wp_json_encode(__('Copied', 'fluentform')); ?>);
                // Clicking leaves the button focused/hovered, so its hover/focus
                // colors would otherwise look stuck on until the pointer moves away.
                shortcode.blur();
            }, selectForManualCopy);
        });

        var more = document.querySelector('.ff_preview_more');
        document.addEventListener('click', function (event) {
            if (more.open && !more.contains(event.target)) {
                more.open = false;
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && more.open) {
                more.open = false;
                more.querySelector('summary').focus();
            }
        });
    })();
</script>
<?php endif; ?>
<?php
wp_footer();
?>
</body>
</html>
