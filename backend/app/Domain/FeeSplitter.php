<?php

namespace App\Domain;

final class FeeSplitter
{
    /** Integer cents; the first remainder attendees pay one extra cent. */
    public static function split(int $totalCents, array $userIds): array
    {
        if ($totalCents < 0) {
            throw new \InvalidArgumentException('费用不能为负数');
        }
        $userIds = array_values(array_unique($userIds));
        sort($userIds, SORT_NUMERIC);
        if (! $userIds) {
            return [];
        }
        $base = intdiv($totalCents, count($userIds));
        $remainder = $totalCents % count($userIds);
        $result = [];
        foreach ($userIds as $index => $id) {
            $result[$id] = $base + ($index < $remainder ? 1 : 0);
        }

        return $result;
    }
}
