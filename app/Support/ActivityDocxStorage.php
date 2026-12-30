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
}
