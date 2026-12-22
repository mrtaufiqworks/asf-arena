/* Marshal match console. The SERVER is authoritative for state, clock, score and rules:
 * this script only renders /api/match/{id}/console and posts commands. Match events,
 * substitutions and shootout kicks carry a client_op_id (UUID) so that commands queued
 * while offline are applied at most once when they are replayed. */
(function () {
  'use strict';
  var A = window.ASF, d = document, root = d.querySelector('[data-console]');
  if (!A || !root) { return; }
  var id = root.getAttribute('data-console');
  var T = {};
  try { T = JSON.parse(root.getAttribute('data-i18n') || '{}'); } catch (e) { T = {}; }
  var L = function (k, ms, en) { return T[k] || A.L(ms || k, en || ms || k); };
  var el = A.el, base = '/api/match/' + id;
  var S = null, version = 0, clockAt = 0, sel = null, sheetOpen = false, lineupDraft = { home: null, away: null }, online = navigator.onLine;
  var QKEY = 'asf_q_' + id;

  // ------------------------------------------------------------------ offline queue
  function queue() { try { return JSON.parse(A.store.get(QKEY) || '[]'); } catch (e) { return []; } }
  function saveQueue(q) { A.store.set(QKEY, JSON.stringify(q)); }
  function send(path, body, queueable) {
    if (queueable) { body.client_op_id = body.client_op_id || A.uuid(); }
    return A.api(base + path, body).then(function (r) {
      if (r.data && r.data.state) { apply(r.data.state); }
      return r;
    }).catch(function (err) {
      if (queueable && !err.status) { // network failure → queue and replay later
        var q = queue(); q.push({ path: path, body: body, at: Date.now() }); saveQueue(q);
        online = false; paintSync(); A.toast(L('offline', 'Luar talian — disimpan dan akan dihantar semula.', 'Offline — saved and will be resent.'), 'warning');
        return null;
      }
      A.toast(err.message, 'error');
      if (err.data && err.data.code === 'step_up') { location.href = '/account/step-up?next=' + encodeURIComponent(location.pathname); }
      throw err;
    });
  }
  var flushing = false;
  function flush() {
    var q = queue();
    if (!q.length || flushing) { return; }
    flushing = true;
    var item = q[0];
    A.api(base + item.path, item.body).then(function (r) {
      q.shift(); saveQueue(q); online = true;
      if (r.data && r.data.state) { apply(r.data.state); }
    }).catch(function (err) {
      if (err.status) { // rejected by server (rule violation): drop it and tell the marshal
        q.shift(); saveQueue(q); A.toast(err.message, 'error');
      } else { online = false; }
    }).then(function () { flushing = false; paintSync(); if (queue().length && online) { setTimeout(flush, 200); } });
  }

  // ------------------------------------------------------------------ polling
  function poll() {
    if (sheetOpen && S) { return; }
    A.api(base + '/console' + (version ? '?v=' + version : '')).then(function (r) {
      online = true;
      if (r.data && r.data.state) { apply(r.data.state); } else { paintSync(); }
      flush();
    }).catch(function (err) { online = !!err.status; paintSync(); });
  }
  window.addEventListener('online', function () { online = true; flush(); poll(); });
  window.addEventListener('offline', function () { online = false; paintSync(); });
  setInterval(poll, 3000);
  setInterval(tick, 500);

  function apply(state) {
    var prevGoals = S ? S.score[0] + S.score[1] : null;
    S = state; version = state.version; clockAt = Date.now();
    if (prevGoals !== null && state.score[0] + state.score[1] > prevGoals) { A.beep('goal'); }
    render();
  }

  // ------------------------------------------------------------------ helpers
  function team(side) { return S.teams[side]; }
  function sideOf(teamId) { return S.teams.home && S.teams.home.id === teamId ? 'home' : 'away'; }
  function player(regId) {
    var out = null;
    ['home', 'away'].forEach(function (s) { (S.teams[s] ? S.teams[s].roster : []).forEach(function (p) { if (p.id === regId) { out = p; } }); });
    return out;
  }
  function label(p) { return p ? '#' + p.n + ' ' + p.name : '—'; }
  function btn(text, cls, fn, attrs) { return el('button', Object.assign({ type: 'button', class: 'btn ' + (cls || 'btn-secondary'), text: text, on: { click: fn } }, attrs || {})); }
  function ask(msg, min) {
    var r = window.prompt(msg);
    if (r === null) { return null; }
    r = r.trim();
    if (r.length < (min || 3)) { A.toast(A.L('Sebab diperlukan (sekurang-kurangnya 3 aksara).', 'A reason is required (at least 3 characters).'), 'error'); return null; }
    return r;
  }
  function isLive() { return ['first_half', 'second_half', 'half_time', 'interrupted'].indexOf(S.status) >= 0; }
  function isPre() { return ['scheduled', 'preparation', 'awaiting_lineup', 'ready'].indexOf(S.status) >= 0; }
  function clockSeconds() {
    var c = S.clock; if (!c) { return 0; }
    var s = c.seconds + (c.running ? Math.floor((Date.now() - clockAt) / 1000) : 0);
    return Math.min(s, c.half * (c.period || 1));
  }
  function tick() {
    var c = root.querySelector('[data-cs-clock]');
    if (c && S) { c.textContent = A.fmtClock(clockSeconds()); }
  }
  function paintSync() {
    var s = root.querySelector('[data-cs-sync]'); if (!s) { return; }
    var n = queue().length;
    s.className = 'cs-sync' + (!online ? ' off' : (n ? ' pend' : ''));
    s.textContent = !online ? L('offline', 'Luar talian', 'Offline') : (n ? L('pending', 'Menunggu', 'Pending') + ' (' + n + ')' : L('synced', 'Disegerakkan', 'Synced'));
  }

  // ------------------------------------------------------------------ rendering
  function render() {
    if (!S) { return; }
    var frag = d.createDocumentFragment();
    frag.appendChild(board());
    if (S.interruption && S.status === 'interrupted') { frag.appendChild(el('div', { class: 'cs-alert', text: L('interrupt') + ': ' + S.interruption })); }
    if (S.suggest && S.suggest.clash && isPre()) { frag.appendChild(el('div', { class: 'note attention', text: L('clash', 'Warna jersi bertembung — pasukan tuan rumah disyorkan memakai jersi kedua.', 'Kit clash — home team is advised to wear its second kit.') })); }
    frag.appendChild(controls());
    if (isPre()) { frag.appendChild(prematch()); }
    else if (S.status === 'penalty_shootout') { frag.appendChild(shootout()); frag.appendChild(teamsPanel(false)); }
    else { frag.appendChild(teamsPanel(isLive())); }
    if (['awaiting_result', 'disputed', 'full_time'].indexOf(S.status) >= 0) { frag.appendChild(resultPanel()); }
    frag.appendChild(eventsPanel());
    root.textContent = '';
    root.appendChild(frag);
    paintSync(); tick();
  }

  function board() {
    var h = team('home'), a = team('away');
    var so = S.so && S.so[0] !== null && S.so[0] !== undefined ? el('small', { text: '(' + S.so[0] + '–' + S.so[1] + ' pen)' }) : null;
    return el('section', { class: 'cs-board' }, [
      el('div', { class: 'cs-row' }, [
        el('div', { class: 'cs-team', text: h ? h.name : '—' }),
        el('div', null, [el('div', { class: 'cs-score' }, [S.score[0] + ' – ' + S.score[1], so]), el('div', { class: 'cs-clock', 'data-cs-clock': '' })]),
        el('div', { class: 'cs-team away', text: a ? a.name : '—' })
      ]),
      el('div', { class: 'cs-meta' }, [
        el('span', { text: '#' + S.no + ' · ' + ((T.status && T.status[S.status]) || S.status) + (S.paused ? ' · ⏸' : '') + (S.period ? ' · P' + S.period : '') }),
        el('span', { 'data-cs-sync': '' })
      ])
    ]);
  }

  function controls() {
    var c = el('section', { class: 'cs-controls' });
    var st = S.status;
    if (st === 'ready') { c.appendChild(btn(L('kickoff'), 'btn-gold', function () { send('/control', { action: 'kickoff' }); })); }
    if (st === 'first_half' || st === 'second_half') {
      c.appendChild(S.paused ? btn(L('resume'), 'btn-primary', function () { send('/control', { action: 'resume' }); }) : btn(L('pause'), 'btn-secondary', function () { send('/control', { action: 'pause' }); }));
      c.appendChild(btn(st === 'first_half' ? L('end_first') : L('full_time'), 'btn-primary', function () {
        if (window.confirm((st === 'first_half' ? L('end_first') : L('full_time')) + '?')) { send('/control', { action: 'end_period' }); }
      }));
    }
    if (st === 'half_time') { c.appendChild(btn(L('start_second'), 'btn-gold', function () { send('/control', { action: 'second_half' }); })); }
    if (['first_half', 'second_half', 'half_time'].indexOf(st) >= 0) {
      c.appendChild(btn(L('interrupt'), 'btn-danger', function () { var r = ask(L('reason')); if (r) { send('/control', { action: 'interrupt', reason: r }); } }));
    }
    if (st === 'interrupted') {
      c.appendChild(btn(L('resume_int'), 'btn-primary', function () {
        var r = ask(L('reason')); if (!r) { return; }
        var mins = window.prompt(A.L('Tempoh separuh masa baharu dalam minit (kosongkan jika tiada perubahan):', 'New half duration in minutes (leave blank for no change):'), '');
        send('/control', { action: 'resume_interruption', reason: r, half_minutes: mins && /^\d{1,2}$/.test(mins.trim()) ? mins.trim() : '' });
      }));
    }
    return c;
  }

  // ------------------------------------------------------------------ pre-match: kits, line-ups
  function prematch() {
    var wrap = el('div', { class: 'card-stack' });
    // Jersey sets
    var kit = el('section', { class: 'card' }, [el('h2', { text: L('jersey', 'Jersi', 'Kits') })]);
    var row = el('div', { class: 'grid-2' });
    var selects = {};
    ['home', 'away'].forEach(function (s) {
      var t = team(s); if (!t) { return; }
      var cur = t.jersey_set || (S.suggest ? S.suggest[s] : 'home');
      var sl = el('select', { 'aria-label': t.name }, [el('option', { value: 'home', text: L('home_kit') + ' (' + t.colours[0] + ')' }), el('option', { value: 'away', text: L('away_kit') + ' (' + t.colours[1] + ')' })]);
      sl.value = cur; selects[s] = sl;
      row.appendChild(el('div', { class: 'field' }, [el('label', { text: t.name }), sl]));
    });
    kit.appendChild(row);
    if (S.teams.home && S.teams.away) {
      kit.appendChild(btn(L('save'), 'btn-primary', function () { send('/prepare', { home_set: selects.home.value, away_set: selects.away.value }); }));
    }
    wrap.appendChild(kit);
    // Line-ups
    var grid = el('div', { class: 'cs-teams' });
    ['home', 'away'].forEach(function (s) { if (team(s)) { grid.appendChild(lineupCard(s)); } });
    wrap.appendChild(grid);
    return wrap;
  }

  function lineupCard(side) {
    var t = team(side);
    var lu = t.lineup;
    if (!lineupDraft[side]) {
      lineupDraft[side] = { starters: lu && lu.status !== 'rejected' ? lu.players.slice() : [], gk: lu ? lu.gk : null, gkMode: false };
    }
    var dr = lineupDraft[side];
    var card = el('section', { class: 'card' });
    var status = lu ? ((T.status && T.status[lu.status]) || lu.status) : '—';
    card.appendChild(el('h3', null, [t.name, el('span', { class: 'badge ' + (lu && lu.status === 'confirmed' ? 'badge-ok' : (lu && lu.status === 'rejected' ? 'badge-bad' : 'badge-warn')), text: L('lineup') + ': ' + (lu ? (lu.status === 'confirmed' ? L('confirmed') : status) : L('awaiting', 'Menunggu', 'Awaiting')) })]));
    if (lu && lu.note) { card.appendChild(el('p', { class: 'small muted', text: lu.note })); }
    var locked = lu && lu.status === 'confirmed';
    card.appendChild(el('p', { class: 'small muted', text: L('select_starters', 'Pilih 9–11 pemain kesebelasan utama dan seorang penjaga gol.', 'Select 9–11 starters and one goalkeeper.') + ' (' + dr.starters.length + ')' }));
    var grid = el('div', { class: 'cs-players' });
    t.roster.forEach(function (p) {
      var on = dr.starters.indexOf(p.id) >= 0;
      var cls = 'cs-p ' + (on ? 'on_field' : (p.state === 'unavailable' ? 'unavailable' : 'available')) + (dr.gk === p.id ? ' gk' : '') + (p.locked ? ' locked' : '');
      var b = el('button', { type: 'button', class: cls, title: p.reason || p.name, disabled: locked || p.state === 'unavailable' ? true : null, on: { click: function () {
        if (dr.gkMode) { dr.gk = p.id; dr.gkMode = false; if (dr.starters.indexOf(p.id) < 0) { dr.starters.push(p.id); } }
        else if (on) { dr.starters.splice(dr.starters.indexOf(p.id), 1); if (dr.gk === p.id) { dr.gk = null; } }
        else { dr.starters.push(p.id); }
        render();
      } } }, [el('b', { text: String(p.n) }), el('small', { text: p.name })]);
      grid.appendChild(b);
    });
    card.appendChild(grid);
    if (!locked) {
      card.appendChild(el('div', { class: 'actions' }, [
        btn(L('goalkeeper') + (dr.gkMode ? ' …' : ''), dr.gkMode ? 'btn-gold btn-sm' : 'btn-ghost btn-sm', function () { dr.gkMode = !dr.gkMode; render(); }),
        btn(L('submit_lineup'), 'btn-primary btn-sm', function () {
          if (!dr.gk) { A.toast(A.L('Pilih penjaga gol.', 'Choose a goalkeeper.'), 'error'); return; }
          send('/lineup', { team_id: t.id, starters: dr.starters, goalkeeper: dr.gk }).then(function () { lineupDraft[side] = null; render(); });
        })
      ]));
    }
    if (lu && lu.status === 'submitted') {
      card.appendChild(el('p', { class: 'small', text: A.L('Kapten mengesahkan melalui portal. Jika kapten tiada, seorang rakan sepasukan boleh mengesahkan di hadapan anda:', 'The captain confirms in the portal. If the captain is absent, a teammate may confirm in front of you:') }));
      var mates = el('select', { 'aria-label': L('teammate_confirm') }, [el('option', { value: '', text: '—' })]);
      t.roster.filter(function (p) { return !p.captain && p.state !== 'unavailable'; }).forEach(function (p) { mates.appendChild(el('option', { value: String(p.id), text: label(p) })); });
      card.appendChild(el('div', { class: 'form inline' }, [mates, btn(L('teammate_confirm'), 'btn-secondary btn-sm', function () {
        if (!mates.value) { return; }
        var r = ask(L('reason')); if (!r) { return; }
        send('/lineup-teammate', { lineup_id: lu.id, teammate_id: parseInt(mates.value, 10), reason: r });
      })]));
    }
    return card;
  }

  // ------------------------------------------------------------------ live: players & actions
  function teamsPanel(live) {
    var grid = el('div', { class: 'cs-teams' });
    ['home', 'away'].forEach(function (s) {
      var t = team(s); if (!t) { return; }
      var q = t.quota;
      var card = el('section', { class: 'card' });
      card.appendChild(el('h3', null, [t.name, q ? el('span', { class: 'cs-quota', text: L('quota', 'Peluang ganti', 'Sub windows') + ': ' + q.normal_left + '/' + q.normal_max + ' · ' + L('vacancies', 'Kekosongan', 'Vacancies') + ': ' + q.vacancies + ' · ' + q.on_field }) : null]));
      var order = { on_field: 0, on_bench: 1, available: 1, injured: 2, substituted_out: 3, sent_off: 4, unavailable: 5 };
      var roster = t.roster.slice().sort(function (x, y) { return (order[x.state] - order[y.state]) || (x.n - y.n); });
      var grid2 = el('div', { class: 'cs-players' });
      roster.forEach(function (p) {
        var cards = cardsOf(p.id);
        var b = el('button', { type: 'button', class: 'cs-p ' + p.state + (p.gk ? ' gk' : '') + (sel && sel.id === p.id ? ' sel' : ''), title: (T.states && T.states[p.state]) || p.state, disabled: live ? null : true, on: { click: function () { sel = p; openPlayerSheet(s, p); } } },
          [el('b', { text: String(p.n) }), el('small', { text: p.name }), cards ? el('span', { class: 'cards' }, cards) : null]);
        grid2.appendChild(b);
      });
      card.appendChild(grid2);
      if (live) {
        card.appendChild(el('div', { class: 'actions' }, [
          btn(L('sub'), 'btn-secondary btn-sm', function () { openSubSheet(s, 'normal'); }, { disabled: q && q.normal_left === 0 ? true : null }),
          btn(L('injury_sub'), 'btn-ghost btn-sm', function () { openSubSheet(s, 'injury'); }),
          q && q.vacancies > 0 ? btn(L('fill'), 'btn-ghost btn-sm', function () { openSubSheet(s, 'fill'); }) : null
        ]));
      }
      grid.appendChild(card);
    });
    return grid;
  }
  function cardsOf(regId) {
    var out = [];
    S.events.forEach(function (e) {
      if (e.status !== 'active' || e.reg !== regId) { return; }
      if (e.type === 'yellow') { out.push(el('span', { class: 'card-chip y' })); }
      if (e.type === 'second_yellow' || e.type === 'red') { out.push(el('span', { class: 'card-chip r' })); }
    });
    return out.length ? out : null;
  }

  function sheet(title, body) {
    closeSheet();
    sheetOpen = true;
    var scrim = el('div', { class: 'cs-scrim', on: { click: function () { closeSheet(); render(); } } });
    var s = el('section', { class: 'cs-sheet', role: 'dialog', 'aria-modal': 'true', 'aria-label': title }, [
      el('h2', null, [title, btn('×', 'btn-ghost btn-sm', closeSheet, { 'aria-label': L('cancel') })])
    ].concat(body));
    d.body.appendChild(scrim); d.body.appendChild(s);
    var f = s.querySelector('button.btn-primary, button.btn-gold, select'); if (f) { f.focus(); }
  }
  function closeSheet() {
    d.querySelectorAll('.cs-sheet, .cs-scrim').forEach(function (n) { n.remove(); });
    sheetOpen = false; sel = null;
  }
  d.addEventListener('keydown', function (e) { if (e.key === 'Escape' && sheetOpen) { closeSheet(); render(); } });

  function openPlayerSheet(side, p) {
    var t = team(side);
    var onField = p.state === 'on_field';
    var acts = el('div', { class: 'cs-actions' });
    var fire = function (type, extra) {
      var body = Object.assign({ type: type, team_id: t.id, registration_id: p.id }, extra || {});
      closeSheet(); send('/event', body, true);
    };
    var mk = function (type, icon, cls, fn) {
      var b = el('button', { type: 'button', class: 'btn ' + (cls || 'btn-secondary'), on: { click: fn || function () { fire(type); } } }, [A.icon(icon), el('span', { text: L(type) })]);
      acts.appendChild(b);
    };
    if (onField) {
      mk('goal', 'ball', 'btn-gold', function () { assistSheet(side, p); });
      mk('own_goal', 'ball');
      mk('penalty_goal', 'ball');
      mk('penalty_missed', 'x');
    }
    if (['on_field', 'on_bench', 'available'].indexOf(p.state) >= 0) {
      mk('yellow', 'card-y', null, function () { fire('yellow'); A.beep('card'); });
      mk('red', 'card-r', 'btn-danger', function () { if (window.confirm(L('red') + ' — ' + label(p) + '?')) { fire('red'); A.beep('card'); } });
      mk('misconduct', 'alert', null, function () { var r = ask(L('reason')); if (r) { fire('misconduct', { note: r }); } });
    }
    if (onField) {
      mk('injury', 'injury', null, function () {
        var leaves = window.confirm(L('leaves_field', 'Pemain meninggalkan padang (tidak boleh kembali)?', 'Player leaves the field (cannot return)?'));
        fire('injury', { leaves_field: leaves ? 1 : 0 });
      });
    }
    sheet(label(p) + ' · ' + t.name, [acts, p.reason ? el('p', { class: 'small muted', text: p.reason }) : null]);
  }

  function assistSheet(side, scorer) {
    var t = team(side);
    var list = el('div', { class: 'cs-players' });
    var go = function (rel) { closeSheet(); send('/event', { type: 'goal', team_id: t.id, registration_id: scorer.id, related_id: rel }, true); };
    list.appendChild(el('button', { type: 'button', class: 'cs-p', on: { click: function () { go(null); } } }, [el('b', { text: '—' }), el('small', { text: L('none', 'Tiada', 'None') })]));
    t.roster.filter(function (p) { return p.state === 'on_field' && p.id !== scorer.id; }).forEach(function (p) {
      list.appendChild(el('button', { type: 'button', class: 'cs-p on_field', on: { click: function () { go(p.id); } } }, [el('b', { text: String(p.n) }), el('small', { text: p.name })]));
    });
    sheet(L('goal') + ': ' + label(scorer) + ' — ' + L('assist', 'Bantuan', 'Assist'), [list]);
  }

  function openSubSheet(side, kind) {
    var t = team(side);
    var outs = t.roster.filter(function (p) { return p.state === 'on_field'; });
    var ins = t.roster.filter(function (p) { return (p.state === 'on_bench' || p.state === 'available') && !p.locked; });
    var pairs = el('div', { class: 'cs-pairs' });
    var addPair = function () {
      var o = el('select', { 'aria-label': L('out') }, [el('option', { value: '', text: kind === 'fill' ? '— (' + L('fill') + ')' : L('out', 'Keluar', 'Out') })]);
      outs.forEach(function (p) { o.appendChild(el('option', { value: String(p.id), text: label(p) })); });
      if (kind === 'fill') { o.disabled = true; }
      var i = el('select', { 'aria-label': L('in') }, [el('option', { value: '', text: L('in', 'Masuk', 'In') })]);
      ins.forEach(function (p) { i.appendChild(el('option', { value: String(p.id), text: label(p) })); });
      var row = el('div', { class: 'cs-pair' }, [o, el('span', { text: '→' }), i, btn('×', 'btn-ghost btn-sm', function () { row.remove(); })]);
      pairs.appendChild(row);
    };
    addPair();
    var reason = el('input', { type: 'text', maxlength: 255, placeholder: L('reason') + (kind === 'injury' ? ' *' : ''), 'aria-label': L('reason') });
    var commit = btn(L('commit', 'Sahkan penggantian', 'Commit substitution'), 'btn-primary btn-block', function () {
      var list = [];
      var bad = false;
      pairs.querySelectorAll('.cs-pair').forEach(function (r) {
        var s = r.querySelectorAll('select'), out = s[0].value, inn = s[1].value;
        if (!inn || (kind !== 'fill' && !out)) { bad = true; return; }
        list.push({ out: out ? parseInt(out, 10) : null, in: parseInt(inn, 10) });
      });
      if (bad || !list.length) { A.toast(A.L('Lengkapkan setiap pasangan pemain.', 'Complete every player pair.'), 'error'); return; }
      if (kind === 'injury' && reason.value.trim().length < 3) { A.toast(A.L('Sebab kecederaan diperlukan.', 'An injury reason is required.'), 'error'); return; }
      closeSheet();
      send('/substitution', { team_id: t.id, kind: kind, pairs: list, reason: reason.value.trim() }, true);
    });
    var title = (kind === 'normal' ? L('sub') : (kind === 'injury' ? L('injury_sub') : L('fill'))) + ' · ' + t.name;
    var note = kind === 'normal' && t.quota ? el('p', { class: 'small muted', text: L('quota', 'Peluang ganti', 'Sub windows') + ': ' + t.quota.normal_left + '/' + t.quota.normal_max }) : null;
    sheet(title, [note, pairs, btn(L('add_pair', 'Tambah pasangan', 'Add pair'), 'btn-ghost btn-sm', addPair), el('div', { class: 'field' }, [reason]), commit]);
  }

  // ------------------------------------------------------------------ shootout
  function shootout() {
    var so = S.shootout || { status: 'not_started', kicks: [] };
    var card = el('section', { class: 'card' }, [el('h2', { text: L('shootout') })]);
    var h = team('home'), a = team('away');
    if (so.status === 'not_started') {
      card.appendChild(el('p', { text: L('first_kicker', 'Pasukan yang menendang dahulu:', 'Team kicking first:') }));
      card.appendChild(el('div', { class: 'actions' }, [
        btn(h.name, 'btn-secondary', function () { send('/shootout', { action: 'start', first_team_id: h.id }); }),
        btn(a.name, 'btn-secondary', function () { send('/shootout', { action: 'start', first_team_id: a.id }); })
      ]));
      return card;
    }
    var kicks = so.kicks || [];
    var first = so.first_team_id, second = first === h.id ? a.id : h.id;
    var next = kicks.length % 2 === 0 ? first : second;
    var tally = function (tid) { return kicks.filter(function (k) { return k.team_id === tid && parseInt(k.scored, 10); }).length; };
    card.appendChild(el('p', { class: 'scoreline', text: h.name + ' ' + tally(h.id) + ' – ' + tally(a.id) + ' ' + a.name }));
    var ol = el('ol', { class: 'kicks' });
    kicks.forEach(function (k) { ol.appendChild(el('li', { class: parseInt(k.scored, 10) ? 'scored' : 'missed' }, [el('span', { text: String(k.round_no) }), A.icon(parseInt(k.scored, 10) ? 'check' : 'x'), (k.team_id === h.id ? h.name : a.name) + ' · ' + k.full_name])); });
    card.appendChild(ol);
    if (so.status === 'in_progress') {
      var t = team(sideOf(next));
      var kicker = el('select', { 'aria-label': L('jersey') }, [el('option', { value: '', text: t.name + ' — ' + A.L('penendang', 'kicker') })]);
      t.roster.filter(function (p) { return ['sent_off', 'unavailable'].indexOf(p.state) < 0; }).forEach(function (p) { kicker.appendChild(el('option', { value: String(p.id), text: label(p) })); });
      var kick = function (scored) {
        if (!kicker.value) { A.toast(A.L('Pilih penendang.', 'Choose the kicker.'), 'error'); return; }
        send('/shootout', { action: 'kick', team_id: t.id, registration_id: parseInt(kicker.value, 10), scored: scored ? 1 : 0 }, true);
      };
      card.appendChild(el('div', { class: 'field' }, [kicker]));
      card.appendChild(el('div', { class: 'cs-actions' }, [btn(L('scored', 'Gol', 'Scored'), 'btn-gold', function () { kick(true); }), btn(L('missed', 'Terlepas', 'Missed'), 'btn-secondary', function () { kick(false); })]));
    }
    if (kicks.length) {
      card.appendChild(btn(L('void_last', 'Batal tendangan terakhir', 'Void last kick'), 'btn-ghost btn-sm', function () { var r = ask(L('reason')); if (r) { send('/shootout', { action: 'void_last', reason: r }); } }));
    }
    return card;
  }

  // ------------------------------------------------------------------ result & finalization
  function resultPanel() {
    var card = el('section', { class: 'card' }, [el('h2', { text: L('finalize') })]);
    ['home', 'away'].forEach(function (s) {
      var t = team(s); if (!t) { return; }
      card.appendChild(el('p', null, [el('b', { text: t.name + ': ' }), el('span', { class: 'badge ' + (t.confirmed ? 'badge-ok' : 'badge-warn'), text: t.confirmed ? L('confirmed') : L('not_confirmed', 'Belum disahkan', 'Not confirmed') })]));
    });
    if (S.status === 'awaiting_result' && S.confirmations_complete) {
      card.appendChild(btn(L('finalize'), 'btn-gold', function () { if (window.confirm(L('finalize') + '?')) { send('/control', { action: 'finalize' }); } }));
    } else if (S.can_admin && S.status === 'disputed') {
      card.appendChild(btn(L('finalize') + ' (admin)', 'btn-danger', function () { var r = ask(L('reason')); if (r) { send('/control', { action: 'finalize', reason: r }); } }));
    } else {
      card.appendChild(el('p', { class: 'small muted', text: L('awaiting', 'Menunggu pengesahan kapten.', 'Awaiting captain confirmation.') }));
    }
    return card;
  }

  // ------------------------------------------------------------------ events list (corrections)
  function eventsPanel() {
    var card = el('section', { class: 'card' }, [el('h2', { text: L('events') })]);
    var ol = el('ol', { class: 'timeline cs-events' });
    var done = ['finalized', 'walkover'].indexOf(S.status) >= 0;
    var revertable = {};
    (S.subs || []).forEach(function (o) { revertable[o.id] = o; });
    S.events.forEach(function (e) {
      var p = player(e.reg), r = e.rel ? player(e.rel) : null;
      var text = ((T.etype && T.etype[e.type]) || e.type) + ' · ' + label(p) + (r ? ' (' + label(r) + ')' : '');
      var act = null;
      if (!done && e.status === 'active') {
        if (e.opp && revertable[e.opp]) {
          act = btn(L('revert', 'Batal ganti', 'Revert'), 'btn-ghost btn-sm', function () { var why = ask(L('reason')); if (why) { send('/substitution/revert', { opportunity_id: e.opp, reason: why }); } });
          delete revertable[e.opp];
        } else if (!e.opp && e.type !== 'interruption') {
          act = btn(L('void', 'Batal', 'Void'), 'btn-ghost btn-sm', function () { var why = ask(L('reason')); if (why) { send('/event/void', { event_id: e.id, reason: why }); } });
        }
      }
      ol.appendChild(el('li', { class: e.status === 'active' ? '' : 'voided' }, [el('span', { class: 'tl-min', text: e.min !== null && e.min !== undefined ? e.min + "'" : '' }), el('span', { class: 'tl-text', text: text }), act]));
    });
    if (!S.events.length) { ol.appendChild(el('li', { class: 'muted', text: '—' })); }
    card.appendChild(ol);
    return card;
  }

  poll();
  flush();
})();
