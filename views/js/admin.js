/*
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */
/**
 * Product pickers and the fields of the chosen source of other promotions. A picker keeps the chosen ids in a
 * field the settings page tracks, so adding, moving and removing count as changes and Discard puts the list back.
 */
(function () {
  'use strict';

  var SVG = 'http://www.w3.org/2000/svg';

  function icon(name, extra) {
    var svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('class', 'm4p-icon' + (extra ? ' ' + extra : ''));
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    var use = document.createElementNS(SVG, 'use');
    use.setAttribute('href', '#m4pi-' + name);
    svg.appendChild(use);
    return svg;
  }

  function initPicker(root) {
    var data = root.dataset;
    var value = root.querySelector('[data-m4p-dod-picker-value]');
    var list = root.querySelector('[data-m4p-dod-picker-list]');
    var search = root.querySelector('[data-m4p-dod-picker-search]');
    var results = root.querySelector('[data-m4p-dod-picker-results]');
    var known = {};
    var products = [];
    var timer = null;
    var request = 0;

    try { JSON.parse(data.products || '[]').forEach(function (p) { known[p.id] = p; }); } catch (e) { known = {}; }

    function fromValue() {
      products = value.value.split(',').filter(Boolean).map(function (id) { return known[id]; }).filter(Boolean);
    }

    function button(label, action, index, iconName, extra) {
      var el = document.createElement('button');
      el.type = 'button';
      el.className = 'm4p-btn m4p-btn--sm m4p-btn--icon' + (action === 'remove' ? ' m4p-btn--danger' : '');
      el.setAttribute('aria-label', label);
      el.title = label;
      el.dataset.action = action;
      el.dataset.index = String(index);
      el.appendChild(icon(iconName, extra));
      return el;
    }

    function render() {
      list.textContent = '';
      if (!products.length) {
        var empty = document.createElement('li');
        empty.className = 'm4p-dod-picker__empty';
        empty.textContent = data.labelEmpty;
        list.appendChild(empty);
      }
      products.forEach(function (product, index) {
        var item = document.createElement('li');
        item.className = 'm4p-dod-picker__item';
        var number = document.createElement('span');
        number.className = 'm4p-dod-picker__number';
        number.textContent = String(index + 1);
        var name = document.createElement('span');
        name.className = 'm4p-dod-picker__name';
        name.textContent = product.name;
        if (product.reference) {
          var ref = document.createElement('span');
          ref.className = 'm4p-dod-picker__ref';
          ref.textContent = product.reference;
          name.appendChild(ref);
        }
        var actions = document.createElement('span');
        actions.className = 'm4p-dod-picker__actions';
        var up = button(data.labelUp, 'up', index, 'chevron-down', 'm4p-dod-picker__up');
        var down = button(data.labelDown, 'down', index, 'chevron-down');
        up.disabled = index === 0;
        down.disabled = index === products.length - 1;
        actions.appendChild(up);
        actions.appendChild(down);
        actions.appendChild(button(data.labelRemove, 'remove', index, 'x'));
        item.appendChild(number);
        item.appendChild(name);
        item.appendChild(actions);
        list.appendChild(item);
      });
    }

    function changed() {
      value.value = products.map(function (p) { return p.id; }).join(',');
      value.dispatchEvent(new Event('input', { bubbles: true }));
      render();
    }

    function closeResults() {
      results.hidden = true;
      results.textContent = '';
    }

    function showResults(found) {
      results.textContent = '';
      var chosen = products.map(function (p) { return p.id; });
      found = found.filter(function (p) { return chosen.indexOf(p.id) === -1; });
      if (!found.length) {
        var none = document.createElement('li');
        none.className = 'm4p-dod-picker__none';
        none.textContent = data.labelNone;
        results.appendChild(none);
      }
      found.forEach(function (product) {
        var item = document.createElement('li');
        var choose = document.createElement('button');
        choose.type = 'button';
        choose.textContent = product.name;
        if (product.reference) {
          var ref = document.createElement('span');
          ref.className = 'm4p-dod-picker__ref';
          ref.textContent = product.reference;
          choose.appendChild(ref);
        }
        choose.addEventListener('click', function () {
          known[product.id] = product;
          products.push(product);
          changed();
          closeResults();
          search.value = '';
          search.focus();
        });
        item.appendChild(choose);
        results.appendChild(item);
      });
      results.hidden = false;
    }

    function find() {
      var query = search.value.trim();
      if (query.length < 2) { closeResults(); return; }
      var current = ++request;
      var url = data.searchUrl + (data.searchUrl.indexOf('?') === -1 ? '?' : '&') + 'action=searchProducts&q=' + encodeURIComponent(query);
      fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (response) { return response.ok ? response.json() : []; })
        .then(function (found) { if (current === request) { showResults(Array.isArray(found) ? found : []); } })
        .catch(function () { if (current === request) { showResults([]); } });
    }

    list.addEventListener('click', function (event) {
      var target = event.target.closest('[data-action]');
      if (!target) { return; }
      var index = parseInt(target.dataset.index, 10);
      var action = target.dataset.action;
      if (action === 'remove') {
        products.splice(index, 1);
      } else {
        var to = action === 'up' ? index - 1 : index + 1;
        products.splice(to, 0, products.splice(index, 1)[0]);
      }
      changed();
      var row = list.children[action === 'remove' ? Math.min(index, products.length - 1) : (action === 'up' ? index - 1 : index + 1)];
      var focus = row && row.querySelector('[data-action="' + action + '"]:not(:disabled), [data-action="remove"]');
      (focus || search).focus();
    });
    search.addEventListener('input', function (event) {
      event.stopPropagation();
      window.clearTimeout(timer);
      timer = window.setTimeout(find, 250);
    });
    search.addEventListener('keydown', function (event) {
      if (event.key === 'Enter') { event.preventDefault(); }
      if (event.key === 'Escape') { closeResults(); }
    });
    document.addEventListener('click', function (event) {
      if (!root.contains(event.target)) { closeResults(); }
    });

    var admin = root.closest('.m4p-admin');
    var discard = admin && admin.querySelector('[data-m4p-discard]');
    if (discard) {
      discard.addEventListener('click', function () { window.setTimeout(function () { fromValue(); render(); }, 0); });
    }
    fromValue();
    render();
  }

  function initSource() {
    var source = document.querySelector('select[name="M4P_DOD_SOURCE"]');
    if (!source) { return; }
    var category = document.querySelector('select[name="M4P_DOD_SOURCE_CATEGORY"]');
    var picker = document.querySelector('[data-m4p-dod-picker] [name="M4P_DOD_SOURCE_PRODUCTS"]');
    var groups = {
      category: category && category.closest('.m4p-field'),
      products: picker && picker.closest('.m4p-field')
    };
    function toggle() {
      Object.keys(groups).forEach(function (key) {
        if (groups[key]) { groups[key].hidden = source.value !== key; }
      });
    }
    source.addEventListener('change', toggle);
    var admin = source.closest('.m4p-admin');
    var discard = admin && admin.querySelector('[data-m4p-discard]');
    if (discard) {
      discard.addEventListener('click', function () { window.setTimeout(toggle, 0); });
    }
    toggle();
  }

  function init() {
    document.querySelectorAll('[data-m4p-dod-picker]').forEach(initPicker);
    initSource();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
