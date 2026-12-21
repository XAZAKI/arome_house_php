document.addEventListener('DOMContentLoaded', () => {
  const box = document.getElementById('ongkir-box');
  if (!box) return;
  const form = box.closest('form');
  const input = document.getElementById('ongkir-search');
  const list = document.getElementById('ongkir-results');
  const status = document.getElementById('ongkir-status');
  const options = document.getElementById('ongkir-options');
  const manual = document.getElementById('manual-shipping');
  const destination = form.querySelector('[name="destination_id"]');
  const savedShipping = box.dataset.savedShipping || '';
  const money = value => 'Rp ' + new Intl.NumberFormat('id-ID').format(value);
  const setManual = on => {
    manual.hidden = !on;
    manual.querySelectorAll('input').forEach(el => { el.disabled = !on; if (!on) el.checked = false; });
    if (on) form.querySelector('[name="province"]').dispatchEvent(new Event('change', { bubbles: true }));
  };
  const getJson = url => fetch(url, { headers: { Accept: 'application/json' } }).then(r => { if (!r.ok) throw new Error(); return r.json(); });
  setManual(false);
  let timer, token = 0;
  input.addEventListener('input', () => {
    clearTimeout(timer);
    destination.value = '';
    options.textContent = '';
    list.textContent = '';
    form.dispatchEvent(new Event('change'));
    if (input.value.trim().length < 3) return;
    timer = setTimeout(() => {
      const mine = ++token;
      status.textContent = 'Mencari lokasi…';
      getJson('?ongkir_ajax=search&q=' + encodeURIComponent(input.value.trim())).then(data => {
        if (mine !== token) return;
        status.textContent = data.results.length ? 'Pilih lokasi Anda:' : 'Lokasi tidak ditemukan.';
        data.results.forEach(d => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'btn btn-outline ongkir-result';
          button.textContent = d.label;
          button.addEventListener('click', () => choose(d));
          list.appendChild(button);
        });
      }).catch(() => { status.textContent = 'Pencarian tarif sedang bermasalah. Gunakan pengiriman toko di bawah.'; setManual(true); });
    }, 600);
  });
  function fill(name, value) {
    const field = form.querySelector('[name="' + name + '"]');
    if (!field || !value) return;
    if (field.tagName === 'SELECT') {
      const match = [...field.options].find(o => o.value.toLowerCase() === value.toLowerCase());
      if (match) field.value = match.value;
    } else field.value = value;
  }
  function loadCost(destinationId, selectedKey) {
    status.textContent = 'Menghitung ongkir…';
    getJson('?ongkir_ajax=cost&destination=' + destinationId).then(data => {
      options.textContent = '';
      if (!data.options.length) { status.textContent = 'Tarif kurir tidak tersedia untuk lokasi ini. Pilih pengiriman toko.'; setManual(true); return; }
      setManual(false);
      status.textContent = 'Pilih kurir:';
      data.options.forEach((o, i) => {
        const label = document.createElement('label');
        label.className = 'option';
        const radio = document.createElement('input');
        radio.type = 'radio';
        radio.name = 'shipping_method';
        radio.value = o.key;
        radio.required = true;
        radio.checked = selectedKey ? o.key === selectedKey : i === 0;
        radio.dataset.cost = o.cost;
        const span = document.createElement('span');
        span.textContent = o.name + (o.etd ? ' · ' + o.etd : '');
        const strong = document.createElement('strong');
        strong.textContent = money(o.cost);
        const logo = document.createElement('img');
        logo.className = 'courier-logo';
        logo.src = 'assets/images/couriers/' + encodeURIComponent(o.key.split(':')[1]) + '.svg';
        logo.alt = '';
        logo.width = 48;
        logo.height = 24;
        label.append(radio, logo, span, strong);
        options.appendChild(label);
      });
      const radios = [...options.querySelectorAll('input')];
      const chosen = radios.find(radio => radio.checked) || radios[0];
      if (chosen) { chosen.checked = true; chosen.dispatchEvent(new Event('change', { bubbles: true })); }
    }).catch(() => { status.textContent = 'Tarif kurir sedang bermasalah. Pilih pengiriman toko.'; setManual(true); });
  }
  function choose(d) {
    destination.value = d.id;
    input.value = d.label;
    list.textContent = '';
    fill('province', d.province);
    fill('city', d.city);
    fill('district', d.district);
    fill('postal_code', d.zip);
    loadCost(d.id, null);
  }
  if (destination.value.trim()) loadCost(destination.value.trim(), savedShipping);
});
