(function () {
  'use strict';
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    var qr = qrcode(0, 'M');
    qr.addData(el.getAttribute('data-qr'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 4, scalable: true });
  });
  // Чи закритий каталог app/ від браузера
  var deny = document.getElementById('deny-check');
  if (deny) {
    fetch('app/deny-test.txt', { cache: 'no-store' }).then(function (r) { return r.text(); })
      .then(function (t) { if (t.indexOf('FDSK-DENY-TEST') !== -1) deny.hidden = false; }).catch(function () {});
  }
  // Чи працює mod_rewrite (адреси без .php)
  var rw = document.getElementById('rewrite-check');
  if (rw) {
    fetch('fdsk-rewrite-check', { cache: 'no-store' }).then(function (r) { return r.text(); })
      .then(function (t) { if (t === 'FDSK-REWRITE-OK') { rw.hidden = false; document.getElementById('pretty').value = '1'; } }).catch(function () {});
  }
})();
