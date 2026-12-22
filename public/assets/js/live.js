/* Live scores: polls PII-free public snapshots with ETag (5–10 s), ticks clocks locally from
 * server time and refreshes server-rendered fragments when a match version changes. */
(function () {
  'use strict';
  var A = window.ASF, d = document;
  if (!A) { return; }
  var skew = 0; // server_ms - Date.now()

  function tickClocks() {
    d.querySelectorAll('[data-clock]').forEach(function (c) {
      if (c.getAttribute('data-running') !== '1') { return; }
      var base = parseInt(c.getAttribute('data-seconds'), 10) || 0;
      var at = parseInt(c.getAttribute('data-at') || '0', 10);
      if (!at) { at = Date.now(); c.setAttribute('data-at', String(at)); }
      var half = parseInt(c.getAttribute('data-half'), 10) || 0, period = parseInt(c.getAttribute('data-period'), 10) || 1;
      var cap = half * period;
      var now = base + Math.floor((Date.now() - at) / 1000);
      c.textContent = A.fmtClock(cap ? Math.min(now, cap) : now);
    });
  }
  setInterval(tickClocks, 1000);

  function setClock(c, clock) {
    if (!c || !clock) { return; }
    var drift = clock.server_ms ? (Date.now() + skew - clock.server_ms) : 0;
    c.setAttribute('data-seconds', String(clock.seconds + (clock.running ? Math.max(0, Math.floor(drift / 1000)) : 0)));
    c.setAttribute('data-running', clock.running ? '1' : '0');
    c.setAttribute('data-half', String(clock.half));
    c.setAttribute('data-period', String(clock.period));
    c.setAttribute('data-at', String(Date.now()));
    c.textContent = A.fmtClock(clock.seconds);
  }

  // Refresh server-rendered fragments (status badge, timeline, line-ups) without a full reload.
  function refreshFragments(selectors) {
    return fetch(location.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (r) { return r.text(); }).then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      selectors.forEach(function (sel) {
        var cur = d.querySelectorAll(sel), nxt = doc.querySelectorAll(sel);
        cur.forEach(function (node, i) { if (nxt[i]) { node.replaceWith(d.importNode(nxt[i], true)); } });
      });
    }).catch(function () { /* keep current view */ });
  }

  // ---------------------------------------------------------------- single match page
  var sb = d.querySelector('[data-match-live]');
  if (sb) {
    var pid = sb.getAttribute('data-match-live'), etag = null, version = parseInt(sb.getAttribute('data-version'), 10) || 0, lastGoals = null;
    var poll = function () {
      if (d.hidden) { return; }
      A.api('/api/public/match/' + encodeURIComponent(pid), undefined, { etag: etag }).then(function (r) {
        if (r.status === 304 || !r.data) { return; }
        etag = r.etag; var s = r.data;
        if (s.clock && s.clock.server_ms) { skew = s.clock.server_ms - Date.now(); }
        var goals = s.home.score + s.away.score;
        if (lastGoals !== null && goals > lastGoals) { A.beep('goal'); }
        lastGoals = goals;
        d.querySelector('[data-sb-home]').textContent = s.home.score;
        d.querySelector('[data-sb-away]').textContent = s.away.score;
        var so = d.querySelector('[data-sb-so]');
        if (so && s.home.so !== null) { so.hidden = false; so.firstChild && (so.firstChild.textContent = '(' + s.home.so + ' – ' + s.away.so + ' '); }
        setClock(d.querySelector('[data-clock]'), s.clock);
        if (s.version !== version) {
          version = s.version; sb.setAttribute('data-version', String(version));
          refreshFragments(['[data-sb-status]', '[data-timeline]', '.lineups', '.kicks']);
        }
        if (s.finalized) { clearInterval(timer); }
      }).catch(function () { /* transient */ });
    };
    var timer = setInterval(poll, 5000);
    poll();
  }

  // ---------------------------------------------------------------- live list
  var list = d.querySelector('[data-live-poll]');
  if (list) {
    var ed = list.getAttribute('data-live-poll'), letag = null, known = {};
    d.querySelectorAll('[data-match]').forEach(function (c) { known[c.getAttribute('data-match')] = true; });
    var lpoll = function () {
      if (d.hidden) { return; }
      A.api('/api/public/live' + (ed ? '?edition=' + encodeURIComponent(ed) : ''), undefined, { etag: letag }).then(function (r) {
        if (r.status === 304 || !r.data) { return; }
        letag = r.etag;
        var changed = false;
        (r.data.matches || []).forEach(function (m) {
          var card = list.querySelector('[data-match="' + m.pid + '"]');
          if (!card) { changed = true; return; }
          var sc = card.querySelector('.score');
          var txt = m.home.score + '–' + m.away.score;
          if (sc) {
            var prev = sc.textContent.replace(/\s/g, '');
            if (prev !== txt) { A.beep('goal'); changed = true; }
          } else { changed = true; }
          if (card.getAttribute('data-status') && card.getAttribute('data-status') !== m.status) { changed = true; }
          card.setAttribute('data-status', m.status);
        });
        if (changed) { refreshFragments(['[data-live-list]']).then(function () { list = d.querySelector('[data-live-poll]'); }); }
      }).catch(function () { /* transient */ });
    };
    setInterval(lpoll, 8000);
    lpoll();
  }
})();
