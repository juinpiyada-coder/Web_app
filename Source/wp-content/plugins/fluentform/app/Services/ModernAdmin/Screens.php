<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\Framework\Helpers\ArrayHelper;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Keyspace: the client's `meta.screen` names. The two settings screens stay page loads: only PHP can enqueue the editor and media library.
class Screens
{
    public static function map()
    {
        return [
            'forms'        => ['fluentform_dashboard_access', [FormsPage::class, 'payload']],
            'entries'      => ['fluentform_entries_viewer', [EntriesPage::class, 'listPayload']],
            'form-entries' => ['fluentform_entries_viewer', [static::class, 'formEntriesPayload']],
            'transactions' => ['fluentform_view_payments', [TransactionsPage::class, 'payload']],
            'reports'      => ['fluentform_entries_viewer', [ReportsPage::class, 'payload']],
            'tools'        => ['fluentform_settings_manager', [ToolsPage::class, 'payload']],
            'integrations' => ['fluentform_settings_manager', [IntegrationsPage::class, 'payload']],
            'support'      => ['fluentform_dashboard_access', [SupportPage::class, 'payload']],
        ];
    }

    public static function exists($screen)
    {
        return isset(static::map()[$screen]);
    }

    public static function needsForm($screen)
    {
        return 'form-entries' === $screen;
    }

    public static function formExists($formId)
    {
        return $formId > 0 && (bool) wpFluent()->table('fluentform_forms')->find($formId);
    }

    public static function canView($screen, $formId = 0)
    {
        if (!static::exists($screen)) {
            return false;
        }

        if (static::needsForm($screen)) {
            return $formId > 0 && static::canViewFormRoute('entries', $formId);
        }

        return Acl::hasPermission(static::map()[$screen][0]);
    }

    // Shared with Menu.php's page-load path so the two checks can't drift.
    public static function canViewFormRoute($route, $formId)
    {
        $permissionSet = apply_filters('fluentform/form_inner_route_permission_set', [
            'editor'   => 'fluentform_forms_manager',
            'settings' => 'fluentform_forms_manager',
            'entries'  => 'fluentform_entries_viewer',
            'reports'  => 'fluentform_entries_viewer',
        ]);

        $permission = ArrayHelper::get($permissionSet, $route, 'fluentform_forms_manager');

        return apply_filters(
            'fluentform/inner_route_has_permission',
            Acl::hasPermission($permission, $formId),
            $route,
            $formId
        );
    }

    // Only the screen's own data: `rest`, `initialRoute`, `hasPro` and the nav are session-wide and already on the client.
    public static function payload($screen, $formId = 0, array $options = [])
    {
        $payload = call_user_func(static::map()[$screen][1], $formId, $options);

        // Rides along with every screen switch, so the sidebar badge follows without a reload.
        if (is_array($payload)) {
            $payload['unread_count'] = Nav::unreadEntriesCount();
        }

        return $payload;
    }

    public static function formEntriesPayload($formId)
    {
        return EntriesPage::payload(wpFluent()->table('fluentform_forms')->find($formId));
    }
}
