/**
 * Parse berbagai format koordinat geografis menjadi pasangan { lat, lng } desimal:
 * 1. DMS (Derajat Menit Detik):
 *    - 8°37'51.31"S 116° 9'0.10"E
 *    - 8° 37' 51.31" S, 116° 09' 00.10" E
 *    - S 8°37'51.31" E 116°9'0.10"
 *    - 8°37′51.31″S 116°9′0.10″E (simbol Unicode prime/smart quotes)
 * 2. DDM (Derajat Menit Desimal):
 *    - 8°37.855'S 116°9.002'E
 * 3. DD dengan arah mata angin:
 *    - 8.630919°S 116.150028°E
 * 4. Desimal standar (Google Maps / GPS):
 *    - -8.630919, 116.150028
 *    - -8.630919 116.150028
 */
export function parseCoordinates(raw: string): { lat: number; lng: number } | null {
    if (!raw || !raw.trim()) return null;

    // Normalisasi simbol derajat, menit, detik (termasuk smart quotes & prime Unicode)
    const normalized = raw
        .trim()
        .replace(/[º˚]/g, '°')
        .replace(/[′‘’`´]/g, "'")
        .replace(/[″“”]/g, '"')
        .replace(/''/g, '"');

    // 1. Coba parsing format DMS / DDM / DD berarah (N/S/E/W)
    // Pisahkan cabang arah di depan (S 8°37'51.31") vs arah di belakang (8°37'51.31"S)
    // agar arah di belakang tidak ikut memakan huruf arah koordinat kedua.
    const numPart = `(\\d{1,3}(?:[.,]\\d+)?)\\s*(?:°\\s*(?:(\\d{1,2}(?:[.,]\\d+)?)\\s*(?:'\\s*(?:(\\d{1,2}(?:[.,]\\d+)?)\\s*"?)?)?)?)?`;
    const dmsTokenRegex = new RegExp(
        `(?:([NSEW])\\s*${numPart})|(?:${numPart}\\s*([NSEW])?)`,
        'gi',
    );

    const dmsMatches: Array<{ value: number; hemi: string }> = [];
    const hasDmsSymbol = /[°'"NSEW]/i.test(normalized);

    if (hasDmsSymbol) {
        let match: RegExpExecArray | null;
        while ((match = dmsTokenRegex.exec(normalized)) !== null) {
            const full = match[0].trim();
            if (!full) continue;

            const isPrefixBranch = match[1] !== undefined;
            const hemi = (isPrefixBranch ? match[1] : match[8] || '').toUpperCase();
            const degRaw = isPrefixBranch ? match[2] : match[5];
            const minRaw = isPrefixBranch ? match[3] : match[6];
            const secRaw = isPrefixBranch ? match[4] : match[7];

            // Pastikan token ini benar-benar mengandung simbol DMS atau arah mata angin
            if (!hemi && !full.includes('°') && !minRaw) {
                continue;
            }

            const deg = parseFloat(degRaw.replace(',', '.'));
            const min = minRaw ? parseFloat(minRaw.replace(',', '.')) : 0;
            const sec = secRaw ? parseFloat(secRaw.replace(',', '.')) : 0;

            if (!Number.isFinite(deg) || !Number.isFinite(min) || !Number.isFinite(sec)) {
                continue;
            }
            if (min >= 60 || sec >= 60) {
                continue;
            }

            let decimal = deg + min / 60 + sec / 3600;
            if (hemi === 'S' || hemi === 'W') {
                decimal = -Math.abs(decimal);
            }

            dmsMatches.push({ value: decimal, hemi });
            if (dmsMatches.length === 2) break;
        }

        if (dmsMatches.length === 2) {
            let lat: number;
            let lng: number;

            const first = dmsMatches[0];
            const second = dmsMatches[1];

            // Jika urutan E/W ditulis sebelum N/S, otomatis tukar ke (lat, lng)
            if ((first.hemi === 'E' || first.hemi === 'W') && (second.hemi === 'N' || second.hemi === 'S')) {
                lat = second.value;
                lng = first.value;
            } else {
                lat = first.value;
                lng = second.value;
            }

            if (Number.isFinite(lat) && Number.isFinite(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                return {
                    lat: Number(lat.toFixed(7)),
                    lng: Number(lng.toFixed(7)),
                };
            }
        }
    }

    // 2. Fallback: Format desimal (misal: -8.5833, 116.1167 atau URL Google Maps)
    const cleaned = normalized.replace(/[()]/g, ' ');
    const ddMatch = cleaned.match(/(-?\d{1,3}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)/);
    if (!ddMatch) return null;

    const lat = parseFloat(ddMatch[1]);
    const lng = parseFloat(ddMatch[2]);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
    if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return null;

    return {
        lat: Number(lat.toFixed(7)),
        lng: Number(lng.toFixed(7)),
    };
}
