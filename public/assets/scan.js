(function () {
  'use strict';
  var bouton = document.getElementById('camera'), video = document.getElementById('video'), ko = document.getElementById('camera-ko');
  var formulaire = document.getElementById('entree'), champ = formulaire.querySelector('[name=jeton]');
  bouton.addEventListener('click', function () {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { ko.hidden = false; return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (flux) {
      video.srcObject = flux; video.hidden = false; bouton.hidden = true; video.play();
      var toile = document.createElement('canvas'), ctx = toile.getContext('2d', { willReadFrequently: true });
      (function lire() {
        if (video.readyState >= 2 && video.videoWidth) {
          toile.width = video.videoWidth; toile.height = video.videoHeight;
          ctx.drawImage(video, 0, 0);
          var r = window.jsQR(ctx.getImageData(0, 0, toile.width, toile.height).data, toile.width, toile.height);
          if (r && r.data.indexOf('NADI:') === 0) {
            flux.getTracks().forEach(function (p) { p.stop(); });
            champ.value = r.data; formulaire.submit(); return;
          }
        }
        setTimeout(lire, 200);
      }());
    }).catch(function () { ko.hidden = false; });
  });
}());
