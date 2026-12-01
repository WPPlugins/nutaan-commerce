/* Public configuration only. No REST keys or plugin status token enter the browser. */
(function () {
  'use strict';
  var tag = document.currentScript;
  if (!tag || document.querySelector('script[data-nutaan-woo-loader]')) return;
  var store = tag.getAttribute('data-store'), instance = tag.getAttribute('data-instance'), site = tag.getAttribute('data-site');
  if (!/^[a-z0-9][a-z0-9-]{1,48}$/.test(store || '') || !/^[a-f0-9-]{36}$/i.test(instance || '')) return;
  var abort = new AbortController(), timer = setTimeout(function () { abort.abort(); }, 8000);
  fetch('https://nutaan.com/api/commerce/woocommerce/plugin/widget?site=' + encodeURIComponent(site) + '&instance=' + encodeURIComponent(instance), { credentials: 'omit', redirect: 'error', signal: abort.signal })
    .then(function (r) { if (!r.ok) throw new Error('Unavailable'); return r.json(); })
    .then(function (config) {
      if (!config.enabled || config.store !== store || document.getElementById('nutaan-commerce-' + store) || document.querySelector('script[data-nutaan-woo-loader]')) return;
      var loader = document.createElement('script'); loader.src = 'https://nutaan.com/commerce/v1/loader.js';
      loader.defer = true; loader.setAttribute('data-store', store); loader.setAttribute('data-nutaan-woo-loader', 'true');
      document.body.appendChild(loader);
    })
    .catch(function () { /* Storefront remains usable if Nutaan is unavailable or disconnected. */ })
    .finally(function () { clearTimeout(timer); });
})();
