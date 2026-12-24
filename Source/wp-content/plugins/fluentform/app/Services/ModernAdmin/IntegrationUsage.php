<?php

namespace FluentForm\App\Services\ModernAdmin;

use FluentForm\App\Models\Form;
use FluentForm\App\Models\FormMeta;
use FluentForm\App\Services\Manager\FormManagerService;
use FluentForm\Framework\Helpers\ArrayHelper;

/**
 * Which forms use each integration or module, for the Integrations list.
 *
 * Read-only. A form counts when it has a feed switched on, its own module setting on, or a field on a global inventory;
 * a paused feed sends nothing, so it does not.
 */
class IntegrationUsage
{
    /** Per-form module settings: meta key, the flag inside it, and the value meaning "on". */
    const MODULE_SWITCHES = [
        'admin_approval' => ['admin_approval_settings', 'status', 'yes'],
        'sharePages'     => ['_landing_page_settings', 'status', 'yes'],
        'quiz_addon'     => ['_quiz_settings', 'enabled', true],
    ];

    /** Feeds that run outside `fluentform/global_notification_active_types`, with their on flag. */
    const OTHER_FEEDS = [
        'postFeeds' => ['postFeeds', 'feed_status'],
    ];

    /** Active-types entries that are not list rows. */
    const NOT_ROWS = ['email_notifications'];

    /** The row whose use lives in form fields: a field drawing stock from a global inventory. */
    const INVENTORY_ROW = 'inventory_module';

    /**
     * Forms using each row, keyed by row key, limited to the forms the current user may manage.
     *
     * @return array<string, array<int, array{id: int, title: string}>>
     */
    public static function forCurrentUser()
    {
        return static::forScope(FormManagerService::getUserAllowedFormsScope());
    }

    /**
     * Forms using each row within a form scope.
     *
     * @param array<int>|false $scope false for every form, otherwise only these form ids.
     * @return array<string, array<int, array{id: int, title: string}>>
     */
    public static function forScope($scope)
    {
        if (is_array($scope) && !$scope) {
            return [];
        }

        $formIdsByKey = static::metaFormIds($scope);
        $inventoryForms = static::inventoryFormIds($scope);

        if ($inventoryForms) {
            $formIdsByKey[static::INVENTORY_ROW] = $inventoryForms;
        }

        return static::withTitles($formIdsByKey);
    }

    /**
     * Forms whose feed or module setting is on, per row key.
     *
     * @param array<int>|false $scope
     * @return array<string, array<int, true>>
     */
    protected static function metaFormIds($scope)
    {
        $sources = static::sources();

        if (!$sources) {
            return [];
        }

        $query = FormMeta::select(['form_id', 'meta_key', 'value'])
            ->whereIn('meta_key', array_keys($sources));

        if (is_array($scope)) {
            $query->whereIn('form_id', array_map('intval', $scope));
        }

        return static::formIdsByKey($query->get(), $sources);
    }

    /**
     * Forms with a field that takes its stock from a global inventory; none while Inventory is off.
     * The LIKE only narrows the scan; each match is decoded and checked.
     *
     * @param array<int>|false $scope
     * @return array<int, true>
     */
    protected static function inventoryFormIds($scope)
    {
        if (!static::inventoryOn()) {
            return [];
        }

        $query = Form::select(['id', 'form_fields'])
            ->where('form_fields', 'LIKE', '%"inventory_type":"global"%');

        if (is_array($scope)) {
            $query->whereIn('id', array_map('intval', $scope));
        }

        $formIds = [];

        foreach ($query->get() as $form) {
            if (static::usesGlobalInventory(json_decode((string) $form->form_fields, true))) {
                $formIds[(int) $form->id] = true;
            }
        }

        return $formIds;
    }

    /**
     * Whether Pro's Inventory module is installed and switched on.
     *
     * @return bool
     */
    protected static function inventoryOn()
    {
        $modules = get_option('fluentform_global_modules_status');

        return defined('FLUENTFORMPRO') && is_array($modules) && 'yes' === ArrayHelper::get($modules, static::INVENTORY_ROW);
    }

    /**
     * Whether any field in a decoded field tree draws on a named global inventory.
     *
     * @param mixed $node
     * @return bool
     */
    public static function usesGlobalInventory($node)
    {
        if (!is_array($node)) {
            return false;
        }

        $settings = isset($node['settings']) && is_array($node['settings']) ? $node['settings'] : [];

        if ('global' === ArrayHelper::get($settings, 'inventory_type') && static::namesInventory($settings)) {
            return true;
        }

        foreach ($node as $child) {
            if (static::usesGlobalInventory($child)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether field settings name an inventory, on the field or on one of its options.
     *
     * @param array $settings
     * @return bool
     */
    protected static function namesInventory(array $settings)
    {
        if (isset($settings['global_inventory']) && is_string($settings['global_inventory']) && '' !== $settings['global_inventory']) {
            return true;
        }

        foreach ($settings as $value) {
            if (is_array($value) && static::namesInventory($value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The forms whose meta row is switched on, per row key; rows that do not decode are skipped.
     *
     * @param iterable $metaRows Objects with form_id, meta_key and value.
     * @param array<string, array{key: string, flag: string, on: mixed}> $sources
     * @return array<string, array<int, true>>
     */
    public static function formIdsByKey($metaRows, array $sources)
    {
        $formIdsByKey = [];

        foreach ($metaRows as $meta) {
            if (!isset($sources[$meta->meta_key])) {
                continue;
            }

            $source = $sources[$meta->meta_key];
            $value = json_decode((string) $meta->value, true);

            if (is_array($value) && static::isOn($value, $source['flag'], $source['on'])) {
                $formIdsByKey[$source['key']][(int) $meta->form_id] = true;
            }
        }

        return $formIdsByKey;
    }

    /**
     * Meta keys to read, each mapped to its row key and the flag that marks it on.
     *
     * @return array<string, array{key: string, flag: string, on: mixed}>
     */
    protected static function sources()
    {
        return static::sourcesFrom(static::feedRowKeys());
    }

    /**
     * Sources from a feed map plus the fixed feeds and module switches.
     *
     * @param array<string, string> $feedRowKeys Feed meta key to row key.
     * @return array<string, array{key: string, flag: string, on: mixed}>
     */
    public static function sourcesFrom(array $feedRowKeys)
    {
        $sources = [];

        foreach ($feedRowKeys as $metaKey => $rowKey) {
            if (!in_array($rowKey, static::NOT_ROWS, true)) {
                $sources[$metaKey] = ['key' => $rowKey, 'flag' => 'enabled', 'on' => true];
            }
        }

        foreach (static::OTHER_FEEDS as $rowKey => list($metaKey, $flag)) {
            $sources[$metaKey] = ['key' => $rowKey, 'flag' => $flag, 'on' => true];
        }

        foreach (static::MODULE_SWITCHES as $rowKey => list($metaKey, $flag, $on)) {
            $sources[$metaKey] = ['key' => $rowKey, 'flag' => $flag, 'on' => $on];
        }

        return $sources;
    }

    /**
     * Feed meta key to row key, connected or not: a disconnected service's feeds come back when it reconnects.
     * Registered feeds are mapped as a form's Integrations screen maps them; the built-in Slack, Webhooks
     * and Zapier register only as active types.
     *
     * @return array<string, string>
     */
    protected static function feedRowKeys()
    {
        $registered = [];

        foreach ((array) apply_filters('fluentform/global_notification_types', [], 0) as $metaKey) {
            if (is_string($metaKey) && '' !== $metaKey) {
                $registered[$metaKey] = apply_filters('fluentform/global_notification_feed_' . $metaKey, ['provider' => $metaKey], 0);
            }
        }

        return static::mergeFeedMaps($registered, (array) apply_filters('fluentform/global_notification_active_types', [], 0));
    }

    /**
     * Registered feeds by their provider (or own key), then active types the registry lacks.
     *
     * @param array<string, mixed> $registered Meta key to the feed the provider filter returned.
     * @param array               $active     Meta key to row key.
     * @return array<string, string>
     */
    public static function mergeFeedMaps(array $registered, array $active)
    {
        $map = [];

        foreach ($registered as $metaKey => $feed) {
            $map[$metaKey] = is_array($feed) && is_string(ArrayHelper::get($feed, 'provider')) ? $feed['provider'] : $metaKey;
        }

        foreach ($active as $metaKey => $rowKey) {
            if (is_string($metaKey) && is_string($rowKey) && !isset($map[$metaKey])) {
                $map[$metaKey] = $rowKey;
            }
        }

        return $map;
    }

    /**
     * True is read as the plugin reads a feed's `enabled`; any other value must match exactly.
     *
     * @param array  $value
     * @param string $flag
     * @param mixed  $on
     * @return bool
     */
    public static function isOn(array $value, $flag, $on)
    {
        if (true === $on) {
            return ArrayHelper::isTrue($value, $flag);
        }

        return isset($value[$flag]) && $on === $value[$flag];
    }

    /**
     * The form ids per row, as id and title, dropping forms that no longer exist.
     *
     * @param array<string, array<int, true>> $formIdsByKey
     * @return array<string, array<int, array{id: int, title: string}>>
     */
    protected static function withTitles(array $formIdsByKey)
    {
        $formIds = [];

        foreach ($formIdsByKey as $ids) {
            $formIds += $ids;
        }

        if (!$formIds) {
            return [];
        }

        $titles = [];

        foreach (Form::select(['id', 'title'])->whereIn('id', array_keys($formIds))->get() as $form) {
            $titles[(int) $form->id] = (string) $form->title;
        }

        return static::attachTitles($formIdsByKey, $titles);
    }

    /**
     * Id and title per form, dropping forms with no title row (deleted).
     *
     * @param array<string, array<int, true>> $formIdsByKey
     * @param array<int, string>              $titles
     * @return array<string, array<int, array{id: int, title: string}>>
     */
    public static function attachTitles(array $formIdsByKey, array $titles)
    {
        $usage = [];

        foreach ($formIdsByKey as $key => $ids) {
            foreach (array_keys($ids) as $id) {
                // A meta row whose form was deleted is no use.
                if (isset($titles[$id])) {
                    $usage[$key][] = ['id' => $id, 'title' => $titles[$id]];
                }
            }
        }

        return $usage;
    }
}
