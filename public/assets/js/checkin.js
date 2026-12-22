/* Player check-in: 60-second window. Location is requested immediately after the QR scan;
 * the MyKad step is only shown after the server accepts the location (≤ radius). */
(function () {
  'use strict';
  var A = window.ASF, d = document, box = d.querySelector('[data-checkin]');
  if (!A || !box) { return; }
  var remaining = parseInt(box.getAttribute('data-remaining'), 10) || 0;
  var cd = d.querySelector('[data-countdown]'), msg = d.querySelector('[data-locate-msg]'), retry = d.querySelector('[data-locate-retry]');
  var stepLocate = d.querySelector('[data-step="locate"]'), stepIc = d.querySelector('[data-step="ic"]');
  var deadline = Date.now() + remaining * 1000;
  var t = setInterval(function () {
    var left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
    cd.textContent = left;
    cd.parentElement.classList.toggle('low', left <= 15);
    if (left <= 0) {
      clearInterval(t);
      stepIc.hidden = true; stepLocate.hidden = false; retry.hidden = true;
      msg.textContent = A.L('Masa tamat. Sila imbas semula kod QR.', 'Time is up. Please scan the QR code again.');
    }
  }, 250);

  function fail(text) { msg.textContent = text; retry.hidden = false; }
  function locate() {
    retry.hidden = true;
    msg.textContent = A.L('Mengesahkan lokasi anda…', 'Verifying your location…');
    if (!('geolocation' in navigator)) { fail(A.L('Peranti ini tidak menyokong lokasi.', 'This device does not support location.')); return; }
    navigator.geolocation.getCurrentPosition(function (pos) {
      A.api('/checkin/locate', { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy || 0) }).then(function () {
        stepLocate.hidden = true; stepIc.hidden = false;
        var i = stepIc.querySelector('input[name="mykad"]'); if (i) { i.focus(); }
      }).catch(function (err) {
        if (err.status === 410) { msg.textContent = err.message; return; }
        fail(err.message || A.L('Lokasi tidak dapat disahkan.', 'Location could not be verified.'));
      });
    }, function (e) {
      fail(e.code === 1 ? A.L('Kebenaran lokasi diperlukan untuk daftar masuk. Benarkan lokasi dalam tetapan pelayar dan cuba lagi.', 'Location permission is required to check in. Allow location in your browser settings and try again.')
        : A.L('Lokasi tidak dapat diperoleh. Pastikan GPS dihidupkan.', 'Location unavailable. Make sure GPS is on.'));
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
  }
  retry.addEventListener('click', locate);
  locate();
})();
