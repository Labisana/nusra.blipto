import {
    AlignmentType,
    BorderStyle,
    Document,
    HeadingLevel,
    ImageRun,
    Packer,
    Paragraph,
    ShadingType,
    Table,
    TableCell,
    TableRow,
    TextRun,
    WidthType,
} from 'docx';
import { BLIP_PAGE_MARGINS, buildBlipDocxHeaderFooter } from '@/lib/blipDocxLetterhead';

export type DocPhotoEntry = {
    caption: string;
    detail?: string;
    file?: File | null;
    previewUrl?: string | null;
};

export type DocSectionInput = {
    title: string;
    description: string;
    items: DocPhotoEntry[];
    note?: string;
};

export type PreventiveDocMeta = {
    referenceCode: string;
    siteName: string;
    siteAddress: string;
    startedAt: string;
    finishedAt: string;
    officers: string;
    summary: string;
    documentSubtitle?: string;
    siteNameLabel?: string;
    siteAddressLabel?: string;
    activityLabel?: string;
    customerSignatureTitle?: string;
    technicianSignatureDataUrl?: string | null;
    technicianSignerName?: string;
    customerSignatureDataUrl?: string | null;
    customerSignerName?: string;
};

function dataUrlToUint8Array(dataUrl: string | null | undefined): Uint8Array | null {
    if (!dataUrl || !dataUrl.includes(',')) return null;
    try {
        const base64 = dataUrl.split(',')[1];
        const bin = atob(base64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) {
            bytes[i] = bin.charCodeAt(i);
        }
        return bytes;
    } catch {
        return null;
    }
}

/**
 * Mengonversi File gambar (JPG/PNG/WEBP) ke JPEG Uint8Array berukuran proporsional
 * agar selalu tampil rapi di Microsoft Word dan ukuran file .docx tetap ringan.
 */
async function fileToJpegBytes(
    file: File,
    maxWidth = 720,
    maxHeight = 540,
): Promise<{ data: Uint8Array; width: number; height: number } | null> {
    try {
        const bitmap = await createImageBitmap(file);
        const ratio = Math.min(maxWidth / bitmap.width, maxHeight / bitmap.height, 1);
        const w = Math.max(1, Math.round(bitmap.width * ratio));
        const h = Math.max(1, Math.round(bitmap.height * ratio));

        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d');
        if (!ctx) {
            bitmap.close();
            return null;
        }
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, w, h);
        ctx.drawImage(bitmap, 0, 0, w, h);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.85),
        );
        if (!blob) return null;

        const buf = await blob.arrayBuffer();

        // Hitung dimensi tampilan di Word (maks 230 x 165 px untuk 2 kolom A4)
        const displayScale = Math.min(230 / w, 165 / h, 1);
        return {
            data: new Uint8Array(buf),
            width: Math.max(60, Math.round(w * displayScale)),
            height: Math.max(45, Math.round(h * displayScale)),
        };
    } catch {
        return null;
    }
}

const cellBorder = {
    top: { style: BorderStyle.SINGLE, size: 4, color: 'BFBFBF' },
    bottom: { style: BorderStyle.SINGLE, size: 4, color: 'BFBFBF' },
    left: { style: BorderStyle.SINGLE, size: 4, color: 'BFBFBF' },
    right: { style: BorderStyle.SINGLE, size: 4, color: 'BFBFBF' },
};

const noBorder = {
    top: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    bottom: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    left: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    right: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
};

function makeMetaRow(label: string, value: string): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                width: { size: 32, type: WidthType.PERCENTAGE },
                borders: noBorder,
                children: [
                    new Paragraph({
                        spacing: { after: 60 },
                        children: [new TextRun({ text: label, bold: true, size: 20 })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 3, type: WidthType.PERCENTAGE },
                borders: noBorder,
                children: [
                    new Paragraph({
                        spacing: { after: 60 },
                        children: [new TextRun({ text: ':', bold: true, size: 20 })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 65, type: WidthType.PERCENTAGE },
                borders: noBorder,
                children: [
                    new Paragraph({
                        spacing: { after: 60 },
                        children: [new TextRun({ text: value || '-', size: 20 })],
                    }),
                ],
            }),
        ],
    });
}

async function buildPhotoCell(entry?: DocPhotoEntry): Promise<TableCell> {
    if (!entry) {
        return new TableCell({
            width: { size: 50, type: WidthType.PERCENTAGE },
            borders: cellBorder,
            children: [
                new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { before: 400, after: 400 },
                    children: [new TextRun({ text: '', size: 18 })],
                }),
            ],
        });
    }

    if (entry.file) {
        const img = await fileToJpegBytes(entry.file);
        if (img) {
            return new TableCell({
                width: { size: 50, type: WidthType.PERCENTAGE },
                borders: cellBorder,
                children: [
                    new Paragraph({
                        alignment: AlignmentType.CENTER,
                        spacing: { before: 100, after: 100 },
                        children: [
                            new ImageRun({
                                type: 'jpg',
                                data: img.data,
                                transformation: {
                                    width: img.width,
                                    height: img.height,
                                },
                            }),
                        ],
                    }),
                ],
            });
        }
    }

    return new TableCell({
        width: { size: 50, type: WidthType.PERCENTAGE },
        borders: cellBorder,
        children: [
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { before: 450, after: 450 },
                children: [
                    new TextRun({
                        text: '(Belum ada foto)',
                        italics: true,
                        color: '999999',
                        size: 18,
                    }),
                ],
            }),
        ],
    });
}

function buildCaptionCell(entry?: DocPhotoEntry): TableCell {
    const children: Paragraph[] = [
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 60, after: entry?.detail ? 20 : 60 },
            children: [
                new TextRun({
                    text: entry?.caption ?? '',
                    bold: true,
                    size: 19,
                }),
            ],
        }),
    ];

    if (entry?.detail) {
        children.push(
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { before: 0, after: 60 },
                children: [
                    new TextRun({
                        text: entry.detail,
                        size: 17,
                        color: '555555',
                    }),
                ],
            }),
        );
    }

    return new TableCell({
        width: { size: 50, type: WidthType.PERCENTAGE },
        borders: cellBorder,
        shading: {
            type: ShadingType.CLEAR,
            color: 'auto',
            fill: 'F5F5F5',
        },
        children,
    });
}

export async function generatePreventiveWordBlob(
    meta: PreventiveDocMeta,
    sections: DocSectionInput[],
): Promise<Blob> {
    const docChildren: (Paragraph | Table)[] = [
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { after: 40 },
            children: [
                new TextRun({
                    text: 'BERITA ACARA',
                    bold: true,
                    size: 28,
                }),
            ],
        }),
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { after: 240 },
            children: [
                new TextRun({
                    text: meta.documentSubtitle || 'DOKUMENTASI PREVENTIVE BSC/BTS',
                    bold: true,
                    size: 26,
                }),
            ],
        }),
        new Paragraph({
            spacing: { after: 120 },
            children: [
                new TextRun({
                    text: 'Telah melakukan kegiatan dengan detail sebagai berikut :',
                    size: 20,
                }),
            ],
        }),
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                makeMetaRow(meta.siteNameLabel || 'Nama Site POP/BSC/BTS', meta.siteName),
                makeMetaRow(meta.siteAddressLabel || 'Alamat Site POP/BSC/BTS', meta.siteAddress),
                makeMetaRow('Ket', 'REGULER PREVENTIVE'),
                makeMetaRow('Kegiatan', meta.activityLabel || 'PENGECEKAN KONDISI POP/BSC/BTS'),
                makeMetaRow('Tanggal Mulai Pekerjaan', meta.startedAt),
                makeMetaRow('Tanggal Selesai Pekerjaan', meta.finishedAt),
                makeMetaRow('Petugas BLiP', meta.officers),
            ],
        }),
        new Paragraph({
            spacing: { before: 180, after: 200 },
            children: [
                new TextRun({
                    text: 'Data dokumentasi ini selanjutnya akan digunakan sebagai acuan oleh pihak PT BLiP Integrator Provider untuk mengevaluasi secara teknis maupun administrasi atas site yang telah dikerjakan, berikut kami lampirkan dokumentasi pekerjaannya.',
                    size: 20,
                }),
            ],
        }),
        new Paragraph({
            heading: HeadingLevel.HEADING_2,
            spacing: { before: 120, after: 160 },
            children: [
                new TextRun({
                    text: 'FOTO – FOTO YANG HARUS DILENGKAPI',
                    bold: true,
                    size: 22,
                }),
            ],
        }),
    ];

    for (const sec of sections) {
        docChildren.push(
            new Paragraph({
                spacing: { before: 220, after: 40 },
                children: [
                    new TextRun({
                        text: sec.title,
                        bold: true,
                        size: 22,
                    }),
                ],
            }),
            new Paragraph({
                spacing: { after: 120 },
                children: [
                    new TextRun({
                        text: sec.description,
                        italics: true,
                        size: 18,
                        color: '444444',
                    }),
                ],
            }),
        );

        const rows: TableRow[] = [];
        for (let i = 0; i < sec.items.length; i += 2) {
            const left = sec.items[i];
            const right = sec.items[i + 1];

            const [leftPhoto, rightPhoto] = await Promise.all([
                buildPhotoCell(left),
                buildPhotoCell(right),
            ]);

            rows.push(new TableRow({ children: [leftPhoto, rightPhoto] }));
            rows.push(
                new TableRow({
                    children: [buildCaptionCell(left), buildCaptionCell(right)],
                }),
            );
        }

        if (rows.length > 0) {
            docChildren.push(
                new Table({
                    width: { size: 100, type: WidthType.PERCENTAGE },
                    rows,
                }),
            );
        }

        docChildren.push(
            new Paragraph({
                spacing: { before: 80, after: 160 },
                children: [
                    new TextRun({
                        text: `*Catatan : ${sec.note?.trim() ? sec.note.trim() : '-'}`,
                        italics: true,
                        size: 19,
                    }),
                ],
            }),
        );
    }

    if (meta.summary.trim()) {
        docChildren.push(
            new Paragraph({
                spacing: { before: 180, after: 60 },
                children: [
                    new TextRun({
                        text: 'RINGKASAN HASIL KEGIATAN',
                        bold: true,
                        size: 21,
                    }),
                ],
            }),
            new Paragraph({
                spacing: { after: 160 },
                children: [
                    new TextRun({
                        text: meta.summary.trim(),
                        size: 20,
                    }),
                ],
            }),
        );
    }

    // Blok Tanda Tangan Tim Teknis BLiP & Pelanggan / PIC Site / Atasan
    const techSigBytes = dataUrlToUint8Array(meta.technicianSignatureDataUrl);
    const custSigBytes = dataUrlToUint8Array(meta.customerSignatureDataUrl);
    const rightSigTitle = meta.customerSignatureTitle || 'Atasan';
    const isPendingSupervisorSig = rightSigTitle === 'Atasan' && !custSigBytes;

    function createPendingSupervisorSigPng(): Uint8Array | null {
        if (typeof document === 'undefined') return null;
        try {
            const canvas = document.createElement('canvas');
            canvas.width = 420;
            canvas.height = 160;
            const ctx = canvas.getContext('2d');
            if (!ctx) return null;
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = '#9ca3af';
            ctx.font = 'italic 18px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('(Menunggu TTD Atasan)', canvas.width / 2, canvas.height / 2);
            return dataUrlToUint8Array(canvas.toDataURL('image/png'));
        } catch {
            return null;
        }
    }

    const rightSigBytes = isPendingSupervisorSig ? createPendingSupervisorSigPng() : custSigBytes;
    const rightSignerName = isPendingSupervisorSig
        ? 'Menunggu Validasi Atasan'
        : meta.customerSignerName || '';

    const makeSigCell = (roleTitle: string, bytes: Uint8Array | null, signerName: string): TableCell =>
        new TableCell({
            width: { size: 50, type: WidthType.PERCENTAGE },
            borders: cellBorder,
            margins: { top: 100, bottom: 100, left: 100, right: 100 },
            children: [
                new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { after: 80 },
                    children: [new TextRun({ text: roleTitle, bold: true, size: 20 })],
                }),
                bytes
                    ? new Paragraph({
                          alignment: AlignmentType.CENTER,
                          spacing: { before: 40, after: 60 },
                          children: [
                              new ImageRun({
                                  type: 'png',
                                  data: bytes,
                                  transformation: { width: 170, height: 65 },
                              }),
                          ],
                      })
                    : new Paragraph({
                          alignment: AlignmentType.CENTER,
                          spacing: { before: 320, after: 320 },
                          children: [
                              new TextRun({
                                  text: '(Belum ditandatangani)',
                                  italics: true,
                                  size: 16,
                                  color: '999999',
                              }),
                          ],
                      }),
                new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { before: 40 },
                    children: [
                        new TextRun({
                            text: `( ${signerName?.trim() || '..............................'} )`,
                            bold: true,
                            size: 19,
                        }),
                    ],
                }),
            ],
        });

    docChildren.push(
        new Paragraph({
            spacing: { before: 240, after: 100 },
            children: [
                new TextRun({
                    text: 'PENGESAHAN / TANDA TANGAN',
                    bold: true,
                    size: 21,
                }),
            ],
        }),
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                new TableRow({
                    children: [
                        makeSigCell(
                            'Tim Teknis BLiP',
                            techSigBytes,
                            meta.technicianSignerName || meta.officers || '',
                        ),
                        makeSigCell(
                            rightSigTitle,
                            rightSigBytes,
                            rightSignerName,
                        ),
                    ],
                }),
            ],
        }),
    );

    const { headers, footers } = await buildBlipDocxHeaderFooter();

    const doc = new Document({
        sections: [
            {
                properties: {
                    page: {
                        margin: BLIP_PAGE_MARGINS,
                    },
                },
                headers,
                footers,
                children: docChildren,
            },
        ],
    });

    return Packer.toBlob(doc);
}

export function triggerDownloadBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 5000);
}
