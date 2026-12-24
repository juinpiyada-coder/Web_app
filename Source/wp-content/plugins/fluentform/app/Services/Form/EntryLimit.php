<?php

namespace FluentForm\App\Services\Form;

use FluentForm\App\Models\Submission;
use FluentForm\Framework\Helpers\ArrayHelper as Arr;
use FluentForm\Framework\Validator\ValidationException;

class EntryLimit
{
    /**
     * Entries counting toward the form's limit, or null when no limit applies.
     * With $upToId, only entries at or before that id are counted.
     */
    public static function count($form, $restrictions, $upToId = null, $excludeId = null)
    {
        if (
            !Arr::isTrue($restrictions, 'enabled')
            || !isset($restrictions['period'])
            || empty($restrictions['numberOfEntries'])
        ) {
            return null;
        }

        $col = 'created_at';
        $period = $restrictions['period'];

        $query = wpFluent()->table('fluentform_submissions')
            ->where('form_id', $form->id)
            ->where('status', '!=', 'trashed');

        if ($upToId) {
            $query->where('id', '<=', $upToId);
        }

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        if ('day' === $period) {
            $year = "YEAR(`{$col}`) = YEAR(NOW())";
            $month = "MONTH(`{$col}`) = MONTH(NOW())";
            $day = "DAY(`{$col}`) = DAY(NOW())";
            $query->whereRaw(wpFluent()->raw("{$year} AND {$month} AND {$day}"));
        } elseif ('week' === $period) {
            $query->whereRaw(
                wpFluent()->raw("YEARWEEK(`{$col}`, 1) = YEARWEEK(CURDATE(), 1)")
            );
        } elseif ('month' === $period) {
            $year = "YEAR(`{$col}`) = YEAR(NOW())";
            $month = "MONTH(`{$col}`) = MONTH(NOW())";
            $query->whereRaw(wpFluent()->raw("{$year} AND {$month}"));
        } elseif ('year' === $period) {
            $query->whereRaw(wpFluent()->raw("YEAR(`{$col}`) = YEAR(NOW())"));
        } elseif ('per_user_ip' === $period) {
            $query->where('ip', wpFluentForm('request')->getIp());
        } elseif ('per_user_id' === $period) {
            $userId = get_current_user_id();
            if (!$userId) {
                return null;
            }
            $query->where('user_id', $userId);
        }

        return $query->count();
    }

    public static function max($restrictions)
    {
        return (int) ceil((float) Arr::get($restrictions, 'numberOfEntries'));
    }

    /**
     * Pre-insert check; returns false when the form is full.
     */
    public static function allows($form, $restrictions)
    {
        $form->entryLimitPassed = null;
        $form->entryLimitKeptId = null;

        $count = static::count($form, $restrictions);
        if (null === $count) {
            return true;
        }

        if ($count >= static::max($restrictions)) {
            return false;
        }

        $form->entryLimitPassed = $restrictions;

        return true;
    }

    /**
     * Parallel submits can all pass allows(); id order settles who got in.
     * Only re-checks a submission that allows() passed, so a filter that lets a full form through still wins.
     *
     * @throws ValidationException
     */
    public static function rejectIfExceeded($form, $insertId)
    {
        if (empty($form->entryLimitPassed)) {
            return;
        }

        $restrictions = $form->entryLimitPassed;

        // A spam submission that keeps processing inserts again for payment; it holds one slot, not two.
        $keptId = empty($form->entryLimitKeptId) ? null : $form->entryLimitKeptId;

        $count = static::count($form, $restrictions, $insertId, $keptId);
        if (null === $count || $count <= static::max($restrictions)) {
            $form->entryLimitKeptId = $insertId;
            return;
        }

        Submission::where('id', $insertId)->delete();

        throw new ValidationException('', 422, null, [
            'errors' => [
                'restricted' => [
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Sanitized by fluentform_sanitize_html
                    fluentform_sanitize_html(static::reachedMessage($form, $restrictions)),
                ],
            ],
        ]);
    }

    public static function reachedMessage($form, $restrictions)
    {
        return apply_filters('fluentform/entry_limit_reached_message', Arr::get($restrictions, 'limitReachedMsg'), $form);
    }
}
