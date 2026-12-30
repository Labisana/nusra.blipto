<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityDocxStorage
{
    /**
     * Simpan file Word (.docx) yang diunggah dari form laporan ke disk lokal (private).
     */
    public static function store(Request $request, string $folder, string $baseName, ?string $oldPath = null): ?string
    {
        if (! $request->hasFile('docx_file')) {
            return $oldPath;
        }

        $file = $request->file('docx_file');
        if (! $file || ! $file->isValid()) {
            return $oldPath;
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', trim($baseName)) ?: 'Laporan';
        $safeBase = trim($safeBase, '_');
        $filename = sprintf('%s_%s.docx', $safeBase, now()->format('Ymd_His'));

        $path = $file->storeAs("reports/{$folder}", $filename, 'local');

        if ($oldPath && $oldPath !== $path && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return $path ?: $oldPath;
    }

    /**
     * Unduh file Word (.docx) tersimpan untuk pengguna yang terautentikasi.
     */
    public static function download(?string $path, string $fallbackBaseName = 'Dokumentasi_Kegiatan'): StreamedResponse
    {
        abort_unless(
            filled($path) && Storage::disk('local')->exists($path),
            404,
            'File dokumentasi Word (.docx) belum tersedia untuk kegiatan ini.',
        );

        $downloadName = basename((string) $path);
        if (! str_ends_with(strtolower($downloadName), '.docx')) {
            $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $fallbackBaseName) ?: 'Dokumentasi_Kegiatan';
            $downloadName = "{$safe}.docx";
        }

        return Storage::disk('local')->download(
            (string) $path,
            $downloadName,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    /**
     * Menyisipkan tanda tangan digital Atasan (PNG base64) & nama Atasan
     * langsung ke dalam file Word (.docx) tersimpan saat proses validasi.
     */
    public static function embedSupervisorSignature(?string $path, ?string $signatureDataUrl, string $validatorName): bool
    {
        if (blank($path) || ! Storage::disk('local')->exists($path) || ! class_exists(\ZipArchive::class)) {
            return false;
        }

        $pngBytes = null;
        if (filled($signatureDataUrl) && str_contains($signatureDataUrl, ',')) {
            $decoded = base64_decode(explode(',', $signatureDataUrl, 2)[1], true);
            if ($decoded !== false && strlen($decoded) > 32) {
                $pngBytes = $decoded;
            }
        }

        $fullPath = Storage::disk('local')->path($path);
        $zip = new \ZipArchive();
        if ($zip->open($fullPath) !== true) {
            return false;
        }

        try {
            $docXml = $zip->getFromName('word/document.xml');
            $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
            if ($docXml === false || $relsXml === false) {
                return false;
            }

            $marker = 'Menunggu Validasi Atasan';
            $markerPos = strpos($docXml, $marker);

            // 1. Ganti placeholder gambar tanda tangan Atasan dengan PNG TTD asli
            if ($pngBytes !== null) {
                $searchSlice = $markerPos !== false ? substr($docXml, 0, $markerPos) : $docXml;
                if (preg_match_all('/r:embed="(rId\d+)"/', $searchSlice, $matches) && ! empty($matches[1])) {
                    $targetRelId = end($matches[1]);
                    if (preg_match('/Id="' . preg_quote($targetRelId, '/') . '"[^>]+Target="([^"]+)"/', $relsXml, $relMatch)) {
                        $mediaEntry = 'word/' . ltrim($relMatch[1], '/');
                        if ($zip->locateName($mediaEntry) !== false) {
                            $zip->addFromString($mediaEntry, $pngBytes);
                        }
                    }
                }
            }

            // 2. Ganti teks marker nama Atasan dengan nama validator asli
            if ($markerPos !== false) {
                $safeName = htmlspecialchars(trim($validatorName) ?: 'Atasan', ENT_XML1, 'UTF-8');
                $docXml = str_replace($marker, $safeName, $docXml);
                $zip->addFromString('word/document.xml', $docXml);
            }

            return true;
        } finally {
            $zip->close();
        }
    }
}
