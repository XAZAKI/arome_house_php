<?php
/* Kode voucher diskon dan wishlist tersimpan di database. */
function ensure_voucher_schema(): void {
    $c = db();
    $c->query("CREATE TABLE IF NOT EXISTS vouchers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(40) NOT NULL UNIQUE,
        description VARCHAR(150) NOT NULL DEFAULT '',
        type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
        value DECIMAL(12,2) NOT NULL DEFAULT 0,
        min_purchase DECIMAL(12,2) NOT NULL DEFAULT 0,
        max_discount DECIMAL(12,2) NOT NULL DEFAULT 0,
        quota INT UNSIGNED NOT NULL DEFAULT 0,
        used_count INT UNSIGNED NOT NULL DEFAULT 0,
        starts_at DATE DEFAULT NULL,
        ends_at DATE DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $c->query("CREATE TABLE IF NOT EXISTS wishlists (
        user_id INT UNSIGNED NOT NULL,
        product_id INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $cols = [];
    $r = $c->query('SHOW COLUMNS FROM orders');
    while ($r && $x = $r->fetch_assoc()) $cols[] = $x['Field'];
    $vc = [];
    $r = $c->query('SHOW COLUMNS FROM vouchers');
    while ($r && $x = $r->fetch_assoc()) $vc[] = $x['Field'];
    if (!in_array('show_on_promo', $vc, true) && $c->query('ALTER TABLE vouchers ADD COLUMN show_on_promo TINYINT(1) NOT NULL DEFAULT 0')) $c->query("UPDATE vouchers SET show_on_promo=1 WHERE code IN ('HEMAT10','AROMA15K')");
    if (!in_array('voucher_code', $cols, true)) $c->query('ALTER TABLE orders ADD COLUMN voucher_code VARCHAR(40) NULL');
    if (!in_array('discount_amount', $cols, true)) $c->query('ALTER TABLE orders ADD COLUMN discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0');
}

/** Voucher aktif, belum habis/kedaluwarsa, yang ditandai tampil di halaman promo. */
function vouchers_for_promo_page(): array {
    $r = db()->query("SELECT * FROM vouchers WHERE is_active=1 AND show_on_promo=1 AND (starts_at IS NULL OR starts_at<=CURDATE()) AND (ends_at IS NULL OR ends_at>=CURDATE()) AND (quota=0 OR used_count<quota) ORDER BY id");
    $rows = [];
    while ($r && $x = $r->fetch_assoc()) $rows[] = $x;
    return $rows;
}

function voucher_normalize_code(string $code): string {
    return strtoupper(trim($code));
}

/** Hitung diskon untuk satu kode. Melempar InvalidArgumentException bila tidak berlaku. */
function voucher_evaluate(string $code, float $subtotal, int $userId, bool $lock = false): array {
    $code = voucher_normalize_code($code);
    if ($code === '') throw new InvalidArgumentException('Masukkan kode voucher.');
    $c = db();
    $st = $c->prepare('SELECT * FROM vouchers WHERE code=?' . ($lock ? ' FOR UPDATE' : ''));
    $st->bind_param('s', $code);
    $st->execute();
    $v = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$v || !(int)$v['is_active']) throw new InvalidArgumentException('Kode voucher tidak ditemukan atau tidak aktif.');
    $today = date('Y-m-d');
    if ($v['starts_at'] && $today < $v['starts_at']) throw new InvalidArgumentException('Voucher belum berlaku.');
    if ($v['ends_at'] && $today > $v['ends_at']) throw new InvalidArgumentException('Voucher sudah kedaluwarsa.');
    if ((int)$v['quota'] > 0 && (int)$v['used_count'] >= (int)$v['quota']) throw new InvalidArgumentException('Kuota voucher sudah habis.');
    if ($subtotal < (float)$v['min_purchase']) throw new InvalidArgumentException('Minimal belanja untuk voucher ini ' . rupiah($v['min_purchase']) . '.');
    $st = $c->prepare("SELECT COUNT(*) n FROM orders WHERE user_id=? AND voucher_code=? AND status<>'Dibatalkan'");
    $st->bind_param('is', $userId, $code);
    $st->execute();
    $used = (int)($st->get_result()->fetch_assoc()['n'] ?? 0);
    $st->close();
    if ($used > 0) throw new InvalidArgumentException('Voucher ini sudah pernah Anda gunakan.');
    if ($v['type'] === 'percent') {
        $discount = $subtotal * min(100, (float)$v['value']) / 100;
        if ((float)$v['max_discount'] > 0) $discount = min($discount, (float)$v['max_discount']);
    } else {
        $discount = (float)$v['value'];
    }
    $discount = floor(min($discount, $subtotal));
    if ($discount <= 0) throw new InvalidArgumentException('Voucher tidak memberi potongan untuk pesanan ini.');
    return ['code' => $code, 'discount' => $discount, 'description' => (string)$v['description']];
}

/** Voucher di sesi untuk tampilan keranjang/checkout; null bila tidak ada atau tidak lagi berlaku. */
function voucher_session_state(float $subtotal): ?array {
    $code = $_SESSION['voucher'] ?? '';
    if (!is_string($code) || $code === '' || !isset($_SESSION['user']['id'])) return null;
    try {
        return voucher_evaluate($code, $subtotal, (int)$_SESSION['user']['id']);
    } catch (InvalidArgumentException $e) {
        unset($_SESSION['voucher']);
        return null;
    }
}

function checkout_draft_save(array $input): void {
    $fields=['address','province','district','city','postal_code','shipping_note','shipping_method','payment_type','bank','destination_id','ongkir_label'];
    $draft=[];
    foreach($fields as $field){ if(!isset($input[$field])||!is_string($input[$field]))continue; $value=trim($input[$field]); $draft[$field]=mb_substr($value,0,$field==='address'?500:($field==='shipping_note'?255:100)); }
    if($draft) $_SESSION['checkout_draft']=$draft;
}
function handle_voucher_action(string $action): never {
    try {
        if ($action === 'voucher_apply' || $action === 'voucher_remove') {
            require_login();
            if ($action === 'voucher_remove') {
                checkout_draft_save($_POST);
                unset($_SESSION['voucher']);
                flash('success', 'Voucher dilepas.');
                redirect('?page=checkout');
            }
            checkout_draft_save($_POST);
            $info = voucher_evaluate((string)($_POST['voucher_code'] ?? ''), (float)cart_subtotal(), (int)$_SESSION['user']['id']);
            $_SESSION['voucher'] = $info['code'];
            flash('success', 'Voucher ' . $info['code'] . ' dipasang. Potongan ' . rupiah($info['discount']) . '.');
            redirect('?page=checkout');
        }
        require_admin();
        if (!compliance_ok()) throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        $c = db();
        if ($action === 'admin_voucher_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $st = $c->prepare('DELETE FROM vouchers WHERE id=?');
            $st->bind_param('i', $id);
            if (!$st->execute()) throw new InvalidArgumentException('Voucher gagal dihapus.');
            $st->close();
            flash('success', 'Voucher dihapus.');
            redirect('?page=admin&tab=vouchers');
        }
        if ($action === 'admin_voucher_save') {
            $id = (int)($_POST['id'] ?? 0);
            $code = voucher_normalize_code((string)($_POST['code'] ?? ''));
            $desc = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 150);
            $type = ($_POST['type'] ?? '') === 'fixed' ? 'fixed' : 'percent';
            $value = (string)($_POST['value'] ?? '');
            $min = (string)($_POST['min_purchase'] ?? '0');
            $max = (string)($_POST['max_discount'] ?? '0');
            $quota = (string)($_POST['quota'] ?? '0');
            $start = trim((string)($_POST['starts_at'] ?? '')) ?: null;
            $end = trim((string)($_POST['ends_at'] ?? '')) ?: null;
            $active = isset($_POST['is_active']) ? 1 : 0;
            $showPromo = isset($_POST['show_on_promo']) ? 1 : 0;
            if (!preg_match('/^[A-Z0-9_-]{3,40}$/D', $code)) throw new InvalidArgumentException('Kode voucher 3–40 karakter: huruf, angka, strip.');
            foreach ([$value, $min, $max, $quota] as $n) if (!preg_match('/^\d{1,9}$/D', $n)) throw new InvalidArgumentException('Nilai, minimal belanja, maksimal potongan, dan kuota harus angka bulat tidak negatif.');
            if ((int)$value < 1) throw new InvalidArgumentException('Nilai voucher minimal 1.');
            if ($type === 'percent' && (int)$value > 100) throw new InvalidArgumentException('Voucher persen maksimal 100.');
            foreach ([$start, $end] as $d) if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d)) throw new InvalidArgumentException('Format tanggal tidak valid.');
            if ($start && $end && $end < $start) throw new InvalidArgumentException('Tanggal berakhir harus setelah tanggal mulai.');
            $v = (float)$value; $m = (float)$min; $mx = (float)$max; $q = (int)$quota;
            if ($id > 0) {
                $st = $c->prepare('UPDATE vouchers SET code=?,description=?,type=?,value=?,min_purchase=?,max_discount=?,quota=?,starts_at=?,ends_at=?,is_active=?,show_on_promo=? WHERE id=?');
                $st->bind_param('sssdddissiii', $code, $desc, $type, $v, $m, $mx, $q, $start, $end, $active, $showPromo, $id);
            } else {
                $st = $c->prepare('INSERT INTO vouchers(code,description,type,value,min_purchase,max_discount,quota,starts_at,ends_at,is_active,show_on_promo) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
                $st->bind_param('sssdddissii', $code, $desc, $type, $v, $m, $mx, $q, $start, $end, $active, $showPromo);
            }
            if (!$st->execute()) {
                $errno = $st->errno;
                $st->close();
                throw new InvalidArgumentException($errno === 1062 ? 'Kode voucher sudah dipakai.' : 'Voucher gagal disimpan.');
            }
            $st->close();
            flash('success', 'Voucher disimpan.');
            redirect('?page=admin&tab=vouchers');
        }
    } catch (mysqli_sql_exception $e) {
        flash('error', $e->getCode() === 1062 ? 'Kode voucher sudah dipakai.' : 'Voucher gagal disimpan.');
        redirect(str_starts_with($action, 'admin_') ? '?page=admin&tab=vouchers' : '?page=checkout');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
        redirect(str_starts_with($action, 'admin_') ? '?page=admin&tab=vouchers' : '?page=checkout');
    }
    redirect('?page=checkout');
}

/* ---- Wishlist tersimpan di database untuk pengguna yang login ---- */
function wishlist_sync_login(): void {
    if (!isset($_SESSION['user']['id']) || !empty($_SESSION['wishlist_synced'])) return;
    $uid = (int)$_SESSION['user']['id'];
    $c = db();
    $ins = $c->prepare('INSERT IGNORE INTO wishlists(user_id,product_id) VALUES(?,?)');
    foreach ($_SESSION['wishlist'] ?? [] as $pid) {
        $pid = (int)$pid;
        $ins->bind_param('ii', $uid, $pid);
        $ins->execute();
    }
    $ins->close();
    $st = $c->prepare('SELECT product_id FROM wishlists WHERE user_id=? ORDER BY created_at,product_id');
    $st->bind_param('i', $uid);
    $st->execute();
    $ids = [];
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) $ids[] = (int)$row['product_id'];
    $st->close();
    $_SESSION['wishlist'] = $ids;
    $_SESSION['wishlist_synced'] = true;
}

function wishlist_persist(int $productId, bool $add): void {
    if (!isset($_SESSION['user']['id'])) return;
    $uid = (int)$_SESSION['user']['id'];
    $st = db()->prepare($add ? 'INSERT IGNORE INTO wishlists(user_id,product_id) VALUES(?,?)' : 'DELETE FROM wishlists WHERE user_id=? AND product_id=?');
    $st->bind_param('ii', $uid, $productId);
    $st->execute();
    $st->close();
}
