import {
    AlignmentType,
    BorderStyle,
    Document,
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

export type VisitPhotoItem = {
    label: string;
    file?: File | null;
    fullWidth?: boolean;
};

export type VisitDocSection = {
    title: string;
    subtitle: string;
    items: VisitPhotoItem[];
    note?: string;
    isFirstPhotoSection?: boolean;
};

export type CustomerVisitDocMeta = {
    referenceCode: string;
    siteName: string;
    siteAddress: string;
    picName: string;
    startedAt: string;
    finishedAt: string;
    packageName: string;
    serviceType: 'MANAGE_ONLY' | 'MANAGE_SERVICE';
    lastmileType: 'FO' | 'WIRELESS' | 'BOTH' | '';
    officers: string;
    summary: string;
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

async function fileToJpegBytes(
    file: File,
    maxWidth = 760,
    maxHeight = 560,
    displayMaxW = 235,
    displayMaxH = 170,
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
        const displayScale = Math.min(displayMaxW / w, displayMaxH / h, 1);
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
    top: { style: BorderStyle.SINGLE, size: 4, color: '8C8C8C' },
    bottom: { style: BorderStyle.SINGLE, size: 4, color: '8C8C8C' },
    left: { style: BorderStyle.SINGLE, size: 4, color: '8C8C8C' },
    right: { style: BorderStyle.SINGLE, size: 4, color: '8C8C8C' },
};

const noBorder = {
    top: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    bottom: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    left: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
    right: { style: BorderStyle.NONE, size: 0, color: 'FFFFFF' },
};

function makeInfoRow(label: string, value: string, boldValue = false): TableRow {
    return new TableRow({
        children: [
            new TableCell({
                width: { size: 30, type: WidthType.PERCENTAGE },
                borders: noBorder,
                margins: { top: 45, bottom: 45, left: 40, right: 60 },
                children: [
                    new Paragraph({
                        children: [new TextRun({ text: label, size: 20, font: 'Calibri' })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 4, type: WidthType.PERCENTAGE },
                borders: noBorder,
                margins: { top: 45, bottom: 45, left: 20, right: 20 },
                children: [
                    new Paragraph({
                        children: [new TextRun({ text: ':', size: 20, font: 'Calibri' })],
                    }),
                ],
            }),
            new TableCell({
                width: { size: 66, type: WidthType.PERCENTAGE },
                borders: noBorder,
                margins: { top: 45, bottom: 45, left: 40, right: 40 },
                children: [
                    new Paragraph({
                        children: [
                            new TextRun({
                                text: value || '-',
                                bold: boldValue,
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

async function buildPhotoCell(
    item: VisitPhotoItem | null,
    colSpan = 1,
): Promise<{ imageCell: TableCell; captionCell: TableCell }> {
    const isFull = colSpan === 2;
    const widthPct = isFull ? 100 : 50;

    let imageChildren: Paragraph[] = [
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 420, after: 420 },
            children: [
                new TextRun({
                    text: item ? '(Belum ada foto)' : '',
                    italics: true,
                    color: '999999',
                    size: 18,
                    font: 'Calibri',
                }),
            ],
        }),
    ];

    if (item?.file) {
        const img = await fileToJpegBytes(
            item.file,
            isFull ? 960 : 720,
            isFull ? 540 : 540,
            isFull ? 440 : 230,
            isFull ? 220 : 165,
        );
        if (img) {
            imageChildren = [
                new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { before: 70, after: 70 },
                    children: [
                        new ImageRun({
                            type: 'jpg',
                            data: img.data,
                            transformation: { width: img.width, height: img.height },
                        }),
                    ],
                }),
            ];
        }
    }

    const imageCell = new TableCell({
        columnSpan: colSpan,
        width: { size: widthPct, type: WidthType.PERCENTAGE },
        borders: cellBorder,
        margins: { top: 60, bottom: 60, left: 80, right: 80 },
        children: imageChildren,
    });

    const captionCell = new TableCell({
        columnSpan: colSpan,
        width: { size: widthPct, type: WidthType.PERCENTAGE },
        borders: cellBorder,
        shading: { type: ShadingType.CLEAR, fill: 'F8FAFC', color: 'auto' },
        margins: { top: 55, bottom: 55, left: 80, right: 80 },
        children: [
            new Paragraph({
                alignment: AlignmentType.CENTER,
                children: [
                    new TextRun({
                        text: item?.label ?? '',
                        bold: true,
                        size: 19,
                        font: 'Calibri',
                        color: '1E293B',
                    }),
                ],
            }),
        ],
    });

    return { imageCell, captionCell };
}

async function buildSectionPhotoTable(items: VisitPhotoItem[]): Promise<Table> {
    const rows: TableRow[] = [];
    let i = 0;

    while (i < items.length) {
        const current = items[i];
        if (current.fullWidth) {
            const { imageCell, captionCell } = await buildPhotoCell(current, 2);
            rows.push(new TableRow({ children: [imageCell] }));
            rows.push(new TableRow({ children: [captionCell] }));
            i += 1;
        } else {
            const left = current;
            const next = i + 1 < items.length && !items[i + 1].fullWidth ? items[i + 1] : null;
            const leftBuilt = await buildPhotoCell(left, 1);
            const rightBuilt = await buildPhotoCell(next, 1);

            rows.push(new TableRow({ children: [leftBuilt.imageCell, rightBuilt.imageCell] }));
            rows.push(new TableRow({ children: [leftBuilt.captionCell, rightBuilt.captionCell] }));
            i += next ? 2 : 1;
        }
    }

    return new Table({
        width: { size: 100, type: WidthType.PERCENTAGE },
        rows,
    });
}

export async function generateCustomerVisitWordBlob(
    meta: CustomerVisitDocMeta,
    sections: VisitDocSection[],
    attachments: VisitPhotoItem[],
): Promise<Blob> {
    const manageOnlyBox = meta.serviceType === 'MANAGE_ONLY' ? '☑ Manage Only' : '☐ Manage Only';
    const manageServiceBox = meta.serviceType === 'MANAGE_SERVICE' ? '☑ Manage Service' : '☐ Manage Service';
    const foBox = meta.lastmileType === 'FO' || meta.lastmileType === 'BOTH' ? '☑ Fiber Optic' : '☐ Fiber Optic';
    const wirelessBox = meta.lastmileType === 'WIRELESS' || meta.lastmileType === 'BOTH' ? '☑ Wireless' : '☐ Wireless';

    const docChildren: (Paragraph | Table)[] = [
        // Brand Header
        new Paragraph({
            spacing: { after: 120 },
            children: [
                new TextRun({ text: 'BLiP', bold: true, size: 42, color: 'FB4F00', font: 'Calibri' }),
                new TextRun({
                    text: '   PT BLiP Integrator Provider',
                    size: 19,
                    color: '64748B',
                    font: 'Calibri',
                }),
            ],
        }),

        // Title
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { before: 120, after: 40 },
            children: [
                new TextRun({
                    text: 'BERITA ACARA',
                    bold: true,
                    size: 28,
                    font: 'Calibri',
                    color: '0F172A',
                }),
            ],
        }),
        new Paragraph({
            alignment: AlignmentType.CENTER,
            spacing: { after: 280 },
            children: [
                new TextRun({
                    text: 'DOKUMENTASI REGULER VISIT PELANGGAN',
                    bold: true,
                    size: 26,
                    font: 'Calibri',
                    color: '0F172A',
                }),
            ],
        }),

        new Paragraph({
            spacing: { after: 140 },
            children: [
                new TextRun({
                    text: 'Telah melakukan kegiatan dengan detail sebagai berikut :',
                    size: 20,
                    font: 'Calibri',
                }),
            ],
        }),

        new Table({
            width: { size: 100, type: WidthType.PERCENTAGE },
            rows: [
                makeInfoRow('Nama Site', meta.siteName, true),
                makeInfoRow('Alamat Site', meta.siteAddress),
                makeInfoRow('PIC/Penanggung Jawab', meta.picName || '-'),
                makeInfoRow('Ket', 'REGULER VISIT PELANGGAN', true),
                makeInfoRow('Kegiatan', 'PENGECEKAN LAYANAN DAN LASTMILE', true),
                makeInfoRow('Tanggal Mulai Pekerjaan', meta.startedAt || '-'),
                makeInfoRow('Tanggal Selesai Pekerjaan', meta.finishedAt || '-'),
                makeInfoRow('Paket/Layanan', meta.packageName || '-'),
                makeInfoRow('Service', `${manageOnlyBox}          ${manageServiceBox}`),
                makeInfoRow('Lastmile', `${foBox}          ${wirelessBox}`),
                makeInfoRow('Petugas BLiP', meta.officers || '-'),
            ],
        }),

        new Paragraph({
            spacing: { before: 260, after: 260 },
            children: [
                new TextRun({
                    text: 'Data dokumentasi ini selanjutnya akan digunakan sebagai acuan oleh pihak PT BLiP Integrator Provider untuk mengevaluasi secara teknis maupun administrasi atas site yang telah dikerjakan, berikut kami lampirkan dokumentasi pekerjaannya.',
                    size: 20,
                    font: 'Calibri',
                }),
            ],
        }),

        new Paragraph({
            spacing: { before: 200, after: 40 },
            children: [
                new TextRun({ text: 'HEAD QUARTERS NTB', bold: true, size: 17, color: '65A30D', font: 'Calibri' }),
            ],
        }),
        new Paragraph({
            spacing: { after: 20 },
            children: [
                new TextRun({
                    text: 'JL. Angsoka No.10, Mataram Barat, Kec. Selaparang, Kota Mataram, Provinsi Nusa Tenggara Barat 83126',
                    size: 16,
                    color: '475569',
                    font: 'Calibri',
                }),
            ],
        }),
        new Paragraph({
            spacing: { after: 100 },
            children: [
                new TextRun({
                    text: 'Phone +62370 7508629 | Email. domore@blip.co.id | Website. Blip.net.id | Instagram. @myblip.id',
                    size: 16,
                    color: '475569',
                    font: 'Calibri',
                }),
            ],
        }),
    ];

    // Photo Sections (Halaman 2 - 5)
    for (const sec of sections) {
        if (sec.isFirstPhotoSection) {
            docChildren.push(
                new Paragraph({
                    pageBreakBefore: true,
                    spacing: { after: 100 },
                    children: [
                        new TextRun({
                            text: 'FOTO - FOTO YANG HARUS DILENGKAPI',
                            bold: true,
                            underline: {},
                            size: 22,
                            font: 'Calibri',
                            color: '0F172A',
                        }),
                    ],
                }),
            );
        }

        docChildren.push(
            new Paragraph({
                pageBreakBefore: !sec.isFirstPhotoSection,
                spacing: { before: 40, after: 40 },
                children: [
                    new TextRun({
                        text: sec.title,
                        bold: true,
                        size: 21,
                        font: 'Calibri',
                        color: '0F172A',
                    }),
                ],
            }),
            new Paragraph({
                spacing: { after: 140 },
                children: [
                    new TextRun({
                        text: sec.subtitle,
                        italics: true,
                        size: 18,
                        font: 'Calibri',
                        color: '334155',
                    }),
                ],
            }),
        );

        const table = await buildSectionPhotoTable(sec.items);
        docChildren.push(table);

        docChildren.push(
            new Paragraph({
                spacing: { before: 120, after: 180 },
                children: [
                    new TextRun({ text: '*Catatan : ', bold: true, size: 19, font: 'Calibri' }),
                    new TextRun({
                        text: sec.note?.trim() || '-',
                        size: 19,
                        font: 'Calibri',
                        color: '334155',
                    }),
                ],
            }),
        );
    }

    // Halaman 6: LAMPIRAN & Ringkasan Hasil
    docChildren.push(
        new Paragraph({
            pageBreakBefore: true,
            spacing: { after: 60 },
            children: [
                new TextRun({
                    text: 'LAMPIRAN',
                    bold: true,
                    size: 24,
                    font: 'Calibri',
                    color: '0F172A',
                }),
            ],
        }),
        new Paragraph({
            spacing: { after: 160 },
            children: [
                new TextRun({
                    text: '*Berisi hasil scan dokumen pendukung seperti form pengecekan signal, BA Reguler Visit yang sudah di ttd pelanggan dll',
                    italics: true,
                    size: 18,
                    font: 'Calibri',
                    color: '334155',
                }),
            ],
        }),
    );

    if (attachments.length > 0) {
        const attTable = await buildSectionPhotoTable(attachments);
        docChildren.push(attTable);
    } else {
        docChildren.push(
            new Paragraph({
                spacing: { after: 140 },
                children: [
                    new TextRun({
                        text: '(Tidak ada foto lampiran tambahan)',
                        italics: true,
                        size: 18,
                        color: '94A3B8',
                        font: 'Calibri',
                    }),
                ],
            }),
        );
    }

    if (meta.summary?.trim()) {
        docChildren.push(
            new Paragraph({
                spacing: { before: 220, after: 60 },
                children: [
                    new TextRun({
                        text: 'RINGKASAN HASIL KUNJUNGAN :',
                        bold: true,
                        size: 20,
                        font: 'Calibri',
                        color: '0F172A',
                    }),
                ],
            }),
            new Paragraph({
                spacing: { after: 120 },
                children: [
                    new TextRun({
                        text: meta.summary.trim(),
                        size: 19,
                        font: 'Calibri',
                        color: '1E293B',
                    }),
                ],
            }),
        );
    }

    // Blok Tanda Tangan Tim Teknis BLiP & Pelanggan / PIC
    const techSigBytes = dataUrlToUint8Array(meta.technicianSignatureDataUrl);
    const custSigBytes = dataUrlToUint8Array(meta.customerSignatureDataUrl);

    const makeSigCell = (roleTitle: string, bytes: Uint8Array | null, signerName: string): TableCell =>
        new TableCell({
            width: { size: 50, type: WidthType.PERCENTAGE },
            borders: cellBorder,
            margins: { top: 100, bottom: 100, left: 100, right: 100 },
            children: [
                new Paragraph({
                    alignment: AlignmentType.CENTER,
                    spacing: { after: 80 },
                    children: [new TextRun({ text: roleTitle, bold: true, size: 20, font: 'Calibri' })],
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
                                  font: 'Calibri',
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
                            font: 'Calibri',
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
                    size: 20,
                    font: 'Calibri',
                    color: '0F172A',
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
                            'Pelanggan / PIC Site',
                            custSigBytes,
                            meta.customerSignerName || meta.picName || '',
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

export async function downloadCustomerVisitWordDoc(
    meta: CustomerVisitDocMeta,
    sections: VisitDocSection[],
    attachments: VisitPhotoItem[],
): Promise<void> {
    const blob = await generateCustomerVisitWordBlob(meta, sections, attachments);
    const safeSite = (meta.siteName || 'Pelanggan').replace(/[^a-zA-Z0-9_-]+/g, '_');
    const filename = `BA_Reguler_Visit_${safeSite}_${meta.referenceCode}.docx`;

    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    setTimeout(() => URL.revokeObjectURL(url), 1500);
}
