(function () {
  function draw(box) {
    var canvas = box.querySelector('canvas');
    if (!canvas || typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData(box.getAttribute('data-qris-payload'));
    qr.make();
    var count = qr.getModuleCount();
    var quiet = 4;
    var size = canvas.width;
    var cell = Math.floor(size / (count + quiet * 2));
    var offset = Math.floor((size - cell * count) / 2);
    var ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, size, size);
    ctx.fillStyle = '#000';
    for (var r = 0; r < count; r++) {
      for (var c = 0; c < count; c++) {
        if (qr.isDark(r, c)) ctx.fillRect(offset + c * cell, offset + r * cell, cell, cell);
      }
    }
    canvas.style.width = '100%';
    canvas.style.maxWidth = '320px';
    canvas.style.height = 'auto';
  }
  document.querySelectorAll('[data-qris-payload]').forEach(function (box) {
    if (box.getAttribute('data-done')) return;
    box.setAttribute('data-done', '1');
    draw(box);
    var link = box.parentNode.querySelector('[data-qris-download]');
    if (link) {
      link.addEventListener('click', function (event) {
        event.preventDefault();
        var canvas = box.querySelector('canvas');
        var a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = (box.getAttribute('data-qris-name') || 'QRIS') + '.png';
        a.click();
      });
    }
  });
})();
