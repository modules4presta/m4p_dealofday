/*
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */
(function () {
  'use strict';

  function label(product) {
    return product.name + (product.reference ? ' (' + product.reference + ')' : '');
  }

  function initPicker(root) {
    var data = root.dataset;
    var value = root.querySelector('[data-m4p-dod-picker-value]');
    var list = root.querySelector('[data-m4p-dod-picker-list]');
    var search = root.querySelector('[data-m4p-dod-picker-search]');
    var results = root.querySelector('[data-m4p-dod-picker-results]');
    var products = [];
    var timer = null;
    var request = 0;

    try { products = JSON.parse(data.products || '[]'); } catch (e) { products = []; }

    function button(text, action, index) {
      var el = document.createElement('button');
      el.type = 'button';
      el.className = 'btn btn-default btn-sm';
      el.textContent = text;
      el.dataset.action = action;
      el.dataset.index = String(index);
      return el;
    }

    function render() {
      value.value = products.map(function (p) { return p.id; }).join(',');
      list.textContent = '';
      products.forEach(function (product, index) {
        var item = document.createElement('li');
        var row = document.createElement('div');
        var name = document.createElement('span');
        row.className = 'm4p-dod-picker__item';
        name.className = 'm4p-dod-picker__name';
        name.textContent = product.name + ' ';
        if (product.reference) {
          var ref = document.createElement('span');
          ref.className = 'm4p-dod-picker__ref';
          ref.textContent = product.reference;
          name.appendChild(ref);
        }
        row.appendChild(name);
        if (index > 0) { row.appendChild(button(data.labelUp, 'up', index)); }
        if (index < products.length - 1) { row.appendChild(button(data.labelDown, 'down', index)); }
        row.appendChild(button(data.labelRemove, 'remove', index));
        item.appendChild(row);
        list.appendChild(item);
      });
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
        var none = document.createElement('p');
        none.textContent = data.labelNone;
        results.appendChild(none);
      }
      found.forEach(function (product) {
        var item = document.createElement('li');
        var choose = document.createElement('button');
        choose.type = 'button';
        choose.textContent = label(product);
        choose.addEventListener('click', function () {
          products.push(product);
          render();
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
      if (target.dataset.action === 'remove') {
        products.splice(index, 1);
      } else {
        var to = target.dataset.action === 'up' ? index - 1 : index + 1;
        products.splice(to, 0, products.splice(index, 1)[0]);
      }
      render();
    });
    search.addEventListener('input', function () {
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
    render();
  }

  function initSource() {
    var source = document.querySelector('select.js-m4p-dod-source');
    if (!source) { return; }
    var groups = {
      category: document.querySelector('.js-m4p-dod-source-category'),
      products: document.querySelector('.js-m4p-dod-source-products')
    };
    function toggle() {
      Object.keys(groups).forEach(function (key) {
        if (groups[key]) { groups[key].style.display = source.value === key ? '' : 'none'; }
      });
    }
    source.addEventListener('change', toggle);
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
