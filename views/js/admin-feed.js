(function () {
  'use strict';
  document.querySelectorAll('[data-jh-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
      var field = document.getElementById('jh-cron-url');
      var status = document.querySelector('[data-jh-copy-status]');
      if (!field || !status) return;
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(field.value).then(function () { status.textContent = button.dataset.success; }, function () { status.textContent = button.dataset.error; });
      } else { field.focus(); field.select(); status.textContent = button.dataset.error; }
    });
  });
})();
