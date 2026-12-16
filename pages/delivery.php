<section class="page-hero"><div class="container"><p class="eyebrow">DELIVERY / COD</p><h1>Pengaturan Pengiriman</h1><p>Alamat pengiriman, metode pengiriman, dan biaya pengiriman.</p></div></section>
<section class="section container">
    <div class="delivery-grid">
        <div class="form-card"><h2>Alamat Pengiriman</h2><p>Alamat lengkap diisi pada langkah pertama saat checkout.</p><a href="?page=checkout">Ke Checkout</a></div>
        <div class="form-card"><h2>Zona Pengiriman</h2>
            <?php foreach ($shippingMethods as $method=>$cost): ?><div class="option static"><span><?= e($method) ?></span><strong><?= rupiah($cost) ?></strong></div><?php endforeach; ?>
        </div>
    </div>
    <?php if(function_exists('payment_settings')&&!empty(payment_settings()['cod_enabled'])): ?><div class="notice"><strong>COD tersedia</strong><p>Bayar di tempat saat paket diterima, sesuai area yang didukung kurir.</p></div><?php endif; ?>
</section>
