/* ASF ARENA — core UI behaviour. No inline scripts (strict CSP); progressive enhancement only. */
(function () {
  'use strict';
  var d = document, root = d.documentElement;
  var EN = (root.lang || '').indexOf('en') === 0;
  var L = function (ms, en) { return EN ? en : ms; };

  var store = {
    get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* storage unavailable */ } }
  };

  // ---------------------------------------------------------------- theme
  var theme = store.get('asf_theme');
  if (theme === 'light' || theme === 'dark') { root.setAttribute('data-theme', theme); }
  function effectiveDark() {
    var t = root.getAttribute('data-theme');
    return t === 'dark' || (t === 'auto' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  }

  // ---------------------------------------------------------------- helpers exposed to page scripts
  function csrf() { var m = d.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }
  function toast(msg, type) {
    var el = d.createElement('div');
    el.className = 'toast toast-float toast-' + (type || 'info');
    el.setAttribute('role', 'status');
    el.textContent = msg;
    d.body.appendChild(el);
    setTimeout(function () { el.remove(); }, 4200);
  }
  function api(url, data, opts) {
    opts = opts || {};
    var init = { method: data === undefined ? 'GET' : 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };
    if (data !== undefined) {
      init.headers['Content-Type'] = 'application/json';
      init.headers['X-CSRF-Token'] = csrf();
      init.body = JSON.stringify(data);
    }
    if (opts.etag) { init.headers['If-None-Match'] = opts.etag; }
    return fetch(url, init).then(function (res) {
      if (res.status === 304) { return { status: 304, data: null, etag: opts.etag }; }
      return res.json().catch(function () { return {}; }).then(function (j) {
        if (!res.ok) {
          var err = new Error((j && j.error) || ('HTTP ' + res.status));
          err.status = res.status; err.data = j; throw err;
        }
        return { status: res.status, data: j, etag: res.headers.get('ETag') };
      });
    });
  }
  function uuid() {
    if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
    var b = new Uint8Array(16); crypto.getRandomValues(b);
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }
  function el(tag, attrs, children) {
    var n = d.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        var v = attrs[k];
        if (v === null || v === undefined || v === false) { return; }
        if (k === 'text') { n.textContent = v; }
        else if (k === 'class') { n.className = v; }
        else if (k === 'on') { Object.keys(v).forEach(function (ev) { n.addEventListener(ev, v[ev]); }); }
        else { n.setAttribute(k, v === true ? '' : v); }
      });
    }
    (children || []).forEach(function (c) { if (c !== null && c !== undefined) { n.appendChild(typeof c === 'string' ? d.createTextNode(c) : c); } });
    return n;
  }
  function svgIcon(name) {
    var ns = 'http://www.w3.org/2000/svg';
    var s = d.createElementNS(ns, 'svg'); s.setAttribute('class', 'icon'); s.setAttribute('aria-hidden', 'true');
    var u = d.createElementNS(ns, 'use'); u.setAttribute('href', '/assets/img/icons.svg#' + name); s.appendChild(u);
    return s;
  }
  var soundOn = function () { return store.get('asf_sound') === '1'; };
  var audioCtx = null;
  function beep(kind) {
    if (!soundOn()) { return; }
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.type = 'sine'; o.frequency.value = kind === 'goal' ? 880 : (kind === 'card' ? 440 : 660);
      g.gain.setValueAtTime(0.0001, audioCtx.currentTime);
      g.gain.exponentialRampToValueAtTime(0.25, audioCtx.currentTime + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + (kind === 'goal' ? 0.7 : 0.35));
      o.connect(g); g.connect(audioCtx.destination); o.start(); o.stop(audioCtx.currentTime + 0.8);
    } catch (e) { /* audio unavailable */ }
    if (navigator.vibrate && kind === 'goal') { navigator.vibrate([120, 60, 120]); }
  }
  function fmtClock(sec) {
    sec = Math.max(0, Math.floor(sec));
    var m = Math.floor(sec / 60), s = sec % 60;
    return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
  }
  window.ASF = { api: api, csrf: csrf, toast: toast, uuid: uuid, el: el, icon: svgIcon, beep: beep, fmtClock: fmtClock, store: store, L: L, EN: EN };

  function ready(fn) { if (d.readyState !== 'loading') { fn(); } else { d.addEventListener('DOMContentLoaded', fn); } }

  ready(function () {
    // Splash: hide as soon as the DOM is ready (kept short; respects reduced motion)
    var sp = d.querySelector('.splash');
    if (sp) { setTimeout(function () { sp.classList.add('hide'); setTimeout(function () { sp.remove(); }, 400); }, sessionStorageSeen() ? 0 : 350); }

    d.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
      b.addEventListener('click', function () {
        var next = effectiveDark() ? 'light' : 'dark';
        root.setAttribute('data-theme', next); store.set('asf_theme', next);
      });
    });

    // Public top navigation & app sidebar
    var nt = d.querySelector('[data-nav-toggle]');
    if (nt) {
      nt.addEventListener('click', function () {
        var nav = d.getElementById(nt.getAttribute('aria-controls'));
        var open = nav.classList.toggle('open'); nt.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }
    var st = d.querySelector('[data-sidebar-toggle]');
    if (st) {
      var toggle = function (force) {
        var open = d.body.classList.toggle('side-open', force);
        st.setAttribute('aria-expanded', open ? 'true' : 'false');
      };
      st.addEventListener('click', function () { toggle(); });
      d.querySelectorAll('[data-sidebar-close]').forEach(function (x) { x.addEventListener('click', function () { toggle(false); }); });
      d.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggle(false); } });
    }
    // Close <details> menus when clicking elsewhere
    d.addEventListener('click', function (e) {
      d.querySelectorAll('details.more[open], details.user-menu[open]').forEach(function (m) { if (!m.contains(e.target)) { m.removeAttribute('open'); } });
    });

    // Confirmation + mandatory reason dialog for audited actions
    var dlg = d.getElementById('confirm-dialog');
    d.addEventListener('submit', function (e) {
      var f = e.target;
      if (!(f instanceof HTMLFormElement)) { return; }
      if (f.dataset.confirmed === '1') { return; }
      var needConfirm = f.hasAttribute('data-confirm'), needReason = f.hasAttribute('data-reason');
      if (!needConfirm && !needReason) { lockSubmit(f); return; }
      e.preventDefault();
      if (!dlg || typeof dlg.showModal !== 'function') {
        var r = null;
        if (needReason) { r = window.prompt(f.getAttribute('data-reason') || L('Sebab', 'Reason')); if (!r || r.trim().length < 3) { return; } }
        else if (!window.confirm(f.getAttribute('data-confirm'))) { return; }
        finish(f, r); return;
      }
      dlg.querySelector('[data-confirm-text]').textContent = f.getAttribute('data-confirm') || f.getAttribute('data-reason') || L('Teruskan?', 'Continue?');
      var wrap = dlg.querySelector('[data-reason-wrap]'), ta = dlg.querySelector('#confirm-reason');
      wrap.hidden = !needReason; ta.value = ''; ta.required = needReason;
      dlg.querySelector('[data-reason-label]').textContent = f.getAttribute('data-reason') || L('Sebab', 'Reason');
      dlg.returnValue = '';
      dlg.showModal();
      if (needReason) { ta.focus(); }
      dlg.addEventListener('close', function onClose() {
        dlg.removeEventListener('close', onClose);
        if (dlg.returnValue !== 'ok') { return; }
        if (needReason && ta.value.trim().length < 3) { toast(L('Sila nyatakan sebab (sekurang-kurangnya 3 aksara).', 'Please give a reason (at least 3 characters).'), 'error'); return; }
        finish(f, needReason ? ta.value.trim() : null);
      });
    }, true);
    function finish(f, reason) {
      if (reason !== null && reason !== undefined) {
        var name = f.getAttribute('data-reason-field') || 'reason';
        var h = f.querySelector('input[type="hidden"][name="' + name + '"]');
        if (!h) { h = d.createElement('input'); h.type = 'hidden'; h.name = name; f.appendChild(h); }
        h.value = reason;
      }
      f.dataset.confirmed = '1';
      lockSubmit(f);
      if (typeof f.requestSubmit === 'function') { f.requestSubmit(); } else { f.submit(); }
    }
    function lockSubmit(f) {
      // Prevent double submission (idempotency is also enforced server-side)
      setTimeout(function () { f.querySelectorAll('button[type="submit"],button:not([type])').forEach(function (b) { b.disabled = true; }); }, 0);
      setTimeout(function () { f.querySelectorAll('button').forEach(function (b) { b.disabled = false; }); f.dataset.confirmed = ''; }, 8000);
    }

    // Auto-submit selects
    d.querySelectorAll('[data-autosubmit]').forEach(function (s) {
      s.addEventListener('change', function () { var f = s.form; if (f) { if (typeof f.requestSubmit === 'function') { f.requestSubmit(); } else { f.submit(); } } });
    });

    // Input formatting
    d.querySelectorAll('[data-format]').forEach(function (i) {
      var fmt = i.getAttribute('data-format');
      i.addEventListener('input', function () {
        var v = i.value, pos = i.selectionStart;
        if (fmt === 'upper') { i.value = v.toUpperCase(); }
        else if (fmt === 'mykad') {
          var n = v.replace(/\D/g, '').slice(0, 12);
          i.value = n.length > 8 ? n.slice(0, 6) + '-' + n.slice(6, 8) + '-' + n.slice(8) : (n.length > 6 ? n.slice(0, 6) + '-' + n.slice(6) : n);
          return;
        } else if (fmt === 'phone') { i.value = v.replace(/[^\d+\- ]/g, '').slice(0, 16); }
        try { i.setSelectionRange(pos, pos); } catch (e) { /* not text */ }
      });
    });

    // Copy buttons
    d.querySelectorAll('[data-copy]').forEach(function (b) {
      b.addEventListener('click', function () {
        var sel = b.getAttribute('data-copy');
        var src = sel ? d.querySelector(sel) : b.parentElement.querySelector('input');
        var text = src ? (src.value || src.textContent) : '';
        var done = function () { toast(L('Disalin.', 'Copied.'), 'success'); };
        if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, function () { src.select(); d.execCommand('copy'); done(); }); }
        else if (src) { src.select(); d.execCommand('copy'); done(); }
      });
    });

    // Back links (no javascript: URLs under CSP)
    d.querySelectorAll('[data-back]').forEach(function (a) {
      a.addEventListener('click', function (e) { if (history.length > 1) { e.preventDefault(); history.back(); } });
    });

    // Player amendment form: show only the relevant field group
    d.querySelectorAll('[data-amend-form]').forEach(function (f) {
      var sel = f.querySelector('select[name="type"]');
      var sync = function () {
        f.querySelectorAll('[data-amend]').forEach(function (g) {
          var on = g.getAttribute('data-amend') === sel.value;
          g.hidden = !on;
          g.querySelectorAll('input,select,textarea').forEach(function (x) { x.disabled = !on; });
        });
      };
      if (sel) { sel.addEventListener('change', sync); sync(); }
    });

    // QR rendering for static values (e.g. MFA enrolment)
    d.querySelectorAll('[data-qr-text]').forEach(function (box) {
      if (typeof window.qrcode !== 'function') { loadQr(function () { renderQr(box, box.getAttribute('data-qr-text')); }); }
      else { renderQr(box, box.getAttribute('data-qr-text')); }
    });

    // Sound toggle (live scores / console)
    d.querySelectorAll('[data-sound-toggle]').forEach(function (b) {
      var paint = function () { b.classList.toggle('btn-gold', soundOn()); b.setAttribute('aria-pressed', soundOn() ? 'true' : 'false'); };
      b.addEventListener('click', function () { store.set('asf_sound', soundOn() ? '0' : '1'); paint(); beep('tick'); });
      paint();
    });

    // Web push (payload-less; the service worker fetches the text after authenticating)
    var pushBtn = d.querySelector('[data-push-enable]'), pushStatus = d.querySelector('[data-push-status]');
    if (pushBtn) {
      var key = d.body.getAttribute('data-push-key');
      if (!key || !('serviceWorker' in navigator) || !('PushManager' in window)) {
        pushBtn.disabled = true;
        if (pushStatus) { pushStatus.textContent = L('Notifikasi tolak (push) tidak tersedia pada peranti/pelayar ini atau belum dikonfigurasi.', 'Push notifications are not available on this device/browser or not configured.'); }
      } else {
        pushBtn.addEventListener('click', function () {
          Notification.requestPermission().then(function (p) {
            if (p !== 'granted') { throw new Error(L('Kebenaran ditolak.', 'Permission denied.')); }
            return navigator.serviceWorker.ready;
          }).then(function (reg) {
            return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64u(key) });
          }).then(function (sub) {
            var j = sub.toJSON();
            return api('/api/push/subscribe', { endpoint: j.endpoint, keys: j.keys });
          }).then(function () {
            if (pushStatus) { pushStatus.textContent = L('Notifikasi diaktifkan pada peranti ini.', 'Notifications enabled on this device.'); }
          }).catch(function (err) { if (pushStatus) { pushStatus.textContent = err.message; } });
        });
      }
    }

    // Unread notification badge refresh (signed-in pages only)
    var bell = d.querySelector('.topbar .bell');
    if (bell) {
      setInterval(function () {
        if (d.hidden) { return; }
        api('/api/notifications/latest').then(function (r) {
          var n = r.data && r.data.unread, dot = bell.querySelector('[data-unread]');
          if (n > 0) { if (!dot) { dot = el('span', { class: 'dot', 'data-unread': '' }); bell.appendChild(dot); } dot.textContent = n > 99 ? '99+' : String(n); }
          else if (dot) { dot.remove(); }
        }).catch(function () { /* offline */ });
      }, 60000);
    }

    // Auto-dismiss toasts
    d.querySelectorAll('main .toast').forEach(function (t) { setTimeout(function () { t.style && t.classList.add('fade'); }, 6000); });
  });

  function sessionStorageSeen() {
    try { var s = window.sessionStorage.getItem('asf_seen'); window.sessionStorage.setItem('asf_seen', '1'); return !!s; } catch (e) { return true; }
  }
  function b64u(s) {
    var pad = '='.repeat((4 - s.length % 4) % 4), b = atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var a = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) { a[i] = b.charCodeAt(i); } return a;
  }
  function loadQr(cb) {
    var s = d.createElement('script'); s.src = '/assets/js/vendor/qrcode.js'; s.onload = cb; d.head.appendChild(s);
  }
  function renderQr(box, text) {
    var q = window.qrcode(0, 'M'); q.addData(text); q.make();
    var img = new Image(); img.alt = ''; img.width = 220; img.height = 220; img.src = q.createDataURL(6, 2);
    box.textContent = ''; box.appendChild(img);
  }
  window.ASF.renderQr = renderQr;

  // Service worker (offline shell + push). Registered on every page; scope "/".
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', function () { navigator.serviceWorker.register('/service-worker.js').catch(function () { /* optional */ }); });
  }
})();
