<?php

namespace App\Domain;

use App\Enums\SignupStatus;
use App\Exceptions\ApiException;

/** Pure roster rules. Production callers must hold the parent game row lock. */
final class Roster
{
    private array $members = [];

    private array $changed = [];

    public function __construct(private int $capacity, array $members = [])
    {
        if ($capacity < 1) {
            throw new \InvalidArgumentException('Capacity must be positive.');
        }
        foreach ($members as $member) {
            $this->members[(int) $member['user_id']] = $member;
        }
    }

    public function join(int $userId, int $now): array
    {
        $existing = $this->members[$userId] ?? null;
        if ($existing && $existing['status'] !== SignupStatus::CANCELLED) {
            return $existing;
        }
        $member = array_merge($existing ?? [], [
            'user_id' => $userId,
            'status' => $this->countConfirmed() < $this->capacity ? SignupStatus::CONFIRMED : SignupStatus::WAITLISTED,
            'queued_at' => max($now, $this->lastQueueTime() + 1), 'checked_in_at' => 0,
        ]);
        $this->save($member);

        return $member;
    }

    public function leave(int $userId): ?int
    {
        $member = $this->members[$userId] ?? null;
        if (! $member || $member['status'] === SignupStatus::CANCELLED) {
            return null;
        }
        $wasConfirmed = $member['status'] === SignupStatus::CONFIRMED;
        $member['status'] = SignupStatus::CANCELLED;
        $member['checked_in_at'] = 0;
        $this->save($member);
        if (! $wasConfirmed) {
            return null;
        }
        $waiting = array_filter($this->members, fn ($row) => $row['status'] === SignupStatus::WAITLISTED);
        usort($waiting, fn ($a, $b) => [$a['queued_at'], $a['id'] ?? PHP_INT_MAX, $a['user_id']] <=> [$b['queued_at'], $b['id'] ?? PHP_INT_MAX, $b['user_id']]);
        if (! $waiting) {
            return null;
        }
        $next = $waiting[0];
        $next['status'] = SignupStatus::CONFIRMED;
        $this->save($next);

        return (int) $next['user_id'];
    }

    public function checkIn(int $userId, int $now): void
    {
        $member = $this->members[$userId] ?? null;
        if (! $member || $member['status'] !== SignupStatus::CONFIRMED) {
            throw new ApiException('只有正式报名的球友可以签到');
        }
        if ((int) $member['checked_in_at'] > 0) {
            return;
        }
        $member['checked_in_at'] = $now;
        $this->save($member);
    }

    /** Returns newly promoted members, preserving their original queue order. */
    public function resize(int $capacity): array
    {
        if ($capacity < 1 || $capacity < $this->countConfirmed()) {
            throw new ApiException('正式名额不能少于当前正式报名人数');
        }
        $this->capacity = $capacity;
        $waiting = array_filter($this->members, fn ($row) => $row['status'] === SignupStatus::WAITLISTED);
        usort($waiting, fn ($a, $b) => [$a['queued_at'], $a['id'] ?? PHP_INT_MAX, $a['user_id']] <=> [$b['queued_at'], $b['id'] ?? PHP_INT_MAX, $b['user_id']]);
        $promoted = array_slice($waiting, 0, max(0, $capacity - $this->countConfirmed()));
        foreach ($promoted as &$member) {
            $member['status'] = SignupStatus::CONFIRMED;
            $this->save($member);
        }

        return $promoted;
    }

    public function cancelAll(): void
    {
        foreach ($this->members as $member) {
            if ($member['status'] === SignupStatus::CANCELLED) {
                continue;
            }
            $member['status'] = SignupStatus::CANCELLED;
            $member['checked_in_at'] = 0;
            $this->save($member);
        }
    }

    public function countConfirmed(): int
    {
        return count(array_filter($this->members, fn ($row) => $row['status'] === SignupStatus::CONFIRMED));
    }

    public function changes(): array
    {
        return array_values($this->changed);
    }

    public function members(): array
    {
        return array_values($this->members);
    }

    private function lastQueueTime(): int
    {
        return $this->members ? max(array_column($this->members, 'queued_at')) : 0;
    }

    private function save(array $member): void
    {
        $this->members[$member['user_id']] = $member;
        $this->changed[$member['user_id']] = $member;
    }
}
