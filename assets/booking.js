/* Customer booking flow: service(s) → barber → day/time → details */
(function () {
  var form = document.getElementById('booking');
  if (!form) return;

  var MAX_TOTAL = 6;
  var api = form.getAttribute('data-api');
  var steps = {};
  form.querySelectorAll('.step').forEach(function (s) { steps[s.getAttribute('data-step')] = s; });
  var daysEl = document.getElementById('days');
  var slotsEl = document.getElementById('slots');
  var legend = document.getElementById('slotLegend');
  var dateInput = document.getElementById('date');
  var summary = document.getElementById('summary');
  var cartTotal = document.getElementById('cartTotal');
  var currency = (document.querySelector('.svc .price') || { textContent: '' }).textContent.replace(/[\d.,\s]/g, '') || '₼';
  var reqId = 0, reloadTimer = null;
  var showPrices = form.getAttribute('data-prices') !== '0';

  /* ---------- helpers ---------- */
  function checked(name) { return form.querySelector('input[name="' + name + '"]:checked'); }
  function unlock(name) { steps[name].classList.remove('is-locked'); }
  function lock(name) { steps[name].classList.add('is-locked'); steps[name].classList.remove('is-done'); }
  function done(name, yes) { steps[name].classList.toggle('is-done', !!yes); }
  function money(n) { return (Math.round(n * 100) / 100).toString().replace(/\.0+$/, '') + ' ' + currency; }
  function scrollTo(el) {
    var r = el.getBoundingClientRect();
    if (r.top > window.innerHeight * 0.7 || r.top < 0) {
      window.scrollTo({ top: window.scrollY + r.top - 16, behavior: 'smooth' });
    }
  }
  function getJSON(params) {
    var q = Object.keys(params).map(function (k) { return k + '=' + encodeURIComponent(params[k]); }).join('&');
    return fetch(api + '?' + q, { credentials: 'same-origin' }).then(function (r) { return r.json(); });
  }
  function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

  /* ---------- 1. Services (cart) ---------- */
  var cards = Array.prototype.slice.call(form.querySelectorAll('.svc'));

  function cart() {
    var items = [], count = 0, duration = 0, price = 0;
    cards.forEach(function (c) {
      var q = parseInt(c.querySelector('input').value, 10) || 0;
      if (!q) return;
      items.push({ id: c.getAttribute('data-id'), name: c.getAttribute('data-name'), qty: q,
                   price: parseFloat(c.getAttribute('data-price')), duration: parseInt(c.getAttribute('data-duration'), 10) });
      count += q;
      duration += q * parseInt(c.getAttribute('data-duration'), 10);
      price += q * parseFloat(c.getAttribute('data-price'));
    });
    return { items: items, count: count, duration: duration, price: price,
             param: items.map(function (i) { return i.id + ':' + i.qty; }).join(',') };
  }

  function setQty(card, q) {
    var c = cart();
    var cur = parseInt(card.querySelector('input').value, 10) || 0;
    q = Math.max(0, Math.min(q, cur + (MAX_TOTAL - c.count)));
    card.querySelector('input').value = q;
    card.querySelector('.step-n').textContent = Math.max(1, q);
    card.classList.toggle('is-checked', q > 0);
    card.setAttribute('aria-pressed', q > 0 ? 'true' : 'false');
    card.querySelector('.step-btn[data-d="1"]').disabled = q > 0 && cart().count >= MAX_TOTAL;
    cards.forEach(function (o) { o.querySelector('.step-btn[data-d="1"]').disabled = cart().count >= MAX_TOTAL; });
    onCart();
  }

  cards.forEach(function (card) {
    card.addEventListener('click', function (e) {
      var btn = e.target.closest('.step-btn');
      var q = parseInt(card.querySelector('input').value, 10) || 0;
      if (btn) { e.stopPropagation(); setQty(card, q + parseInt(btn.getAttribute('data-d'), 10)); return; }
      setQty(card, q ? 0 : 1);
    });
    card.addEventListener('keydown', function (e) {
      if ((e.key === 'Enter' || e.key === ' ') && e.target === card) { e.preventDefault(); card.click(); }
    });
  });

  function onCart() {
    var c = cart();
    if (!c.count) {
      cartTotal.hidden = true;
      done('service', false);
      lock('barber'); lock('time'); lock('contact');
      return;
    }
    cartTotal.hidden = false;
    cartTotal.innerHTML = '<span>' + c.count + ' people/services · about ' + c.duration + ' min</span>' + (showPrices ? '<strong>' + money(c.price) + '</strong>' : '');
    done('service', true);
    unlock('barber');

    // Show the barbers who offer all selected services
    var ids = c.items.map(function (i) { return i.id; });
    var visible = [];
    form.querySelectorAll('.opts-barbers .opt[data-services]').forEach(function (opt) {
      var own = opt.getAttribute('data-services').split(',');
      var ok = ids.every(function (id) { return own.indexOf(id) !== -1; });
      opt.hidden = !ok;
      var input = opt.querySelector('input');
      if (!ok && input.checked) input.checked = false;
      if (ok) visible.push(input);
    });
    var any = form.querySelector('input[name="barber"][value="0"]');
    if (any) any.closest('.opt').hidden = visible.length < 2;
    var none = steps.barber.querySelector('.no-barber');
    if (!visible.length) {
      if (!none) {
        none = document.createElement('p');
        none.className = 'muted no-barber';
        none.textContent = 'No barber offers all the selected services. Book them separately.';
        steps.barber.appendChild(none);
      }
    } else if (none) none.remove();
    if (visible.length === 1) visible[0].checked = true;
    syncChecked('barber');

    if (checked('barber')) {
      done('barber', true);
      clearTimeout(reloadTimer);
      reloadTimer = setTimeout(function () { unlock('time'); resetTime(); loadDays(); }, 250);
    } else {
      done('barber', false);
      lock('time'); lock('contact');
    }
  }

  function syncChecked(group) {
    form.querySelectorAll('input[name="' + group + '"]').forEach(function (i) {
      var box = i.closest('.opt, .slot');
      if (box) box.classList.toggle('is-checked', i.checked);
    });
  }

  /* ---------- 2. Barber ---------- */
  function onBarber() {
    if (!checked('barber')) return;
    syncChecked('barber');
    done('barber', true);
    unlock('time');
    resetTime();
    loadDays();
    scrollTo(steps.time);
  }

  function resetTime() {
    dateInput.value = '';
    slotsEl.innerHTML = '<p class="muted">Choose a day first.</p>';
    legend.hidden = true;
    daysEl.querySelectorAll('.day').forEach(function (d) { d.disabled = true; d.classList.remove('is-active'); });
    done('time', false);
    lock('contact');
  }

  /* ---------- 3. Days: arrows, availability bar ---------- */
  var arrows = document.querySelectorAll('.days-arrow');
  function updateArrows() {
    arrows[0].disabled = daysEl.scrollLeft <= 2;
    arrows[1].disabled = daysEl.scrollLeft + daysEl.clientWidth >= daysEl.scrollWidth - 2;
  }
  arrows.forEach(function (a) {
    a.addEventListener('click', function () {
      daysEl.scrollBy({ left: parseInt(a.getAttribute('data-dir'), 10) * daysEl.clientWidth * 0.8, behavior: 'smooth' });
    });
  });
  daysEl.addEventListener('scroll', function () { window.requestAnimationFrame(updateArrows); });
  window.addEventListener('resize', updateArrows);
  updateArrows();

  function loadDays() {
    var my = ++reqId;
    slotsEl.innerHTML = '<p class="muted">Loading…</p>';
    getJSON({ items: cart().param, barber: checked('barber').value }).then(function (res) {
      if (my !== reqId) return;
      var first = null;
      daysEl.querySelectorAll('.day').forEach(function (d) {
        var info = (res.days && res.days[d.getAttribute('data-date')]) || { free: 0, total: 0, status: 'off' };
        var busyPct = info.total ? Math.round((info.total - info.free) / info.total * 100) : 100;
        d.disabled = false;
        d.setAttribute('data-status', info.status);
        d.title = info.status === 'off' ? 'Day off' : (info.free ? info.free + ' free times' : 'No free times');
        d.querySelector('.day-load i').style.width = (info.status === 'open' ? busyPct : 0) + '%';
        d.querySelector('.day-tag').textContent = info.status === 'off' ? 'Day off' : (info.status === 'full' ? 'Full' : '');
        d.classList.toggle('is-off', info.status === 'off');
        d.classList.toggle('is-full', info.status === 'full');
        d.classList.toggle('is-busy', busyPct >= 70 && info.status === 'open');
        if (info.status === 'open' && !first) first = d;
      });
      if (first) selectDay(first, false);
      else slotsEl.innerHTML = '<p class="muted">No free times in the coming days. Choose another barber or give us a call.</p>';
    }).catch(function () {
      slotsEl.innerHTML = '<p class="muted">Connection error. Reload the page.</p>';
    });
  }

  function selectDay(btn, scroll) {
    daysEl.querySelectorAll('.day').forEach(function (d) { d.classList.toggle('is-active', d === btn); });
    if (scroll !== false) btn.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
    dateInput.value = btn.getAttribute('data-date');
    done('time', false);
    lock('contact');
    var st = btn.getAttribute('data-status');
    if (st === 'off' || st === 'full') {
      ++reqId;
      legend.hidden = true;
      slotsEl.innerHTML = st === 'off'
        ? '<div class="day-msg day-msg-off"><strong>Day off</strong><span>The shop (or your chosen barber) is closed this day. Choose another day.</span></div>'
        : '<div class="day-msg day-msg-full"><strong>No free times</strong><span>This day is fully booked. Choose another day or barber.</span></div>';
      return;
    }
    var my = ++reqId;
    slotsEl.innerHTML = '<p class="muted">Loading…</p>';
    getJSON({ items: cart().param, barber: checked('barber').value, date: dateInput.value }).then(function (res) {
      if (my !== reqId) return;
      renderSlots(res.slots || []);
    });
  }

  function renderSlots(list) {
    if (!list.some(function (s) { return s.free; })) {
      slotsEl.innerHTML = '<div class="day-msg day-msg-full"><strong>No free times</strong><span>This day is fully booked. Choose another day.</span></div>';
      legend.hidden = true;
      return;
    }
    var groups = [['Morning', []], ['Afternoon', []], ['Evening', []]];
    list.forEach(function (s) {
      var h = parseInt(s.t, 10);
      groups[h < 12 ? 0 : (h < 17 ? 1 : 2)][1].push(s);
    });
    var html = '';
    groups.forEach(function (g) {
      if (!g[1].length) return;
      var free = g[1].filter(function (s) { return s.free; }).length;
      html += '<div class="slot-group">' + g[0] + ' <span>' + free + ' free</span></div><div class="slot-grid">';
      g[1].forEach(function (s) {
        html += s.free
          ? '<label class="slot"><input type="radio" name="time" value="' + s.t + '">' + s.t + '</label>'
          : '<span class="slot is-busy" title="Taken" aria-disabled="true">' + s.t + '</span>';
      });
      html += '</div>';
    });
    slotsEl.innerHTML = html;
    legend.hidden = false;
  }

  /* ---------- 4. Details ---------- */
  function onTime() {
    syncChecked('time');
    done('time', true);
    unlock('contact');
    var c = cart(), b = checked('barber'), t = checked('time');
    var day = daysEl.querySelector('.day.is-active');
    var dayText = day ? day.querySelector('.day-n').textContent + ' ' + day.querySelector('.day-m').textContent + ' (' + day.querySelector('.day-w').textContent + ')' : dateInput.value;
    var html = '';
    c.items.forEach(function (i) {
      html += row(i.name, (i.qty > 1 ? i.qty + ' people' : '1 person') + (showPrices ? ' · ' + money(i.price * i.qty) : ''));
    });
    html += row('Barber', b.getAttribute('data-name'));
    html += row('Time', dayText + ', ' + t.value + ' · ' + c.duration + ' min');
    if (showPrices) html += row('Total', money(c.price));
    summary.innerHTML = html;
    scrollTo(steps.contact);
    var name = form.querySelector('input[name="name"]');
    if (!name.value) setTimeout(function () { name.focus({ preventScroll: true }); }, 300);
  }
  function row(k, v) { return '<div><span>' + esc(k) + '</span><span>' + esc(v) + '</span></div>'; }

  form.addEventListener('change', function (e) {
    if (e.target.name === 'barber') onBarber();
    else if (e.target.name === 'time') onTime();
  });
  daysEl.addEventListener('click', function (e) {
    var btn = e.target.closest('.day');
    if (btn && !btn.disabled) selectDay(btn);
  });

  form.addEventListener('submit', function (e) {
    var name = form.querySelector('input[name="name"]');
    var phone = form.querySelector('input[name="phone"]');
    var digits = phone.value.replace(/\D/g, '');
    var err = '';
    if (!cart().count) err = 'Choose a service.';
    else if (!checked('time')) err = 'Choose a time.';
    else if (name.value.trim().length < 2) { err = 'Enter your name.'; name.focus(); }
    else if (digits.length < 9) { err = 'Enter a valid phone number.'; phone.focus(); }
    if (err) { e.preventDefault(); UI.alert(err, { title: 'Details incomplete', icon: 'warn' }); return; }
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    btn.textContent = 'Sending…';
  });

  // If we came back with an error, restore the previous choice; if there is only one service, select it
  if (cart().count) onCart();
  else if (cards.length === 1) setQty(cards[0], 1);
})();
