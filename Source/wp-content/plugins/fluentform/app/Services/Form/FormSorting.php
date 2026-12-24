<?php

namespace FluentForm\App\Services\Form;

if (!defined('ABSPATH')) {
    exit;
}

class FormSorting
{
    const DEFAULT_COLUMN = 'id';

    protected static function plainColumns()
    {
        return ['id', 'title', 'status', 'type', 'created_at', 'updated_at'];
    }

    /** Keyed in the vocabulary the rows use, not the column names behind them. */
    public static function sortableKeys()
    {
        return array_merge(static::plainColumns(), ['total_Submissions', 'total_views']);
    }

    public static function apply($query, $column, $direction)
    {
        global $wpdb;

        $column = is_string($column) ? $column : '';
        $dir = 'ASC' === strtoupper($direction) ? 'ASC' : 'DESC';
        $forms = $wpdb->prefix . 'fluentform_forms';

        if ('total_Submissions' === $column) {
            $submissions = $wpdb->prefix . 'fluentform_submissions';

            // Excludes trashed, matching the count the row displays.
            $query->orderByRaw(
                "(SELECT COUNT(*) FROM {$submissions} s WHERE s.form_id = {$forms}.id AND s.status != 'trashed') {$dir}"
            );
            // Tie-break, or forms with equal counts reshuffle between pages.
            $query->orderBy('id', 'DESC');

            return;
        }

        if ('total_views' === $column) {
            $meta = $wpdb->prefix . 'fluentform_form_meta';

            // +0 because the view count is stored as meta text and would sort lexically.
            $query->orderByRaw(
                "(SELECT (m.value + 0) FROM {$meta} m WHERE m.form_id = {$forms}.id AND m.meta_key = '_total_views' LIMIT 1) {$dir}"
            );
            $query->orderBy('id', 'DESC');

            return;
        }

        if (!in_array($column, static::plainColumns(), true)) {
            $query->orderBy(static::DEFAULT_COLUMN, $dir);

            return;
        }

        if ('updated_at' === $column) {
            // Forms with a blank updated_at sort first in MySQL; push them last in both directions.
            $query->orderByRaw("({$forms}.updated_at IS NULL OR {$forms}.updated_at = '') ASC");
        }

        $query->orderBy($column, $dir);
    }
}
