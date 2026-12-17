<section class="page-hero">
    <div class="container">
        <p class="eyebrow">SPECIAL OFFER</p>
        <h1>Promo & Diskon</h1>
        <p>Daftar promo dan diskon yang sedang berlaku.</p>
    </div>
</section>

<?php $promoVouchers=function_exists('vouchers_for_promo_page')?vouchers_for_promo_page():[]; if($promoVouchers): ?>
<section class="section container voucher-promo">
    <h2>Kode Voucher</h2>
    <p>Masukkan kode di halaman checkout untuk mendapat potongan.</p>
    <div class="voucher-promo-grid">
    <?php foreach($promoVouchers as $v): $off=$v['type']==='percent'?(int)$v['value'].'%':rupiah($v['value']); ?>
        <article class="voucher-card"><span class="voucher-off">Diskon <?= e($off) ?></span><strong class="voucher-code"><?= e($v['code']) ?></strong>
            <p><?= e($v['description']) ?></p>
            <small><?php if($v['type']==='percent'&&(float)$v['max_discount']>0): ?>Maks. potongan <?= rupiah($v['max_discount']) ?>. <?php endif; ?><?php if((float)$v['min_purchase']>0): ?>Min. belanja <?= rupiah($v['min_purchase']) ?>. <?php endif; ?><?php if($v['ends_at']): ?>Berlaku s/d <?= e(date('d M Y',strtotime($v['ends_at']))) ?>. <?php endif; ?><?php if((int)$v['quota']>0): ?>Sisa kuota <?= max(0,(int)$v['quota']-(int)$v['used_count']) ?>.<?php endif; ?></small>
            <button type="button" class="btn btn-outline" onclick="navigator.clipboard&&navigator.clipboard.writeText('<?= e($v['code']) ?>');this.textContent='Tersalin ✓'">Salin kode</button></article>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<section class="section container">
    <div class="promo-list">
        <?php $editablePromos=store_promotions('promo'); foreach ($editablePromos as $promo): ?>
            <article class="promo-item">
                <?php $promoImage=$promo['image']?:($products[$promo['product_id']]['image']??'assets/images/logo/campuran.jpeg'); ?><img src="<?= e($promoImage) ?>" alt="<?= e($promo['title']) ?>" loading="lazy">
                <div>
                    <span class="discount"><?= e($promo['eyebrow']) ?></span>
                    <h3><?= e($promo['title']) ?></h3>
                    <p><?= e($promo['description']) ?></p>
                    <?php if($promo['button']): ?><a class="btn btn-outline" href="<?= e(promotion_url($promo)) ?>"><?= e($promo['button']) ?></a><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        <?php if(!$editablePromos): ?><p>Belum ada promo yang ditampilkan.</p><?php endif; ?>
    </div>
</section>
