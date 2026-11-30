(function () {
  'use strict';
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    var qr = qrcode(0, 'M');
    qr.addData(el.getAttribute('data-qr'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 4, scalable: true });
  });
  var box = document.getElementById('deny-check');
  if (box) {
    fetch('app/deny-test.txt', { cache: 'no-store' }).then(function (r) { return r.text(); })
      .then(function (t) { if (t.indexOf('FDSK-DENY-TEST') !== -1) box.hidden = false; }).catch(function () {});
  }
})();
