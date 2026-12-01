(function () {
  'use strict';
  document.querySelectorAll('form[data-nutaan-recovery]').forEach(function (form) {
    function save(stop) {
      var button = form.querySelector('button'), status = form.querySelector('[data-nutaan-recovery-status]');
      if (button.disabled) return; button.disabled = true;status.textContent = 'Saving your checkout…';
      var data = new FormData(form);if(stop)data.set('stop','yes');
      fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (r) { return r.json(); }).then(function (data) { status.textContent = data.data && data.data.message || 'Checkout could not be saved. Please refresh and retry.'; })
        .catch(function () { status.textContent = 'Connection unavailable. Please refresh before trying again.'; })
        .finally(function () { button.disabled = false; });
    }
    form.addEventListener('submit', function(event){event.preventDefault();save(false);});
    form.querySelector('[data-nutaan-recovery-stop]').addEventListener('click',function(){save(true);});
  });
})();
