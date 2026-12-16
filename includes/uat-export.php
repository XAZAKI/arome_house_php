<?php
/* Ekspor data CSV untuk template pengumpulan data UAT (hanya admin, hanya baca). */
function uat_export_datasets(): array {
    $paid="(o.status<>'Dibatalkan')";
    return [
        'customers'=>['01 Data Customer','SELECT id AS id_customer,name AS nama,email,phone AS no_hp,role,created_at AS tanggal_daftar,IF(is_active=1,\'Aktif\',\'Nonaktif\') AS status_akun FROM users ORDER BY id'],
        'login_history'=>['10 Riwayat Login','SELECT l.id AS id_log,l.user_id AS id_customer,COALESCE(u.name,\'(tidak dikenal)\') AS nama,l.identity AS email_atau_hp,l.created_at AS waktu_login,IF(l.success=1,\'Berhasil\',\'Gagal\') AS status_login,l.user_agent AS perangkat_browser,l.ip_address FROM login_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id'],
        'new_customers_today'=>['09 Customer Baru Hari Ini','SELECT u.id AS id_customer,u.name AS nama,u.email,u.phone AS no_hp,u.created_at AS waktu_registrasi,IF(u.is_active=1,\'Aktif\',\'Nonaktif\') AS status_akun,IF(EXISTS(SELECT 1 FROM orders o WHERE o.user_id=u.id),\'Ya\',\'Tidak\') AS sudah_belanja FROM users u WHERE u.role=\'user\' AND DATE(u.created_at)=CURDATE() ORDER BY u.id'],
        'no_purchase'=>['11 Customer Belum Belanja','SELECT u.id AS id_customer,u.name AS nama,u.email,u.phone AS no_hp,u.created_at AS waktu_daftar FROM users u WHERE u.role=\'user\' AND NOT EXISTS(SELECT 1 FROM orders o WHERE o.user_id=u.id) ORDER BY u.id'],
        'orders'=>['03 Data Penjualan (Header)','SELECT o.order_code AS id_order,o.created_at AS tanggal_order,o.user_id AS id_customer,u.name AS nama_customer,o.subtotal,0 AS diskon,o.shipping_cost AS ongkir,COALESCE(o.payment_total,o.total) AS total_bayar,o.payment_method AS metode_bayar,o.status AS status_pesanan FROM orders o LEFT JOIN users u ON u.id=o.user_id ORDER BY o.id'],
        'order_items'=>['13 Detail Item Penjualan','SELECT i.id AS id_detail,o.order_code AS id_order,i.product_id AS id_produk,i.product_name AS nama_produk,i.quantity AS qty,i.price AS harga_satuan,i.subtotal AS subtotal_item FROM order_items i JOIN orders o ON o.id=i.order_id ORDER BY i.id'],
        'addresses'=>['06 Alamat Pengiriman','SELECT o.order_code AS id_order,o.user_id AS id_customer,o.recipient_name AS nama_penerima,o.recipient_phone AS no_hp_penerima,o.address AS alamat_lengkap,o.shipping_district AS kecamatan,o.shipping_city AS kota_kabupaten,o.shipping_province AS provinsi,o.shipping_postal_code AS kode_pos,o.shipping_note AS catatan_pengiriman FROM orders o ORDER BY o.id'],
        'shipping_status'=>['20 Status Pengiriman','SELECT o.order_code AS id_order,u.name AS nama_customer,o.shipping_method AS zona_pengiriman,o.courier AS mitra_kurir,o.tracking_number AS nomor_resi,o.shipping_cost AS ongkir,o.status AS status_terkini FROM orders o LEFT JOIN users u ON u.id=o.user_id ORDER BY o.id'],
        'shipping_by_region'=>['21 Pengiriman per Wilayah','SELECT o.shipping_city AS kota_kabupaten,o.shipping_district AS kecamatan,COUNT(*) AS jumlah_pesanan,SUM(o.shipping_cost) AS total_ongkir,SUM(o.subtotal) AS total_belanja FROM orders o WHERE o.status<>\'Dibatalkan\' GROUP BY o.shipping_city,o.shipping_district ORDER BY jumlah_pesanan DESC'],
        'payments'=>['23 Pembayaran & Verifikasi','SELECT o.order_code AS id_order,u.name AS nama_customer,o.payment_method AS metode_pembayaran,COALESCE(o.payment_total,o.total) AS nominal_bayar,IF(o.payment_status=\'paid\',\'Lunas\',\'Belum lunas\') AS status_bayar,COALESCE(o.payment_proof,\'\') AS bukti_transfer,o.payment_proof_at AS waktu_bukti_dikirim FROM orders o LEFT JOIN users u ON u.id=o.user_id ORDER BY o.id'],
        'payment_recap'=>['24 Rekap Metode Pembayaran','SELECT o.payment_method AS metode_pembayaran,COUNT(*) AS jumlah_transaksi,SUM(o.payment_status=\'paid\') AS transaksi_lunas,SUM(o.payment_status<>\'paid\') AS transaksi_pending,SUM(COALESCE(o.payment_total,o.total)) AS total_nominal FROM orders o GROUP BY o.payment_method ORDER BY jumlah_transaksi DESC'],
        'cancelled'=>['15 Pesanan Batal / Gagal','SELECT o.order_code AS id_order,o.user_id AS id_customer,u.name AS nama_customer,o.created_at AS waktu_order,o.total AS nilai_transaksi,o.status AS status_akhir,o.payment_status FROM orders o LEFT JOIN users u ON u.id=o.user_id WHERE o.status=\'Dibatalkan\' OR o.payment_status IN (\'failed\',\'expired\') ORDER BY o.id'],
        'products'=>['16 Master Data Produk','SELECT id AS id_produk,name AS nama_produk,category AS kategori,price AS harga_jual,cost_price AS hpp,stock AS stok,IF(deleted_at IS NULL,status,\'dihapus\') AS status_katalog FROM products ORDER BY id'],
        'best_sellers'=>['05 Produk Terlaris','SELECT i.product_id AS id_produk,i.product_name AS nama_produk,SUM(i.quantity) AS total_qty_terjual,COUNT(DISTINCT i.order_id) AS jumlah_transaksi,SUM(i.subtotal) AS total_omzet FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.status<>\'Dibatalkan\' GROUP BY i.product_id,i.product_name ORDER BY total_qty_terjual DESC'],
        'dead_stock'=>['08 Barang Tidak Laku','SELECT p.id AS id_produk,p.name AS nama_produk,p.category AS kategori,p.price AS harga_jual,p.stock AS sisa_stok FROM products p WHERE p.deleted_at IS NULL AND p.status<>\'unavailable\' AND NOT EXISTS(SELECT 1 FROM order_items i JOIN orders o ON o.id=i.order_id WHERE i.product_id=p.id AND o.status<>\'Dibatalkan\') ORDER BY p.id'],
        'category_sales'=>['17 Kategori Terlaris','SELECT p.category AS kategori,COUNT(DISTINCT p.id) AS jumlah_sku,COALESCE(SUM(i.quantity),0) AS total_qty_terjual,COALESCE(SUM(i.subtotal),0) AS total_omzet FROM products p LEFT JOIN order_items i ON i.product_id=p.id LEFT JOIN orders o ON o.id=i.order_id AND o.status<>\'Dibatalkan\' WHERE p.deleted_at IS NULL GROUP BY p.category ORDER BY total_omzet DESC'],
        'stock_movements'=>['18 Mutasi Stok','SELECT m.created_at AS waktu,m.product_id AS id_produk,p.name AS nama_produk,m.type AS jenis,m.quantity AS qty,m.reference_type AS referensi,m.reference_id AS id_referensi,m.notes AS catatan FROM stock_movements m LEFT JOIN products p ON p.id=m.product_id ORDER BY m.id'],
        'low_stock'=>['19 Stok Menipis / Habis','SELECT id AS id_produk,name AS nama_produk,stock AS stok_tersisa,IF(stock<=0,\'Habis\',\'Menipis\') AS status_peringatan FROM products WHERE deleted_at IS NULL AND stock<=5 ORDER BY stock,id'],
        'returns'=>['22 Retur / RMA','SELECT r.id AS id_retur,o.order_code AS id_order,u.name AS nama_customer,r.reason AS alasan,r.request_type AS jenis_solusi,r.status AS status_persetujuan,r.created_at AS waktu_pengajuan FROM return_requests r LEFT JOIN orders o ON o.id=r.order_id LEFT JOIN users u ON u.id=r.user_id ORDER BY r.id'],
        'reviews'=>['26 Ulasan & Testimoni','SELECT CONCAT(\'REV-\',r.id) AS id_ulasan,r.product_id AS id_produk,u.name AS nama_customer,r.rating,r.comment AS komentar,r.created_at AS tanggal FROM product_reviews r LEFT JOIN users u ON u.id=r.user_id ORDER BY r.id'],
        'contacts'=>['27 Pesan Kontak','SELECT id AS id_pesan,name AS nama_pengirim,email,phone AS no_hp,message AS isi_pesan,created_at AS waktu_kirim,status AS status_respon FROM contact_messages ORDER BY id'],
        'finance_daily'=>['28 Laporan Keuangan Harian','SELECT DATE(o.created_at) AS tanggal,COUNT(*) AS order_selesai,SUM(o.subtotal+o.shipping_cost) AS omzet_kotor,0 AS total_diskon,SUM(o.shipping_cost) AS total_ongkir FROM orders o WHERE o.status IN (\'Dikirim\',\'Selesai\') AND o.payment_status=\'paid\' GROUP BY DATE(o.created_at) ORDER BY tanggal'],
        'hourly'=>['29 Analitik per Jam','SELECT h.jam,COALESCE(r.n,0) AS jumlah_registrasi,COALESCE(l.n,0) AS jumlah_login,COALESCE(o.n,0) AS jumlah_order,COALESCE(o.omzet,0) AS omzet FROM (SELECT 0 AS jam UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION SELECT 11 UNION SELECT 12 UNION SELECT 13 UNION SELECT 14 UNION SELECT 15 UNION SELECT 16 UNION SELECT 17 UNION SELECT 18 UNION SELECT 19 UNION SELECT 20 UNION SELECT 21 UNION SELECT 22 UNION SELECT 23) h LEFT JOIN (SELECT HOUR(created_at) j,COUNT(*) n FROM users WHERE DATE(created_at)=CURDATE() GROUP BY j) r ON r.j=h.jam LEFT JOIN (SELECT HOUR(created_at) j,COUNT(*) n FROM login_logs WHERE success=1 AND DATE(created_at)=CURDATE() GROUP BY j) l ON l.j=h.jam LEFT JOIN (SELECT HOUR(created_at) j,COUNT(*) n,SUM(total) omzet FROM orders WHERE DATE(created_at)=CURDATE() GROUP BY j) o ON o.j=h.jam ORDER BY h.jam'],
    ];
}
function uat_csv_cell($value): string {
    $text=(string)($value??'');
    return $text!==''&&strpos("=+-@\t\r",$text[0])!==false&&!is_numeric($text)?"'".$text:$text;
}
function handle_uat_export(string $key): never {
    require_admin();$datasets=uat_export_datasets();
    if(!isset($datasets[$key])){flash('error','Dataset ekspor tidak dikenal.');redirect('?page=admin&tab=website');}
    try {
        record_login_attempt_table_guard();
        $result=db()->query($datasets[$key][1]);
        if(!$result)throw new RuntimeException(db()->error);
        $rows=$result->fetch_all(MYSQLI_ASSOC);
    } catch(Throwable $error) {
        error_log('UAT export '.$key.': '.$error->getMessage());flash('error','Data gagal diekspor. Coba lagi.');redirect('?page=admin&tab=website');
    }
    while(ob_get_level())ob_end_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="uat_'.$key.'_'.date('Ymd_His').'.csv"');
    header('X-Content-Type-Options: nosniff');
    $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
    if($rows){fputcsv($out,array_keys($rows[0]));foreach($rows as $row)fputcsv($out,array_map('uat_csv_cell',$row));}
    else fputcsv($out,['Tidak ada data']);
    fclose($out);exit;
}
/* login_logs dibuat saat login pertama; pastikan ada agar ekspor tidak gagal sebelum ada yang login. */
function record_login_attempt_table_guard(): void {
    db()->query('CREATE TABLE IF NOT EXISTS login_logs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NULL,identity VARCHAR(150) NOT NULL DEFAULT \'\',success TINYINT(1) NOT NULL DEFAULT 0,user_agent VARCHAR(255) NOT NULL DEFAULT \'\',ip_address VARCHAR(45) NOT NULL DEFAULT \'\',created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_login_user(user_id),KEY idx_login_time(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
