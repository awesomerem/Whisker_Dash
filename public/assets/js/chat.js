/* Whisker Dash — global chat panel. Polls every 3 s (shared hosting cannot hold WebSockets).
   Message text is only ever inserted with textContent, never as HTML. */
(function () {
  'use strict';
  var root = document.getElementById('chat');
  if (!root) return;

  var cfg = JSON.parse(root.dataset.config);
  var list = root.querySelector('.chat-list'), form = root.querySelector('form'), input = root.querySelector('input[name=body]'), err = root.querySelector('.chat-error');
  var lastId = 0, nodes = {}, timer = null, stick = true;

  var palette = ['#ff8a5c', '#ffd166', '#06d6a0', '#4cc9f0', '#b794f6', '#ff6fb5', '#9be564', '#f4a261'];
  function colorOf(name) { var h = 0; for (var i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) >>> 0; return palette[h % palette.length]; }
  function hhmm(iso) { try { return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); } catch (e) { return ''; } }

  function headers(json) {
    var h = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
    h[cfg.csrfHeader] = cfg.csrf;
    if (json) h['Content-Type'] = 'application/json';
    return h;
  }

  function build(m) {
    var row = document.createElement('div'); row.className = 'msg'; row.dataset.id = m.id;
    fill(row, m);
    return row;
  }
  function fill(row, m) {
    row.textContent = '';
    row.classList.toggle('removed', !!m.hidden);
    var time = document.createElement('span'); time.className = 'msg-time'; time.textContent = hhmm(m.at);
    var name = document.createElement('span'); name.className = 'msg-name'; name.style.color = colorOf(m.name); name.textContent = m.name;
    row.appendChild(time);
    if (m.badge) { var b = document.createElement('span'); b.className = 'badge badge-' + m.badge.toLowerCase(); b.textContent = m.badge; row.appendChild(b); }
    row.appendChild(name);
    row.appendChild(document.createTextNode(': '));
    var body = document.createElement('span'); body.className = 'msg-body';
    body.textContent = m.hidden ? 'Message removed by moderator.' : m.body;
    row.appendChild(body);
    if (!m.hidden && cfg.canReport) {
      var r = document.createElement('button'); r.type = 'button'; r.className = 'msg-report'; r.title = 'Report this message'; r.textContent = '⚑';
      r.addEventListener('click', function () {
        if (!window.confirm('Report this message to the moderators?')) return;
        fetch(cfg.reportUrl.replace('{id}', m.id), { method: 'POST', headers: headers(true), body: '{}', credentials: 'same-origin' })
          .then(function () { r.textContent = '✓'; r.disabled = true; });
      });
      row.appendChild(r);
    }
  }

  function add(msgs, removed) {
    list.addEventListener('scroll', onScroll);
    msgs.forEach(function (m) {
      if (nodes[m.id]) { fill(nodes[m.id], m); }
      else { nodes[m.id] = build(m); list.appendChild(nodes[m.id]); }
      if (m.id > lastId) lastId = m.id;
    });
    (removed || []).forEach(function (id) {
      if (nodes[id] && !nodes[id].classList.contains('removed')) fill(nodes[id], { id: id, name: nodes[id].querySelector('.msg-name').textContent, hidden: true, at: '' });
    });
    while (list.children.length > 200) { var f = list.firstChild; delete nodes[f.dataset.id]; list.removeChild(f); }
    if (stick) list.scrollTop = list.scrollHeight;
  }
  function onScroll() { stick = list.scrollTop + list.clientHeight >= list.scrollHeight - 30; }

  function poll() {
    if (document.hidden) return;
    fetch(cfg.pollUrl + '?after=' + lastId, { headers: headers(false), credentials: 'same-origin' })
      .then(function (r) { if (r.status === 401) { location.href = '/login'; throw 0; } return r.json(); })
      .then(function (d) { if (d.messages) add(d.messages, d.removed); })
      .catch(function () { /* try again next tick */ });
  }

  if (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var text = input.value.trim(); if (!text) return;
      err.textContent = '';
      fetch(cfg.sendUrl, { method: 'POST', headers: headers(true), body: JSON.stringify({ body: text }), credentials: 'same-origin' })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (res) {
          if (res.ok && res.j.message) { input.value = ''; stick = true; add([res.j.message], []); }
          else { err.textContent = res.j.error || 'Could not send.'; }
        })
        .catch(function () { err.textContent = 'Network problem — try again.'; });
    });
  }

  poll();
  timer = setInterval(poll, 3000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
})();
