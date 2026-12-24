<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Http\Policies\GlobalIntegrationPolicy;
use FluentForm\App\Modules\AddOnModule;

/**
 * Site-wide on/off state of the modules whose settings screens stay visible while off.
 */
class ModuleStates
{
    /**
     * Pro registers these screens only while the module is on, so they are named here.
     * Value: the generic `settings_key`, or '' for a module with its own screen.
     */
    const OFF_SCREENS = [
        'admin_approval'   => 'ff_admin_approval',
        'inventory_module' => '',
        'openai'           => 'openai',
        'sharePages'       => '',
        'quiz_addon'       => '',
    ];

    /**
     * 'yes' or 'no' for each module in OFF_SCREENS that this site has; upgrade promos excluded.
     *
     * @return array<string, string>
     */
    public static function states()
    {
        $states = [];
        foreach ((new AddOnModule())->getRegisteredAddOns() as $key => $module) {
            if (!array_key_exists($key, static::OFF_SCREENS) || !empty($module['purchase_url'])) {
                continue;
            }

            $enabled = isset($module['enabled']) ? $module['enabled'] : '';
            $states[$key] = 'yes' === $enabled ? 'yes' : 'no';
        }

        return $states;
    }

    /**
     * Whether the current user may turn a module on, by the rule the module-status route enforces.
     *
     * @return bool
     */
    public static function canToggle()
    {
        return GlobalIntegrationPolicy::canManageGlobalIntegrations();
    }
}
