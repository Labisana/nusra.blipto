<?php

namespace App\Enums;

enum WorkOrderStatus: string
{
    case PendingSchedule = 'PENDING_SCHEDULE';
    case Scheduled = 'SCHEDULED';
    case InProgress = 'IN_PROGRESS';
    case PendingContinuation = 'PENDING_CONTINUATION';
    case WaitingVerification = 'WAITING_VERIFICATION';
    case RevisionNeeded = 'REVISION_NEEDED';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::PendingSchedule => 'Menunggu Jadwal',
            self::Scheduled => 'Terjadwal',
            self::InProgress => 'Sedang Dikerjakan',
            self::PendingContinuation => 'Lanjut Besok',
            self::WaitingVerification => 'Menunggu Verifikasi',
            self::RevisionNeeded => 'Perlu Revisi',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PendingSchedule => 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/20',
            self::Scheduled => 'bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-500/20',
            self::InProgress => 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-500/20',
            self::PendingContinuation => 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/20',
            self::WaitingVerification => 'bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-500/20',
            self::RevisionNeeded => 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/20',
            self::Completed => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20',
            self::Cancelled => 'bg-zinc-500/15 text-zinc-600 dark:text-zinc-400 border border-zinc-500/20',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
