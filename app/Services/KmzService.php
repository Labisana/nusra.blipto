<?php

namespace App\Services;

use App\Models\FiberOpticSegment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class KmzService
{
    /**
     * Export daftar segmen fiber optik menjadi file KMZ (ZIP berisi doc.kml).
     *
     * @param  Collection<int, FiberOpticSegment>  $segments
     */
    public function exportToKmz(Collection $segments): string
    {
        $kmlContent = $this->buildKml($segments);

        $tmpFile = tempnam(sys_get_temp_dir(), 'fo_kmz_');
        if ($tmpFile === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk export KMZ.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Gagal membuat arsip KMZ.');
        }

        $zip->addFromString('doc.kml', $kmlContent);
        $zip->close();

        return $tmpFile;
    }

    /**
     * Generate string XML KML standar Google Earth (dengan Style, Folder, ExtendedData, dan LineString).
     *
     * @param  Collection<int, FiberOpticSegment>  $segments
     */
    public function buildKml(Collection $segments): string
    {
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><kml xmlns="http://www.opengis.net/kml/2.2"></kml>');
        $document = $xml->addChild('Document');
        $document->addChild('name', 'Infrastruktur Fiber Optik - BLiP Nusra');
        $document->addChild('description', htmlspecialchars('Export Data Infrastruktur Fiber Optik (Backbone & Distribusi)', ENT_XML1 | ENT_COMPAT, 'UTF-8'));

        // KML colors are AABBGGRR (alpha, blue, green, red)
        $styles = [
            'backbone-udara' => ['color' => 'ff004ffb', 'width' => '4'], // #fb4f00
            'backbone-darat' => ['color' => 'ff2626dc', 'width' => '4'], // #dc2626
            'distribusi-udara' => ['color' => 'ffe9a50e', 'width' => '3'], // #0ea5e9
            'distribusi-darat' => ['color' => 'ff946902', 'width' => '3'], // #026994
        ];

        foreach ($styles as $id => $cfg) {
            $style = $document->addChild('Style');
            $style->addAttribute('id', $id);
            $lineStyle = $style->addChild('LineStyle');
            $lineStyle->addChild('color', $cfg['color']);
            $lineStyle->addChild('width', $cfg['width']);
        }

        $grouped = $segments->groupBy(fn (FiberOpticSegment $s) => $s->klasifikasi ?: 'Distribusi');

        foreach ($grouped as $klasifikasi => $items) {
            $folder = $document->addChild('Folder');
            $folder->addChild('name', htmlspecialchars($klasifikasi, ENT_XML1 | ENT_COMPAT, 'UTF-8'));

            foreach ($items as $seg) {
                $placemark = $folder->addChild('Placemark');
                $displayName = trim("{$seg->segmen_id} - {$seg->nama_segmen}");
                $placemark->addChild('name', htmlspecialchars($displayName, ENT_XML1 | ENT_COMPAT, 'UTF-8'));

                $styleKey = strtolower($seg->klasifikasi) === 'backbone' ? 'backbone' : 'distribusi';
                $letakKey = strtolower($seg->letak_kabel) === 'darat' ? 'darat' : 'udara';
                $placemark->addChild('styleUrl', "#{$styleKey}-{$letakKey}");

                $descHtml = sprintf(
                    '<table border="1" cellpadding="4" cellspacing="0" style="border-collapse:collapse;font-family:sans-serif;font-size:12px;">'
                    .'<tr><td><b>No</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Segmen ID</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Nama / Segmen</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Area / Kota</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Klasifikasi</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Letak Kabel</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Jumlah Core</b></td><td>%d Core</td></tr>'
                    .'<tr><td><b>Panjang Kabel</b></td><td>%s m</td></tr>'
                    .'<tr><td><b>Target Month (Visit)</b></td><td>%s</td></tr>'
                    .'<tr><td><b>Jumlah Tiang</b></td><td>%d</td></tr>'
                    .'<tr><td><b>Jumlah Slack</b></td><td>%d</td></tr>'
                    .'<tr><td><b>ODC</b></td><td>%s</td></tr>'
                    .'<tr><td><b>JB</b></td><td>%s</td></tr>'
                    .'<tr><td><b>ODP</b></td><td>%s</td></tr>'
                    .'</table>',
                    e((string) ($seg->no ?? '-')),
                    e($seg->segmen_id),
                    e($seg->nama_segmen),
                    e($seg->area_kota ?? '-'),
                    e($seg->klasifikasi),
                    e($seg->letak_kabel),
                    (int) $seg->jumlah_core,
                    number_format((float) $seg->panjang_kabel, 2, '.', ''),
                    e($seg->target_month ?? '-'),
                    (int) $seg->jumlah_tiang,
                    (int) $seg->jumlah_slack,
                    e($seg->odc ?? '-'),
                    e($seg->jb ?? '-'),
                    e($seg->odp ?? '-'),
                );
                $placemark->addChild('description', htmlspecialchars($descHtml, ENT_XML1 | ENT_COMPAT, 'UTF-8'));

                $extData = $placemark->addChild('ExtendedData');
                $fields = [
                    'no' => (string) ($seg->no ?? ''),
                    'segmen_id' => $seg->segmen_id,
                    'nama_segmen' => $seg->nama_segmen,
                    'area_kota' => $seg->area_kota ?? '',
                    'klasifikasi' => $seg->klasifikasi,
                    'letak_kabel' => $seg->letak_kabel,
                    'jumlah_core' => (string) $seg->jumlah_core,
                    'panjang_kabel' => (string) $seg->panjang_kabel,
                    'target_month' => $seg->target_month ?? '',
                    'jumlah_tiang' => (string) $seg->jumlah_tiang,
                    'jumlah_slack' => (string) $seg->jumlah_slack,
                    'odc' => $seg->odc ?? '',
                    'jb' => $seg->jb ?? '',
                    'odp' => $seg->odp ?? '',
                ];
                foreach ($fields as $key => $val) {
                    $dataNode = $extData->addChild('Data');
                    $dataNode->addAttribute('name', $key);
                    $dataNode->addChild('value', htmlspecialchars($val, ENT_XML1 | ENT_COMPAT, 'UTF-8'));
                }

                $coords = $seg->coordinates ?? [];
                if (count($coords) >= 2) {
                    $lineString = $placemark->addChild('LineString');
                    $lineString->addChild('tessellate', '1');
                    $coordStrings = array_map(
                        fn (array $pt) => sprintf('%s,%s,0', (float) $pt[1], (float) $pt[0]),
                        $coords,
                    );
                    $lineString->addChild('coordinates', implode(' ', $coordStrings));
                } elseif (count($coords) === 1) {
                    $point = $placemark->addChild('Point');
                    $point->addChild('coordinates', sprintf('%s,%s,0', (float) $coords[0][1], (float) $coords[0][0]));
                }

                // Export node peletakan infrastruktur (Tiang, Slack, ODC, JB, ODP)
                foreach ($seg->map_nodes ?? [] as $nodeItem) {
                    if (! isset($nodeItem['lat'], $nodeItem['lng'], $nodeItem['type'])) {
                        continue;
                    }
                    $nodePm = $folder->addChild('Placemark');
                    $nodeLabel = trim((string) ($nodeItem['name'] ?? $nodeItem['type']));
                    $nodePm->addChild('name', htmlspecialchars("{$nodeItem['type']}: {$nodeLabel}", ENT_XML1 | ENT_COMPAT, 'UTF-8'));

                    $nodeExt = $nodePm->addChild('ExtendedData');
                    foreach ([
                        'node_type' => (string) $nodeItem['type'],
                        'node_name' => $nodeLabel,
                        'segmen_id' => $seg->segmen_id,
                    ] as $k => $v) {
                        $dn = $nodeExt->addChild('Data');
                        $dn->addAttribute('name', $k);
                        $dn->addChild('value', htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8'));
                    }

                    $nodePt = $nodePm->addChild('Point');
                    $nodePt->addChild('coordinates', sprintf('%s,%s,0', (float) $nodeItem['lng'], (float) $nodeItem['lat']));
                }
            }
        }

        $dom = dom_import_simplexml($xml)->ownerDocument;
        if ($dom) {
            $dom->formatOutput = true;

            return $dom->saveXML() ?: '';
        }

        return $xml->asXML() ?: '';
    }

    /**
     * Impor file KMZ atau KML ke database fiber_optic_segments.
     *
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importFromFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $kmlString = null;

        if ($ext === 'kmz') {
            $zip = new ZipArchive;
            if ($zip->open($file->getRealPath()) !== true) {
                throw new RuntimeException('File KMZ tidak dapat dibuka atau rusak.');
            }

            // Cari doc.kml atau file .kml pertama di dalam arsip
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if ($entryName && str_ends_with(strtolower($entryName), '.kml')) {
                    $kmlString = $zip->getFromIndex($i) ?: null;
                    if (strtolower(basename($entryName)) === 'doc.kml') {
                        break;
                    }
                }
            }
            $zip->close();
        } else {
            $kmlString = file_get_contents($file->getRealPath()) ?: null;
        }

        if (! $kmlString) {
            throw new RuntimeException('Tidak ditemukan file KML valid di dalam dokumen yang diunggah.');
        }

        return $this->importFromKmlString($kmlString);
    }

    /**
     * @return array{created: int, updated: int, skipped: int}
     */
    public function importFromKmlString(string $kmlString): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($kmlString);
        if (! $xml) {
            libxml_clear_errors();
            throw new RuntimeException('Format XML KML tidak valid.');
        }

        $placemarks = [];
        $this->collectPlacemarks($xml, null, $placemarks);

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($placemarks, &$created, &$updated, &$skipped): void {
            $nextNo = ((int) FiberOpticSegment::query()->max('no')) + 1;
            $pendingNodesBySegmen = [];

            foreach ($placemarks as $entry) {
                /** @var SimpleXMLElement $pm */
                $pm = $entry['node'];
                $folderName = $entry['folder'];

                $coords = $this->extractCoordinates($pm);
                if (empty($coords)) {
                    $skipped++;
                    continue;
                }

                $ext = $this->extractExtendedData($pm);
                $rawName = trim((string) ($pm->name ?? ''));
                $desc = trim((string) ($pm->description ?? ''));

                // Fallback parse dari description jika ExtendedData kosong
                if (empty($ext) && $desc !== '') {
                    $ext = $this->parseDescriptionFallback($desc);
                }

                // Cek apakah placemark ini adalah titik peletakan infrastruktur (Tiang, Slack, ODC, JB, ODP)
                $nodeType = trim((string) ($ext['node_type'] ?? ''));
                if ($nodeType !== '' && in_array($nodeType, ['Tiang', 'Slack', 'ODC', 'JB', 'ODP'], true) && count($coords) >= 1) {
                    $nodeSegmenId = trim((string) ($ext['segmen_id'] ?? ''));
                    if ($nodeSegmenId !== '') {
                        $pendingNodesBySegmen[$nodeSegmenId][] = [
                            'type' => $nodeType,
                            'name' => trim((string) ($ext['node_name'] ?? $rawName ?: $nodeType)),
                            'lat' => (float) $coords[0][0],
                            'lng' => (float) $coords[0][1],
                        ];
                        continue;
                    }
                }

                $segmenId = trim((string) ($ext['segmen_id'] ?? $ext['segment_id'] ?? $ext['id_segmen'] ?? ''));
                $namaSegmen = trim((string) ($ext['nama_segmen'] ?? $ext['nama'] ?? $ext['segmen'] ?? ''));

                if ($namaSegmen === '' && $rawName !== '') {
                    // Coba pisahkan format "SEGMEN_ID - Nama Segmen"
                    if (str_contains($rawName, ' - ')) {
                        [$partId, $partName] = explode(' - ', $rawName, 2);
                        if ($segmenId === '') {
                            $segmenId = trim($partId);
                        }
                        $namaSegmen = trim($partName);
                    } else {
                        $namaSegmen = $rawName;
                    }
                }

                if ($namaSegmen === '') {
                    $namaSegmen = 'Segmen FO ' . ($segmenId ?: $nextNo);
                }

                if ($segmenId === '') {
                    $segmenId = 'FO-IMP-' . str_pad((string) $nextNo, 3, '0', STR_PAD_LEFT);
                }

                $rawKlasifikasi = strtolower(trim((string) ($ext['klasifikasi'] ?? $ext['classification'] ?? $folderName ?? '')));
                $klasifikasi = str_contains($rawKlasifikasi, 'backbone') ? 'Backbone' : 'Distribusi';

                $rawLetak = strtolower(trim((string) ($ext['letak_kabel'] ?? $ext['letak'] ?? $ext['posisi'] ?? $ext['cable_type'] ?? '')));
                $letakKabel = str_contains($rawLetak, 'darat') || str_contains($rawLetak, 'tanam') || str_contains($rawLetak, 'duct')
                    ? 'Darat'
                    : 'Udara';

                $noVal = isset($ext['no']) && is_numeric($ext['no']) ? (int) $ext['no'] : null;
                $areaKota = trim((string) ($ext['area_kota'] ?? $ext['area'] ?? $ext['kota'] ?? $ext['city'] ?? '')) ?: null;

                $coreRaw = preg_replace('/[^0-9]/', '', (string) ($ext['jumlah_core'] ?? $ext['core'] ?? $ext['cores'] ?? ''));
                $jumlahCore = $coreRaw !== '' ? (int) $coreRaw : 12;

                $panjangRaw = str_replace([',', 'm', 'M', ' '], ['.', '', '', ''], (string) ($ext['panjang_kabel'] ?? $ext['panjang'] ?? $ext['length'] ?? ''));
                $panjangKabel = is_numeric($panjangRaw) && (float) $panjangRaw > 0
                    ? (float) $panjangRaw
                    : FiberOpticSegment::calculateLengthMeters($coords);

                $targetMonth = trim((string) ($ext['target_month'] ?? $ext['target_visit'] ?? $ext['visit'] ?? $ext['target'] ?? '')) ?: null;

                $tiangRaw = preg_replace('/[^0-9]/', '', (string) ($ext['jumlah_tiang'] ?? $ext['tiang'] ?? ''));
                $slackRaw = preg_replace('/[^0-9]/', '', (string) ($ext['jumlah_slack'] ?? $ext['slack'] ?? ''));
                $odcVal = trim((string) ($ext['odc'] ?? '')) ?: null;
                $jbVal = trim((string) ($ext['jb'] ?? '')) ?: null;
                $odpVal = trim((string) ($ext['odp'] ?? '')) ?: null;

                $existing = FiberOpticSegment::query()->where('segmen_id', $segmenId)->first();

                $payload = [
                    'no' => $noVal ?? ($existing?->no ?? $nextNo),
                    'nama_segmen' => $namaSegmen,
                    'area_kota' => $areaKota,
                    'klasifikasi' => $klasifikasi,
                    'letak_kabel' => $letakKabel,
                    'jumlah_core' => $jumlahCore,
                    'panjang_kabel' => $panjangKabel,
                    'target_month' => $targetMonth,
                    'jumlah_tiang' => $tiangRaw !== '' ? (int) $tiangRaw : ($existing?->jumlah_tiang ?? 0),
                    'jumlah_slack' => $slackRaw !== '' ? (int) $slackRaw : ($existing?->jumlah_slack ?? 0),
                    'odc' => $odcVal ?? $existing?->odc,
                    'jb' => $jbVal ?? $existing?->jb,
                    'odp' => $odpVal ?? $existing?->odp,
                    'coordinates' => $coords,
                ];

                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    FiberOpticSegment::query()->create(array_merge($payload, [
                        'segmen_id' => $segmenId,
                    ]));
                    $created++;
                    $nextNo++;
                }
            }

            foreach ($pendingNodesBySegmen as $nodeSegId => $nodes) {
                $seg = FiberOpticSegment::query()->where('segmen_id', $nodeSegId)->first();
                if ($seg) {
                    $seg->update(['map_nodes' => $nodes]);
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<int, array{node: SimpleXMLElement, folder: ?string}>  $out
     */
    private function collectPlacemarks(SimpleXMLElement $node, ?string $currentFolder, array &$out): void
    {
        foreach ($node->children() as $child) {
            $name = $child->getName();
            if ($name === 'Placemark') {
                $out[] = ['node' => $child, 'folder' => $currentFolder];
            } elseif ($name === 'Folder') {
                $folderName = trim((string) ($child->name ?? '')) ?: $currentFolder;
                $this->collectPlacemarks($child, $folderName, $out);
            } elseif (in_array($name, ['Document', 'kml'], true)) {
                $this->collectPlacemarks($child, $currentFolder, $out);
            }
        }
    }

    /**
     * @return array<int, array{0: float, 1: float}>
     */
    private function extractCoordinates(SimpleXMLElement $placemark): array
    {
        $coordTexts = [];

        if (isset($placemark->LineString->coordinates)) {
            $coordTexts[] = (string) $placemark->LineString->coordinates;
        } elseif (isset($placemark->MultiGeometry)) {
            foreach ($placemark->MultiGeometry->children() as $geom) {
                if ($geom->getName() === 'LineString' && isset($geom->coordinates)) {
                    $coordTexts[] = (string) $geom->coordinates;
                } elseif ($geom->getName() === 'Point' && isset($geom->coordinates)) {
                    $coordTexts[] = (string) $geom->coordinates;
                }
            }
        } elseif (isset($placemark->Point->coordinates)) {
            $coordTexts[] = (string) $placemark->Point->coordinates;
        }

        $points = [];
        foreach ($coordTexts as $raw) {
            $tokens = preg_split('/\s+/', trim($raw)) ?: [];
            foreach ($tokens as $token) {
                $parts = explode(',', trim($token));
                if (count($parts) >= 2 && is_numeric($parts[0]) && is_numeric($parts[1])) {
                    $lng = (float) $parts[0];
                    $lat = (float) $parts[1];
                    $points[] = [$lat, $lng];
                }
            }
        }

        return $points;
    }

    /**
     * @return array<string, string>
     */
    private function extractExtendedData(SimpleXMLElement $placemark): array
    {
        $data = [];
        if (! isset($placemark->ExtendedData)) {
            return $data;
        }

        foreach ($placemark->ExtendedData->Data as $node) {
            $key = strtolower(trim((string) ($node['name'] ?? '')));
            if ($key !== '') {
                $data[$key] = trim((string) ($node->value ?? ''));
            }
        }

        foreach ($placemark->ExtendedData->SchemaData as $schema) {
            foreach ($schema->SimpleData as $simple) {
                $key = strtolower(trim((string) ($simple['name'] ?? '')));
                if ($key !== '') {
                    $data[$key] = trim((string) $simple);
                }
            }
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function parseDescriptionFallback(string $desc): array
    {
        $data = [];
        $plain = strip_tags(str_ireplace(['</tr>', '<br>', '<br/>', '<br />'], "\n", str_ireplace('</td><td>', ': ', $desc)));
        foreach (explode("\n", $plain) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = explode(':', $line, 2);
            $key = strtolower(trim($k));
            $key = str_replace([' / ', '/', ' ', '(', ')'], ['_', '_', '_', '', ''], $key);
            $val = trim($v);
            if ($key !== '' && $val !== '') {
                $data[$key] = $val;
            }
        }

        return $data;
    }
}
