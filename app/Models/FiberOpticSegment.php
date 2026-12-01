<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $no
 * @property string $segmen_id
 * @property string $nama_segmen
 * @property string|null $area_kota
 * @property string $klasifikasi
 * @property string $letak_kabel
 * @property int $jumlah_core
 * @property float $panjang_kabel
 * @property string|null $target_month
 * @property int $jumlah_tiang
 * @property int $jumlah_slack
 * @property string|null $odc
 * @property string|null $jb
 * @property string|null $odp
 * @property array<int, array{0: float, 1: float}>|null $coordinates
 * @property array<int, array{type: string, name: string, lat: float, lng: float}>|null $map_nodes
 * @property string|null $color
 * @property string|null $keterangan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class FiberOpticSegment extends Model
{
    use HasFactory;

    protected $fillable = [
        'no',
        'segmen_id',
        'nama_segmen',
        'area_kota',
        'klasifikasi',
        'letak_kabel',
        'jumlah_core',
        'panjang_kabel',
        'target_month',
        'jumlah_tiang',
        'jumlah_slack',
        'odc',
        'jb',
        'odp',
        'coordinates',
        'map_nodes',
        'color',
        'keterangan',
    ];

    protected function casts(): array
    {
        return [
            'no' => 'integer',
            'jumlah_core' => 'integer',
            'panjang_kabel' => 'float',
            'jumlah_tiang' => 'integer',
            'jumlah_slack' => 'integer',
            'coordinates' => 'array',
            'map_nodes' => 'array',
        ];
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $sub) use ($term): void {
            $sub->where('segmen_id', 'like', "%{$term}%")
                ->orWhere('nama_segmen', 'like', "%{$term}%")
                ->orWhere('area_kota', 'like', "%{$term}%")
                ->orWhere('klasifikasi', 'like', "%{$term}%")
                ->orWhere('letak_kabel', 'like', "%{$term}%")
                ->orWhere('target_month', 'like', "%{$term}%");
        });
    }

    /**
     * Hitung panjang total jalur koordinat (dalam meter) menggunakan rumus Haversine.
     *
     * @param  array<int, array{0: float, 1: float}>  $coordinates
     */
    public static function calculateLengthMeters(array $coordinates): float
    {
        if (count($coordinates) < 2) {
            return 0.0;
        }

        $earthRadius = 6371000; // meter
        $total = 0.0;

        for ($i = 0; $i < count($coordinates) - 1; $i++) {
            $lat1 = deg2rad((float) $coordinates[$i][0]);
            $lon1 = deg2rad((float) $coordinates[$i][1]);
            $lat2 = deg2rad((float) $coordinates[$i + 1][0]);
            $lon2 = deg2rad((float) $coordinates[$i + 1][1]);

            $dLat = $lat2 - $lat1;
            $dLon = $lon2 - $lon1;

            $a = sin($dLat / 2) * sin($dLat / 2)
                + cos($lat1) * cos($lat2) * sin($dLon / 2) * sin($dLon / 2);
            $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

            $total += $earthRadius * $c;
        }

        return round($total, 2);
    }

    public function resolvedColor(): string
    {
        if ($this->color) {
            return $this->color;
        }

        return strtolower($this->klasifikasi) === 'backbone' ? '#fb4f00' : '#0ea5e9';
    }
}
