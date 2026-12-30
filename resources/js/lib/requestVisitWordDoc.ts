import {
    AlignmentType,
    BorderStyle,
    Document,
    ImageRun,
    Packer,
    PageBreak,
    Paragraph,
    ShadingType,
    Table,
    TableCell,
    TableRow,
    TextRun,
    VerticalAlign,
    WidthType,
} from 'docx';
import { BLIP_PAGE_MARGINS, buildBlipDocxHeaderFooter } from '@/lib/blipDocxLetterhead';

export type RequestVisitPhotoItem = {
    id: string;
    caption: string;
    file: File | null;
};

export type RequestVisitDeviceRow = {
    nama_perangkat: string;
    brand: string;
    lokasi: string;
    ip: string;
    mac_address: string;
    serial_number: string;
    keterangan: string;
    status: string;
};

export type RequestVisitDocPayload = {
    woNumber: string;
    // I. Supervisi BLiP
    supervisiPerusahaan: string;
    supervisiNama: string;
    supervisiJabatan: string;
    // II. Vendor Pelaksana (opsional)
    hasVendor: boolean;
    vendorPerusahaan: string;
    vendorNama: string;
    vendorJabatan: string;
    vendorEmail: string;
    vendorNoTelp: string;
    // Informasi Site & Pekerjaan
    namaSite: string;
    alamatSite: string;
    koordinatSite: string;
    ket: string;
    kegiatan: string;
    tanggalMulai: string; // ISO or datetime-local
    tanggalSelesai: string; // ISO or datetime-local
    lastmile: string;
    // Form Visit Customer
    permasalahan: string;
    indikasi: string;
    penyelesaian: string;
    perubahanKonfigurasi: string;
    // Dokumentasi Visit
    visitPhotos: RequestVisitPhotoItem[];
    captureKonfigurasiFile: File | null;
    captureKonfigurasiCaption: string;
    titikPenempatanApFile: File | null;
    titikPenempatanApCaption: string;
    // Penggantian Perangkat (opsional)
    hasDeviceReplacement: boolean;
    replacedDevices: RequestVisitDeviceRow[];
    // Tanda Tangan Digital
    teknisiSignerName: string;
    teknisiSignatureDataUrl: string | null;
    pelangganSignerName: string;
    pelangganSignatureDataUrl: string | null;
};

const AMBER_HEADER = 'FFC000';
const BORDER_DARK = '404040';
const FONT = 'Calibri';

const solidBorders = {
    top: { style: BorderStyle.SINGLE, size: 6, color: BORDER_DARK },
    bottom: { style: BorderStyle.SINGLE, size: 6, color: BORDER_DARK },
    left: { style: BorderStyle.SINGLE, size: 6, color: BORDER_DARK },
    right: { style: BorderStyle.SINGLE, size: 6, color: BORDER_DARK },
};

const noBorders = {
    top: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    bottom: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    left: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    right: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
};

const HARI_ID = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN_ID = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
];

function parseDateSafe(raw: string | null | undefined): Date {
    if (!raw) return new Date();
    const d = new Date(raw);
    return Number.isNaN(d.getTime()) ? new Date() : d;
}

function formatDateTimeId(raw: string | null | undefined): string {
    if (!raw) return '-';
    const d = parseDateSafe(raw);
    const dd = String(d.getDate()).padStart(2, '0');
    const month = BULAN_ID[d.getMonth()];
    const yyyy = d.getFullYear();
    const hh = String(d.getHours()).padStart(2, '0');
    const mm = String(d.getMinutes()).padStart(2, '0');
    return `${dd} ${month} ${yyyy}, ${hh}:${mm}`;
}

function formatDateOnlyId(raw: string | null | undefined): string {
    if (!raw) return '-';
    const d = parseDateSafe(raw);
    return `${String(d.getDate()).padStart(2, '0')} ${BULAN_ID[d.getMonth()]} ${d.getFullYear()}`;
}

function formatTimeOnly(raw: string | null | undefined): string {
    if (!raw) return '-';
    const d = parseDateSafe(raw);
    return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

function infoRow(label: string, value: string, indentLeft = 0, boldValue = false): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                width: { size: 34, type: WidthType.PERCENTAGE },
                borders: noBorders,
                margins: { top: 40, bottom: 40, left: indentLeft, right: 80 },
                children: [
                    new Paragraph({
                        children: [new TextRun({ text: label, font: FONT, size: 22 })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 3, type: WidthType.PERCENTAGE },
                borders: noBorders,
                margins: { top: 40, bottom: 40, left: 20, right: 20 },
                children: [
                    new Paragraph({
                        children: [new TextRun({ text: ':', font: FONT, size: 22 })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 63, type: WidthType.PERCENTAGE },
                borders: noBorders,
                margins: { top: 40, bottom: 40, left: 40, right: 40 },
                children: [
                    new Paragraph({
                        children: [
                            new TextRun({
                                text: value || '-',
                                font: FONT,
                                size: 22,
                                bold: boldValue,
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });
}

function amberHeaderRow(title: string, colSpan: number, centered = false): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                columnSpan: colSpan,
                borders: solidBorders,
                shading: { type: ShadingType.CLEAR, color: 'auto', fill: AMBER_HEADER },
                margins: { top: 80, bottom: 80, left: 120, right: 120 },
                children: [
                    new Paragraph({
                        alignment: centered ? AlignmentType.CENTER : AlignmentType.LEFT,
                        children: [
                            new TextRun({
                                text: title,
                                font: FONT,
                                bold: true,
                                size: 22,
                                color: '000000',
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });
}

async function fileToScaledImage(
    file: File,
    maxWidthPx: number,
    maxHeightPx: number,
): Promise<{ data: Uint8Array; width: number; height: number; type: 'jpg' | 'png' } | null> {
    try {
        const dataUrl = await new Promise<string>((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result));
            reader.onerror = () => reject(new Error('Gagal membaca file gambar'));
            reader.readAsDataURL(file);
        });

        const img = await new Promise<HTMLImageElement>((resolve, reject) => {
            const el = new Image();
            el.onload = () => resolve(el);
            el.onerror = () => reject(new Error('Gagal memuat gambar'));
            el.src = dataUrl;
        });

        const naturalW = img.naturalWidth || maxWidthPx;
        const naturalH = img.naturalHeight || maxHeightPx;

        // Render via canvas agar ukuran file terkendali dan orientasi konsisten (JPEG)
        const scale = Math.min(1, 1200 / Math.max(naturalW, naturalH));
        const canvasW = Math.max(1, Math.round(naturalW * scale));
        const canvasH = Math.max(1, Math.round(naturalH * scale));
        const canvas = document.createElement('canvas');
        canvas.width = canvasW;
        canvas.height = canvasH;
        const ctx = canvas.getContext('2d');
        if (!ctx) return null;
        ctx.fillStyle = '#FFFFFF';
        ctx.fillRect(0, 0, canvasW, canvasH);
        ctx.drawImage(img, 0, 0, canvasW, canvasH);

        const jpegBlob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.86),
        );
        if (!jpegBlob) return null;
        const buf = await jpegBlob.arrayBuffer();

        const ratio = Math.min(maxWidthPx / naturalW, maxHeightPx / naturalH);
        const drawW = Math.max(60, Math.round(naturalW * ratio));
        const drawH = Math.max(60, Math.round(naturalH * ratio));

        return {
            data: new Uint8Array(buf),
            width: drawW,
            height: drawH,
            type: 'jpg',
        };
    } catch {
        return null;
    }
}

async function buildPhotoCell(file: File | null, maxW: number, maxH: number): Promise<TableCell> {
    if (file) {
        const img = await fileToScaledImage(file, maxW, maxH);
        if (img) {
            return new TableCell({
                borders: solidBorders,
                verticalAlign: VerticalAlign.CENTER,
                margins: { top: 80, bottom: 80, left: 80, right: 80 },
                children: [
                    new Paragraph({
                        alignment: AlignmentType.CENTER,
                        children: [
                            new ImageRun({
                                type: img.type,
                                data: img.data,
                                transformation: { width: img.width, height: img.height },
                            }),
                        ],
                    }),
                ],
            });
        }
    }

    return new TableCell({
        borders: solidBorders,
        verticalAlign: VerticalAlign.CENTER,
        margins: { top: 320, bottom: 320, left: 80, right: 80 },
        children: [
            new Paragraph({
                alignment: AlignmentType.CENTER,
                children: [
                    new TextRun({
                        text: '(Belum ada dokumentasi foto)',
                        font: FONT,
                        italics: true,
                        size: 18,
                        color: '888888',
                    }),
                ],
            }),
        ],
    });
}

function dataUrlToUint8Array(dataUrl: string | null): Uint8Array | null {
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

function buildSignatureCell(
    partyTitle: string,
    companyOrSite: string,
    signerName: string,
    signatureDataUrl: string | null,
): TableCell {
    const sigBytes = dataUrlToUint8Array(signatureDataUrl);
    const sigParagraph = sigBytes
        ? new Paragraph({
              alignment: AlignmentType.CENTER,
              spacing: { before: 60, after: 60 },
              children: [
                  new ImageRun({
                      type: 'png',
                      data: sigBytes,
                      transformation: { width: 150, height: 60 },
                  }),
              ],
          })
        : new Paragraph({
              alignment: AlignmentType.CENTER,
              spacing: { before: 340, after: 340 },
              children: [new TextRun({ text: ' ', font: FONT, size: 20 })],
          });

    return new TableCell({
        width: { size: 50, type: WidthType.PERCENTAGE },
        borders: noBorders,
        verticalAlign: VerticalAlign.TOP,
        margins: { top: 80, bottom: 80, left: 100, right: 100 },
        children: [
            new Paragraph({
                alignment: AlignmentType.CENTER,
                children: [new TextRun({ text: partyTitle, font: FONT, bold: true, size: 21 })],
            }),
            new Paragraph({
                alignment: AlignmentType.CENTER,
                spacing: { after: 60 },
                children: [new TextRun({ text: companyOrSite || '-', font: FONT, size: 19, color: '555555' })],
            }),
            sigParagraph,
            new Paragraph({
                alignment: AlignmentType.CENTER,
                children: [
                    new TextRun({
                        text: `( ${signerName?.trim() || '..............................'} )`,
                        font: FONT,
                        bold: true,
                        size: 21,
                    }),
                ],
            }),
        ],
    });
}

export async function generateRequestVisitWordBlob(payload: RequestVisitDocPayload): Promise<{ blob: Blob; filename: string }> {
    const { headers, footers } = await buildBlipDocxHeaderFooter();

    const refDate = parseDateSafe(payload.tanggalSelesai || payload.tanggalMulai);
    const hariStr = HARI_ID[refDate.getDay()];
    const tglStr = String(refDate.getDate());
    const bulanStr = BULAN_ID[refDate.getMonth()];
    const tahunStr = String(refDate.getFullYear());

    // =========================================================================
    // HALAMAN 1: BERITA ACARA - DOKUMENTASI REQUEST VISIT
    // =========================================================================
    const page1Children: (Paragraph | Table)[] = [
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 120, after: 40 },
            children: [new TextRun({ text: 'BERITA ACARA', font: FONT, bold: true, size: 28 })],
        }),
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { after: 240 },
            children: [new TextRun({ text: 'DOKUMENTASI REQUEST VISIT', font: FONT, bold: true, size: 28 })],
        }),
        new Paragraph({
            alignment: AlignmentType.JUSTIFIED,
            spacing: { after: 180 },
            indent: { firstLine: 560 },
            children: [
                new TextRun({ text: 'Pada hari ini ', font: FONT, size: 22 }),
                new TextRun({ text: hariStr, font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' tanggal ', font: FONT, size: 22 }),
                new TextRun({ text: tglStr, font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' bulan ', font: FONT, size: 22 }),
                new TextRun({ text: bulanStr, font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' tahun ', font: FONT, size: 22 }),
                new TextRun({ text: tahunStr, font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ', kami memberikan informasi dibawah ini mewakili ', font: FONT, size: 22 }),
                new TextRun({ text: 'PT Blip Integrator Provider', font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' disebut ', font: FONT, size: 22 }),
                new TextRun({ text: 'PIHAK PERTAMA', font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' dan ', font: FONT, size: 22 }),
                new TextRun({ text: payload.namaSite || '-', font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ' disebut ', font: FONT, size: 22 }),
                new TextRun({ text: 'PIHAK KEDUA', font: FONT, bold: true, size: 22 }),
                new TextRun({ text: ', dengan informasi sebagai berikut:', font: FONT, size: 22 }),
            ],
        }),
    ];

    // Bagian I: Supervisi BLiP
    const partyRows: TableRow[] = [
        new TableRow({
            children: [
                new TableCell({
                    columnSpan: 3,
                    borders: noBorders,
                    margins: { top: 40, bottom: 20, left: 360, right: 40 },
                    children: [
                        new Paragraph({
                            children: [
                                new TextRun({ text: 'I.      Supervisi BLiP', font: FONT, size: 22 }),
                            ],
                        }),
                    ],
                }),
            ],
        }),
        infoRow('Perusahaan', payload.supervisiPerusahaan || 'PT Blip Integrator Provider', 760),
        infoRow('Nama', payload.supervisiNama || '-', 760),
        infoRow('Jabatan', payload.supervisiJabatan || 'Technical Support', 760),
    ];

    // Bagian II: Vendor Pelaksana (Opsional)
    if (payload.hasVendor) {
        partyRows.push(
            new TableRow({
                children: [
                    new TableCell({
                        columnSpan: 3,
                        borders: noBorders,
                        margins: { top: 100, bottom: 20, left: 360, right: 40 },
                        children: [
                            new Paragraph({
                                children: [
                                    new TextRun({ text: 'II.     Vendor Pelaksana', font: FONT, size: 22 }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
            infoRow('Perusahaan', payload.vendorPerusahaan || '-', 760),
            infoRow('Nama', payload.vendorNama || '-', 760),
            infoRow('Jabatan', payload.vendorJabatan || '-', 760),
            infoRow('Email', payload.vendorEmail || '-', 760),
            infoRow('No Telp', payload.vendorNoTelp || '-', 760),
        );
    }

    page1Children.push(
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            borders: noBorders,
            rows: partyRows,
        }),
        new Paragraph({
            spacing: { before: 180, after: 100 },
            children: [
                new TextRun({
                    text: 'Telah melakukan instalasi/maintenance sebagai berikut :',
                    font: FONT,
                    size: 22,
                }),
            ],
        }),
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            borders: noBorders,
            rows: [
                infoRow('Nama Site', payload.namaSite || '-'),
                infoRow('Alamat Site', payload.alamatSite || '-'),
                infoRow('Koordinat Site', payload.koordinatSite || '-'),
                infoRow('Ket', payload.ket || '-'),
                infoRow('Kegiatan', payload.kegiatan || '-', 0, true), // tetep bold
                infoRow('Tanggal Mulai Pekerjaan', formatDateTimeId(payload.tanggalMulai)),
                infoRow('Tanggal Selesai Pekerjaan', formatDateTimeId(payload.tanggalSelesai)),
                infoRow('Lastmile', payload.lastmile || '-'),
            ],
        }),
        new Paragraph({
            alignment: AlignmentType.JUSTIFIED,
            spacing: { before: 220, after: 200 },
            indent: { firstLine: 560 },
            children: [
                new TextRun({
                    text: 'Data dokumentasi ini selanjutnya akan digunakan sebagai acuan oleh pihak PT Blip Integrator Provider untuk mengevaluasi secara teknis maupun administrasi atas site yang telah dikerjakan, berikut kami lampirkan dokumentasi pekerjaannya.',
                    font: FONT,
                    size: 22,
                }),
            ],
        }),
        // Tabel Tanda Tangan PIHAK PERTAMA (Teknisi) & PIHAK KEDUA (Pelanggan)
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            borders: noBorders,
            rows: [
                new TableRow({
                    children: [
                        buildSignatureCell(
                            'PIHAK PERTAMA (Teknisi)',
                            payload.supervisiPerusahaan || 'PT Blip Integrator Provider',
                            payload.teknisiSignerName || payload.supervisiNama,
                            payload.teknisiSignatureDataUrl,
                        ),
                        buildSignatureCell(
                            'PIHAK KEDUA (Pelanggan)',
                            payload.namaSite || 'Pelanggan',
                            payload.pelangganSignerName,
                            payload.pelangganSignatureDataUrl,
                        ),
                    ],
                }),
            ],
        }),
    );

    // =========================================================================
    // HALAMAN 2: FORM VISIT CUSTOMER & DOKUMENTASI VISIT
    // =========================================================================
    const page2Children: (Paragraph | Table)[] = [
        new Paragraph({ children: [new PageBreak()] }),
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 40, after: 160 },
            children: [new TextRun({ text: 'FORM VISIT CUSTOMER', font: FONT, bold: true, size: 24 })],
        }),
        // Table 1: DATA PELAKSANA
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                amberHeaderRow('DATA PELAKSANA', 3, false),
                new TableRow({
                    children: [
                        new TableCell({
                            width: { size: 34, type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: 'Nama Pelaksana', font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                        new TableCell({
                            columnSpan: 2,
                            width: { size: 66, type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: payload.supervisiNama || '-', font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                    ],
                }),
                new TableRow({
                    children: [
                        new TableCell({
                            width: { size: 34, type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: 'Tanggal Visit', font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                        new TableCell({
                            width: { size: 33, type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: 'Waktu Datang', font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                        new TableCell({
                            width: { size: 33, type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: 'Waktu Selesai', font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                    ],
                }),
                new TableRow({
                    children: [
                        new TableCell({
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: formatDateOnlyId(payload.tanggalMulai), font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                        new TableCell({
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: `Pkl ${formatTimeOnly(payload.tanggalMulai)}`, font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                        new TableCell({
                            borders: solidBorders,
                            margins: { top: 60, bottom: 60, left: 100, right: 100 },
                            children: [
                                new Paragraph({
                                    children: [new TextRun({ text: `Pkl ${formatTimeOnly(payload.tanggalSelesai)}`, font: FONT, size: 21 })],
                                }),
                            ],
                        }),
                    ],
                }),
            ],
        }),
        new Paragraph({ spacing: { after: 140 }, children: [] }),
        // Table 2: KEGIATAN MAINTENANCE + DOKUMENTASI VISIT banner
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                amberHeaderRow('KEGIATAN MAINTENANCE', 2, false),
                ...[
                    ['Permasalahan', payload.permasalahan],
                    ['Indikasi', payload.indikasi],
                    ['Penyelesaian', payload.penyelesaian],
                    ['Perubahan Konfigurasi/\nKeterangan tambahan', payload.perubahanKonfigurasi],
                ].map(
                    ([lbl, val]) =>
                        new TableRow({
                            children: [
                                new TableCell({
                                    width: { size: 34, type: WidthType.PERCENTAGE },
                                    borders: solidBorders,
                                    margins: { top: 80, bottom: 80, left: 100, right: 100 },
                                    children: lbl.split('\n').map(
                                        (line) =>
                                            new Paragraph({
                                                children: [new TextRun({ text: line, font: FONT, size: 21 })],
                                            }),
                                    ),
                                }),
                                new TableCell({
                                    width: { size: 66, type: WidthType.PERCENTAGE },
                                    borders: solidBorders,
                                    margins: { top: 80, bottom: 80, left: 100, right: 100 },
                                    children: (val || '-').split('\n').map(
                                        (line) =>
                                            new Paragraph({
                                                children: [new TextRun({ text: line, font: FONT, size: 21 })],
                                            }),
                                    ),
                                }),
                            ],
                        }),
                ),
                amberHeaderRow('DOKUMENTASI VISIT', 2, true),
            ],
        }),
        new Paragraph({ spacing: { after: 140 }, children: [] }),
    ];

    // Grid 2-kolom Foto Dokumentasi Visit
    const activePhotos = payload.visitPhotos.filter((p) => p.file !== null || p.caption.trim() !== '');
    const photosToRender: RequestVisitPhotoItem[] =
        activePhotos.length > 0
            ? activePhotos
            : [
                  { id: 'empty-1', caption: 'Keterangan Gambar', file: null },
                  { id: 'empty-2', caption: 'Keterangan Gambar', file: null },
              ];

    const photoRows: TableRow[] = [];
    for (let i = 0; i < photosToRender.length; i += 2) {
        const left = photosToRender[i];
        const right = photosToRender[i + 1] ?? null;

        const leftCell = await buildPhotoCell(left.file, 260, 195);
        const rightCell = right
            ? await buildPhotoCell(right.file, 260, 195)
            : new TableCell({
                  borders: solidBorders,
                  margins: { top: 80, bottom: 80, left: 80, right: 80 },
                  children: [new Paragraph({ children: [] })],
              });

        photoRows.push(new TableRow({ children: [leftCell, rightCell] }));
        photoRows.push(
            new TableRow({
                children: [
                    new TableCell({
                        borders: solidBorders,
                        margins: { top: 60, bottom: 60, left: 80, right: 80 },
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                children: [
                                    new TextRun({
                                        text: left.caption || 'Keterangan Gambar',
                                        font: FONT,
                                        size: 20,
                                    }),
                                ],
                            }),
                        ],
                    }),
                    new TableCell({
                        borders: solidBorders,
                        margins: { top: 60, bottom: 60, left: 80, right: 80 },
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                children: [
                                    new TextRun({
                                        text: right ? right.caption || 'Keterangan Gambar' : '',
                                        font: FONT,
                                        size: 20,
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        );
    }

    page2Children.push(
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: photoRows,
        }),
        new Paragraph({ spacing: { after: 140 }, children: [] }),
    );

    // Wide Table: Capture Konfigurasi
    const captureKonfCell = await buildPhotoCell(payload.captureKonfigurasiFile, 480, 260);
    page2Children.push(
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                new TableRow({ children: [captureKonfCell] }),
                new TableRow({
                    children: [
                        new TableCell({
                            borders: solidBorders,
                            margins: { top: 50, bottom: 50, left: 80, right: 80 },
                            children: [
                                new Paragraph({
                                    alignment: AlignmentType.CENTER,
                                    children: [
                                        new TextRun({
                                            text: payload.captureKonfigurasiCaption || 'Capture Konfigurasi',
                                            font: FONT,
                                            bold: true,
                                            size: 20,
                                        }),
                                    ],
                                }),
                            ],
                        }),
                    ],
                }),
            ],
        }),
        new Paragraph({ spacing: { after: 120 }, children: [] }),
    );

    // Wide Table: Titik Penempatan AP
    const titikApCell = await buildPhotoCell(payload.titikPenempatanApFile, 480, 260);
    page2Children.push(
        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                new TableRow({ children: [titikApCell] }),
                new TableRow({
                    children: [
                        new TableCell({
                            borders: solidBorders,
                            margins: { top: 50, bottom: 50, left: 80, right: 80 },
                            children: [
                                new Paragraph({
                                    alignment: AlignmentType.CENTER,
                                    children: [
                                        new TextRun({
                                            text: payload.titikPenempatanApCaption || 'Titik Penempatan AP',
                                            font: FONT,
                                            bold: true,
                                            size: 20,
                                        }),
                                    ],
                                }),
                            ],
                        }),
                    ],
                }),
            ],
        }),
    );

    // =========================================================================
    // HALAMAN 3: APABILA TERDAPAT PENGGANTIAN PERANGKAT (OPSIONAL)
    // =========================================================================
    const page3Children: (Paragraph | Table)[] = [];
    const deviceRows = payload.hasDeviceReplacement ? payload.replacedDevices : [];
    if (payload.hasDeviceReplacement) {
        const headers = ['No', 'Nama Perangkat', 'Brand', 'Lokasi', 'IP', 'MAC Address', 'Serial Number', 'Keterangan', 'Status'];
        const colWidths = [5, 16, 10, 12, 11, 13, 13, 12, 8];

        const tableRows: TableRow[] = [
            new TableRow({
                children: headers.map(
                    (h, idx) =>
                        new TableCell({
                            width: { size: colWidths[idx], type: WidthType.PERCENTAGE },
                            borders: solidBorders,
                            verticalAlign: VerticalAlign.CENTER,
                            margins: { top: 60, bottom: 60, left: 60, right: 60 },
                            children: [
                                new Paragraph({
                                    alignment: AlignmentType.CENTER,
                                    children: [new TextRun({ text: h, font: FONT, bold: true, size: 18 })],
                                }),
                            ],
                        }),
                ),
            }),
        ];

        const rowsToRender = Math.max(5, deviceRows.length);
        for (let i = 0; i < rowsToRender; i++) {
            const r = deviceRows[i];
            const vals = [
                String(i + 1),
                r?.nama_perangkat || '',
                r?.brand || '',
                r?.lokasi || '',
                r?.ip || '',
                r?.mac_address || '',
                r?.serial_number || '',
                r?.keterangan || '',
                r?.status || '',
            ];
            tableRows.push(
                new TableRow({
                    children: vals.map(
                        (val, idx) =>
                            new TableCell({
                                width: { size: colWidths[idx], type: WidthType.PERCENTAGE },
                                borders: solidBorders,
                                verticalAlign: VerticalAlign.CENTER,
                                margins: { top: 50, bottom: 50, left: 60, right: 60 },
                                children: [
                                    new Paragraph({
                                        alignment: idx === 0 ? AlignmentType.CENTER : AlignmentType.LEFT,
                                        children: [new TextRun({ text: val, font: FONT, size: 18 })],
                                    }),
                                ],
                            }),
                    ),
                }),
            );
        }

        page3Children.push(
            new Paragraph({ children: [new PageBreak()] }),
            new Paragraph({
                spacing: { before: 80, after: 140 },
                children: [
                    new TextRun({
                        text: 'Apabila terdapat penggantian perangkat',
                        font: FONT,
                        bold: true,
                        size: 21,
                    }),
                ],
            }),
            new Table({
                width: { size: 100, type: WidthType.PERCENTAGE },
                rows: tableRows,
            }),
        );
    }

    const doc = new Document({
        sections: [
            {
                properties: {
                    page: { margin: BLIP_PAGE_MARGINS },
                },
                headers,
                footers,
                children: [...page1Children, ...page2Children, ...page3Children],
            },
        ],
    });

    const blob = await Packer.toBlob(doc);
    const safeName = (payload.namaSite || payload.woNumber || 'Pelanggan')
        .replace(/[^a-zA-Z0-9_-]+/g, '_')
        .replace(/^_+|_+$/g, '');
    const ymd = `${refDate.getFullYear()}${String(refDate.getMonth() + 1).padStart(2, '0')}${String(refDate.getDate()).padStart(2, '0')}`;
    const filename = `Berita_Acara_Request_Visit_${safeName}_${ymd}.docx`;

    return { blob, filename };
}

export async function generateRequestVisitWordDoc(payload: RequestVisitDocPayload): Promise<void> {
    const { blob, filename } = await generateRequestVisitWordBlob(payload);

    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}
