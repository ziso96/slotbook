/* Panel: confirm buttons, show/hide password, calendar, counters, free times in panel bookings */
(function () {
  // data-confirm prompts use the modal in assets/ui.js

  /* ---------- Show / hide password ---------- */
  var eye = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeOff = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6A17.4 17.4 0 0 0 2 12s3.6 7 10 7a10.4 10.4 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    var wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.innerHTML = eye;
    btn.title = 'Show password';
    btn.setAttribute('aria-label', 'Show password');
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.innerHTML = show ? eyeOff : eye;
      btn.title = show ? 'Hide password' : 'Show password';
      btn.setAttribute('aria-label', btn.title);
      input.focus();
    });
    wrap.appendChild(btn);
  });

  /* ---------- Calendar (instead of input[type=date]) ---------- */
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var MONTHS_GEN = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var WD = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parse(s) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || ''); return m ? new Date(+m[1], m[2] - 1, +m[3]) : null; }
  function human(s) { var d = parse(s); return d ? d.getDate() + ' ' + MONTHS_GEN[d.getMonth()] + ' ' + d.getFullYear() : 'Pick a date'; }
  var openPicker = null;

  document.querySelectorAll('input[type="date"]').forEach(function (input) {
    var wrap = document.createElement('span');
    wrap.className = 'dp';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    input.classList.add('dp-native');
    input.tabIndex = -1;

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dp-btn';
    btn.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/></svg><span></span>';
    wrap.appendChild(btn);
    var label = btn.querySelector('span');
    function sync() { label.textContent = human(input.value); btn.classList.toggle('is-empty', !input.value); btn.disabled = input.disabled; }
    sync();

    var pop = document.createElement('div');
    pop.className = 'dp-pop';
    pop.hidden = true;
    wrap.appendChild(pop);
    var view = parse(input.value) || new Date();
    view = new Date(view.getFullYear(), view.getMonth(), 1);

    function render() {
      var min = parse(input.min), max = parse(input.max), sel = input.value, today = ymd(new Date());
      var first = new Date(view.getFullYear(), view.getMonth(), 1);
      var offset = (first.getDay() + 6) % 7; // start on Monday
      var days = new Date(view.getFullYear(), view.getMonth() + 1, 0).getDate();
      var h = '<div class="dp-head"><button type="button" class="dp-nav" data-m="-1" aria-label="Previous month">‹</button>' +
              '<strong>' + MONTHS[view.getMonth()] + ' ' + view.getFullYear() + '</strong>' +
              '<button type="button" class="dp-nav" data-m="1" aria-label="Next month">›</button></div><div class="dp-grid">';
      WD.forEach(function (w, i) { h += '<span class="dp-wd' + (i > 4 ? ' dp-we' : '') + '">' + w + '</span>'; });
      for (var i = 0; i < offset; i++) h += '<span></span>';
      for (var d = 1; d <= days; d++) {
        var dt = new Date(view.getFullYear(), view.getMonth(), d), v = ymd(dt);
        var off = (min && dt < min) || (max && dt > max);
        var cls = 'dp-day' + (v === sel ? ' is-sel' : '') + (v === today ? ' is-today' : '') + ((dt.getDay() % 6 === 0) ? ' dp-we' : '');
        h += '<button type="button" class="' + cls + '" data-v="' + v + '"' + (off ? ' disabled' : '') + '>' + d + '</button>';
      }
      h += '</div><div class="dp-foot"><button type="button" class="dp-link" data-v="' + today + '">Today</button>' +
           (input.required ? '' : '<button type="button" class="dp-link" data-v="">Clear</button>') + '</div>';
      pop.innerHTML = h;
    }
    function close() { pop.hidden = true; wrap.classList.remove('is-open'); if (openPicker === close) openPicker = null; }
    btn.addEventListener('click', function () {
      if (!pop.hidden) { close(); return; }
      if (openPicker) openPicker();
      var cur = parse(input.value);
      if (cur) view = new Date(cur.getFullYear(), cur.getMonth(), 1);
      render();
      pop.hidden = false;
      wrap.classList.add('is-open');
      openPicker = close;
    });
    pop.addEventListener('click', function (e) {
      e.stopPropagation();
      var nav = e.target.closest('.dp-nav');
      if (nav) { view = new Date(view.getFullYear(), view.getMonth() + parseInt(nav.getAttribute('data-m'), 10), 1); render(); return; }
      var pick = e.target.closest('[data-v]');
      if (pick && !pick.disabled) {
        input.value = pick.getAttribute('data-v');
        sync();
        close();
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
    input.addEventListener('change', sync);
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  });

  /* ---------- Barber schedule: working-day switch and "apply to all" ---------- */
  document.querySelectorAll('.table.hours tbody tr').forEach(function (tr) {
    var sw = tr.querySelector('input[type="checkbox"]');
    if (sw) sw.addEventListener('change', function () { tr.classList.toggle('is-off', !sw.checked); });
  });
  var copy = document.getElementById('copyHours');
  if (copy) copy.addEventListener('click', function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('.table.hours tbody tr'));
    var src = rows.filter(function (r) { return r.querySelector('input[type="checkbox"]').checked; })[0];
    if (!src) { UI.alert('Choose at least one working day first.'); return; }
    var vals = Array.prototype.map.call(src.querySelectorAll('select'), function (s) { return s.value; });
    rows.forEach(function (r) {
      if (!r.querySelector('input[type="checkbox"]').checked) return;
      r.querySelectorAll('select').forEach(function (s, i) { s.value = vals[i]; s.dispatchEvent(new Event('change', { bubbles: true })); });
      r.classList.add('flash-row');
      setTimeout(function () { r.classList.remove('flash-row'); }, 700);
    });
  });

  /* ---------- Mobil menyu ---------- */
  var navToggle = document.querySelector('.nav-toggle');
  if (navToggle) navToggle.addEventListener('click', function () {
    var head = document.querySelector('.panel-head');
    var open = !head.classList.contains('is-open');
    head.classList.toggle('is-open', open);
    navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  /* ---------- Schedule: scrolling the barber columns ---------- */
  var board = document.getElementById('board');
  if (board) {
    var bArrows = document.querySelectorAll('.board-arrow');
    var updBoard = function () {
      var over = board.scrollWidth > board.clientWidth + 4;
      bArrows.forEach(function (a) { a.hidden = !over; });
      if (!over) return;
      bArrows[0].disabled = board.scrollLeft <= 4;
      bArrows[1].disabled = board.scrollLeft + board.clientWidth >= board.scrollWidth - 4;
    };
    bArrows.forEach(function (a) {
      a.addEventListener('click', function () {
        var col = board.querySelector('.column');
        var step = col ? col.getBoundingClientRect().width + 16 : board.clientWidth;
        board.scrollBy({ left: parseInt(a.getAttribute('data-dir'), 10) * step, behavior: 'smooth' });
      });
    });
    board.addEventListener('scroll', function () { window.requestAnimationFrame(updBoard); });
    window.addEventListener('resize', updBoard);
    updBoard();
  }

  /* ---------- Dropdown (select) with a custom design ----------
     The real <select> stays hidden and always in sync: the form, "change" events and the
     keyboard (↑ ↓ Enter Esc, type to search) work as before. */
  var openSelect = null;
  var CHEV = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
  function enhanceSelect(sel) {
    if (sel.multiple || sel.hasAttribute('data-native')) return;
    var wrap = document.createElement('span');
    wrap.className = 'cs' + (sel.closest('.table') ? ' cs-sm' : '');
    sel.parentNode.insertBefore(wrap, sel);
    wrap.appendChild(sel);
    sel.classList.add('cs-native');
    sel.tabIndex = -1;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'cs-btn';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    btn.innerHTML = '<span class="cs-val"></span>' + CHEV;
    var list = document.createElement('div');
    list.className = 'cs-list';
    list.setAttribute('role', 'listbox');
    list.hidden = true;
    wrap.appendChild(btn);
    wrap.appendChild(list);
    var active = -1, typed = '', typedAt = 0;

    function sync() {
      var o = sel.options[sel.selectedIndex];
      btn.querySelector('.cs-val').textContent = o ? o.text : '';
      btn.classList.toggle('is-placeholder', !o || o.value === '' || o.value === '0' && /^All\b/.test(o.text));
      btn.disabled = sel.disabled;
    }
    function build() {
      list.innerHTML = '';
      Array.prototype.forEach.call(sel.options, function (o, i) {
        var it = document.createElement('div');
        it.className = 'cs-opt' + (i === sel.selectedIndex ? ' is-sel' : '') + (o.disabled ? ' is-dis' : '');
        it.setAttribute('role', 'option');
        it.setAttribute('aria-selected', i === sel.selectedIndex ? 'true' : 'false');
        it.setAttribute('data-i', i);
        it.textContent = o.text;
        list.appendChild(it);
      });
    }
    function setActive(i) {
      var opts = list.children;
      if (!opts.length) return;
      i = Math.max(0, Math.min(opts.length - 1, i));
      if (opts[active]) opts[active].classList.remove('is-act');
      active = i;
      opts[i].classList.add('is-act');
      var o = opts[i], top = o.offsetTop, bottom = top + o.offsetHeight;
      if (top < list.scrollTop) list.scrollTop = top - 4;
      else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight + 4;
    }
    function open() {
      if (sel.disabled) return;
      if (openSelect && openSelect !== close) openSelect();
      build();
      list.hidden = false;
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      var r = btn.getBoundingClientRect();
      wrap.classList.toggle('is-up', window.innerHeight - r.bottom < 280 && r.top > 300);
      active = -1;
      setActive(Math.max(0, sel.selectedIndex));
      var cur = list.children[sel.selectedIndex];
      if (cur) list.scrollTop = cur.offsetTop - list.clientHeight / 2 + cur.offsetHeight / 2;
      openSelect = close;
    }
    function close() {
      list.hidden = true;
      wrap.classList.remove('is-open', 'is-up');
      btn.setAttribute('aria-expanded', 'false');
      if (openSelect === close) openSelect = null;
    }
    function choose(i) {
      var o = sel.options[i];
      if (!o || o.disabled) return;
      var changed = sel.selectedIndex !== i;
      sel.selectedIndex = i;
      sync();
      close();
      btn.focus();
      if (changed) sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
    btn.addEventListener('click', function () { if (list.hidden) open(); else close(); });
    list.addEventListener('mousedown', function (e) { e.preventDefault(); });
    list.addEventListener('click', function (e) {
      var it = e.target.closest('.cs-opt');
      if (it) choose(parseInt(it.getAttribute('data-i'), 10));
    });
    list.addEventListener('mousemove', function (e) {
      var it = e.target.closest('.cs-opt');
      if (it) { var i = parseInt(it.getAttribute('data-i'), 10); if (i !== active) setActive(i); }
    });
    btn.addEventListener('keydown', function (e) {
      var k = e.key;
      if (k === 'ArrowDown' || k === 'ArrowUp') {
        e.preventDefault();
        if (list.hidden) { open(); return; }
        setActive(active + (k === 'ArrowDown' ? 1 : -1));
      } else if (k === 'Enter' || k === ' ') {
        if (!list.hidden) { e.preventDefault(); choose(active); }
      } else if (k === 'Escape' || k === 'Tab') {
        close();
      } else if (k.length === 1) {
        var now = Date.now();
        typed = (now - typedAt > 700 ? '' : typed) + k.toLowerCase();
        typedAt = now;
        for (var i = 0; i < sel.options.length; i++) {
          if (sel.options[i].text.toLowerCase().indexOf(typed) === 0) {
            if (list.hidden) { sel.selectedIndex = i; sync(); sel.dispatchEvent(new Event('change', { bubbles: true })); }
            else setActive(i);
            break;
          }
        }
      }
    });
    sel.addEventListener('change', sync);
    document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) close(); });
    sync();
  }
  document.querySelectorAll('select').forEach(enhanceSelect);

  /* ---------- Switch card (e.g. "Show prices on the site") ---------- */
  document.querySelectorAll('.toggle-card').forEach(function (card) {
    var input = card.querySelector('input[type="checkbox"]');
    var state = card.querySelector('.toggle-state');
    input.addEventListener('change', function () {
      card.classList.toggle('is-on', input.checked);
      if (state) state.textContent = state.getAttribute(input.checked ? 'data-on' : 'data-off');
    });
  });

  /* ---------- Submit the form when the selection changes (e.g. "Per page: 25/50/100") ---------- */
  document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { if (s.form) s.form.submit(); });
  });

  /* ---------- Deleting bookings: one, selected, all in the filter ---------- */
  var bulkForm = document.getElementById('bulkForm');
  if (bulkForm && document.getElementById('bulkBar')) {
    var bar = document.getElementById('bulkBar');
    var nEl = document.getElementById('bulkN');
    var scope = document.getElementById('bulkScope');
    var checkAll = document.getElementById('checkAll');
    var allBtn = document.getElementById('bulkAllFilter');
    var rowsC = function () { return Array.prototype.slice.call(bulkForm.querySelectorAll('.row-check')); };
    var refresh = function () {
      var picked = rowsC().filter(function (c) { c.closest('tr').classList.toggle('is-picked', c.checked); return c.checked; }).length;
      if (scope.value === 'filter' && picked < rowsC().length) scope.value = 'ids';
      bar.hidden = picked === 0;
      nEl.textContent = scope.value === 'filter' ? allBtn.getAttribute('data-total') : picked;
      checkAll.checked = picked > 0 && picked === rowsC().length;
      checkAll.indeterminate = picked > 0 && picked < rowsC().length;
      if (allBtn) allBtn.hidden = scope.value === 'filter' || picked !== rowsC().length;
    };
    checkAll.addEventListener('change', function () {
      rowsC().forEach(function (c) { c.checked = checkAll.checked; });
      scope.value = 'ids';
      refresh();
    });
    bulkForm.addEventListener('change', function (e) { if (e.target.classList.contains('row-check')) refresh(); });
    if (allBtn) allBtn.addEventListener('click', function () {
      rowsC().forEach(function (c) { c.checked = true; });
      scope.value = 'filter';
      refresh();
    });
    document.getElementById('bulkClear').addEventListener('click', function () {
      rowsC().forEach(function (c) { c.checked = false; });
      scope.value = 'ids';
      refresh();
    });
    bulkForm.addEventListener('submit', function (e) {
      var n = scope.value === 'filter' ? allBtn.getAttribute('data-total') : rowsC().filter(function (c) { return c.checked; }).length;
      e.preventDefault();
      UI.confirm(n + ' bookings will be deleted for good. This cannot be undone.', { title: 'Delete bookings?', ok: 'Yes, delete' })
        .then(function (ok) { if (ok) HTMLFormElement.prototype.submit.call(bulkForm); });
    });
    bulkForm.querySelectorAll('[data-delete-one]').forEach(function (b) {
      b.addEventListener('click', function () {
        UI.confirm(b.getAttribute('data-label') + ' booking will be deleted for good. This cannot be undone.', { title: 'Delete the booking?', ok: 'Yes, delete' }).then(function (ok) {
          if (!ok) return;
          rowsC().forEach(function (c) { c.checked = c.value === b.getAttribute('data-delete-one'); });
          scope.value = 'ids';
          HTMLFormElement.prototype.submit.call(bulkForm); // already confirmed
        });
      });
    });
    refresh();
  }

  /* ---------- File input: our own label instead of the browser’s ---------- */
  document.querySelectorAll('input[type="file"]').forEach(function (input) {
    var box = document.createElement('span');
    box.className = 'file-pick';
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    var isImg = /image/.test(input.accept || '');
    box.insertAdjacentHTML('beforeend',
      '<span class="file-btn"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>' +
      (isImg ? 'Choose a photo' : 'Choose a file') + '</span><span class="file-name">No file chosen</span>');
    var nameEl = box.querySelector('.file-name');
    input.addEventListener('change', function () {
      var f = input.files && input.files[0];
      nameEl.textContent = f ? f.name + ' · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB' : 'No file chosen';
      box.classList.toggle('has-file', !!f);
    });
  });

  /* ---------- Time-off form: whole day / time range, repeat ---------- */
  var offForm = document.getElementById('offForm');
  if (offForm) {
    var WDN = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    var allDay = document.getElementById('allDay');
    var preview = document.getElementById('offPreview');
    var q = function (s) { return offForm.querySelector(s); };
    var updateOff = function () {
      var rule = q('input[name="repeat_rule"]:checked').value;
      offForm.querySelectorAll('.time-range').forEach(function (el) { el.hidden = allDay.checked; });
      q('[data-label-from]').textContent = rule === 'none' ? 'Date' : 'Start date';
      q('[data-hint-from]').textContent = rule === 'weekly' ? 'The weekday is taken from this date'
        : rule === 'monthly' ? 'The day of the month is taken from this date' : 'For a single day, choose only this';
      q('[data-label-to]').textContent = rule === 'none' ? 'End date' : 'End date';
      q('[data-hint-to]').textContent = rule === 'none' ? 'If it lasts several days' : 'Leave empty to repeat forever';
      var d = parse(q('input[name="date_from"]').value);
      var when = '';
      if (d) {
        when = rule === 'weekly' ? 'Every ' + WDN[d.getDay()]
          : rule === 'monthly' ? 'Monthly on day ' + d.getDate()
          : human(q('input[name="date_from"]').value) + (q('input[name="date_to"]').value ? ' — ' + human(q('input[name="date_to"]').value) : '');
      }
      var time = allDay.checked ? 'all day' : q('select[name="time_from"]').value + '–' + q('select[name="time_to"]').value;
      preview.textContent = when ? 'Result: ' + when + ', ' + time + '.' : '';
    };
    offForm.addEventListener('change', updateOff);
    updateOff();
  }

  /* ---------- Logo font preview ---------- */
  var fontSel = document.getElementById('logoFont');
  var fontPrev = document.getElementById('logoPreview');
  if (fontSel && fontPrev) {
    var showFont = function () {
      var o = fontSel.options[fontSel.selectedIndex];
      var id = 'gf-' + o.value;
      if (!document.getElementById(id)) {
        var l = document.createElement('link');
        l.id = id; l.rel = 'stylesheet';
        l.href = 'https://fonts.googleapis.com/css2?family=' + o.getAttribute('data-gf') + '&display=swap';
        document.head.appendChild(l);
      }
      var span = fontPrev.querySelector('span');
      span.style.cssText = 'font-family:' + o.getAttribute('data-family') + ';' + o.getAttribute('data-css') +
        ';font-size:calc(2rem * ' + (o.getAttribute('data-scale') || 1) + ')';
    };
    fontSel.addEventListener('change', showFont);
    var nameInput = document.querySelector('input[name="shop_name"]');
    if (nameInput) nameInput.addEventListener('input', function () { fontPrev.querySelector('span').textContent = nameInput.value || ' '; });
    showFont();
  }

  /* ---------- Live state of booking cards (colours change while the page stays open) ---------- */
  var STATE_TEXT = {
    due: 'Time to start: choose a status',
    overdue: 'Time is up: no status chosen',
    progress: 'In progress',
    finish_due: 'Time is up: press "Finished"',
    finished: 'Finished'
  };
  function liveStates() {
    var now = Date.now() / 1000;
    document.querySelectorAll('.appt[data-start]').forEach(function (el) {
      var st = '', s = +el.getAttribute('data-start'), e = +el.getAttribute('data-end');
      var status = el.getAttribute('data-status'), fin = el.getAttribute('data-finished') === '1';
      if (status === 'booked') st = now >= e ? 'overdue' : (now >= s ? 'due' : '');
      else if (status === 'done') st = fin ? 'finished' : (now >= e ? 'finish_due' : 'progress');
      ['due', 'overdue', 'progress', 'finish_due', 'finished'].forEach(function (k) { el.classList.toggle('st-' + k, k === st); });
      var box = el.querySelector('.appt-state');
      if (box) { box.hidden = !st; box.querySelector('.appt-state-text').textContent = STATE_TEXT[st] || ''; }
    });
  }
  if (document.querySelector('.appt[data-start]')) { liveStates(); setInterval(liveStates, 20000); }

  /* ---------- Notifications: bell icon, list, toast, sound, browser notification ---------- */
  var notif = document.getElementById('notif');
  if (notif) {
    var nApi = notif.getAttribute('data-api');
    var nBtn = notif.querySelector('.notif-btn');
    var nPop = notif.querySelector('.notif-pop');
    var nBadge = notif.querySelector('.notif-badge');
    var nList = notif.querySelector('.notif-list');
    var nPerm = notif.querySelector('.notif-perm');
    var todayUrl = notif.getAttribute('data-today');
    var seenKey = 'brb_notif_seen';
    var lastSeen = parseInt(localStorage.getItem(seenKey) || '0', 10);
    var firstLoad = true;
    var toastBox = document.createElement('div');
    toastBox.className = 'toasts';
    toastBox.setAttribute('aria-live', 'polite');
    document.body.appendChild(toastBox);
    var NICON = { start: '⏰', end: '⚠️', finish: '✂️' };

    var beep = function () {
      try {
        var Ctx = window.AudioContext || window.webkitAudioContext;
        var ctx = new Ctx(), t = ctx.currentTime;
        [880, 1175].forEach(function (f, i) {
          var o = ctx.createOscillator(), g = ctx.createGain();
          o.frequency.value = f; o.type = 'sine';
          g.gain.setValueAtTime(0.0001, t + i * 0.18);
          g.gain.exponentialRampToValueAtTime(0.18, t + i * 0.18 + 0.02);
          g.gain.exponentialRampToValueAtTime(0.0001, t + i * 0.18 + 0.16);
          o.connect(g); g.connect(ctx.destination);
          o.start(t + i * 0.18); o.stop(t + i * 0.18 + 0.18);
        });
      } catch (e) { /* skip if sound is blocked */ }
    };
    var toast = function (it) {
      var el = document.createElement('a');
      el.className = 'toast toast-' + it.type;
      el.href = todayUrl + '?d=' + it.date;
      el.innerHTML = '<span class="toast-ico">' + NICON[it.type] + '</span><span class="toast-body"><strong></strong><span></span></span><button type="button" class="toast-x" aria-label="Close">×</button>';
      el.querySelector('strong').textContent = it.title;
      el.querySelector('.toast-body span').textContent = it.text;
      el.querySelector('.toast-x').addEventListener('click', function (e) { e.preventDefault(); el.remove(); });
      toastBox.appendChild(el);
      setTimeout(function () { el.classList.add('is-out'); setTimeout(function () { el.remove(); }, 400); }, 12000);
    };
    var browserNotify = function (it) {
      if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) return;
      try {
        var n = new Notification(it.title, { body: it.text, tag: 'brb-' + it.id });
        n.onclick = function () { window.focus(); location.href = todayUrl + '?d=' + it.date; };
      } catch (e) { /* */ }
    };
    var render = function (res) {
      nBadge.hidden = !res.unread;
      nBadge.textContent = res.unread > 99 ? '99+' : res.unread;
      nBtn.classList.toggle('has-unread', res.unread > 0);
      if (!res.items.length) { nList.innerHTML = '<p class="notif-empty">No notifications.</p>'; return; }
      nList.innerHTML = '';
      res.items.forEach(function (it) {
        var a = document.createElement('a');
        a.className = 'notif-item notif-' + it.type + (it.read ? '' : ' is-unread') + (it.resolved ? ' is-resolved' : '');
        a.href = todayUrl + '?d=' + it.date;
        a.setAttribute('data-id', it.id);
        a.innerHTML = '<span class="notif-ico">' + NICON[it.type] + '</span><span class="notif-body"><strong></strong><span class="notif-text"></span><small></small></span>';
        a.querySelector('strong').textContent = it.title;
        a.querySelector('.notif-text').textContent = it.text;
        a.querySelector('small').textContent = it.time + (it.resolved ? ' · resolved' : '');
        nList.appendChild(a);
      });
    };
    var poll = function () {
      fetch(nApi, { credentials: 'same-origin', cache: 'no-store' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (res) {
          if (!res) return;
          render(res);
          var fresh = res.items.filter(function (it) { return it.id > lastSeen && !it.read && !it.resolved; });
          if (fresh.length && !firstLoad) {
            beep();
            fresh.slice(0, 3).reverse().forEach(function (it) { toast(it); browserNotify(it); });
          } else if (fresh.length && firstLoad) {
            // on page load: show unread important notifications once
            fresh.slice(0, 2).reverse().forEach(toast);
          }
          if (res.last_id > lastSeen) { lastSeen = res.last_id; localStorage.setItem(seenKey, String(lastSeen)); }
          firstLoad = false;
        })
        .catch(function () { /* network error: try next time */ });
    };
    var post = function (data) {
      var fd = new FormData();
      fd.append('_csrf', notif.getAttribute('data-csrf'));
      Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
      return fetch(nApi, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(render);
    };

    nBtn.addEventListener('click', function () {
      var open = nPop.hidden;
      nPop.hidden = !open;
      nBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open && 'Notification' in window && Notification.permission === 'default') nPerm.hidden = false;
    });
    document.addEventListener('click', function (e) { if (!notif.contains(e.target)) { nPop.hidden = true; nBtn.setAttribute('aria-expanded', 'false'); } });
    notif.querySelector('.notif-readall').addEventListener('click', function () { post({ action: 'read' }); });
    nList.addEventListener('click', function (e) {
      var it = e.target.closest('.notif-item');
      if (it && it.classList.contains('is-unread')) {
        e.preventDefault();
        post({ action: 'read', id: it.getAttribute('data-id') }).then(function () { location.href = it.href; });
      }
    });
    notif.querySelector('.notif-allow').addEventListener('click', function () {
      Notification.requestPermission().then(function () { nPerm.hidden = true; });
    });
    poll();
    setInterval(poll, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  }

  /* ---------- Panel booking: barber, counters, free times, summary ---------- */
  var form = document.getElementById('adminBooking');
  if (!form) return;
  var api = form.getAttribute('data-api');
  var cur = form.getAttribute('data-currency') || '₼';
  var box = document.getElementById('adminSlots');
  var timeInput = document.getElementById('timeInput');
  var force = document.getElementById('forceTime');
  var warn = document.getElementById('svcWarn');
  var qtyInputs = form.querySelectorAll('.qty-row .step-n');
  var sum = function (k) { return form.querySelector('[data-sum="' + k + '"]'); };
  var dateInput = form.querySelector('input[name="date"]');
  var timePick = document.getElementById('timePick');
  var timeShow = document.getElementById('timeShow');

  function barberInput() { return form.querySelector('input[name="barber"]:checked'); }
  function cartInfo() {
    var list = [], names = [], dur = 0, price = 0;
    qtyInputs.forEach(function (i) {
      var n = Math.max(0, Math.min(6, parseInt(i.value, 10) || 0));
      i.closest('.qty-row').classList.toggle('is-on', n > 0);
      if (!n) return;
      list.push(i.closest('.qty-row').getAttribute('data-id') + ':' + n);
      names.push(i.getAttribute('data-name') + (n > 1 ? ' ×' + n : ''));
      dur += n * parseInt(i.getAttribute('data-duration'), 10);
      price += n * parseFloat(i.getAttribute('data-price'));
    });
    return { param: list.join(','), names: names, dur: dur, price: price, ids: list.map(function (x) { return x.split(':')[0]; }) };
  }
  function updateSummary() {
    timeShow.textContent = timeInput.value || 'Pick a time below';
    timePick.classList.toggle('has-time', !!timeInput.value);
    var c = cartInfo(), b = barberInput();
    form.querySelectorAll('.pick').forEach(function (p) { p.classList.toggle('is-checked', p.querySelector('input').checked); });
    sum('barber').textContent = b ? b.getAttribute('data-name') : '—';
    sum('services').textContent = c.names.length ? c.names.join(', ') : '—';
    sum('duration').textContent = c.dur ? c.dur + ' min' : '—';
    sum('total').textContent = (Math.round(c.price * 100) / 100) + ' ' + cur;
    sum('when').textContent = dateInput.value ? human(dateInput.value) + (timeInput.value ? ', ' + timeInput.value : '') : '—';
    if (b) {
      var own = b.closest('.pick').getAttribute('data-services').split(',');
      warn.hidden = c.ids.every(function (id) { return own.indexOf(id) !== -1; });
    }
  }

  var timer;
  function load() {
    updateSummary();
    if (force.checked) return;
    clearTimeout(timer);
    timer = setTimeout(function () {
      var b = barberInput(), c = cartInfo();
      if (!c.param) { box.innerHTML = '<p class="muted small">Choose a service: free times will appear here.</p>'; return; }
      if (!b || !dateInput.value) return;
      box.innerHTML = '<p class="muted small">Loading…</p>';
      fetch(api + '?admin=1&items=' + encodeURIComponent(c.param) + '&barber=' + b.value + '&date=' + dateInput.value, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var list = res.slots || [];
          if (res.status === 'off') { box.innerHTML = '<div class="day-msg day-msg-off"><strong>Day off</strong><span>This barber does not work that day. Choose another day or enter the time by hand.</span></div>'; return; }
          if (!list.some(function (s) { return s.free; })) { box.innerHTML = '<div class="day-msg day-msg-full"><strong>No free times</strong><span>Choose another day or barber.</span></div>'; return; }
          if (timeInput.value && !list.some(function (s) { return s.free && s.t === timeInput.value; })) timeInput.value = '';
          box.innerHTML = '<div class="slot-grid">' + list.map(function (s) {
            return s.free
              ? '<label class="slot' + (timeInput.value === s.t ? ' is-checked' : '') + '"><input type="radio" name="_pick" value="' + s.t + '"' + (timeInput.value === s.t ? ' checked' : '') + '>' + s.t + '</label>'
              : '<span class="slot is-busy" title="Taken">' + s.t + '</span>';
          }).join('') + '</div><div class="slot-legend"><span><i class="lg lg-free"></i> Free</span><span><i class="lg lg-busy"></i> Taken</span><span><i class="lg lg-sel"></i> Selected</span></div>';
          updateSummary();
        });
    }, 200);
  }

  form.querySelectorAll('.qty-row').forEach(function (row) {
    var input = row.querySelector('.step-n');
    row.querySelectorAll('.step-btn').forEach(function (b) {
      b.addEventListener('click', function () {
        input.value = Math.max(0, Math.min(6, (parseInt(input.value, 10) || 0) + parseInt(b.getAttribute('data-d'), 10)));
        load();
      });
    });
    input.addEventListener('input', load);
  });
  box.addEventListener('change', function (e) {
    timeInput.value = e.target.value;
    box.querySelectorAll('.slot').forEach(function (s) { s.classList.toggle('is-checked', s.contains(e.target)); });
    updateSummary();
  });
  force.addEventListener('change', function () {
    timePick.classList.toggle('is-manual', force.checked);
    box.hidden = force.checked;
    if (force.checked) timeInput.focus(); else load();
  });
  timeInput.addEventListener('input', updateSummary);
  form.querySelectorAll('input[name="barber"]').forEach(function (r) { r.addEventListener('change', load); });
  dateInput.addEventListener('change', load);
  form.addEventListener('submit', function (e) {
    var c = cartInfo(), err = '';
    if (!barberInput()) err = 'Choose a barber.';
    else if (!c.param) err = 'Choose at least one service.';
    else if (!timeInput.value) err = 'Choose a time.';
    else if (form.querySelector('input[name="name"]').value.trim().length < 2) err = 'Enter the customer’s name.';
    else if (form.querySelector('input[name="phone"]').value.replace(/\D/g, '').length < 9) err = 'Enter the phone number.';
    if (err) { e.preventDefault(); UI.alert(err, { title: 'Details incomplete', icon: 'warn' }); }
  });
  if (force.checked) { timePick.classList.add('is-manual'); box.hidden = true; }
  load();
})();
