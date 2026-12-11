/* UI: our own modals instead of the browser’s confirm()/alert() dialogs.
   UI.confirm(text, {title, ok, cancel, danger}) → Promise<boolean>
   UI.alert(text, {title})                       → Promise
   UI.modal({title, body(HTML element|string), ...}): a generic dialog
   data-confirm="…" attribute on a button/link: modal first, then the action. */
(function () {
  var ICONS = {
    danger: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>',
    warn: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.5"/></svg>',
    info: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.5"/></svg>',
    ok: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>'
  };
  var lastFocus = null;

  function modal(opts) {
    opts = opts || {};
    var wrap = document.createElement('div');
    wrap.className = 'mdl' + (opts.cls ? ' ' + opts.cls : '');
    wrap.innerHTML =
      '<div class="mdl-back"></div>' +
      '<div class="mdl-box" role="dialog" aria-modal="true" tabindex="-1">' +
        (opts.icon ? '<div class="mdl-ico mdl-ico-' + opts.icon + '">' + ICONS[opts.icon] + '</div>' : '') +
        '<button type="button" class="mdl-x" aria-label="Close">×</button>' +
        (opts.title ? '<h2 class="mdl-title"></h2>' : '') +
        '<div class="mdl-body"></div>' +
        '<div class="mdl-actions"></div>' +
      '</div>';
    var box = wrap.querySelector('.mdl-box');
    if (opts.title) { wrap.querySelector('.mdl-title').textContent = opts.title; box.setAttribute('aria-label', opts.title); }
    var body = wrap.querySelector('.mdl-body');
    if (typeof opts.body === 'string') { var p = document.createElement('p'); p.textContent = opts.body; body.appendChild(p); }
    else if (opts.body) body.appendChild(opts.body);
    var actions = wrap.querySelector('.mdl-actions');
    var api = { el: wrap, box: box, body: body, close: null };
    var done = false, resolver;
    var promise = new Promise(function (res) { resolver = res; });
    api.close = function (val) {
      if (done) return;
      done = true;
      wrap.classList.add('is-out');
      document.removeEventListener('keydown', onKey, true);
      setTimeout(function () { wrap.remove(); if (!document.querySelector('.mdl')) document.documentElement.classList.remove('mdl-open'); }, 180);
      if (lastFocus && lastFocus.focus) lastFocus.focus();
      resolver(val);
    };
    (opts.buttons || []).forEach(function (b) {
      var btn = document.createElement('button');
      btn.type = b.type || 'button';
      btn.className = 'btn ' + (b.cls || '');
      btn.innerHTML = b.html || '';
      if (!b.html) btn.textContent = b.text;
      if (b.form) btn.setAttribute('form', b.form);
      btn.addEventListener('click', function (e) { if (b.onClick) { b.onClick(e, api); } else api.close(b.value); });
      actions.appendChild(btn);
    });
    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); api.close(opts.escValue); }
      if (e.key === 'Tab') { // keep the focus inside the dialog
        var f = box.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
        f = Array.prototype.filter.call(f, function (x) { return !x.disabled && x.offsetParent !== null; });
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
      }
    }
    wrap.querySelector('.mdl-x').addEventListener('click', function () { api.close(opts.escValue); });
    wrap.querySelector('.mdl-back').addEventListener('click', function () { if (!opts.sticky) api.close(opts.escValue); });
    lastFocus = document.activeElement;
    document.body.appendChild(wrap);
    document.documentElement.classList.add('mdl-open');
    document.addEventListener('keydown', onKey, true);
    setTimeout(function () {
      var first = box.querySelector(opts.focus || '.mdl-actions .btn-primary, .mdl-actions .btn-danger, input, textarea, .mdl-actions .btn');
      (first || box).focus();
    }, 30);
    api.result = promise;
    return api;
  }

  function confirmBox(text, o) {
    o = o || {};
    var danger = o.danger !== false && /delete|cancel|for good|remove/i.test(text + (o.title || ''));
    return modal({
      title: o.title || (danger ? 'Are you sure?' : 'Please confirm'),
      body: text,
      icon: danger ? 'danger' : 'warn',
      escValue: false,
      buttons: [
        { text: o.cancel || 'Cancel', cls: 'btn-link', value: false },
        { text: o.ok || (danger ? 'Yes, continue' : 'Confirm'), cls: danger ? 'btn-danger' : 'btn-primary', value: true }
      ]
    }).result;
  }

  function alertBox(text, o) {
    o = o || {};
    return modal({
      title: o.title || 'Attention',
      body: text,
      icon: o.icon || 'info',
      escValue: true,
      buttons: [{ text: o.ok || 'OK', cls: 'btn-primary', value: true }]
    }).result;
  }

  window.UI = { modal: modal, confirm: confirmBox, alert: alertBox, icons: ICONS };

  /* ---------- Improvement suggestions (site and panel) ---------- */
  function meta(n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.getAttribute('content') : ''; }
  function feedback() {
    var role = meta('app-user') === 'barber' ? 'barber' : 'customer';
    var f = document.createElement('form');
    f.className = 'fb-form';
    f.id = 'fbForm';
    f.noValidate = true;
    f.innerHTML =
      '<p class="fb-intro">What would you like us to change? Booking, design, a new feature: every idea is read and passed to the admin.</p>' +
      '<div class="fb-roles" role="radiogroup" aria-label="Kimsiniz?">' +
        '<label><input type="radio" name="role" value="customer"><span>Customer</span></label>' +
        '<label><input type="radio" name="role" value="barber"><span>Barber</span></label>' +
        '<label><input type="radio" name="role" value="other"><span>Other</span></label>' +
      '</div>' +
      '<label>Your suggestion <textarea name="message" rows="5" maxlength="2000" required placeholder="e.g. Send an SMS reminder 1 hour before the booking…"></textarea><small class="fb-count">0 / 2000</small></label>' +
      '<div class="row">' +
        '<label>Your name (optional)<input name="name" maxlength="100" autocomplete="name"></label>' +
        '<label>Phone or email (optional)<input name="contact" maxlength="100" autocomplete="tel"></label>' +
      '</div>' +
      '<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      '<p class="fb-err" hidden></p>';
    f.querySelector('input[value="' + role + '"]').checked = true;
    var ta = f.querySelector('textarea');
    ta.addEventListener('input', function () { f.querySelector('.fb-count').textContent = ta.value.length + ' / 2000'; });

    var m = modal({
      title: 'Send a suggestion',
      icon: 'info',
      cls: 'mdl-wide',
      body: f,
      escValue: false,
      focus: 'textarea',
      buttons: [
        { text: 'Cancel', cls: 'btn-link', value: false },
        { html: 'Send', cls: 'btn-primary fb-send', type: 'submit', form: 'fbForm', onClick: function () {} }
      ]
    });
    m.box.querySelector('.mdl-ico').innerHTML = '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/></svg>';
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var err = f.querySelector('.fb-err');
      if (ta.value.trim().length < 5) { err.textContent = 'Please describe your suggestion in a bit more detail.'; err.hidden = false; ta.focus(); return; }
      var btn = m.box.querySelector('.fb-send');
      btn.disabled = true; btn.textContent = 'Sending…';
      var fd = new FormData(f);
      fd.append('_csrf', meta('csrf'));
      fetch(meta('app-base') + 'api/feedback.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.error || 'Something went wrong.');
          m.close(true);
          alertBox('Your suggestion was sent to the admin. Thank you for helping us improve!', { title: 'Thank you!', icon: 'ok' });
        })
        .catch(function (ex) {
          err.textContent = ex.message || 'Connection error. Please try again.';
          err.hidden = false;
          btn.disabled = false; btn.textContent = 'Send';
        });
    });
  }
  UI.feedback = feedback;
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-feedback]')) { e.preventDefault(); feedback(); }
  });

  /* data-confirm: a button (in a form), a link or a form */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el || el.tagName === 'FORM') return;
    if (el.__confirmed) { el.__confirmed = false; return; }
    e.preventDefault();
    e.stopPropagation();
    confirmBox(el.getAttribute('data-confirm'), { title: el.getAttribute('data-confirm-title') || undefined, ok: el.getAttribute('data-confirm-ok') || undefined }).then(function (ok) {
      if (!ok) return;
      if (el.tagName === 'A') { location.href = el.href; return; }
      var form = el.form || el.closest('form');
      if (form && (el.type === 'submit' || el.tagName === 'BUTTON' && !el.type)) {
        if (form.requestSubmit) form.requestSubmit(el);
        else { el.__confirmed = true; el.click(); }
      } else {
        el.__confirmed = true;
        el.click();
      }
    });
  }, true);
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.hasAttribute('data-confirm')) return;
    if (f.__confirmed) { f.__confirmed = false; return; }
    e.preventDefault();
    confirmBox(f.getAttribute('data-confirm')).then(function (ok) {
      if (ok) { f.__confirmed = true; if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
    });
  }, true);
})();
