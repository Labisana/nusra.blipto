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
            'tipe_pelanggan' => $this->tipe_pelanggan->value,
            'cid' => $this->cid,
            'sid' => $this->sid,
            'status' => $this->status->value,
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
            'bts_bsc' => $this->whenLoaded('btsBsc', fn (): BtsBscResource => new BtsBscResource($this->btsBsc)),
            'jenis_router' => $this->jenis_router,
            'onu_ont' => $this->onu_ont,
            'odp' => $this->odp,
            'pon_port' => $this->pon_port,
            'radio_station' => $this->radio_station,
            'ap_sektor' => $this->ap_sektor,
            'jumlah_ap' => $this->jumlah_ap,
            'merk_ap' => $this->merk_ap,
            'tipe_ap' => $this->tipe_ap,
            'latest_work_order' => $this->whenLoaded('latestWorkOrder', fn () => $this->latestWorkOrder ? [
                'id' => $this->latestWorkOrder->id,
                'wo_number' => $this->latestWorkOrder->wo_number,
                'status' => $this->latestWorkOrder->status->value,
                'status_label' => $this->latestWorkOrder->status->label(),
                'badge_class' => $this->latestWorkOrder->status->badgeClass(),
            ] : null),
            'devices' => $this->whenLoaded('devices', fn () => $this->devices->map(fn ($d) => [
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
            ])),
            'active_devices_count' => $this->whenLoaded('devices', fn () => $this->devices->where('category', 'aktif')->count()),
            'passive_devices_count' => $this->whenLoaded('devices', fn () => $this->devices->where('category', 'pasif')->count()),
        ];
    }
}
