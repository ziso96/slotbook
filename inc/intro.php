<?php
/*
 * Intro animation (every time the home page opens / reloads):
 *   1. Scissors are "drawn"in a gold line on a dark background, with the shop name below.
 *   2. The scissors open and "cut" : fine hair falls from the cut point and the gold cut line stretches across the screen.
 *   3. The screen splits in two along the cut line (like a curtain) and the site appears behind it.
 * A click, tap or Esc skips it at once.
 */
?>
<div class="intro-ov" id="intro" aria-hidden="true">
  <div class="in-panel in-top"></div>
  <div class="in-panel in-bottom"></div>

  <div class="in-stage">
    <svg class="in-scissors" viewBox="0 0 220 120" fill="none">
      <defs>
        <linearGradient id="inGold" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#f3dfae"/>
          <stop offset=".5" stop-color="#c9a45c"/>
          <stop offset="1" stop-color="#9c7a36"/>
        </linearGradient>
        <linearGradient id="inSteel" x1="0" y1="0" x2="1" y2="0">
          <stop offset="0" stop-color="#c9a45c" stop-opacity=".05"/>
          <stop offset="1" stop-color="#f3dfae" stop-opacity=".28"/>
        </linearGradient>
      </defs>
      <!-- top part: ring + blade -->
      <g class="in-arm in-arm-a">
        <ellipse class="in-draw" pathLength="1" cx="42" cy="34" rx="24" ry="15" transform="rotate(-14 42 34)" stroke="url(#inGold)" stroke-width="2.4"/>
        <path class="in-draw" pathLength="1" d="M63 41 Q80 50 96 58" stroke="url(#inGold)" stroke-width="2.4" stroke-linecap="round"/>
        <path class="in-draw in-blade" pathLength="1" d="M90 55 C130 50 172 52 208 60 C172 61 130 63 96 64 Z" stroke="url(#inGold)" stroke-width="1.8" stroke-linejoin="round" fill="url(#inSteel)"/>
      </g>
      <!-- bottom part -->
      <g class="in-arm in-arm-b">
        <ellipse class="in-draw" pathLength="1" cx="42" cy="86" rx="24" ry="15" transform="rotate(14 42 86)" stroke="url(#inGold)" stroke-width="2.4"/>
        <path class="in-draw" pathLength="1" d="M63 79 Q80 70 96 62" stroke="url(#inGold)" stroke-width="2.4" stroke-linecap="round"/>
        <path class="in-draw in-blade" pathLength="1" d="M90 65 C130 70 172 68 208 60 C172 59 130 57 96 56 Z" stroke="url(#inGold)" stroke-width="1.8" stroke-linejoin="round" fill="url(#inSteel)"/>
      </g>
      <circle class="in-pivot" cx="96" cy="60" r="3.6" fill="url(#inGold)"/>
    </svg>

    <div class="in-title">
      <span class="in-name"><?= e(setting('shop_name')) ?></span>
      <span class="in-sub">Online booking</span>
    </div>
  </div>

  <div class="in-cut"></div>
  <svg class="in-hairs" viewBox="0 0 100 100" preserveAspectRatio="none"></svg>

  <button type="button" class="in-skip">Skip</button>

  <script>
    (function () {
      var el = document.getElementById('intro');
      var root = document.documentElement;
      try { history.scrollRestoration = 'manual'; } catch (e) {}
      window.scrollTo(0, 0);
      root.classList.add('intro-on');

      // Fine hair falling from the cut point (a little different each time)
      var hairs = el.querySelector('.in-hairs');
      var NS = 'http://www.w3.org/2000/svg';
      for (var i = 0; i < 26; i++) {
        var p = document.createElementNS(NS, 'path');
        var len = 1.6 + Math.random() * 2.2, bend = (Math.random() - .5) * 1.1;
        p.setAttribute('d', 'M0 0 q' + bend + ' ' + (len / 2) + ' ' + (bend / 3) + ' ' + len);
        p.setAttribute('class', 'in-hair');
        var dx = (Math.random() - .5) * 26, rot = (Math.random() - .5) * 220;
        p.style.cssText =
          '--x:' + (50 + (Math.random() - .35) * 14) + ';' +
          '--dx:' + dx + ';--rot:' + rot + 'deg;' +
          '--d:' + (1.42 + Math.random() * .35) + 's;' +
          '--t:' + (1.1 + Math.random() * .7) + 's;' +
          'stroke-width:' + (.7 + Math.random() * .9).toFixed(2) + 'px;' +
          'opacity:0';
        hairs.appendChild(p);
      }

      var done = false;
      function finish() {
        if (done) return;
        done = true;
        root.classList.remove('intro-on', 'intro-reveal');
        el.remove();
      }
      function skip() {
        el.classList.add('in-fast');
        root.classList.add('intro-reveal');
        setTimeout(finish, 650);
      }
      // Tie the timing to the CSS animation itself (so the curtain never stops halfway if CSS or the font loads late)
      var bottom = el.querySelector('.in-bottom');
      bottom.addEventListener('animationstart', function (e) { if (e.animationName === 'in-open-bottom') root.classList.add('intro-reveal'); });
      bottom.addEventListener('animationend', function (e) { if (e.animationName === 'in-open-bottom') finish(); });
      setTimeout(function () { root.classList.add('intro-reveal'); setTimeout(finish, 1200); }, 6000); // ehtiyat
      el.addEventListener('click', skip);
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape' || e.key === 'Enter' || e.key === ' ') skip(); }, { once: true });
    })();
  </script>
</div>
