import {
    Footer,
    Header,
    HorizontalPositionAlign,
    HorizontalPositionRelativeFrom,
    ImageRun,
    Paragraph,
    TextRun,
    VerticalPositionAlign,
    VerticalPositionRelativeFrom,
} from 'docx';

type LetterheadAssets = {
    logo: Uint8Array | null;
    headerWave: Uint8Array | null;
    footerWave: Uint8Array | null;
};

let cachedAssets: LetterheadAssets | null = null;

async function fetchBytes(url: string): Promise<Uint8Array | null> {
    try {
        const res = await fetch(url);
        if (!res.ok) return null;
        const buf = await res.arrayBuffer();
        return new Uint8Array(buf);
    } catch {
        return null;
    }
}

async function loadAssets(): Promise<LetterheadAssets> {
    if (cachedAssets) {
        return cachedAssets;
    }

    const [logo, headerWave, footerWave] = await Promise.all([
        fetchBytes('/images/docx-template/image1.png'),
        fetchBytes('/images/docx-template/image2.png'),
        fetchBytes('/images/docx-template/image3.png'),
    ]);

    cachedAssets = { logo, headerWave, footerWave };
    return cachedAssets;
}

export const BLIP_PAGE_MARGINS = {
    top: 1350,
    bottom: 1350,
    left: 900,
    right: 900,
    header: 260,
    footer: 280,
};

/**
 * Membangun Header & Footer resmi BLiP HEAD QUARTERS NTB
 * sesuai template kop surat (.docx) untuk semua laporan Word.
 */
export async function buildBlipDocxHeaderFooter(): Promise<{
    headers: { default: Header };
    footers: { default: Footer };
}> {
    const { logo, headerWave, footerWave } = await loadAssets();

    const headerRuns: ImageRun[] = [];
    if (logo) {
        headerRuns.push(
            new ImageRun({
                data: logo,
                transformation: { width: 138, height: 50 },
                type: 'png',
            }),
        );
    }
    if (headerWave) {
        headerRuns.push(
            new ImageRun({
                data: headerWave,
                transformation: { width: 320, height: 124 },
                type: 'png',
                floating: {
                    horizontalPosition: {
                        relative: HorizontalPositionRelativeFrom.PAGE,
                        align: HorizontalPositionAlign.RIGHT,
                    },
                    verticalPosition: {
                        relative: VerticalPositionRelativeFrom.PAGE,
                        align: VerticalPositionAlign.TOP,
                    },
                    behindDocument: true,
                    allowOverlap: true,
                },
            }),
        );
    }

    const footerChildren: Paragraph[] = [
        new Paragraph({
            spacing: { before: 0, after: 25 },
            children: [
                ...(footerWave
                    ? [
                          new ImageRun({
                              data: footerWave,
                              transformation: { width: 290, height: 112 },
                              type: 'png',
                              floating: {
                                  horizontalPosition: {
                                      relative: HorizontalPositionRelativeFrom.PAGE,
                                      align: HorizontalPositionAlign.LEFT,
                                  },
                                  verticalPosition: {
                                      relative: VerticalPositionRelativeFrom.PAGE,
                                      align: VerticalPositionAlign.BOTTOM,
                                  },
                                  behindDocument: true,
                                  allowOverlap: true,
                              },
                          }),
                      ]
                    : []),
                new TextRun({
                    text: 'HEAD QUARTERS NTB',
                    bold: true,
                    size: 16,
                    color: '66A825',
                    font: 'Calibri',
                }),
            ],
        }),
        new Paragraph({
            spacing: { before: 0, after: 20 },
            children: [
                new TextRun({
                    text: 'JL. Angsoka No.10, Mataram Barat, Kec. Selaparang, Kota Mataram, Provinsi Nusa Tenggara Barat 83126',
                    size: 15,
                    color: '1F2937',
                    font: 'Calibri',
                }),
            ],
        }),
        new Paragraph({
            spacing: { before: 0, after: 0 },
            children: [
                new TextRun({ text: 'Phone ', bold: true, size: 15, color: '66A825', font: 'Calibri' }),
                new TextRun({ text: '+62370 7508629  |  ', size: 15, color: '1F2937', font: 'Calibri' }),
                new TextRun({ text: 'Email. ', bold: true, size: 15, color: '66A825', font: 'Calibri' }),
                new TextRun({
                    text: 'domore@blip.co.id',
                    size: 15,
                    color: '0563C1',
                    underline: {},
                    font: 'Calibri',
                }),
                new TextRun({ text: '  |  ', size: 15, color: '1F2937', font: 'Calibri' }),
                new TextRun({ text: 'Website. ', bold: true, size: 15, color: '66A825', font: 'Calibri' }),
                new TextRun({ text: 'Blip.net.id  |  ', size: 15, color: '1F2937', font: 'Calibri' }),
                new TextRun({ text: 'Instagram ', bold: true, size: 15, color: '66A825', font: 'Calibri' }),
                new TextRun({ text: '@myblip.id', size: 15, color: '1F2937', font: 'Calibri' }),
            ],
        }),
    ];

    return {
        headers: {
            default: new Header({
                children: [
                    new Paragraph({
                        spacing: { before: 0, after: 0 },
                        children: headerRuns,
                    }),
                ],
            }),
        },
        footers: {
            default: new Footer({
                children: footerChildren,
            }),
        },
    };
}
