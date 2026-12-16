# ARÔME HOUSE — Storefront + ERP

Project ini merupakan hasil penggabungan project `arome_house_php_fix` dengan modul ERP dan database ARÔME HOUSE. Perubahan UI/fix terbaru pada project sumber dipertahankan selama integrasi.

## Hosting Online (Railway + GitHub)

- Repository GitHub: https://github.com/XAZAKI/arome_house_php
- Aplikasi online berjalan di **Railway**.
- Railway membangun aplikasi memakai `Dockerfile` (PHP 8.3 + Apache). Apache mengikuti port dari variabel `PORT` milik Railway.
- Push ke branch utama GitHub akan memicu deploy otomatis di Railway.
- Folder upload (`assets/images/products/uploads`, `assets/images/payments/uploads`) berada di dalam container. File yang diunggah lewat aplikasi bisa hilang saat redeploy.

### Variabel lingkungan di Railway

File `config/*.local.php` tidak ikut ke GitHub (sudah masuk `.gitignore`). Isi kredensial di Railway lewat tab **Variables**:

| Variabel | Fungsi |
|----------|--------|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PORT` | Koneksi database MySQL/MariaDB |
| `APP_URL` | Alamat situs online, untuk link reset password |
| `EMAIL_PROVIDER`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `MAIL_FROM`, `MAIL_FROM_NAME`, `MAIL_REPLY_TO` | Pengiriman email/OTP lewat SMTP |
| `BREVO_API_KEY` | Pengiriman email lewat Brevo API |
| `FONNTE_TOKEN` | OTP WhatsApp lewat Fonnte (otomatis aktif jika token diisi) |
| `MIDTRANS_SANDBOX_SERVER_KEY` | Pembayaran QRIS dinamis Midtrans (sandbox) |

Nilai di `config/*.local.php` (jika ada) mengesampingkan variabel lingkungan. Jika `EMAIL_PROVIDER` kosong, aplikasi memakai `brevo` saat `BREVO_API_KEY` terisi, atau `smtp` saat `SMTP_USERNAME` terisi.

## Panduan UAT: Pembayaran, Pengiriman, dan Akun Uji

### Pembayaran QRIS dinamis (Midtrans Sandbox)
1. Daftar di https://dashboard.midtrans.com, pilih lingkungan **Sandbox**, lalu ambil **Server Key Sandbox** (`SB-Mid-server-...`).
2. Di Railway → tab **Variables**, isi `MIDTRANS_SANDBOX_SERVER_KEY` dan `APP_URL` (alamat Railway, misal `https://nama-app.up.railway.app`).
3. Tunggu deploy ulang, lalu buka Admin → Pengaturan Pembayaran. Panel Midtrans harus menampilkan **Terhubung**.
4. Saat checkout, pilih **QRIS**. Sistem membuat kode QR dinamis per pesanan dengan nominal otomatis (harga produk + ongkir) dan menampilkannya di halaman Menunggu pembayaran.
5. Di dashboard Midtrans, isi **Payment Notification URL** ke `https://<domain-railway>/midtrans-notification.php`. Tanpa webhook, status tetap diperbarui lewat pengecekan otomatis tiap 15 detik selama halaman pesanan terbuka.
6. Mode Sandbox hanya simulasi (tanpa uang sungguhan) dan cocok untuk UAT. Untuk QRIS uang nyata diperlukan akun Midtrans produksi dengan verifikasi bisnis, atau unggah QRIS statis toko di Admin → Pengaturan Pembayaran lalu konfirmasi pembayaran manual di Admin → Pesanan Masuk.

### Pengiriman
- Admin → **Zona & Biaya Pengiriman** mengatur ongkir yang tampil di checkout (nama zona, biaya, estimasi).
- Status pesanan diubah di Admin → **Pesanan Masuk**: Diproses → Dikemas → Dikirim → Selesai.
- Kurir dan nomor resi diisi di Admin → **Tracking Pengiriman**; pelanggan melihatnya di halaman Lacak Pesanan.
- Untuk UAT, ongkir manual per zona sudah cukup. API kurir berbayar (RajaOngkir/Biteship) tidak wajib.

### Verifikasi akun dan OTP
- Pendaftaran wajib verifikasi email atau WhatsApp. Isi `BREVO_API_KEY` + `MAIL_FROM` (atau `SMTP_*`) untuk OTP email, dan `FONNTE_TOKEN` (token baru dari dashboard Fonnte) untuk OTP WhatsApp. Tanpa salah satunya, pendaftaran pengguna baru di Railway gagal.
- Checkout menerima akun yang sudah memverifikasi email atau nomor WhatsApp.
- File unggahan (QRIS manual, foto produk) disimpan di container dan dapat hilang saat redeploy Railway.

## Modul ERP
- Dashboard bisnis dan KPI.
- Penjualan / sales order dan perubahan status pesanan.
- Master produk + tambah, edit, hapus, harga, rating, stok, status, aroma notes, gambar.
- Persediaan dan audit `stock_movements`.
- Purchase Order / pembelian.
- Supplier.
- Pelanggan / CRM sederhana.
- Keuangan / pencatatan expenses.
- Laporan pendapatan, biaya, net operasional, produk terlaris.

## Database
Database default: `arome_house`.

Tabel utama:
- `users`
- `products`
- `orders`
- `order_items`
- `suppliers`
- `purchase_orders`
- `purchase_order_items`
- `stock_movements`
- `expenses`

Aplikasi akan mencoba koneksi MySQL/MariaDB XAMPP pada port **3306**, lalu **3307**. Jika database/tabel belum tersedia, aplikasi akan membuat dan memigrasikan struktur yang dibutuhkan secara otomatis.

## Instalasi Lokal (XAMPP)
1. Extract folder ini ke `C:\xampp\htdocs\arome_house_php`.
2. Nyalakan Apache dan MySQL dari XAMPP.
3. Buka `http://localhost/arome_house_php/`. Aplikasi akan membuat database/tabel saat pertama dijalankan.

Panduan hosting lain: `DEPLOYMENT.md` (shared hosting), `PANDUAN-HOSTING-GRATIS.md` (InfinityFree), `VERCEL.md` (Vercel). Untuk produksi saat ini, gunakan Railway.

## Login Admin Default
- Admin — Email: `admin@aromehouse.com`, Password: `admin123`
- Owner — Email: `owner@aromehouse.test`, Password: berbeda dari admin (hubungi pemilik akun)

Setelah login sebagai admin, buka `?page=admin` atau klik ikon dashboard pada header. Segera ganti password setelah login pertama.

## Catatan
- Checkout tersimpan ke `orders` dan `order_items`.
- Checkout mengurangi stok dan membuat catatan `stock_movements`.
- Status order yang diubah admin akan tampil pada tracking customer.
- Produk dari ERP dan katalog website memakai sumber data `products` yang sama.
- Laporan Laba Rugi menghitung HPP per item (jumlah x `order_items.cost_at_purchase`, disalin dari `products.cost_price` saat checkout). Laba kotor = pendapatan - HPP; laba bersih = laba kotor - pengeluaran tercatat.
- Ini belum akuntansi penuh: harga modal memakai harga PO terakhir (bukan FIFO/rata-rata), tanpa jurnal akuntansi. Detail: `FINANCE_REPORT.md`.


## Pembaruan tampilan (16 Desember 2026)

Tema hickory sudah diganti. Tampilan sekarang memakai dua tema:

- **Toko online:** tema *iridescent* dengan latar lembut ungu, biru, dan merah muda, teks `#393047`, serta aksen gradasi pastel.
- **Dashboard admin:** tema hijau tua dengan sidebar `#182b24`, teks `#24352e`, area konten `#f4f6f5`, dan kartu putih.

Kelompok menu admin tetap sama: Pengadaan Barang, Manajemen Penjualan, Produk & Gudang, RAB & Keuangan, serta Master & Pengaturan. Baca `ADMIN_NAVIGATION.md` untuk penggunaan, cakupan halaman Pengguna & Peran, pemblokiran checkout admin, cara reset pelanggan/penjualan, dan batas pengujian.
