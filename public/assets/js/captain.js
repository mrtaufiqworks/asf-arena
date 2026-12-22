/* Captain attendance view: polls today's check-in status every 10 s. */
(function () {
  'use strict';
  var A = window.ASF, d = document, list = d.querySelector('[data-attendance-poll]');
  if (!A || !list) { return; }
  function poll() {
    if (d.hidden) { return; }
    A.api('/api/captain/attendance').then(function (r) {
      var n = 0;
      (r.data.rows || []).forEach(function (p) {
        var li = list.querySelector('[data-reg="' + p.id + '"]');
        if (p.checked) { n++; }
        if (!li) { return; }
        var was = li.classList.contains('in');
        li.className = p.checked ? 'in' : 'out';
        if (p.checked && !was) {
          li.classList.add('flash');
          var st = li.querySelector('.att-state'); st.textContent = '';
          st.appendChild(A.icon('check')); st.appendChild(d.createTextNode(p.at || ''));
        }
      });
      var kv = d.querySelector('[data-att-count] .kpi-value');
      if (kv) { kv.textContent = n + ' / ' + (r.data.rows || []).length; }
    }).catch(function () { /* transient */ });
  }
  setInterval(poll, 10000);
})();
