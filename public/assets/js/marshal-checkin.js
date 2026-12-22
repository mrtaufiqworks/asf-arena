/* Marshal manual check-in (fallback for phones without GPS etc.). Requires a reason; audited. */
(function () {
  'use strict';
  var A = window.ASF, d = document, wrap = d.querySelector('[data-manual-checkin]');
  if (!A || !wrap) { return; }
  var team = wrap.querySelector('[data-manual-team]'), q = wrap.querySelector('[data-manual-q]'), out = wrap.querySelector('[data-manual-results]');
  var t = null;
  function search() {
    var params = new URLSearchParams();
    if (team.value) { params.set('team_id', team.value); }
    if (q.value.trim()) { params.set('q', q.value.trim()); }
    if (!params.toString()) { out.textContent = ''; return; }
    A.api('/api/checkin/manual-search?' + params.toString()).then(function (r) { render(r.data.rows || []); }).catch(function (e) { A.toast(e.message, 'error'); });
  }
  function render(rows) {
    out.textContent = '';
    rows.forEach(function (p) {
      var img = A.el('img', { class: 'avatar', src: p.photo, alt: '', width: 44, height: 44, loading: 'lazy' });
      img.addEventListener('error', function () { img.replaceWith(A.el('span', { class: 'crest avatar', text: p.name.slice(0, 2) })); });
      var info = A.el('div', null, [A.el('b', { text: '#' + p.home + ' / #' + p.away + ' · ' + p.name }), A.el('small', { class: 'd-block muted', text: p.team + ' · ' + p.eligibility })]);
      var btn;
      if (p.checked) {
        btn = A.el('span', { class: 'badge badge-ok', text: A.L('Sudah hadir', 'Checked in') });
      } else {
        btn = A.el('button', { class: 'btn btn-sm btn-primary', type: 'button', text: A.L('Daftar masuk', 'Check in'), on: { click: function () {
          var reason = window.prompt(A.L('Sebab daftar masuk manual (wajib):', 'Reason for manual check-in (required):'));
          if (!reason || reason.trim().length < 3) { return; }
          btn.disabled = true;
          A.api('/api/checkin/manual', { registration_id: p.id, reason: reason.trim() }).then(function (r) {
            A.toast(r.data.message, 'success'); search();
          }).catch(function (e) { btn.disabled = false; A.toast(e.message, 'error'); });
        } } });
      }
      out.appendChild(A.el('li', null, [img, info, btn]));
    });
    if (!rows.length) { out.appendChild(A.el('li', { class: 'muted', text: A.L('Tiada padanan.', 'No matches.') })); }
  }
  team.addEventListener('change', search);
  q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(search, 300); });
})();
