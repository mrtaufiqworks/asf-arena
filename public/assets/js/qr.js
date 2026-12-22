/* Marshal QR display: fetches a fresh short-lived token from the server (rotates every ~10 s)
 * and renders it locally. The token itself is generated and validated server-side only. */
(function () {
  'use strict';
  var A = window.ASF, d = document, scr = d.querySelector('[data-qr-session]');
  if (!A || !scr || typeof window.qrcode !== 'function') { return; }
  var id = scr.getAttribute('data-qr-session'), box = d.querySelector('[data-qr-live]'), cd = d.querySelector('[data-qr-countdown]');
  var count = d.querySelector('[data-qr-count]'), closed = d.querySelector('[data-qr-closed]');
  var expiresAt = 0, timer = null, wake = null;

  function draw(url) {
    var q = window.qrcode(0, 'M'); q.addData(url); q.make();
    var img = new Image(); img.alt = ''; img.src = q.createDataURL(10, 2); img.width = 480; img.height = 480;
    box.textContent = ''; box.appendChild(img);
  }
  function refresh() {
    A.api('/api/checkin/' + encodeURIComponent(id) + '/token').then(function (r) {
      var j = r.data;
      if (!j.open) { box.textContent = ''; closed.hidden = false; clearInterval(timer); return; }
      draw(j.url); count.textContent = j.count;
      expiresAt = Date.now() + j.expires_in * 1000;
    }).catch(function () { cd.textContent = '!'; });
  }
  timer = setInterval(function () {
    var left = Math.ceil((expiresAt - Date.now()) / 1000);
    cd.textContent = left > 0 ? left : '…';
    if (left <= 0) { refresh(); expiresAt = Date.now() + 3000; }
  }, 250);
  refresh();
  // Keep the screen awake while displaying the code (where supported)
  if ('wakeLock' in navigator) {
    var req = function () { navigator.wakeLock.request('screen').then(function (w) { wake = w; }).catch(function () {}); };
    req(); d.addEventListener('visibilitychange', function () { if (!d.hidden && !wake) { req(); } });
  }
})();
