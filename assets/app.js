/* FDSK — клієнтська частина. Без зовнішніх залежностей; працює під суворою CSP. */
(function () {
  'use strict';
  var body = document.body;
  var csrf = body.getAttribute('data-csrf') || '';
  var L = {};
  try { L = JSON.parse(body.getAttribute('data-i18n') || '{}'); } catch (e) {}
  var scriptBase = (document.currentScript && document.currentScript.src || '').replace(/app\.js.*$/, '');

  // ---------- base64url ----------
  function b64uToBuf(s) {
    s = s.replace(/-/g, '+').replace(/_/g, '/');
    while (s.length % 4) s += '=';
    var bin = atob(s), buf = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
    return buf.buffer;
  }
  function bufToB64u(buf) {
    var bytes = new Uint8Array(buf), s = '';
    for (var i = 0; i < bytes.length; i++) s += String.fromCharCode(bytes[i]);
    return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }

  function api(url, data) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-FDSK': '1', 'X-CSRF-Token': csrf },
      body: JSON.stringify(data || {})
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: (L.serverError || 'Server error') + ' (' + r.status + ')' }; })
        .then(function (j) { j._status = r.status; return j; });
    });
  }

  function setMsg(form, text, cls) {
    var m = form.querySelector('.msg');
    if (m) { m.textContent = text; m.className = 'msg ' + (cls || ''); }
  }

  function webauthnError(e) {
    if (!e) return L.unknown;
    if (e.name === 'NotAllowedError') return L.cancelled;
    if (e.name === 'InvalidStateError') return L.already;
    if (e.name === 'SecurityError') return L.https;
    return e.message || String(e);
  }

  function fmtLeft(sec) {
    sec = Math.max(0, sec | 0);
    var m = Math.floor(sec / 60), s = sec % 60;
    return m + ':' + (s < 10 ? '0' : '') + s;
  }

  // ---------- вхід за FIDO-ключем ----------
  var loginForm = document.getElementById('fido-login');
  if (loginForm) {
    if (!window.PublicKeyCredential) setMsg(loginForm, L.noWebauthn, 'err');
    loginForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var btn = loginForm.querySelector('button');
      btn.disabled = true;
      setMsg(loginForm, L.tap);
      api(loginForm.getAttribute('data-begin'), { login: loginForm.login.value.trim() }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        var o = r.options;
        o.challenge = b64uToBuf(o.challenge);
        o.allowCredentials = o.allowCredentials.map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
        return navigator.credentials.get({ publicKey: o });
      }).then(function (cred) {
        setMsg(loginForm, L.verifying);
        return api(loginForm.getAttribute('data-finish'), { credential: {
          id: cred.id, rawId: bufToB64u(cred.rawId), type: cred.type,
          response: {
            clientDataJSON: bufToB64u(cred.response.clientDataJSON),
            authenticatorData: bufToB64u(cred.response.authenticatorData),
            signature: bufToB64u(cred.response.signature),
            userHandle: cred.response.userHandle ? bufToB64u(cred.response.userHandle) : null
          }
        } });
      }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        location.href = r.redirect;
      }).catch(function (e) {
        setMsg(loginForm, webauthnError(e), 'err');
        btn.disabled = false;
      });
    });
  }

  // ---------- реєстрація ключа (адміністратор) ----------
  var regForm = document.getElementById('fido-register');
  if (regForm) {
    regForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var btn = regForm.querySelector('button');
      btn.disabled = true;
      setMsg(regForm, L.tapUser);
      api(regForm.getAttribute('data-begin'), { user_id: regForm.getAttribute('data-user'), name: regForm.name.value }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        var o = r.options;
        o.challenge = b64uToBuf(o.challenge);
        o.user.id = b64uToBuf(o.user.id);
        o.excludeCredentials = o.excludeCredentials.map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
        return navigator.credentials.create({ publicKey: o });
      }).then(function (cred) {
        setMsg(regForm, L.verifying);
        return api(regForm.getAttribute('data-finish'), { credential: {
          id: cred.id, rawId: bufToB64u(cred.rawId), type: cred.type,
          response: {
            clientDataJSON: bufToB64u(cred.response.clientDataJSON),
            attestationObject: bufToB64u(cred.response.attestationObject)
          }
        } });
      }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        location.href = r.redirect;
      }).catch(function (e) {
        setMsg(regForm, webauthnError(e), 'err');
        btn.disabled = false;
      });
    });
  }

  // ---------- підтвердження небезпечних дій (на формі або кнопці) ----------
  document.addEventListener('submit', function (ev) {
    var f = ev.target, b = ev.submitter;
    var msg = (b && b.getAttribute && b.getAttribute('data-confirm')) || (f.getAttribute && f.getAttribute('data-confirm'));
    if (msg && !window.confirm(msg)) ev.preventDefault();
  }, true);

  // ---------- копіювання кодів ----------
  document.querySelectorAll('[data-copy]').forEach(function (el) {
    el.title = '⧉';
    el.addEventListener('click', function () {
      if (!navigator.clipboard) return;
      navigator.clipboard.writeText(el.textContent.trim()).then(function () {
        el.classList.add('copied'); el.setAttribute('data-copied', L.copied || 'OK');
        setTimeout(function () { el.classList.remove('copied'); }, 1500);
      });
    });
  });

  // ---------- вибір файлу: показати ім'я ----------
  document.querySelectorAll('label.drop input[type=file]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var span = inp.parentNode.querySelector('span');
      if (span && inp.files.length) span.textContent = inp.files[0].name;
    });
  });

  // ---------- свій колір ролі: вибір кольору одразу позначає варіант «свій» ----------
  document.querySelectorAll('input[name=custom_color]').forEach(function (inp) {
    var radio = inp.parentNode.querySelector('input[type=radio][value=custom]');
    ['input', 'change', 'click'].forEach(function (e) { inp.addEventListener(e, function () { if (radio) radio.checked = true; }); });
  });

  // ---------- QR-код (2FA) ----------
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    if (typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData(el.getAttribute('data-qr'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 4, scalable: true });
  });

  // ---------- зворотний відлік ----------
  document.querySelectorAll('[data-countdown]').forEach(function (el) {
    var end = Date.now() + parseInt(el.getAttribute('data-countdown'), 10) * 1000;
    (function tick() {
      var left = Math.round((end - Date.now()) / 1000);
      el.textContent = fmtLeft(left);
      if (left > 0) setTimeout(tick, 1000);
    })();
  });

  // ---------- присутність на сайті ----------
  var hbUrl = body.getAttribute('data-hb');
  if (!hbUrl) return;
  var onLoginPage = !!loginForm || !!document.querySelector('[data-countdown]'); // уже на сторінці повторного входу
  var active = true;
  ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach(function (n) {
    window.addEventListener(n, function () { active = true; }, { passive: true });
  });

  function showAnnouncements(list) {
    var box = document.getElementById('announcements');
    if (!box) return;
    var seen = {};
    list.forEach(function (a) {
      seen[a.id] = true;
      if (box.querySelector('[data-id="' + a.id + '"]')) return;
      var d = document.createElement('div');
      d.className = 'ann ann-' + a.level + ' fresh';
      d.setAttribute('data-id', a.id);
      var s = document.createElement('span');
      s.textContent = a.text;
      d.appendChild(s);
      box.insertBefore(d, box.firstChild);
    });
    box.querySelectorAll('[data-id]').forEach(function (d) { if (!seen[d.getAttribute('data-id')]) d.remove(); });
  }

  var warn = document.getElementById('idle-warn');
  function showIdleWarning(idleIn) {
    if (!warn) return;
    if (idleIn > 0 && idleIn <= 90) {
      warn.hidden = false;
      warn.textContent = (L.idleSoon || '{0}').replace('{0}', idleIn);
    } else {
      warn.hidden = true;
    }
  }

  function beat() {
    var wasActive = active;
    active = false;
    api(hbUrl, { active: wasActive }).then(function (r) {
      if (r._status === 401) {
        // Бездіяльність: інтерфейс закрито, але завантаження тривають — переходимо на повторний вхід
        if (!onLoginPage) location.href = r.error === 'idle' ? body.getAttribute('data-login') : (r.login || body.getAttribute('data-login'));
        return;
      }
      if (r.ok) {
        showAnnouncements(r.announcements || []);
        showIdleWarning(r.idle_in);
      }
    }).catch(function () {});
  }

  try {
    var w = new Worker(scriptBase + 'hb-worker.js');
    w.onmessage = beat;
  } catch (e) {
    setInterval(beat, 15000);
  }
  beat();
  setTimeout(beat, 3000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) beat(); });

  // Користувач закриває сторінку або йде з сайту → сервер обриває завантаження
  window.addEventListener('pagehide', function () {
    var fd = new FormData();
    fd.append('csrf', csrf);
    navigator.sendBeacon(body.getAttribute('data-leave'), fd);
  });
})();
