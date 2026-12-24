(function () {
  'use strict';
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    var q = window.qrcode(0, 'M');
    q.addData(el.getAttribute('data-qr'));
    q.make();
    var img = new Image();
    img.src = q.createDataURL(6, 8);
    img.alt = 'QR';
    el.appendChild(img);
  });
}());
