<?php
/* Zona pengiriman per provinsi. Zona tanpa provinsi berlaku untuk semua provinsi. */
function province_list(): array {
    return ['Aceh','Sumatera Utara','Sumatera Barat','Riau','Kepulauan Riau','Jambi','Sumatera Selatan','Kepulauan Bangka Belitung','Bengkulu','Lampung',
        'DKI Jakarta','Banten','Jawa Barat','Jawa Tengah','DI Yogyakarta','Jawa Timur',
        'Bali','Nusa Tenggara Barat','Nusa Tenggara Timur',
        'Kalimantan Barat','Kalimantan Tengah','Kalimantan Selatan','Kalimantan Timur','Kalimantan Utara',
        'Sulawesi Utara','Gorontalo','Sulawesi Tengah','Sulawesi Barat','Sulawesi Selatan','Sulawesi Tenggara',
        'Maluku','Maluku Utara','Papua','Papua Barat','Papua Barat Daya','Papua Selatan','Papua Tengah','Papua Pegunungan'];
}

function ensure_shipping_zone_schema(): void {
    $c = db();
    foreach ([['shipping_methods', 'provinces', 'ALTER TABLE shipping_methods ADD COLUMN provinces TEXT NULL'],
              ['orders', 'shipping_province', 'ALTER TABLE orders ADD COLUMN shipping_province VARCHAR(60) NULL']] as [$table, $column, $sql]) {
        $r = $c->query("SHOW COLUMNS FROM $table LIKE '$column'");
        if ($r && !$r->num_rows) $c->query($sql);
    }
}

/** @return array<string,string[]> nama zona => daftar provinsi (kosong = semua) */
function active_shipping_provinces(): array {
    $out = [];
    $r = db()->query('SELECT name,provinces FROM shipping_methods WHERE is_active=1');
    while ($r && $x = $r->fetch_assoc()) $out[$x['name']] = array_values(array_filter(explode(',', (string)$x['provinces'])));
    return $out;
}

function shipping_zone_covers(array $zoneProvinces, string $province): bool {
    return !$zoneProvinces || in_array($province, $zoneProvinces, true);
}

function save_shipping_zone_provinces(int $zoneId, $input): void {
    $selected = is_array($input) ? array_values(array_intersect(province_list(), $input)) : [];
    $value = implode(',', $selected);
    $st = db()->prepare('UPDATE shipping_methods SET provinces=? WHERE id=?');
    $st->bind_param('si', $value, $zoneId);
    if (!$st->execute()) throw new RuntimeException('Provinsi zona gagal disimpan.');
    $st->close();
}
