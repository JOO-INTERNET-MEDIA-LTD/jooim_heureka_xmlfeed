(function (w, d) {
  'use strict';
  if (w.JooboxHeurekaAdmin) { w.JooboxHeurekaAdmin.init(); return; }
  var bound = new WeakSet();
  function init() {
    if (d.readyState === 'loading') return;
    d.querySelectorAll('[data-jh-settings]').forEach(function (root) {
      if (bound.has(root)) return;
      bound.add(root);
      root.dataset.jhBound = '1';
      var tabs = Array.from(root.querySelectorAll('[data-jh-tab]'));
      var panels = Array.from(root.querySelectorAll('[data-jh-panel]'));
      function activate(name, focus) {
        tabs.forEach(function (tab) {
          var selected = tab.dataset.jhTab === name;
          tab.setAttribute('aria-selected', String(selected)); tab.tabIndex = selected ? 0 : -1;
          if (selected && focus) tab.focus();
        });
        panels.forEach(function (panel) { panel.hidden = panel.dataset.jhPanel !== name; });
        root.querySelectorAll('input[name="active_tab"]').forEach(function (field) { field.value = name; });
      }
      tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function (event) { event.preventDefault(); activate(tab.dataset.jhTab, false); });
        tab.addEventListener('keydown', function (event) {
          var next = index;
          if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
          else if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
          else if (event.key === 'Home') next = 0;
          else if (event.key === 'End') next = tabs.length - 1;
          else return;
          event.preventDefault(); activate(tabs[next].dataset.jhTab, true);
        });
      });
      function updateMarkets() {
        ['sk','cz'].forEach(function (market) {
          var enabled = root.querySelector('input[type="checkbox"][name="'+market.toUpperCase()+'_ENABLED"]').checked;
          root.querySelectorAll('[data-jh-market="'+market+'"]').forEach(function (block) { block.hidden = !enabled; });
        });
        var sk = root.querySelector('input[type="checkbox"][name="SK_ENABLED"]').checked;
        var cz = root.querySelector('input[type="checkbox"][name="CZ_ENABLED"]').checked;
        root.querySelector('[data-jh-legacy]').hidden = !(sk && cz);
        if (sk !== cz) root.querySelector('[name="LEGACY_MARKET"]').value = sk ? 'sk' : 'cz';
      }
      root.querySelectorAll('input[type="checkbox"][name$="_ENABLED"]').forEach(function (field) { field.addEventListener('change', updateMarkets); });
      updateMarkets();
      var contentField = root.querySelector('[name="content_field"]');
      if (contentField) {
        var shortValue = root.querySelector('[data-content-short]'), longValue = root.querySelector('[data-content-long]');
        function valueType() {
          var long = contentField.value === 'description', source = shortValue.disabled ? longValue : shortValue;
          var target = long ? longValue : shortValue;
          target.value = source.value;
          shortValue.hidden = shortValue.disabled = long;
          longValue.hidden = longValue.disabled = !long;
          root.querySelector('[data-content-value-label]').htmlFor = target.id;
        }
        contentField.addEventListener('change', valueType);valueType();
      }
      var firstInvalid = null;
      root.addEventListener('invalid', function (event) {
        if (firstInvalid) return;
        var panel = event.target.closest('[data-jh-panel]');
        if (panel) {
          firstInvalid = event.target; activate(panel.dataset.jhPanel, false);
          w.setTimeout(function () { firstInvalid = null; }, 0);
        }
      }, true);
      activate(tabs.some(function (tab) { return tab.dataset.jhTab === root.dataset.activeTab; }) ? root.dataset.activeTab : 'general', false);
      root.querySelectorAll('[data-jh-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
          var field = root.querySelector('#'+button.dataset.jhCopy), status = button.closest('.jh-public-url, [data-jh-panel]').querySelector('[data-jh-copy-status]');
          if (!field || !status) return;
          if (navigator.clipboard && w.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(function () { status.textContent = button.dataset.success; }, function () { status.textContent = button.dataset.error; });
          } else { field.focus(); field.select(); var copied = false; try { copied = d.execCommand('copy'); } catch (e) {} status.textContent = copied ? button.dataset.success : button.dataset.error; }
        });
      });
    });
  }
  w.JooboxHeurekaAdmin = {init:init};
  d.addEventListener('DOMContentLoaded', init);
  if (w.MutationObserver) {
    var pending = false;
    new w.MutationObserver(function () {
      if (pending) return;
      pending = true;
      var flush = function () { pending = false; init(); };
      if (w.requestAnimationFrame) w.requestAnimationFrame(flush); else w.setTimeout(flush, 0);
    }).observe(d.documentElement, {childList:true, subtree:true});
  }
  init();
})(window, document);
