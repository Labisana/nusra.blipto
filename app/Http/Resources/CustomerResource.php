<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cabang' => $this->cabang,
            'item' => $this->item,
            'tipe_pelanggan' => $this->tipe_pelanggan?->value ?? (string) $this->tipe_pelanggan,
            'cid' => $this->cid,
            'sid' => $this->sid,
            'status' => $this->status?->value ?? (string) $this->status,
            'nama_pelanggan' => $this->nama_pelanggan,
            'area' => $this->area,
            'sales' => $this->sales,
            'alamat' => $this->alamat,
            'koordinat' => $this->koordinat,
            'pic' => $this->pic,
            'kontak' => $this->kontak,
            'email' => $this->email,
            'lastmile' => $this->lastmile,
            'produk' => $this->produk,
            'bandwidth_main' => $this->bandwidth_main,
            'bandwidth_2nd' => $this->bandwidth_2nd,
            'bandwidth_3rd' => $this->bandwidth_3rd,
            'service' => $this->service,
            'aplikasi' => $this->aplikasi,
            'main_link' => $this->main_link,
            'backup_link' => $this->backup_link,
            'segment' => $this->segment,
            'klasifikasi_pelanggan' => $this->klasifikasi_pelanggan,
            'visit' => $this->visit,
            'bts_bsc_id' => $this->bts_bsc_id,
            'bts_bsc' => $this->relationLoaded('btsBsc') && $this->btsBsc ? [
                'id' => $this->btsBsc->id,
                'nama' => $this->btsBsc->nama,
                'alamat' => $this->btsBsc->alamat,
                'status' => $this->btsBsc->status?->value ?? (string) $this->btsBsc->status,
            ] : null,
            'jenis_router' => $this->jenis_router,
            'onu_ont' => $this->onu_ont,
            'odp' => $this->odp,
            'pon_port' => $this->pon_port,
            'radio_station' => $this->radio_station,
            'ap_sektor' => $this->ap_sektor,
            'latest_work_order' => $this->relationLoaded('latestWorkOrder') && $this->latestWorkOrder ? [
                'id' => $this->latestWorkOrder->id,
                'wo_number' => $this->latestWorkOrder->wo_number,
                'status' => $this->latestWorkOrder->status?->value ?? (string) $this->latestWorkOrder->status,
                'status_label' => method_exists($this->latestWorkOrder->status, 'label') ? $this->latestWorkOrder->status->label() : (string) $this->latestWorkOrder->status,
                'badge_class' => method_exists($this->latestWorkOrder->status, 'badgeClass') ? $this->latestWorkOrder->status->badgeClass() : 'bg-muted text-muted-foreground',
            ] : null,
            'devices' => $this->relationLoaded('devices') ? array_values($this->devices->filter(function ($d) {
                if ($d->category === 'aktif' && (empty($d->serial_number) || $d->serial_number === '-')) {
                    $hasSerializedActive = $this->devices->contains(function ($other) {
                        return $other->category === 'aktif' && !empty($other->serial_number) && $other->serial_number !== '-';
                    });
                    if ($hasSerializedActive) {
                        return false;
                    }
                }
                return true;
            })->map(fn ($d) => [
                'id' => $d->id,
                'customer_id' => $d->customer_id,
                'category' => $d->category,
                'jenis_perangkat' => $d->jenis_perangkat,
                'merk' => $d->merk,
                'tipe_model' => $d->tipe_model,
                'serial_number' => $d->serial_number,
                'mac_address' => $d->mac_address,
                'spesifikasi' => $d->spesifikasi,
                'jumlah' => (float) $d->jumlah,
                'satuan' => $d->satuan,
                'tahun_pasang' => (int) $d->tahun_pasang,
                'tanggal_pasang' => $d->tanggal_pasang?->format('Y-m-d'),
                'kondisi' => $d->kondisi,
                'status' => $d->status,
                'lokasi_titik' => $d->lokasi_titik,
                'keterangan' => $d->keterangan,
            ])->all()) : [],
            'active_devices_count' => $this->relationLoaded('devices')
                ? $this->devices->filter(function ($d) {
                    if ($d->category !== 'aktif') {
                        return false;
                    }
                    if (empty($d->serial_number) || $d->serial_number === '-') {
                        return ! $this->devices->contains(fn ($o) => $o->category === 'aktif' && !empty($o->serial_number) && $o->serial_number !== '-');
                    }
                    return true;
                })->count()
                : 0,
            'passive_devices_count' => $this->relationLoaded('devices') ? $this->devices->where('category', 'pasif')->count() : 0,
            'serial_numbers' => $this->relationLoaded('serialNumbers') ? array_values($this->serialNumbers->map(fn ($s) => [
                'id' => $s->id,
                'serial_number' => $s->serial_number,
                'item_id' => $s->item_id,
                'item_name' => $s->item?->name ?? 'Device',
                'status' => $s->status?->value ?? (string) $s->status,
            ])->all()) : [],
        ];
    }
}
