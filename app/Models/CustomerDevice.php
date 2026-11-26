<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $category // 'aktif' | 'pasif'
 * @property string $jenis_perangkat
 * @property string|null $merk
 * @property string|null $tipe_model
 * @property string|null $serial_number
 * @property string|null $mac_address
 * @property string|null $spesifikasi
 * @property float $jumlah
 * @property string $satuan
 * @property int $tahun_pasang
 * @property Carbon|null $tanggal_pasang
 * @property string $kondisi
 * @property string $status
 * @property string|null $lokasi_titik
 * @property string|null $keterangan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 */
class CustomerDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'category',
        'jenis_perangkat',
        'merk',
        'tipe_model',
        'serial_number',
        'mac_address',
        'spesifikasi',
        'jumlah',
        'satuan',
        'tahun_pasang',
        'tanggal_pasang',
        'kondisi',
        'status',
        'lokasi_titik',
        'keterangan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun_pasang' => 'integer',
            'tanggal_pasang' => 'date',
            'jumlah' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (CustomerDevice $device): void {
            if (filled($device->tanggal_pasang)) {
                $device->tahun_pasang = (int) Carbon::parse($device->tanggal_pasang)->format('Y');
            } elseif (empty($device->tahun_pasang)) {
                $device->tahun_pasang = (int) date('Y');
            }
        });
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function isAktif(): bool
    {
        return strtolower($this->category) === 'aktif';
    }

    public function isPasif(): bool
    {
        return strtolower($this->category) === 'pasif';
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeCategory(Builder $query, ?string $category): Builder
    {
        return $query->when(
            filled($category) && $category !== 'semua',
            fn (Builder $query): Builder => $query->where('category', strtolower($category))
        );
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeYear(Builder $query, int|string|null $year): Builder
    {
        return $query->when(
            filled($year) && $year !== 'semua' && is_numeric($year),
            fn (Builder $query): Builder => $query->where('tahun_pasang', (int) $year)
        );
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $query->when(
            filled($status) && $status !== 'semua',
            fn (Builder $query): Builder => $query->where('status', $status)
        );
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeCondition(Builder $query, ?string $condition): Builder
    {
        return $query->when(
            filled($condition) && $condition !== 'semua',
            fn (Builder $query): Builder => $query->where('kondisi', $condition)
        );
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when(
            filled($term),
            fn (Builder $query): Builder => $query->where(function (Builder $query) use ($term): void {
                $query->where('jenis_perangkat', 'like', "%{$term}%")
                    ->orWhere('merk', 'like', "%{$term}%")
                    ->orWhere('tipe_model', 'like', "%{$term}%")
                    ->orWhere('serial_number', 'like', "%{$term}%")
                    ->orWhere('mac_address', 'like', "%{$term}%")
                    ->orWhere('spesifikasi', 'like', "%{$term}%")
                    ->orWhere('lokasi_titik', 'like', "%{$term}%")
                    ->orWhere('keterangan', 'like', "%{$term}%")
                    ->orWhereHas('customer', function (Builder $query) use ($term): void {
                        $query->where('nama_pelanggan', 'like', "%{$term}%")
                            ->orWhere('cid', 'like', "%{$term}%")
                            ->orWhere('cabang', 'like', "%{$term}%");
                    });
            })
        );
    }
}
