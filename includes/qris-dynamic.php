<?php
/* QRIS dinamis: ubah payload QRIS statis merchant menjadi QRIS bernominal (EMV QR, tag 01=12, tag 54 = nominal). */
function qris_crc16(string $data): string {
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($data); $i < $n; $i++) {
        $crc ^= ord($data[$i]) << 8;
        for ($b = 0; $b < 8; $b++) $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xFFFF : ($crc << 1) & 0xFFFF;
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

/** @return array<int,array{0:string,1:string}>|null daftar [tag, nilai] tingkat atas, null jika format rusak */
function qris_parse_tlv(string $payload): ?array {
    $out = [];
    $pos = 0;
    $len = strlen($payload);
    while ($pos < $len) {
        if ($pos + 4 > $len) return null;
        $tag = substr($payload, $pos, 2);
        $size = substr($payload, $pos + 2, 2);
        if (!ctype_digit($tag) || !ctype_digit($size)) return null;
        $size = (int)$size;
        if ($pos + 4 + $size > $len) return null;
        $out[] = [$tag, substr($payload, $pos + 4, $size)];
        $pos += 4 + $size;
    }
    return $out;
}

function qris_payload_valid(string $payload): bool {
    if (strlen($payload) < 40 || strlen($payload) > 1000 || !str_starts_with($payload, '000201')) return false;
    if (!preg_match('/^[\x20-\x7E]+$/D', $payload)) return false;
    $tlv = qris_parse_tlv($payload);
    if (!$tlv) return false;
    $last = end($tlv);
    if ($last[0] !== '63' || strlen($last[1]) !== 4) return false;
    return hash_equals(qris_crc16(substr($payload, 0, -4)), strtoupper($last[1]));
}

/** Buat payload QRIS dinamis dari payload statis. Melempar InvalidArgumentException jika tidak valid. */
function qris_make_dynamic(string $staticPayload, int $amount): string {
    if ($amount < 1 || $amount > 999999999) throw new InvalidArgumentException('Nominal QRIS tidak valid.');
    if (!qris_payload_valid($staticPayload)) throw new InvalidArgumentException('Kode QRIS toko tidak valid.');
    $tlv = qris_parse_tlv($staticPayload);
    $out = '';
    $inserted = false;
    foreach ($tlv as [$tag, $value]) {
        if ($tag === '63' || $tag === '54') continue;
        if ($tag === '01') $value = '12';
        // Tag 54 harus berurutan setelah tag 53 dan sebelum tag 55+.
        if (!$inserted && (int)$tag > 54) {
            $amountText = (string)$amount;
            $out .= '54' . str_pad((string)strlen($amountText), 2, '0', STR_PAD_LEFT) . $amountText;
            $inserted = true;
        }
        $out .= $tag . str_pad((string)strlen($value), 2, '0', STR_PAD_LEFT) . $value;
    }
    if (!$inserted) throw new InvalidArgumentException('Kode QRIS toko tidak valid.');
    $out .= '6304';
    return $out . qris_crc16($out);
}

/** HTML QR dinamis untuk satu pesanan, atau '' bila toko belum memasang kode QRIS atau nominal tidak bulat. */
function qris_dynamic_block(array $settings, float $total, string $orderCode): string {
    $payload = (string)($settings['qris_payload'] ?? '');
    if ($payload === '' || $total < 1 || floor($total) !== $total) return '';
    try { $dynamic = qris_make_dynamic($payload, (int)$total); }
    catch (InvalidArgumentException $e) { return ''; }
    $fallback = !empty($settings['qris_image']) ? '<noscript><img class="payment-qris-image" src="' . e($settings['qris_image']) . '" alt="QRIS toko"><p>Aktifkan JavaScript untuk QRIS bernominal. Gambar ini tidak berisi nominal; ketik total pesanan sendiri.</p></noscript>' : '';
    return '<div class="payment-qris-dynamic" data-qris-payload="' . e($dynamic) . '" data-qris-name="QRIS-' . e($orderCode) . '"><canvas class="payment-qris-canvas" width="320" height="320" role="img" aria-label="QRIS pesanan ' . e($orderCode) . '"></canvas></div>'
        . $fallback
        . '<p class="payment-note">QRIS ini sudah berisi nominal <strong>' . rupiah($total) . '</strong>. Periksa nama merchant dan nominal di aplikasi sebelum membayar.</p>'
        . '<a class="btn btn-outline" href="#" data-qris-download>Simpan gambar QRIS</a>'
        . '<script src="assets/js/qrcode-generator.js?v=' . filemtime(__DIR__ . '/../assets/js/qrcode-generator.js') . '"></script>'
        . '<script src="assets/js/qris-dynamic.js?v=' . filemtime(__DIR__ . '/../assets/js/qris-dynamic.js') . '"></script>';
}
