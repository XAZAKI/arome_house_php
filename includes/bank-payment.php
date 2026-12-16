<?php
function bank_transfer_code(string $bank): string {
    // BCA's bank code table: https://pustaka.bca.co.id/bisnis/layanan/e-banking-bisnis/klikbca-bisnis/data-bank-update-31-maret-2026.pdf
    return ['BCA'=>'014','BRI'=>'002','BNI'=>'009','Mandiri'=>'008'][$bank]??'';
}
function save_order_payment_total(mysqli $conn,int $orderId,string $method,float $total,array $settings): array {
    $payment=['code'=>0,'total'=>$total];
    if(str_starts_with($method,'Transfer Bank - ')&&!empty($settings['transfer_unique_enabled'])) {
        $payment=reserve_transfer_payment($conn,$orderId,substr($method,16),$total,(int)$settings['deadline_hours']);
    }
    $st=$conn->prepare('UPDATE orders SET payment_unique_code=?,payment_total=? WHERE id=?');
    $st->bind_param('idi',$payment['code'],$payment['total'],$orderId);
    if(!$st->execute())throw new RuntimeException('Total pembayaran gagal disimpan.');$st->close();
    return $payment;
}
function order_payment_total(array $order): float {
    return (float)($order['payment_total']??$order['total']);
}
// The checkout transaction owns these reservations and the order update.
function reserve_transfer_payment(mysqli $conn,int $orderId,string $bank,float $total,int $hours,?int $start=null): array {
    if(!bank_transfer_code($bank)||$orderId<1||$total<0||$hours<1||$hours>168)throw new InvalidArgumentException('Data transfer tidak valid.');
    $st=$conn->prepare('DELETE FROM transfer_payment_reservations WHERE bank=? AND expires_at<=NOW()');
    $st->bind_param('s',$bank);if(!$st->execute())throw new RuntimeException('Kode pembayaran gagal diperbarui.');$st->close();
    $start=$start??random_int(1,999);
    if($start<1||$start>999)throw new InvalidArgumentException('Kode unik tidak valid.');
    $st=$conn->prepare('INSERT INTO transfer_payment_reservations(bank,payable_total,order_id,unique_code,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL ? HOUR))');
    try {
        for($offset=0;$offset<999;$offset++) {
            $code=(($start-1+$offset)%999)+1;$payable=round($total+$code,2);
            $st->bind_param('sdiii',$bank,$payable,$orderId,$code,$hours);
            if($st->execute())return ['code'=>$code,'total'=>$payable];
            if($st->errno!==1062)throw new RuntimeException('Kode pembayaran gagal dialokasikan.');
        }
    } finally {$st->close();}
    throw new InvalidArgumentException('Nominal unik untuk bank ini sedang penuh. Pilih bank lain atau coba lagi nanti.');
}
/* Pelanggan mengunggah bukti transfer/QRIS manual. Admin tetap yang mengonfirmasi lunas. */
function handle_payment_proof_upload(): never {
    require_login();$orderId=filter_var($_POST['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$stored='';
    try {
        if(!is_string($_POST['csrf']??null)||!hash_equals(auth_csrf(),$_POST['csrf']))throw new InvalidArgumentException('Sesi formulir tidak valid. Muat ulang halaman.');
        if(!$orderId)throw new InvalidArgumentException('Pesanan tidak valid.');
        $uid=(int)$_SESSION['user']['id'];
        $st=db()->prepare("SELECT id,payment_provider,payment_method,payment_status,status,payment_proof FROM orders WHERE id=? AND user_id=?");$st->bind_param('ii',$orderId,$uid);$st->execute();$order=$st->get_result()->fetch_assoc();$st->close();
        if(!$order||($order['payment_provider']??'manual')!=='manual'||$order['payment_method']==='COD'||$order['status']==='Dibatalkan'||$order['payment_status']==='paid')throw new InvalidArgumentException('Bukti pembayaran tidak dapat diunggah untuk pesanan ini.');
        $file=$_FILES['payment_proof']??null;
        if(!$file||$file['error']===UPLOAD_ERR_NO_FILE)throw new InvalidArgumentException('Pilih file bukti pembayaran terlebih dahulu.');
        if($file['error']===UPLOAD_ERR_INI_SIZE||$file['error']===UPLOAD_ERR_FORM_SIZE||$file['size']>2*1024*1024)throw new InvalidArgumentException('Ukuran bukti pembayaran maksimal 2 MB.');
        if($file['error']!==UPLOAD_ERR_OK)throw new InvalidArgumentException('Bukti pembayaran gagal diunggah. Coba lagi.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
        if(!isset($types[$mime])||!@getimagesize($file['tmp_name']))throw new InvalidArgumentException('Bukti pembayaran harus berupa gambar PNG, JPG, atau WebP.');
        $dir=__DIR__.'/../assets/images/payments/proofs';
        if(!is_dir($dir)&&!mkdir($dir,0777,true))throw new RuntimeException('Folder bukti pembayaran gagal dibuat.');
        $stored='assets/images/payments/proofs/proof_'.$orderId.'_'.bin2hex(random_bytes(12)).'.'.$types[$mime];
        if(!@move_uploaded_file($file['tmp_name'],__DIR__.'/../'.$stored))throw new RuntimeException('Bukti pembayaran gagal disimpan.');
        $st=db()->prepare('UPDATE orders SET payment_proof=?,payment_proof_at=NOW() WHERE id=? AND user_id=?');$st->bind_param('sii',$stored,$orderId,$uid);
        if(!$st->execute())throw new RuntimeException('Bukti pembayaran gagal dicatat.');$st->close();
        $old=(string)($order['payment_proof']??'');if($old!==''&&str_starts_with($old,'assets/images/payments/proofs/')&&is_file(__DIR__.'/../'.$old))@unlink(__DIR__.'/../'.$old);
        flash('success','Bukti pembayaran terkirim. Toko akan memverifikasi pembayaran Anda.');
    } catch(Throwable $error) {
        if($stored!==''&&is_file(__DIR__.'/../'.$stored))@unlink(__DIR__.'/../'.$stored);
        flash('error',$error instanceof InvalidArgumentException?$error->getMessage():'Bukti pembayaran gagal diunggah.');
    }
    redirect('?page=awaiting-payment'.($orderId?'&id='.$orderId:''));
}
