import {
    AlignmentType,
    BorderStyle,
    Document,
    Footer,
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

export type ExistingDeviceRow = {
    perangkat: string;
    snLama: string;
    statusLama: string;
};

export type NewWarehouseDeviceRow = {
    perangkat: string;
    snBaruQty: string;
    keterangan: string;
};

export type MaintenancePhotoSlot = {
    key: string;
    label: string;
    file: File | null;
};

export type MaintenanceDocPayload = {
    noTiket: string;
    namaPelanggan: string;
    tanggal: string;
    jamLaporanMasuk: string;
    jamTibaSelesai: string;
    layanan: string;
    teknisiPicTim: string;
    bandwidth: string;
    picPelangganTelp: string;
    alamat: string;
    koordinat: string;
    caseKlasifikasi: string;
    subKlasifikasi: string;
    keluhanPelanggan: string;
    kondisiAwal: string;
    perangkatEksisting: ExistingDeviceRow[];
    perangkatBaru: NewWarehouseDeviceRow[];
    tindakanDilakukan: string;
    akarMasalahRfo: string;
    pencegahanBerikutnya: string;
    status: 'Done' | 'Pending';
    alasanPending: string;
    teknisiSignerName: string;
    teknisiSignatureDataUrl: string | null;
    pelangganSignerName: string;
    pelangganSignatureDataUrl: string | null;
    photos: MaintenancePhotoSlot[];
};

const ORANGE = 'FB4F00';
const SOFT_PEACH = 'FFF3EB';
const BORDER_COLOR = 'D6D3D1';

const cellBorders = {
    top: { style: BorderStyle.SINGLE, size: 4, color: BORDER_COLOR },
    bottom: { style: BorderStyle.SINGLE, size: 4, color: BORDER_COLOR },
    left: { style: BorderStyle.SINGLE, size: 4, color: BORDER_COLOR },
    right: { style: BorderStyle.SINGLE, size: 4, color: BORDER_COLOR },
};

const noBorders = {
    top: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    bottom: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    left: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    right: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
};

function sectionHeaderRow(title: string, colSpan = 2): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                columnSpan: colSpan,
                borders: cellBorders,
                shading: { type: ShadingType.CLEAR, color: 'auto', fill: ORANGE },
                margins: { top: 80, bottom: 80, left: 120, right: 120 },
                children: [
                    new Paragraph({
                        children: [
                            new TextRun({
                                text: title,
                                bold: true,
                                color: 'FFFFFF',
                                size: 20,
                                font: 'Calibri',
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });
}

function kvRow(label: string, value: string): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                width: { size: 34, type: WidthType.PERCENTAGE },
                borders: cellBorders,
                shading: { type: ShadingType.CLEAR, color: 'auto', fill: SOFT_PEACH },
                margins: { top: 70, bottom: 70, left: 120, right: 120 },
                children: [
                    new Paragraph({
                        children: [
                            new TextRun({ text: label, bold: true, size: 19, font: 'Calibri', color: '1F2937' }),
                        ],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 66, type: WidthType.PERCENTAGE },
                borders: cellBorders,
                margins: { top: 70, bottom: 70, left: 120, right: 120 },
                children: [
                    new Paragraph({
                        children: [
                            new TextRun({ text: value || '-', size: 19, font: 'Calibri', color: '111827' }),
                        ],
                    }),
                ],
            }),
        ],
    });
}

function textBoxTable(label: string, value: string): Table {
    return new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            new TableRow({
                children: [
                    new TableCell({
                        borders: cellBorders,
                        shading: { type: ShadingType.CLEAR, color: 'auto', fill: SOFT_PEACH },
                        margins: { top: 65, bottom: 65, left: 120, right: 120 },
                        children: [
                            new Paragraph({
                                children: [
                                    new TextRun({ text: label, bold: true, size: 19, font: 'Calibri', color: '1F2937' }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
            new TableRow({
                children: [
                    new TableCell({
                        borders: cellBorders,
                        margins: { top: 100, bottom: 160, left: 120, right: 120 },
                        children: [
                            new Paragraph({
                                children: [
                                    new TextRun({ text: value || '-', size: 19, font: 'Calibri', color: '111827' }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });
}

function dataUrlToUint8Array(dataUrl: string): Uint8Array | null {
    const parts = dataUrl.split(',');
    if (parts.length < 2) return null;
    try {
        const bin = atob(parts[1]);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) {
            bytes[i] = bin.charCodeAt(i);
        }
        return bytes;
    } catch {
        return null;
    }
}

async function fileToJpegBytes(file: File, maxWidth = 720, maxHeight = 520): Promise<{ bytes: Uint8Array; width: number; height: number } | null> {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => {
            try {
                let w = img.naturalWidth || 640;
                let h = img.naturalHeight || 480;
                const ratio = Math.min(maxWidth / w, maxHeight / h, 1);
                w = Math.max(1, Math.round(w * ratio));
                h = Math.max(1, Math.round(h * ratio));

                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    URL.revokeObjectURL(url);
                    resolve(null);
                    return;
                }
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, w, h);
                ctx.drawImage(img, 0, 0, w, h);

                const dataUrl = canvas.toDataURL('image/jpeg', 0.85);
                URL.revokeObjectURL(url);
                const bytes = dataUrlToUint8Array(dataUrl);
                if (!bytes) {
                    resolve(null);
                    return;
                }

                // Scale for Word display (fit nicely inside 2-column table cell ~240x185 px)
                const dispRatio = Math.min(240 / w, 185 / h);
                resolve({
                    bytes,
                    width: Math.max(60, Math.round(w * dispRatio)),
                    height: Math.max(45, Math.round(h * dispRatio)),
                });
            } catch {
                URL.revokeObjectURL(url);
                resolve(null);
            }
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            resolve(null);
        };
        img.src = url;
    });
}

async function buildPhotoPageTable(title: string, slots: MaintenancePhotoSlot[]): Promise<Table> {
    const rows: TableRow[] = [sectionHeaderRow(title, 2)];

    for (let i = 0; i < slots.length; i += 2) {
        const left = slots[i];
        const right = slots[i + 1];

        // Caption row
        rows.push(
            new TableRow({
                children: [left, right].map((slot) =>
                    new TableCell({
                        width: { size: 50, type: WidthType.PERCENTAGE },
                        borders: cellBorders,
                        shading: { type: ShadingType.CLEAR, color: 'auto', fill: SOFT_PEACH },
                        margins: { top: 65, bottom: 65, left: 100, right: 100 },
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                children: [
                                    new TextRun({
                                        text: slot?.label || 'Dokumentasi bebas',
                                        bold: true,
                                        size: 18,
                                        font: 'Calibri',
                                        color: '1F2937',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ),
            }),
        );

        // Image row
        const imgCells: TableCell[] = [];
        for (const slot of [left, right]) {
            const loaded = slot?.file ? await fileToJpegBytes(slot.file) : null;
            imgCells.push(
                new TableCell({
                    width: { size: 50, type: WidthType.PERCENTAGE },
                    borders: cellBorders,
                    verticalAlign: VerticalAlign.CENTER,
                    margins: { top: 120, bottom: 120, left: 80, right: 80 },
                    children: loaded
                        ? [
                              new Paragraph({
                                  alignment: AlignmentType.CENTER,
                                  children: [
                                      new ImageRun({
                                          data: loaded.bytes,
                                          transformation: {
                                              width: loaded.width,
                                              height: loaded.height,
                                          },
                                          type: 'jpg',
                                      }),
                                  ],
                              }),
                          ]
                        : [
                              new Paragraph({
                                  alignment: AlignmentType.CENTER,
                                  spacing: { before: 700, after: 700 },
                                  children: [
                                      new TextRun({
                                          text: '(Tidak ada foto)',
                                          italics: true,
                                          size: 17,
                                          color: '9CA3AF',
                                          font: 'Calibri',
                                      }),
                                  ],
                              }),
                          ],
                }),
            );
        }
        rows.push(new TableRow({ children: imgCells }));
    }

    return new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows,
    });
}

export async function generateMaintenanceWordBlob(payload: MaintenanceDocPayload): Promise<Blob> {
    const paddedExisting: ExistingDeviceRow[] = [...payload.perangkatEksisting];
    while (paddedExisting.length < 2) {
        paddedExisting.push({ perangkat: '', snLama: '', statusLama: '' });
    }

    const paddedNew: NewWarehouseDeviceRow[] = [...payload.perangkatBaru];
    while (paddedNew.length < 2) {
        paddedNew.push({ perangkat: '', snBaruQty: '', keterangan: '' });
    }

    const sectionATable = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            sectionHeaderRow('A. TIKET & PELANGGAN', 2),
            kvRow('No Tiket', payload.noTiket),
            kvRow('Nama Pelanggan', payload.namaPelanggan),
            kvRow('Tanggal', payload.tanggal),
            kvRow('Jam laporan masuk', payload.jamLaporanMasuk),
            kvRow('Jam tiba – selesai', payload.jamTibaSelesai),
            kvRow('Layanan', payload.layanan),
            kvRow('Teknisi / PIC tim', payload.teknisiPicTim),
            kvRow('Bandwidth', payload.bandwidth),
            kvRow('PIC Pelanggan / No. telp', payload.picPelangganTelp),
            kvRow('Alamat', payload.alamat),
            kvRow('Koordinat', payload.koordinat),
        ],
    });

    const sectionBTable = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            sectionHeaderRow('B. KELUHAN & KLASIFIKASI', 2),
            kvRow('Case klasifikasi', payload.caseKlasifikasi),
            kvRow('Sub klasifikasi', payload.subKlasifikasi),
        ],
    });

    const sectionC1Table = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            sectionHeaderRow('C.1 PERANGKAT EKSISTING YANG DIGANTI', 4),
            new TableRow({
                children: ['No', 'Perangkat Eksisting', 'SN / MAC Lama', 'Status Perangkat Lama'].map((h, i) =>
                    new TableCell({
                        width: { size: i === 0 ? 7 : i === 1 ? 33 : 30, type: WidthType.PERCENTAGE },
                        borders: cellBorders,
                        shading: { type: ShadingType.CLEAR, color: 'auto', fill: ORANGE },
                        margins: { top: 60, bottom: 60, left: 80, right: 80 },
                        children: [
                            new Paragraph({
                                alignment: i === 0 ? AlignmentType.CENTER : AlignmentType.LEFT,
                                children: [
                                    new TextRun({ text: h, bold: true, color: 'FFFFFF', size: 18, font: 'Calibri' }),
                                ],
                            }),
                        ],
                    }),
                ),
            }),
            ...paddedExisting.map((r, idx) =>
                new TableRow({
                    children: [String(idx + 1), r.perangkat, r.snLama, r.statusLama].map((val, i) =>
                        new TableCell({
                            borders: cellBorders,
                            margins: { top: 65, bottom: 65, left: 80, right: 80 },
                            children: [
                                new Paragraph({
                                    alignment: i === 0 ? AlignmentType.CENTER : AlignmentType.LEFT,
                                    children: [
                                        new TextRun({ text: val || '', size: 18, font: 'Calibri', color: '111827' }),
                                    ],
                                }),
                            ],
                        }),
                    ),
                }),
            ),
        ],
    });

    const sectionC2Table = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            sectionHeaderRow('C.2 PERANGKAT / MATERIAL BARU (GUDANG)', 4),
            new TableRow({
                children: ['No', 'Perangkat / Material Baru', 'SN / MAC Baru / Qty', 'Keterangan'].map((h, i) =>
                    new TableCell({
                        width: { size: i === 0 ? 7 : i === 1 ? 35 : 29, type: WidthType.PERCENTAGE },
                        borders: cellBorders,
                        shading: { type: ShadingType.CLEAR, color: 'auto', fill: ORANGE },
                        margins: { top: 60, bottom: 60, left: 80, right: 80 },
                        children: [
                            new Paragraph({
                                alignment: i === 0 ? AlignmentType.CENTER : AlignmentType.LEFT,
                                children: [
                                    new TextRun({ text: h, bold: true, color: 'FFFFFF', size: 18, font: 'Calibri' }),
                                ],
                            }),
                        ],
                    }),
                ),
            }),
            ...paddedNew.map((r, idx) =>
                new TableRow({
                    children: [String(idx + 1), r.perangkat, r.snBaruQty, r.keterangan].map((val, i) =>
                        new TableCell({
                            borders: cellBorders,
                            margins: { top: 65, bottom: 65, left: 80, right: 80 },
                            children: [
                                new Paragraph({
                                    alignment: i === 0 ? AlignmentType.CENTER : AlignmentType.LEFT,
                                    children: [
                                        new TextRun({ text: val || '', size: 18, font: 'Calibri', color: '111827' }),
                                    ],
                                }),
                            ],
                        }),
                    ),
                }),
            ),
        ],
    });

    const statusText = payload.status === 'Done' ? '☑ Done    ☐ Pending' : '☐ Done    ☑ Pending';
    const statusTable = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            kvRow('Status', statusText),
            kvRow('Alasan pending (bila Pending)', payload.status === 'Pending' ? payload.alasanPending : '-'),
        ],
    });

    const techSigBytes = payload.teknisiSignatureDataUrl ? dataUrlToUint8Array(payload.teknisiSignatureDataUrl) : null;
    const custSigBytes = payload.pelangganSignatureDataUrl ? dataUrlToUint8Array(payload.pelangganSignatureDataUrl) : null;

    const signatureTable = new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows: [
            new TableRow({
                children: [
                    new TableCell({
                        width: { size: 50, type: WidthType.PERCENTAGE },
                        borders: noBorders,
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { before: 120, after: 80 },
                                children: [new TextRun({ text: 'Teknisi BLiP', bold: true, size: 20, font: 'Calibri' })],
                            }),
                            techSigBytes
                                ? new Paragraph({
                                      alignment: AlignmentType.CENTER,
                                      children: [
                                          new ImageRun({
                                              data: techSigBytes,
                                              transformation: { width: 150, height: 65 },
                                              type: 'png',
                                          }),
                                      ],
                                  })
                                : new Paragraph({ spacing: { before: 500, after: 200 }, children: [] }),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { before: 60 },
                                children: [
                                    new TextRun({
                                        text: `( ${payload.teknisiSignerName || '.........................'} )`,
                                        size: 19,
                                        font: 'Calibri',
                                    }),
                                ],
                            }),
                        ],
                    }),
                    new TableCell({
                        width: { size: 50, type: WidthType.PERCENTAGE },
                        borders: noBorders,
                        children: [
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { before: 120, after: 80 },
                                children: [new TextRun({ text: 'Pelanggan', bold: true, size: 20, font: 'Calibri' })],
                            }),
                            custSigBytes
                                ? new Paragraph({
                                      alignment: AlignmentType.CENTER,
                                      children: [
                                          new ImageRun({
                                              data: custSigBytes,
                                              transformation: { width: 150, height: 65 },
                                              type: 'png',
                                          }),
                                      ],
                                  })
                                : new Paragraph({ spacing: { before: 500, after: 200 }, children: [] }),
                            new Paragraph({
                                alignment: AlignmentType.CENTER,
                                spacing: { before: 60 },
                                children: [
                                    new TextRun({
                                        text: `( ${payload.pelangganSignerName || '.........................'} )`,
                                        size: 19,
                                        font: 'Calibri',
                                    }),
                                ],
                            }),
                        ],
                    }),
                ],
            }),
        ],
    });

    const page3Slots = payload.photos.slice(0, 4);
    const page4Slots = payload.photos.slice(4, 8);
    const photoTable1 = await buildPhotoPageTable('LAMPIRAN FOTO', page3Slots);
    const photoTable2 = await buildPhotoPageTable('LAMPIRAN FOTO (lanjutan)', page4Slots);

    const doc = new Document({
        sections: [
            {
                properties: {
                    page: {
                        margin: { top: 720, bottom: 720, left: 780, right: 780 },
                    },
                },
                footers: {
                    default: new Footer({
                        children: [
                            new Paragraph({
                                children: [
                                    new TextRun({
                                        text: 'PT BLiP INTEGRATOR PROVIDER – BLiP DIGITAL CENTER BALI',
                                        bold: true,
                                        size: 14,
                                        font: 'Calibri',
                                        color: '374151',
                                    }),
                                ],
                            }),
                            new Paragraph({
                                children: [
                                    new TextRun({
                                        text: 'Istana Kuta Galeria, Unit Komersil Block Broadway 2 No.11, Jalan Patih Jelantik, Kuta, Badung, Bali 80361 · Phone: +62 815-8600-0091 · blip.net.id',
                                        size: 13,
                                        font: 'Calibri',
                                        color: '6B7280',
                                    }),
                                ],
                            }),
                        ],
                    }),
                },
                children: [
                    // Title
                    new Paragraph({
                        alignment: AlignmentType.CENTER,
                        spacing: { after: 40 },
                        children: [
                            new TextRun({
                                text: 'FORM MAINTENANCE',
                                bold: true,
                                size: 30,
                                font: 'Calibri',
                                color: '1F2937',
                            }),
                        ],
                    }),
                    new Paragraph({
                        alignment: AlignmentType.CENTER,
                        spacing: { after: 180 },
                        children: [
                            new TextRun({
                                text: 'Perbaikan gangguan & laporan RFO',
                                size: 20,
                                font: 'Calibri',
                                color: '6B7280',
                            }),
                        ],
                    }),

                    // Page 1: A, B, C
                    sectionATable,
                    new Paragraph({ spacing: { before: 140 }, children: [] }),
                    sectionBTable,
                    new Paragraph({ spacing: { before: 100 }, children: [] }),
                    textBoxTable('Keluhan pelanggan', payload.keluhanPelanggan),
                    new Paragraph({ spacing: { before: 100 }, children: [] }),
                    textBoxTable('Kondisi awal perangkat & kabel (bila ada)', payload.kondisiAwal),
                    new Paragraph({ spacing: { before: 140 }, children: [] }),
                    sectionC1Table,
                    new Paragraph({ spacing: { before: 100 }, children: [] }),
                    sectionC2Table,

                    // Page 2: D + Signatures
                    new Paragraph({ children: [new PageBreak()] }),
                    new Table({
                        width: { size: 100, type: WidthType.PERCENTAGE },
                        rows: [sectionHeaderRow('D. TINDAKAN & RFO', 1)],
                    }),
                    textBoxTable('Tindakan yang dilakukan', payload.tindakanDilakukan),
                    new Paragraph({ spacing: { before: 120 }, children: [] }),
                    textBoxTable('Akar masalah (RFO)', payload.akarMasalahRfo),
                    new Paragraph({ spacing: { before: 120 }, children: [] }),
                    textBoxTable('Pencegahan berikutnya (bila ada)', payload.pencegahanBerikutnya),
                    new Paragraph({ spacing: { before: 120 }, children: [] }),
                    statusTable,
                    new Paragraph({
                        spacing: { before: 200, after: 160 },
                        children: [
                            new TextRun({
                                text: 'Perbaikan gangguan telah dilaksanakan sesuai prosedur. Hasil pengujian setelah perbaikan dan penyebab gangguan (RFO) telah disampaikan kepada pelanggan dan dinyatakan diterima oleh kedua belah pihak.',
                                size: 19,
                                font: 'Calibri',
                                color: '374151',
                            }),
                        ],
                    }),
                    signatureTable,

                    // Page 3: Lampiran Foto (1-4)
                    new Paragraph({ children: [new PageBreak()] }),
                    photoTable1,

                    // Page 4: Lampiran Foto (5-8)
                    new Paragraph({ children: [new PageBreak()] }),
                    photoTable2,
                ],
            },
        ],
    });

    return Packer.toBlob(doc);
}
