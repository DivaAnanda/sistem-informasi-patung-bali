import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

// Leaflet guesses its default icon path from the CSS location, which breaks once Vite fingerprints the files.
delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({ iconUrl: markerIcon, iconRetinaUrl: markerIcon2x, shadowUrl: markerShadow });

const BALI_CENTER = [-8.4095, 115.1889];
const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const PRECISION = 7;

// The browser makes both JPEGs the site serves (the server may have no image library). Re-encoding through
// a canvas also drops EXIF, GPS included; the server strips metadata again in case this step is bypassed.
const FULL_SIZE = 1280;
const THUMB_WIDTH = 640;
const FULL_QUALITY = 0.85;
const THUMB_QUALITY = 0.72;
const MIN_SIDE = 300;

function initLocationPicker(element) {
    const latInput = document.getElementById(element.dataset.latInput);
    const lngInput = document.getElementById(element.dataset.lngInput);
    const current = () => {
        const lat = parseFloat(latInput.value);
        const lng = parseFloat(lngInput.value);

        return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : null;
    };

    const start = current();
    const map = L.map(element).setView(start ?? BALI_CENTER, start ? 17 : 9);
    L.tileLayer(TILE_URL, { attribution: ATTRIBUTION, maxZoom: 19 }).addTo(map);

    let marker = null;
    const place = (latlng, { fromInputs = false } = {}) => {
        if (!marker) {
            marker = L.marker(latlng, { draggable: true }).addTo(map);
            marker.on('dragend', () => place(marker.getLatLng()));
        }
        marker.setLatLng(latlng);

        if (!fromInputs) {
            latInput.value = latlng.lat.toFixed(PRECISION);
            lngInput.value = latlng.lng.toFixed(PRECISION);
        }
    };

    if (start) {
        place(L.latLng(start), { fromInputs: true });
    }

    map.on('click', (event) => place(event.latlng));

    [latInput, lngInput].forEach((input) => input.addEventListener('change', () => {
        const point = current();
        if (point) {
            place(L.latLng(point), { fromInputs: true });
            map.setView(point, Math.max(map.getZoom(), 16));
        }
    }));
}

function encode(bitmap, width, height, quality) {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    // Transparent PNG/WebP areas become white instead of black once flattened to JPEG.
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, width, height);
    context.drawImage(bitmap, 0, 0, width, height);

    return new Promise((resolve, reject) => canvas.toBlob(
        (blob) => (blob ? resolve(blob) : reject(new Error('encode'))),
        'image/jpeg',
        quality,
    ));
}

class PhotoProblem extends Error {}

/**
 * Returns the full-size photo and thumbnail, or null when the browser cannot read the file (for example
 * HEIC outside Safari); the original is then sent as-is and the server decides.
 */
async function prepare(file) {
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        return null;
    }

    try {
        const { width, height } = bitmap;
        if (Math.min(width, height) < MIN_SIDE) {
            throw new PhotoProblem(`foto terlalu kecil (sisi terpendek minimal ${MIN_SIDE} piksel)`);
        }

        const fullScale = Math.min(1, FULL_SIZE / Math.max(width, height));
        const thumbScale = Math.min(1, THUMB_WIDTH / width);
        const name = file.name.replace(/\.\w+$/, '') + '.jpg';
        const [full, thumb] = await Promise.all([
            encode(bitmap, Math.round(width * fullScale), Math.round(height * fullScale), FULL_QUALITY),
            encode(bitmap, Math.round(width * thumbScale), Math.round(height * thumbScale), THUMB_QUALITY),
        ]);

        return {
            photo: new File([full], name, { type: 'image/jpeg' }),
            thumbnail: new File([thumb], name, { type: 'image/jpeg' }),
        };
    } finally {
        bitmap.close();
    }
}

function initPhotoUpload(form) {
    const input = form.querySelector('[data-photo-input]');
    const button = form.querySelector('[data-photo-submit]');
    const progress = form.querySelector('[data-photo-progress]');
    const token = document.querySelector('meta[name="csrf-token"]').content;

    input.multiple = true;
    button.textContent = 'Unggah foto terpilih';

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const files = [...input.files];
        if (files.length === 0) {
            return;
        }

        button.disabled = true;
        const failures = [];

        for (const [index, file] of files.entries()) {
            progress.textContent = `Mengunggah ${index + 1} dari ${files.length}: ${file.name}`;
            const body = new FormData();

            try {
                const prepared = await prepare(file);
                body.append('photo', prepared ? prepared.photo : file);
                if (prepared) {
                    body.append('thumbnail', prepared.thumbnail);
                }
            } catch (error) {
                failures.push(`${file.name}: ${error instanceof PhotoProblem ? error.message : 'gagal diproses di browser'}`);
                continue;
            }

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body,
                });

                if (!response.ok) {
                    const data = await response.json().catch(() => ({}));
                    failures.push(`${file.name}: ${data.errors?.photo?.[0] ?? data.message ?? `gagal (kode ${response.status})`}`);
                }
            } catch {
                failures.push(`${file.name}: koneksi terputus`);
            }
        }

        if (failures.length > 0) {
            progress.textContent = `Selesai dengan ${failures.length} masalah. ${failures.join(' · ')}`;
            button.disabled = false;
            if (failures.length < files.length) {
                progress.textContent += ' Muat ulang halaman untuk melihat foto yang berhasil.';
            }

            return;
        }

        window.location.reload();
    });
}

export function initAdmin() {
    document.querySelectorAll('[data-admin-map]').forEach(initLocationPicker);
    document.querySelectorAll('[data-photo-upload]').forEach(initPhotoUpload);
}
