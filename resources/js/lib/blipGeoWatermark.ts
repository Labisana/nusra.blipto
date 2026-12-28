export type BlipGeoWatermarkInfo = {
    siteName: string;
    timestamp: string;
    lat: number | null;
    lng: number | null;
    accuracy: number | null;
    altitude: number | null;
    address: string;
    heading: number | null;
};

export type ExifGeoData = {
    lat: number | null;
    lng: number | null;
    altitude: number | null;
    heading: number | null;
};

/**
 * Membaca koordinat GPS, ketinggian, dan arah kompas langsung dari header EXIF foto JPEG kamera HP.
 * Berguna terutama ketika aplikasi dibuka lewat HTTP (di mana browser memblokir navigator.geolocation).
 */
export async function extractExifGeoFromFile(file: File): Promise<ExifGeoData> {
    const empty: ExifGeoData = { lat: null, lng: null, altitude: null, heading: null };
    try {
        const buffer = await file.slice(0, 256 * 1024).arrayBuffer();
        const view = new DataView(buffer);
        if (view.byteLength < 12 || view.getUint16(0, false) !== 0xffd8) {
            return empty;
        }

        let offset = 2;
        while (offset + 4 < view.byteLength) {
            const marker = view.getUint16(offset, false);
            offset += 2;
            if (marker === 0xffe1) {
                const segLength = view.getUint16(offset, false);
                const exifStart = offset + 2;
                if (
                    exifStart + 6 <= view.byteLength &&
                    view.getUint32(exifStart, false) === 0x45786966 && // "Exif"
                    view.getUint16(exifStart + 4, false) === 0x0000
                ) {
                    const tiffStart = exifStart + 6;
                    return parseTiffGps(view, tiffStart);
                }
                offset += segLength;
            } else if ((marker & 0xff00) !== 0xff00) {
                break;
            } else {
                const segLength = view.getUint16(offset, false);
                offset += segLength;
            }
        }
        return empty;
    } catch {
        return empty;
    }
}

function parseTiffGps(view: DataView, tiffStart: number): ExifGeoData {
    const empty: ExifGeoData = { lat: null, lng: null, altitude: null, heading: null };
    if (tiffStart + 8 > view.byteLength) return empty;

    const littleEndian = view.getUint16(tiffStart, false) === 0x4949;
    const firstIfdOffset = view.getUint32(tiffStart + 4, littleEndian);
    const ifd0Start = tiffStart + firstIfdOffset;
    if (ifd0Start + 2 > view.byteLength) return empty;

    const entries = view.getUint16(ifd0Start, littleEndian);
    let gpsIfdOffset: number | null = null;

    for (let i = 0; i < entries; i++) {
        const entryOffset = ifd0Start + 2 + i * 12;
        if (entryOffset + 12 > view.byteLength) break;
        const tag = view.getUint16(entryOffset, littleEndian);
        if (tag === 0x8825) {
            // GPSInfoIFDPointer
            gpsIfdOffset = view.getUint32(entryOffset + 8, littleEndian);
            break;
        }
    }

    if (gpsIfdOffset === null) return empty;
    const gpsStart = tiffStart + gpsIfdOffset;
    if (gpsStart + 2 > view.byteLength) return empty;

    const readRational = (valOffset: number): number | null => {
        if (valOffset + 8 > view.byteLength) return null;
        const num = view.getUint32(valOffset, littleEndian);
        const den = view.getUint32(valOffset + 4, littleEndian);
        return den === 0 ? null : num / den;
    };

    const readDms = (valOffset: number): number | null => {
        const d = readRational(valOffset);
        const m = readRational(valOffset + 8);
        const s = readRational(valOffset + 16);
        if (d === null || m === null || s === null) return null;
        return d + m / 60 + s / 3600;
    };

    const gpsEntries = view.getUint16(gpsStart, littleEndian);
    let latRef = 'N';
    let lngRef = 'E';
    let altRef = 0;
    let lat: number | null = null;
    let lng: number | null = null;
    let altitude: number | null = null;
    let heading: number | null = null;

    for (let i = 0; i < gpsEntries; i++) {
        const entryOffset = gpsStart + 2 + i * 12;
        if (entryOffset + 12 > view.byteLength) break;
        const tag = view.getUint16(entryOffset, littleEndian);
        const valueOffset = tiffStart + view.getUint32(entryOffset + 8, littleEndian);

        if (tag === 0x0001) {
            latRef = String.fromCharCode(view.getUint8(entryOffset + 8));
        } else if (tag === 0x0002) {
            lat = readDms(valueOffset);
        } else if (tag === 0x0003) {
            lngRef = String.fromCharCode(view.getUint8(entryOffset + 8));
        } else if (tag === 0x0004) {
            lng = readDms(valueOffset);
        } else if (tag === 0x0005) {
            altRef = view.getUint8(entryOffset + 8);
        } else if (tag === 0x0006) {
            altitude = readRational(valueOffset);
        } else if (tag === 0x0011) {
            heading = readRational(valueOffset);
        }
    }

    if (lat !== null && latRef.toUpperCase() === 'S') lat = -lat;
    if (lng !== null && lngRef.toUpperCase() === 'W') lng = -lng;
    if (altitude !== null && altRef === 1) altitude = -altitude;

    return { lat, lng, altitude, heading };
}

/**
 * Konversi koordinat WGS84 (lat, lng) ke format UTM (contoh: "50S 400377 9050324").
 */
export function latLngToUtm(lat: number, lng: number): string {
    const a = 6378137.0;
    const f = 1 / 298.257223563;
    const e2 = f * (2 - f);
    const ep2 = e2 / (1 - e2);
    const k0 = 0.9996;

    const zoneNumber = Math.floor((lng + 180) / 6) + 1;
    const lonOrigin = (zoneNumber - 1) * 6 - 180 + 3;
    const lonOriginRad = (lonOrigin * Math.PI) / 180;

    const latRad = (lat * Math.PI) / 180;
    const lonRad = (lng * Math.PI) / 180;

    const sinLat = Math.sin(latRad);
    const cosLat = Math.cos(latRad);
    const tanLat = Math.tan(latRad);

    const N = a / Math.sqrt(1 - e2 * sinLat * sinLat);
    const T = tanLat * tanLat;
    const C = ep2 * cosLat * cosLat;
    const A = cosLat * (lonRad - lonOriginRad);

    const e4 = e2 * e2;
    const e6 = e4 * e2;
    const M =
        a *
        ((1 - e2 / 4 - (3 * e4) / 64 - (5 * e6) / 256) * latRad -
            ((3 * e2) / 8 + (3 * e4) / 32 + (45 * e6) / 1024) * Math.sin(2 * latRad) +
            ((15 * e4) / 256 + (45 * e6) / 1024) * Math.sin(4 * latRad) -
            ((35 * e6) / 3072) * Math.sin(6 * latRad));

    const easting =
        k0 *
            N *
            (A +
                ((1 - T + C) * A * A * A) / 6 +
                ((5 - 18 * T + T * T + 72 * C - 58 * ep2) * Math.pow(A, 5)) / 120) +
        500000.0;

    let northing =
        k0 *
        (M +
            N *
                tanLat *
                ((A * A) / 2 +
                    ((5 - T + 9 * C + 4 * C * C) * Math.pow(A, 4)) / 24 +
                    ((61 - 58 * T + T * T + 600 * C - 330 * ep2) * Math.pow(A, 6)) / 720));

    const hemi = lat < 0 ? 'S' : 'N';
    if (lat < 0) {
        northing += 10000000.0;
    }

    return `${zoneNumber}${hemi} ${Math.round(easting)} ${Math.round(northing)}`;
}

export function headingToCardinalId(deg: number | null): string {
    if (deg === null || !Number.isFinite(deg)) return 'U';
    const normalized = ((deg % 360) + 360) % 360;
    const dirs = ['U', 'TL', 'T', 'TG', 'S', 'BD', 'B', 'BL'];
    return dirs[Math.round(normalized / 45) % 8];
}

export function formatGeoTimestamp(d: Date = new Date()): string {
    const pad2 = (n: number) => String(n).padStart(2, '0');
    return `${pad2(d.getDate())}.${pad2(d.getMonth() + 1)}.${d.getFullYear()} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`;
}

export async function reverseGeocodeAddress(lat: number, lng: number): Promise<string | null> {
    try {
        const res = await fetch(
            `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=id`,
            { headers: { Accept: 'application/json' } },
        );
        if (!res.ok) return null;
        const data = await res.json();
        const addr = data?.address ?? {};
        const road = [addr.road, addr.house_number ? `No.${addr.house_number}` : '']
            .filter(Boolean)
            .join(' ');
        const district = addr.suburb || addr.village || addr.city_district || addr.town || '';
        const state = addr.state || '';
        const postcode = addr.postcode || '';

        const formatted = [road, district, state, postcode].filter(Boolean).join(', ');
        if (formatted) return formatted;
        return typeof data?.display_name === 'string' ? data.display_name : null;
    } catch {
        return null;
    }
}

let cachedOrangeLogo: HTMLCanvasElement | null = null;
let logoLoadPromise: Promise<HTMLCanvasElement | null> | null = null;

export function loadOrangeBlipLogo(): Promise<HTMLCanvasElement | null> {
    if (cachedOrangeLogo) return Promise.resolve(cachedOrangeLogo);
    if (logoLoadPromise) return logoLoadPromise;

    logoLoadPromise = new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
            try {
                const c = document.createElement('canvas');
                c.width = img.naturalWidth || 240;
                c.height = img.naturalHeight || 200;
                const ctx = c.getContext('2d');
                if (!ctx) {
                    resolve(null);
                    return;
                }
                ctx.drawImage(img, 0, 0, c.width, c.height);
                // Ubah seluruh bentuk logo menjadi oranye BLiP (#fb4f00)
                ctx.globalCompositeOperation = 'source-in';
                ctx.fillStyle = '#fb4f00';
                ctx.fillRect(0, 0, c.width, c.height);
                cachedOrangeLogo = c;
                resolve(c);
            } catch {
                resolve(null);
            }
        };
        img.onerror = () => resolve(null);
        img.src = '/images/blip-logo.png';
    });

    return logoLoadPromise;
}

function wrapTextLines(
    ctx: CanvasRenderingContext2D,
    text: string,
    maxWidth: number,
    maxLines = 3,
): string[] {
    const words = text.trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return [];
    const lines: string[] = [];
    let current = words[0];

    for (let i = 1; i < words.length; i++) {
        const candidate = `${current} ${words[i]}`;
        if (ctx.measureText(candidate).width <= maxWidth) {
            current = candidate;
        } else {
            lines.push(current);
            current = words[i];
            if (lines.length >= maxLines - 1) {
                current = words.slice(i).join(' ');
                break;
            }
        }
    }
    lines.push(current);
    return lines;
}

function drawOutlinedText(
    ctx: CanvasRenderingContext2D,
    text: string,
    x: number,
    y: number,
    strokeWidth: number,
) {
    ctx.save();
    ctx.lineJoin = 'round';
    ctx.miterLimit = 2;
    ctx.lineWidth = strokeWidth;
    ctx.strokeStyle = 'rgba(0, 0, 0, 0.58)';
    ctx.strokeText(text, x, y);
    ctx.fillStyle = '#ff6a13';
    ctx.fillText(text, x, y);
    ctx.restore();
}

function drawCompass(
    ctx: CanvasRenderingContext2D,
    cx: number,
    cy: number,
    size: number,
    heading: number | null,
    fontSize: number,
) {
    const angleRad = ((heading ?? 0) * Math.PI) / 180;
    const arrowH = size;
    const arrowW = size * 0.72;

    ctx.save();
    ctx.translate(cx, cy);
    ctx.rotate(angleRad);

    ctx.shadowColor = 'rgba(0, 0, 0, 0.45)';
    ctx.shadowBlur = Math.max(3, size * 0.08);
    ctx.shadowOffsetY = 1;

    ctx.beginPath();
    ctx.moveTo(0, -arrowH / 2);
    ctx.lineTo(-arrowW / 2, arrowH / 2);
    ctx.lineTo(0, arrowH * 0.28);
    ctx.closePath();
    ctx.fillStyle = '#ffffff';
    ctx.fill();
    ctx.lineWidth = Math.max(1.5, size * 0.04);
    ctx.strokeStyle = '#fb4f00';
    ctx.stroke();

    ctx.beginPath();
    ctx.moveTo(0, -arrowH / 2);
    ctx.lineTo(arrowW / 2, arrowH / 2);
    ctx.lineTo(0, arrowH * 0.28);
    ctx.closePath();
    ctx.fillStyle = '#fb4f00';
    ctx.fill();
    ctx.strokeStyle = '#fb4f00';
    ctx.stroke();

    ctx.restore();

    const dirLabel = headingToCardinalId(heading);
    ctx.save();
    ctx.font = `800 ${Math.round(fontSize * 1.15)}px system-ui, -apple-system, sans-serif`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    drawOutlinedText(ctx, dirLabel, cx, cy + arrowH / 2 + Math.round(size * 0.08), Math.max(2, fontSize * 0.12));
    ctx.restore();
}

/**
 * Menggambar watermark Kamera Geo BLiP:
 * - Kiri bawah: Logo BLiP oranye + Nama Pelanggan/Site + Tanggal/Jam + Koordinat UTM + Ketinggian + Alamat
 * - Kanan bawah: Kompas oranye + arah mata angin (U/TL/T/TG/S/BD/B/BL)
 */
export async function drawBlipGeoWatermark(
    ctx: CanvasRenderingContext2D,
    width: number,
    height: number,
    info: BlipGeoWatermarkInfo,
): Promise<void> {
    const minDim = Math.min(width, height);
    const padX = Math.max(16, Math.round(width * 0.025));
    const padY = Math.max(16, Math.round(height * 0.022));
    const fontSize = Math.max(15, Math.round(minDim * 0.032));
    const lineHeight = Math.round(fontSize * 1.28);
    const strokeWidth = Math.max(2, Math.round(fontSize * 0.11));

    const compassSize = Math.max(36, Math.round(minDim * 0.078));
    const maxTextWidth = Math.max(180, width - padX * 2 - compassSize - 24);

    ctx.save();
    ctx.font = `700 ${fontSize}px system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`;
    ctx.textBaseline = 'top';
    ctx.textAlign = 'left';

    const lines: string[] = [];
    if (info.siteName && info.siteName.trim() !== '-' && info.siteName.trim() !== '') {
        lines.push(...wrapTextLines(ctx, info.siteName.trim(), maxTextWidth, 2));
    }
    lines.push(info.timestamp);

    if (info.lat !== null && info.lng !== null) {
        const utm = latLngToUtm(info.lat, info.lng);
        const acc = info.accuracy !== null ? ` (±${Math.round(info.accuracy)}m)` : '';
        lines.push(`${utm}${acc}`);
    }

    if (info.altitude !== null && Number.isFinite(info.altitude)) {
        lines.push(`Ketinggian: ${Math.round(info.altitude)}m`);
    }

    if (info.address && info.address.trim() !== '-' && info.address.trim() !== '') {
        lines.push(...wrapTextLines(ctx, info.address.trim(), maxTextWidth, 3));
    }

    const textBlockHeight = lines.length * lineHeight;
    const textStartY = height - padY - textBlockHeight;

    const gradTop = Math.max(0, textStartY - Math.round(minDim * 0.26));
    const grad = ctx.createLinearGradient(0, gradTop, 0, height);
    grad.addColorStop(0, 'rgba(0, 0, 0, 0)');
    grad.addColorStop(1, 'rgba(0, 0, 0, 0.34)');
    ctx.fillStyle = grad;
    ctx.fillRect(0, gradTop, width, height - gradTop);

    const logo = await loadOrangeBlipLogo();
    if (logo) {
        const logoW = Math.max(84, Math.round(minDim * 0.25));
        const logoH = Math.round((logo.height / logo.width) * logoW);
        const logoY = Math.max(padY, textStartY - logoH - Math.round(fontSize * 0.55));
        ctx.save();
        ctx.shadowColor = 'rgba(0, 0, 0, 0.45)';
        ctx.shadowBlur = 4;
        ctx.shadowOffsetY = 1;
        ctx.drawImage(logo, padX, logoY, logoW, logoH);
        ctx.restore();
    }

    lines.forEach((line, idx) => {
        drawOutlinedText(ctx, line, padX, textStartY + idx * lineHeight, strokeWidth);
    });

    ctx.restore();

    const compassCx = width - padX - compassSize * 0.55;
    const compassCy = height - padY - Math.round(fontSize * 1.45) - compassSize / 2;
    drawCompass(ctx, compassCx, compassCy, compassSize, info.heading, fontSize);
}
