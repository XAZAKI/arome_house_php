<?php
/* Tarif kurir resmi lewat RajaOngkir (Komerce). Zona manual dipakai sebagai cadangan bila API tidak tersedia. */
function ongkir_config(): array {
    $config = ['api_key' => getenv('RAJAONGKIR_API_KEY') ?: '', 'base_url' => 'https://rajaongkir.komerce.id/api/v1'];
    $path = __DIR__ . '/../config/rajaongkir.local.php';
    if (is_file($path)) $config = array_replace($config, array_filter((array)require $path));
    return $config;
}

function ensure_ongkir_schema(): void {
    $c = db();
    $c->query("CREATE TABLE IF NOT EXISTS ongkir_cache (cache_key CHAR(64) PRIMARY KEY, payload MEDIUMTEXT NOT NULL, expires_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $r = $c->query("SHOW COLUMNS FROM products LIKE 'weight_grams'");
    if ($r && !$r->num_rows) $c->query('ALTER TABLE products ADD COLUMN weight_grams INT UNSIGNED NOT NULL DEFAULT 500');
}

function ongkir_setting(string $key, string $default = ''): string {
    $st = db()->prepare('SELECT setting_value FROM website_settings WHERE setting_key=?');
    $st->bind_param('s', $key);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return (string)($row['setting_value'] ?? $default);
}

function ongkir_save_setting(string $key, string $value): void {
    $st = db()->prepare('INSERT INTO website_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
    $st->bind_param('ss', $key, $value);
    if (!$st->execute()) throw new RuntimeException('Pengaturan ongkir gagal disimpan.');
    $st->close();
}

function ongkir_enabled(): bool {
    return ongkir_config()['api_key'] !== '' && (int)ongkir_setting('ongkir_origin_id') > 0;
}

function ongkir_couriers(): array {
    return array_values(array_filter(explode(',', ongkir_setting('ongkir_couriers', 'jne,jnt'))));
}

/** Panggil API dengan cache database supaya kuota harian hemat. Melempar RuntimeException bila gagal. */
function ongkir_request(string $method, string $path, array $params, int $ttlSeconds): array {
    $config = ongkir_config();
    if ($config['api_key'] === '') throw new RuntimeException('API ongkir belum dikonfigurasi.');
    $cacheKey = hash('sha256', $config['base_url'] . '|' . $method . '|' . $path . '|' . http_build_query($params));
    $st = db()->prepare('SELECT payload FROM ongkir_cache WHERE cache_key=? AND expires_at>NOW()');
    $st->bind_param('s', $cacheKey);
    $st->execute();
    $hit = $st->get_result()->fetch_assoc();
    $st->close();
    if ($hit) return json_decode($hit['payload'], true) ?: [];

    $url = rtrim($config['base_url'], '/') . '/' . $path;
    if ($method === 'GET') $url .= '?' . http_build_query($params);
    $curl = curl_init($url);
    $headers = ['Accept: application/json', 'key: ' . $config['api_key']];
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10]);
    if ($method === 'POST') {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($params));
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($curl);
    $http = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $json = is_string($body) ? json_decode($body, true) : null;
    if ($http >= 400 || !is_array($json) || !is_array($json['data'] ?? null)) {
        error_log('AROME RajaOngkir ' . $path . ' http=' . $http . ' message=' . substr((string)($json['meta']['message'] ?? ''), 0, 200));
        throw new RuntimeException('Tarif kurir belum dapat diambil.');
    }
    $data = $json['data'];
    $payload = json_encode($data, JSON_UNESCAPED_UNICODE);
    $expires = date('Y-m-d H:i:s', time() + $ttlSeconds);
    $st = db()->prepare('INSERT INTO ongkir_cache(cache_key,payload,expires_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)');
    $st->bind_param('sss', $cacheKey, $payload, $expires);
    $st->execute();
    $st->close();
    return $data;
}

function ongkir_search_destinations(string $query): array {
    $out = [];
    foreach (ongkir_request('GET', 'destination/domestic-destination', ['search' => $query, 'limit' => 15, 'offset' => 0], 86400) as $d) {
        if (empty($d['id'])) continue;
        $out[] = ['id' => (int)$d['id'], 'label' => (string)($d['label'] ?? ''), 'province' => (string)($d['province_name'] ?? ''),
            'city' => (string)($d['city_name'] ?? ''), 'district' => (string)($d['district_name'] ?? ''), 'zip' => (string)($d['zip_code'] ?? '')];
    }
    return $out;
}

function ongkir_cart_weight(array $cart): int {
    $total = 0;
    $st = db()->prepare('SELECT weight_grams FROM products WHERE id=?');
    foreach ($cart as $id => $qty) {
        $id = (int)$id;
        $st->bind_param('i', $id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $total += max(1, (int)($row['weight_grams'] ?? 500)) * max(0, (int)$qty);
    }
    $st->close();
    return max(1, $total);
}

/** @return array<string,array{name:string,cost:int,etd:string}> kunci "api:kurir:layanan" */
function ongkir_quotes(int $destinationId, int $weight): array {
    $origin = (int)ongkir_setting('ongkir_origin_id');
    if ($origin < 1 || $destinationId < 1) return [];
    $out = [];
    foreach (ongkir_couriers() as $courier) {
        try {
            $rows = ongkir_request('POST', 'calculate/domestic-cost', ['origin' => $origin, 'destination' => $destinationId, 'weight' => $weight, 'courier' => $courier], 21600);
        } catch (RuntimeException $e) { continue; }
        foreach ($rows as $row) {
            $cost = (int)($row['cost'] ?? 0);
            if ($cost <= 0) continue;
            $service = (string)($row['service'] ?? '');
            $out['api:' . $courier . ':' . $service] = ['name' => mb_substr(strtoupper($courier) . ' ' . $service, 0, 100), 'cost' => $cost, 'etd' => (string)($row['etd'] ?? '')];
        }
    }
    uasort($out, static fn($a, $b) => $a['cost'] <=> $b['cost']);
    return $out;
}

/** Endpoint JSON untuk halaman checkout. Hanya pengguna yang login. */
function handle_ongkir_ajax(string $what): never {
    header('Content-Type: application/json; charset=utf-8');
    $reply = static function (array $data, int $status = 200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; };
    if (!is_logged_in() || !ongkir_enabled()) $reply(['error' => 'Tidak tersedia.'], 403);
    try {
        if ($what === 'search') {
            $q = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
            if (mb_strlen($q) < 3 || mb_strlen($q) > 60) $reply(['results' => []]);
            $results = ongkir_search_destinations($q);
            foreach ($results as $d) $_SESSION['ongkir_dest'][$d['id']] = $d;
            $reply(['results' => $results]);
        }
        $options = [];
        foreach (ongkir_quotes((int)($_GET['destination'] ?? 0), ongkir_cart_weight($_SESSION['cart'] ?? [])) as $key => $q) $options[] = ['key' => $key] + $q;
        $_SESSION['ongkir_fallback'] = !$options;
        $reply(['options' => $options]);
    } catch (RuntimeException $e) {
        $_SESSION['ongkir_fallback'] = true;
        $reply(['error' => $e->getMessage()], 502);
    }
}

function handle_ongkir_admin(): never {
    require_admin();
    try {
        if (!compliance_ok()) throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        if (($_POST['action'] ?? '') === 'admin_ongkir_weights') {
            $st = db()->prepare('UPDATE products SET weight_grams=? WHERE id=?');
            foreach ((array)($_POST['weight'] ?? []) as $id => $grams) {
                $grams = (int)$grams; $id = (int)$id;
                if ($grams < 1 || $grams > 30000) throw new InvalidArgumentException('Berat produk harus 1–30.000 gram.');
                $st->bind_param('ii', $grams, $id);
                if (!$st->execute()) throw new RuntimeException('Berat produk gagal disimpan.');
            }
            $st->close();
        } else {
            $origin = (int)($_POST['origin_id'] ?? 0);
            if ($origin < 1) throw new InvalidArgumentException('Pilih lokasi asal dari hasil pencarian.');
            $couriers = array_values(array_intersect(['jne', 'jnt', 'sicepat', 'anteraja', 'pos', 'tiki'], (array)($_POST['couriers'] ?? [])));
            if (!$couriers) throw new InvalidArgumentException('Pilih minimal satu kurir.');
            ongkir_save_setting('ongkir_origin_id', (string)$origin);
            ongkir_save_setting('ongkir_origin_label', mb_substr(trim((string)($_POST['origin_label'] ?? '')), 0, 200));
            ongkir_save_setting('ongkir_couriers', implode(',', $couriers));
        }
        flash('success', 'Pengaturan ongkir disimpan.');
    } catch (InvalidArgumentException | RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('?page=admin&tab=shipping');
}
