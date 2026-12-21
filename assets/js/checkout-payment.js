document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('.payment-checkout');
  if (!form) return;
  const note = document.getElementById('payment-method-note');
  const bank = document.getElementById('payment-bank-detail');
  const updatePayment = () => {
    const type = form.querySelector('[name="payment_type"]:checked')?.value;
    bank.hidden = type !== 'Transfer Bank';
    const uniqueNotice = form.querySelector('[data-transfer-unique-notice]');
    if (uniqueNotice) uniqueNotice.hidden = type !== 'Transfer Bank' || uniqueNotice.dataset.enabled === 'false';
    const selectedBank = form.querySelector('[name="bank"]:checked')?.value;
    form.querySelectorAll('[data-payment-guide]').forEach(panel => {
      panel.hidden = panel.dataset.paymentGuide !== type;
    });
    form.querySelectorAll('[data-payment-bank]').forEach(panel => {
      panel.hidden = type !== 'Transfer Bank' || panel.dataset.paymentBank !== selectedBank;
    });
    note.textContent = type === 'COD' ? 'Bayar kepada kurir saat paket diterima. Lihat ketentuan di Pesanan Saya.' : type === 'QRIS' ? 'Setelah klik Buat Pesanan, Anda diarahkan ke Menunggu pembayaran untuk melihat QRIS dan total pembayaran.' : 'Rekening tujuan dan batas pembayaran tersedia di Pesanan Saya setelah checkout.';
  };
  const money = value => 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
  const updateTotal = () => {
    const cost = Number(form.querySelector('[name="shipping_method"]:checked')?.dataset.cost || 0);
    const total = document.getElementById('checkout-total');
    document.getElementById('checkout-shipping').textContent = money(cost);
    total.textContent = money(Number(total.dataset.subtotal) + cost);
  };
  const province = form.querySelector('[name="province"]');
  const filterShipping = () => {
    const manual = document.getElementById('manual-shipping');
    if (manual && manual.hidden) return;
    const radios = [...(manual || form).querySelectorAll('[name="shipping_method"]')];
    radios.forEach(radio => {
      const list = radio.dataset.provinces ? radio.dataset.provinces.split(',') : [];
      const ok = !province.value || !list.length || list.includes(province.value);
      radio.disabled = !ok;
      radio.closest('label').hidden = !ok;
      if (!ok) radio.checked = false;
    });
    const usable = radios.filter(radio => !radio.disabled);
    if (!usable.some(radio => radio.checked) && usable[0]) usable[0].checked = true;
    document.getElementById('shipping-empty').hidden = usable.length > 0;
  };
  if (province) { province.addEventListener('change', filterShipping); filterShipping(); }
  form.addEventListener('change', () => { updatePayment(); updateTotal(); });
  const draftForms = ['voucher-form', 'voucher-remove-form'].map(id => document.getElementById(id)).filter(Boolean);
  draftForms.forEach(draftForm => draftForm.addEventListener('submit', () => {
    form.querySelectorAll('input, select, textarea').forEach(field => {
      if (!field.name || field.disabled || ['action', 'voucher_code', 'submit', 'button'].includes(field.name) || ['submit', 'button', 'file'].includes(field.type)) return;
      if (['radio', 'checkbox'].includes(field.type) && !field.checked) return;
      const hidden = document.createElement('input');
      hidden.type = 'hidden';
      hidden.name = field.name;
      hidden.value = field.value;
      draftForm.appendChild(hidden);
    });
  }));
  updatePayment(); updateTotal();
});
