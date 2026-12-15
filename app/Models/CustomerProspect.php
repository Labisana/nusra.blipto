<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nama_calon_pelanggan
 * @property string|null $kontak
 * @property string $alamat
 * @property string $tipe_layanan
 * @property string|null $kebutuhan_bandwidth
 * @property float $latitude
 * @property float $longitude
 * @property string|null $nearest_odp_name
 * @property string|null $nearest_segment_name
 * @property float|null $distance_to_odp_meters
 * @property string $coverage_status
 * @property string|null $pic_sales
 * @property string|null $catatan
 * @property string $status
 */
class CustomerProspect extends Model
{
    public const COVERAGE_COVERABLE = 'COVERABLE';
    public const COVERAGE_CONDITIONAL = 'CONDITIONAL';
    public const COVERAGE_SURVEY = 'SURVEY';
    public const COVERAGE_OUT_OF_RANGE = 'OUT_OF_RANGE';

    protected $fillable = [
        'nama_calon_pelanggan',
        'kontak',
        'alamat',
        'tipe_layanan',
        'kebutuhan_bandwidth',
        'latitude',
        'longitude',
        'nearest_odp_name',
        'nearest_segment_name',
        'distance_to_odp_meters',
        'routing_method',
        'route_geometry',
        'coverage_status',
        'pic_sales',
        'catatan',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_to_odp_meters' => 'float',
            'route_geometry' => 'array',
        ];
    }
}
