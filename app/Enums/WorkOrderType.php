<?php

namespace App\Enums;

enum WorkOrderType: string
{
    case Instalasi = 'INSTALASI';
    case Dismantle = 'DISMANTLE';
    case RequestVisit = 'REQUEST_VISIT';

    public function label(): string
    {
        return match ($this) {
            self::Instalasi => 'Instalasi Baru',
            self::Dismantle => 'Dismantle (Berhenti)',
            self::RequestVisit => 'Request Visit',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Instalasi => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20',
            self::Dismantle => 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-500/20',
            self::RequestVisit => 'bg-sky-500/15 text-sky-600 dark:text-sky-400 border border-sky-500/20',
        };
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
