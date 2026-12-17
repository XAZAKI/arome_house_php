<?php $rows=qall('SELECT * FROM vouchers ORDER BY id DESC'); $editId=(int)($_GET['edit']??0);$edit=null;foreach($rows as $x)if((int)$x['id']===$editId)$edit=$x; ?>
<div class="erp-grid"><section class="erp-card"><div class="erp-card-head"><div><h2>Kode Voucher</h2><p>Buat kode diskon (persen atau nominal). Pelanggan memasukkannya di halaman checkout. Satu akun hanya dapat memakai satu kode sekali.</p></div></div>
<form method="post" class="erp-form"><input type="hidden" name="action" value="admin_voucher_save"><input type="hidden" name="csrf" value="<?= e(compliance_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)($edit['id']??0) ?>">
<label>Kode<input name="code" maxlength="40" required pattern="[A-Za-z0-9_\-]{3,40}" placeholder="HEMAT10" value="<?= e($edit['code']??'') ?>"></label>
<label>Keterangan<input name="description" maxlength="150" value="<?= e($edit['description']??'') ?>"></label>
<label>Jenis<select name="type"><option value="percent" <?= ($edit['type']??'percent')==='percent'?'selected':'' ?>>Persen (%)</option><option value="fixed" <?= ($edit['type']??'')==='fixed'?'selected':'' ?>>Nominal (Rp)</option></select></label>
<label>Nilai<input type="number" name="value" min="1" step="1" required value="<?= $edit?(int)$edit['value']:'' ?>"></label>
<label>Minimal belanja (Rp)<input type="number" name="min_purchase" min="0" step="1" value="<?= (int)($edit['min_purchase']??0) ?>"></label>
<label>Maksimal potongan (Rp, 0 = tanpa batas)<input type="number" name="max_discount" min="0" step="1" value="<?= (int)($edit['max_discount']??0) ?>"></label>
<label>Kuota pemakaian (0 = tanpa batas)<input type="number" name="quota" min="0" step="1" value="<?= (int)($edit['quota']??0) ?>"></label>
<label>Mulai<input type="date" name="starts_at" value="<?= e($edit['starts_at']??'') ?>"></label>
<label>Berakhir<input type="date" name="ends_at" value="<?= e($edit['ends_at']??'') ?>"></label>
<label class="management-check"><input type="checkbox" name="is_active" <?= !$edit||$edit['is_active']?'checked':'' ?>> Aktif</label>
<label class="management-check"><input type="checkbox" name="show_on_promo" <?= !empty($edit['show_on_promo'])?'checked':'' ?>> Tampilkan di halaman Promo</label>
<button class="erp-btn"><?= $edit?'Perbarui voucher':'Simpan voucher' ?></button><?php if($edit): ?> <a href="?page=admin&amp;tab=vouchers">Batal</a><?php endif; ?></form></section>
<section class="erp-card erp-wide"><div class="erp-table-wrap"><table><thead><tr><th>Kode</th><th>Potongan</th><th>Min. belanja</th><th>Terpakai</th><th>Periode</th><th>Status</th><th>Di Promo</th><th>Aksi</th></tr></thead><tbody>
<?php if(!$rows): ?><tr><td colspan="8">Belum ada voucher.</td></tr><?php endif; ?>
<?php foreach($rows as $x): ?><tr><td><strong><?= e($x['code']) ?></strong><br><small><?= e($x['description']) ?></small></td><td><?= $x['type']==='percent'?(int)$x['value'].'%'.((float)$x['max_discount']>0?' (maks '.rupiah($x['max_discount']).')':''):rupiah($x['value']) ?></td><td><?= rupiah($x['min_purchase']) ?></td><td><?= (int)$x['used_count'] ?><?= (int)$x['quota']>0?' / '.(int)$x['quota']:' / ∞' ?></td><td><?= e($x['starts_at']?:'-') ?> s/d <?= e($x['ends_at']?:'-') ?></td><td><?= $x['is_active']?'Aktif':'Nonaktif' ?></td><td><?= !empty($x['show_on_promo'])?'Ya':'Tidak' ?></td><td><a href="?page=admin&amp;tab=vouchers&amp;edit=<?= (int)$x['id'] ?>">Ubah</a> <form method="post" style="display:inline" onsubmit="return confirm('Hapus voucher ini?')"><input type="hidden" name="action" value="admin_voucher_delete"><input type="hidden" name="csrf" value="<?= e(compliance_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><button class="erp-link-danger">Hapus</button></form></td></tr><?php endforeach; ?>
</tbody></table></div></section></div>
