<?php

namespace App\Enums;

enum Role: string
{
    case Manager = 'manager';
    case Spv = 'spv';
    case Admin = 'admin';
    case CoordinatorTs = 'coordinator_ts';
    case TsRepresentative = 'ts_representative';
    case TsArea = 'ts_area';
    case Teknisi = 'teknisi';

    public function label(): string
    {
        return match ($this) {
            self::Manager => 'Manager',
            self::Spv => 'SPV',
            self::Admin => 'Admin',
            self::CoordinatorTs => 'Coordinator Technical Support',
            self::TsRepresentative => 'Technical Support Representative',
            self::TsArea => 'Technical Support Area',
            self::Teknisi => 'Teknisi',
        };
    }

    public function isCoordinatorTs(): bool
    {
        return $this === self::CoordinatorTs;
    }

    /**
     * Cek apakah role termasuk tim teknis (Technical Support & Teknisi).
     */
    public function isTeknisi(): bool
    {
        return in_array($this, [
            self::Teknisi,
            self::TsRepresentative,
            self::TsArea,
        ], true);
    }

    /**
     * Manager, SPV, dan Admin dapat menambah, mengubah, dan menghapus data master serta menyetujui transaksi.
     */
    public function canManage(): bool
    {
        return ! $this->isTeknisi();
    }

    /**
     * Teknisi / Technical Support hanya boleh membuat transaksi barang masuk/keluar & laporan WO.
     */
    public function canViewReports(): bool
    {
        return ! $this->isTeknisi();
    }

    /**
     * Khusus Manager dan SPV yang dapat mengelola akun pengguna.
     */
    public function canManageUsers(): bool
    {
        return $this === self::Manager || $this === self::Spv;
    }

    /**
     * Khusus Manager dan SPV yang dapat menyetujui transaksi (Approval Hub).
     */
    public function canApprove(): bool
    {
        return $this === self::Manager || $this === self::Spv;
    }

    /**
     * Manager, SPV, dan Coordinator Technical Support dapat mengatur penjadwalan operasional & reguler activity.
     */
    public function canSchedule(): bool
    {
        return in_array($this, [
            self::Manager,
            self::Spv,
            self::CoordinatorTs,
        ], true);
    }

    /**
     * Manager, SPV, dan Coordinator Technical Support dapat melihat Rekap Kegiatan (Coordinator difilter per departemen).
     */
    public function canViewRecap(): bool
    {
        return in_array($this, [
            self::Manager,
            self::Spv,
            self::CoordinatorTs,
        ], true);
    }

    /**
     * Khusus Manager dan SPV yang dapat melihat Log Aktivitas sistem.
     */
    public function canViewActivityLogs(): bool
    {
        return $this === self::Manager || $this === self::Spv;
    }

    /**
     * Daftar role teknis untuk penugasan Work Order & rekap kegiatan teknisi.
     *
     * @return array<int, self>
     */
    public static function technicianRoles(): array
    {
        return [
            self::TsRepresentative,
            self::TsArea,
            self::Teknisi,
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $role): array => ['value' => $role->value, 'label' => $role->label()],
            [
                self::Manager,
                self::Spv,
                self::Admin,
                self::CoordinatorTs,
                self::TsRepresentative,
                self::TsArea,
                self::Teknisi,
            ],
        );
    }
}
