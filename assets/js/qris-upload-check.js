document.addEventListener('DOMContentLoaded', () => {
  const input = document.querySelector('input[name="qris_image"]');
  if (!input) return;
  const form = input.form;
  const hint = document.createElement('p');
  hint.setAttribute('role', 'status');
  hint.className = 'payment-note';
  input.insertAdjacentElement('afterend', hint);
  let blocked = false;

  const load = file => new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Gambar tidak dapat dibaca.')); };
    img.src = url;
  });

  // A QR code image is overwhelmingly black and white. Photos (e.g. a product shot) are not.
  const looksLikeQr = img => {
    const size = 96;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    ctx.drawImage(img, 0, 0, size, size);
    const data = ctx.getImageData(0, 0, size, size).data;
    let black = 0, white = 0;
    for (let i = 0; i < data.length; i += 4) {
      const max = Math.max(data[i], data[i + 1], data[i + 2]);
      const min = Math.min(data[i], data[i + 1], data[i + 2]);
      if (max < 70) black++;
      else if (min > 200) white++;
    }
    const total = size * size;
    return black / total > 0.08 && white / total > 0.25;
  };

  input.addEventListener('change', async () => {
    blocked = false;
    hint.textContent = '';
    const file = input.files[0];
    if (!file) return;
    try {
      const img = await load(file);
      let ok;
      if ('BarcodeDetector' in window) {
        try {
          const codes = await new BarcodeDetector({ formats: ['qr_code'] }).detect(img);
          ok = codes.length > 0;
        } catch (error) { ok = looksLikeQr(img); }
      } else {
        ok = looksLikeQr(img);
      }
      if (!ok) {
        blocked = true;
        hint.textContent = 'File ini tidak terlihat seperti kode QRIS. Pilih gambar QRIS merchant yang berisi kode QR, bukan foto produk.';
        input.setCustomValidity('Bukan gambar kode QRIS.');
      } else {
        input.setCustomValidity('');
        hint.textContent = 'Kode QR terdeteksi. Pastikan ini QRIS merchant resmi toko agar bisa dipindai semua aplikasi.';
      }
    } catch (error) {
      blocked = true;
      input.setCustomValidity('Gambar tidak dapat dibaca.');
      hint.textContent = error.message;
    }
    input.reportValidity();
  });

  form.addEventListener('submit', event => {
    if (blocked) { event.preventDefault(); input.reportValidity(); }
  });
});
