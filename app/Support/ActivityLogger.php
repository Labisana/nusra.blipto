<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;

class ActivityLogger
{
    /**
     * Catat aktivitas ke tabel activity_logs
     *
     * @param  string  $action  Aksi yang dilakukan (CREATE, UPDATE, DELETE, APPROVE, REJECT, SCHEDULE, SUBMIT, dll)
     * @param  string  $module  Modul sistem (transaksi_masuk, transaksi_keluar, work_order, pelanggan, stok, bts_bsc, pengguna, auth)
     * @param  string  $description  Penjelasan deskriptif dalam bahasa Indonesia
     * @param  Model|null  $subject  Model objek yang diproses
     * @param  string|null  $subjectRef  Nomor referensi atau nama objek (e.g. WO-202611-0001, DO-..., C-001)
     * @param  array<string, mixed>|null  $properties  Detail data tambahan / payload
     * @param  User|null  $user  User pelaku aktivitas (opsional, default: auth user)
     */
    public static function log(
        string $action,
        string $module,
        string $description,
        ?Model $subject = null,
        ?string $subjectRef = null,
        ?array $properties = null,
        ?User $user = null,
    ): ?ActivityLog {
        try {
            $actor = $user ?? auth()->user();

            $ref = $subjectRef;
            if (! $ref && $subject) {
                $ref = $subject->reference
                    ?? $subject->wo_number
                    ?? $subject->nama_pelanggan
                    ?? $subject->name
                    ?? $subject->nama
                    ?? $subject->sku
                    ?? ($subject->getKey() ? "#{$subject->getKey()}" : null);
            }

            return ActivityLog::query()->create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name ?? 'Sistem',
                'user_role' => $actor?->role?->value ?? ($actor ? (string) $actor->role : 'system'),
                'action' => strtoupper($action),
                'module' => $module,
                'subject_type' => $subject ? get_class($subject) : null,
                'subject_id' => $subject?->getKey(),
                'subject_ref' => $ref,
                'description' => $description,
                'properties' => $properties,
                'ip_address' => Request::ip(),
                'user_agent' => Request::userAgent() ? substr(Request::userAgent(), 0, 500) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Jangan gagalkan transaksi utama jika log gagal
            report($e);
            return null;
        }
    }
}
