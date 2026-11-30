/* FDSK v2 — клієнтська частина. Без зовнішніх залежностей; працює під суворою CSP. */
(function () {
  'use strict';
  var body = document.body;
  var csrf = body.getAttribute('data-csrf') || '';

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
      return r.json().catch(function () { return { ok: false, error: 'Помилка сервера (' + r.status + ')' }; })
        .then(function (j) { j._status = r.status; return j; });
    });
  }

  function setMsg(form, text, cls) {
    var m = form.querySelector('.msg');
    if (m) { m.textContent = text; m.className = 'msg ' + (cls || ''); }
  }

  function webauthnError(e) {
    if (!e) return 'Невідома помилка.';
    if (e.name === 'NotAllowedError') return 'Операцію скасовано або час вийшов. Спробуйте ще раз і торкніться ключа.';
    if (e.name === 'InvalidStateError') return 'Цей ключ уже зареєстровано.';
    if (e.name === 'SecurityError') return 'Потрібне HTTPS-з’єднання і правильна адреса сайту.';
    return e.message || String(e);
  }

  // ---------- вхід за FIDO-ключем ----------
  var loginForm = document.getElementById('fido-login');
  if (loginForm) {
    if (!window.PublicKeyCredential) setMsg(loginForm, 'Ваш браузер не підтримує FIDO2/WebAuthn.', 'err');
    loginForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var btn = loginForm.querySelector('button');
      btn.disabled = true;
      setMsg(loginForm, 'Вставте ключ і торкніться його…');
      api(loginForm.getAttribute('data-begin'), { login: loginForm.login.value.trim() }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        var o = r.options;
        o.challenge = b64uToBuf(o.challenge);
        o.allowCredentials = o.allowCredentials.map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
        return navigator.credentials.get({ publicKey: o });
      }).then(function (cred) {
        setMsg(loginForm, 'Перевірка…');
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
      setMsg(regForm, 'Вставте ключ користувача і торкніться його…');
      api(regForm.getAttribute('data-begin'), { user_id: regForm.getAttribute('data-user'), name: regForm.name.value }).then(function (r) {
        if (!r.ok) throw new Error(r.error);
        var o = r.options;
        o.challenge = b64uToBuf(o.challenge);
        o.user.id = b64uToBuf(o.user.id);
        o.excludeCredentials = o.excludeCredentials.map(function (c) { return { type: c.type, id: b64uToBuf(c.id) }; });
        return navigator.credentials.create({ publicKey: o });
      }).then(function (cred) {
        setMsg(regForm, 'Перевірка…');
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

  // ---------- підтвердження небезпечних дій ----------
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (f.hasAttribute && f.hasAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
  }, true);

  // ---------- QR-код (2FA) ----------
  document.querySelectorAll('[data-qr]').forEach(function (el) {
    if (typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData(el.getAttribute('data-qr'));
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 4, scalable: true });
  });

  // ---------- присутність на сайті ----------
  var hbUrl = body.getAttribute('data-hb');
  if (!hbUrl) return;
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
      d.textContent = a.text;
      box.insertBefore(d, box.firstChild);
    });
    box.querySelectorAll('[data-id]').forEach(function (d) { if (!seen[d.getAttribute('data-id')]) d.remove(); });
  }

  function beat() {
    var wasActive = active;
    active = false;
    api(hbUrl, { active: wasActive }).then(function (r) {
      if (r._status === 401) { location.href = body.getAttribute('data-login'); return; }
      if (r.ok) showAnnouncements(r.announcements || []);
    }).catch(function () {});
  }

  try {
    var w = new Worker('assets/hb-worker.js');
    w.onmessage = beat;
  } catch (e) {
    setInterval(beat, 15000);
  }
  // Одразу після завантаження сторінки (і ще раз трохи згодом) підтверджуємо присутність,
  // щоб сигнал «пішов зі сторінки» від попередньої сторінки сайту не завершив сесію.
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
