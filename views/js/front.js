/*
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */
(function () {
  'use strict';

  function pad(n) { return String(n).padStart(2, '0'); }

  var DAY = 86400;

  // The card is open from the next-deal hour to the cut-off. Times are counted from the seconds the server
  // rendered, so the visitor's clock and time zone do not matter.
  function startDeal(card) {
    var time = card.querySelector('.m4p-deal__clock time');
    var label = card.querySelector('[data-m4p-deal-label]');
    var kicker = card.querySelector('[data-m4p-deal-kicker]');
    if (!time) { return; }
    var data = card.dataset;
    var openLength = parseInt(data.openLength, 10) || 0;
    var state = data.state;
    var deadline = Date.now() + (parseInt(state === 'open' ? data.toClose : data.toOpen, 10) || 0) * 1000;

    function setState(next, seconds) {
      state = next;
      card.dataset.state = next;
      deadline = Date.now() + seconds * 1000;
      card.querySelectorAll('[data-m4p-deal-open]').forEach(function (el) { el.hidden = next !== 'open'; });
      card.querySelectorAll('[data-m4p-deal-closed]').forEach(function (el) { el.hidden = next === 'open'; });
      if (kicker) { kicker.textContent = next === 'open' ? data.kickerOpen : data.kickerTomorrow; }
      if (next === 'open') {
        if (label) { label.textContent = data.openLabel; }
        return;
      }
      time.textContent = data.closedText;
      time.removeAttribute('datetime');
      if (label) { label.textContent = ''; }
    }

    function close() {
      setState('closed', DAY - openLength);
    }

    function tick() {
      var s = Math.max(0, Math.round((deadline - Date.now()) / 1000));
      if (s === 0) {
        if (state === 'open' && 'refresh' in data) {
          window.clearInterval(timer);
          reload(card, function () {
            close();
            timer = window.setInterval(tick, 1000);
          });
        } else if (state === 'open') {
          close();
        } else {
          setState('open', openLength);
          tick();
        }
        return;
      }
      if (state !== 'open') { return; }
      var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
      time.textContent = pad(h) + ':' + pad(m) + ':' + pad(sec);
      time.setAttribute('datetime', 'PT' + h + 'H' + m + 'M' + sec + 'S');
    }
    var timer = window.setInterval(tick, 1000);
  }

  // At the cut-off the list moves on to tomorrow's product, so the section is fetched again.
  function reload(card, fallback) {
    var section = card.closest('.m4p-deal');
    fetch(window.location.href, { credentials: 'same-origin' })
      .then(function (response) { return response.ok ? response.text() : Promise.reject(); })
      .then(function (html) {
        var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('.m4p-deal');
        if (!section || !fresh) { return Promise.reject(); }
        section.replaceWith(fresh);
        init(fresh);
      })
      .catch(fallback);
  }

  function bindQty(box) {
    var input = box.querySelector('input');
    box.addEventListener('click', function (event) {
      var button = event.target.closest('[data-step]');
      if (!button || !input) { return; }
      var min = parseInt(input.getAttribute('min'), 10) || 1;
      var value = (parseInt(input.value, 10) || min) + parseInt(button.getAttribute('data-step'), 10);
      input.value = String(Math.max(min, value));
    });
  }

  function init(root) {
    var scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('[data-m4p-deal]').forEach(startDeal);
    scope.querySelectorAll('[data-m4p-deal-qty]').forEach(bindQty);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
