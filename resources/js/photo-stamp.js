/**
 * Stempel foto absensi: foto dikecilkan (maks. lebar maxWidth) lalu di bagian bawahnya dicetak
 * panel gelap berisi baris teks (tanggal & jam WIB, nama, koordinat GPS, akurasi, alamat).
 * Hasil berupa File JPEG, siap dikirim lewat FormData. Stempel menjadi bukti yang ikut
 * tersimpan di file foto itu sendiri.
 *
 * Dipakai lewat window.stampPhoto(file, lines) dari halaman absensi (Sales & ASM).
 */

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
        img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Gagal membaca foto.')); };
        img.src = url;
    });
}

/** Pecah teks panjang (mis. alamat) menjadi beberapa baris sesuai lebar maksimum. */
function wrap(ctx, text, maxWidth) {
    const words = String(text).split(/\s+/).filter(Boolean);
    const lines = [];
    let line = '';
    for (const word of words) {
        const test = line ? `${line} ${word}` : word;
        if (ctx.measureText(test).width > maxWidth && line) {
            lines.push(line);
            line = word;
        } else {
            line = test;
        }
    }
    if (line) lines.push(line);
    return lines;
}

/**
 * @param {File} file          foto asli dari kamera
 * @param {Array<string|{text: string, bold?: boolean}>} rows  baris stempel (atas ke bawah)
 * @param {number} maxWidth
 * @param {number} quality
 * @returns {Promise<File>}
 */
export async function stampPhoto(file, rows, maxWidth = 1280, quality = 0.85) {
    const img = await loadImage(file);
    const scale = img.width > maxWidth ? maxWidth / img.width : 1;
    const width = Math.round(img.width * scale);
    const height = Math.round(img.height * scale);

    // Ukuran huruf mengikuti lebar foto supaya tetap terbaca di foto kecil maupun besar.
    const fontSize = Math.max(14, Math.round(width / 34));
    const lineHeight = Math.round(fontSize * 1.35);
    const pad = Math.round(fontSize * 0.8);
    const font = (bold) => `${bold ? '600 ' : ''}${fontSize}px Inter, system-ui, sans-serif`;

    const measure = document.createElement('canvas').getContext('2d');
    const lines = [];
    for (const row of rows.filter(Boolean)) {
        const { text, bold = false } = typeof row === 'string' ? { text: row } : row;
        measure.font = font(bold);
        for (const part of wrap(measure, text, width - pad * 2)) lines.push({ text: part, bold });
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, width, height);

    const boxHeight = lines.length * lineHeight + pad * 2;
    ctx.fillStyle = 'rgba(15, 23, 42, 0.72)';
    ctx.fillRect(0, height - boxHeight, width, boxHeight);

    ctx.fillStyle = '#ffffff';
    ctx.textBaseline = 'top';
    lines.forEach((line, i) => {
        ctx.font = font(line.bold);
        ctx.fillText(line.text, pad, height - boxHeight + pad + i * lineHeight);
    });

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    if (! blob) throw new Error('Gagal memproses foto.');

    const name = (file.name || 'absen').replace(/\.[^.]+$/, '') + '.jpg';
    return new File([blob], name, { type: 'image/jpeg' });
}

/** Tanggal & jam sekarang dalam WIB, mis. "Senin, 1 Desember 2026 · 19.24.05 WIB". */
export function nowWib(offsetMs = 0) {
    const at = new Date(Date.now() + offsetMs);
    const date = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(at);
    const time = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }).format(at).replaceAll(':', '.');
    return `${date} · ${time} WIB`;
}

/**
 * Kamera langsung (tanpa pilih file dari folder/galeri). Menyalakan kamera perangkat ke elemen
 * <video>. Hanya jalan di HTTPS atau localhost (aturan browser untuk getUserMedia).
 *
 * @returns {Promise<MediaStream>}
 */
export async function openCamera(video, facingMode = 'user') {
    if (! window.isSecureContext || ! navigator.mediaDevices?.getUserMedia) {
        throw new Error('Kamera tidak bisa dibuka. Buka aplikasi lewat HTTPS dan gunakan browser terbaru (Chrome/Safari).');
    }
    let stream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode, width: { ideal: 1280 }, height: { ideal: 1280 } },
            audio: false,
        });
    } catch (err) {
        if (err?.name === 'NotAllowedError') throw new Error('Izinkan akses kamera di browser untuk absen.');
        if (err?.name === 'NotFoundError' || err?.name === 'OverconstrainedError') throw new Error('Kamera tidak ditemukan di perangkat ini.');
        if (err?.name === 'NotReadableError') throw new Error('Kamera sedang dipakai aplikasi lain. Tutup aplikasi itu lalu coba lagi.');
        throw new Error('Kamera tidak bisa dibuka.');
    }
    video.srcObject = stream;
    video.setAttribute('playsinline', '');
    video.muted = true;
    await video.play().catch(() => {});
    return stream;
}

export function stopCamera(stream, video = null) {
    stream?.getTracks().forEach((track) => track.stop());
    if (video) video.srcObject = null;
}

/**
 * Ambil satu gambar dari video kamera. Kamera depan ditampilkan seperti cermin; hasil foto
 * juga dicerminkan supaya sama dengan yang dilihat pengguna.
 *
 * @returns {Promise<File>}
 */
export async function captureFrame(video, mirror = true) {
    const width = video.videoWidth;
    const height = video.videoHeight;
    if (! width || ! height) throw new Error('Kamera belum siap. Tunggu sebentar lalu coba lagi.');

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (mirror) {
        ctx.translate(width, 0);
        ctx.scale(-1, 1);
    }
    ctx.drawImage(video, 0, 0, width, height);

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
    if (! blob) throw new Error('Gagal mengambil foto.');
    return new File([blob], `selfie-${Date.now()}.jpg`, { type: 'image/jpeg' });
}

export function registerPhotoStamp() {
    window.stampPhoto = stampPhoto;
    window.nowWib = nowWib;
    window.openCamera = openCamera;
    window.stopCamera = stopCamera;
    window.captureFrame = captureFrame;
}
