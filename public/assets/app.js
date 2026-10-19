/* Small progressive-enhancement helpers. The app works without JavaScript except confirm dialogs, which fall back to native confirm(). */
(function () {
  var body = document.body;

  // Mobile navigation
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-nav-toggle]')) { body.classList.toggle('nav-open'); }
    else if (e.target.closest('.overlay')) { body.classList.remove('nav-open'); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { body.classList.remove('nav-open'); } });

  // Confirm dialogs for destructive / irreversible actions: <form data-confirm="Message" data-confirm-label="Delete">
  var dlg = document.getElementById('confirm-dialog');
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var msg = form.getAttribute('data-confirm');
    if (!msg || form.dataset.confirmed === '1') { return; }
    e.preventDefault();
    if (!dlg || typeof dlg.showModal !== 'function') { if (window.confirm(msg)) { form.dataset.confirmed = '1'; form.submit(); } return; }
    dlg.querySelector('[data-confirm-message]').textContent = msg;
    var ok = dlg.querySelector('[data-confirm-ok]');
    ok.textContent = form.getAttribute('data-confirm-label') || 'Confirm';
    dlg.returnValue = '';
    dlg.showModal();
    dlg.addEventListener('close', function once() {
      dlg.removeEventListener('close', once);
      if (dlg.returnValue === 'ok') { form.dataset.confirmed = '1'; form.submit(); }
    });
  });

  // Loading state on submit (prevents double submission)
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) { return; }
    var btn = e.target.querySelector('button[type=submit]:not([data-no-loading])');
    if (btn) { setTimeout(function () { btn.classList.add('is-loading'); btn.setAttribute('aria-busy', 'true'); btn.disabled = true; }, 0); }
  });
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) { document.querySelectorAll('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); b.disabled = false; }); }
  });

  // Tabs (ARIA) with hash support
  document.querySelectorAll('[data-tabs]').forEach(function (root) {
    var tabs = root.querySelectorAll('[role=tab]');
    function select(id, focus) {
      tabs.forEach(function (t) {
        var on = t.getAttribute('aria-controls') === id;
        t.setAttribute('aria-selected', on ? 'true' : 'false'); t.tabIndex = on ? 0 : -1;
        var panel = document.getElementById(t.getAttribute('aria-controls')); if (panel) { panel.hidden = !on; }
        if (on && focus) { t.focus(); }
      });
    }
    tabs.forEach(function (t, i) {
      t.addEventListener('click', function () { select(t.getAttribute('aria-controls')); history.replaceState(null, '', '#' + t.getAttribute('aria-controls')); });
      t.addEventListener('keydown', function (e) {
        var n = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : null;
        if (n !== null) { n = (n + tabs.length) % tabs.length; select(tabs[n].getAttribute('aria-controls'), true); e.preventDefault(); }
      });
    });
    var hash = location.hash.replace('#', '');
    if (hash && root.querySelector('[aria-controls="' + hash + '"]')) { select(hash); }
  });

  // Dialog open/close buttons; dialogs flagged data-autoopen reopen after a failed validation
  document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-dialog-open]');
    if (open) { var d = document.getElementById(open.getAttribute('data-dialog-open')); if (d && d.showModal) { d.showModal(); var f = d.querySelector('input:not([type=hidden]),select,textarea'); if (f) { f.focus(); } } }
    var close = e.target.closest('[data-dialog-close]');
    if (close) { var dd = close.closest('dialog'); if (dd) { dd.close(); } }
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('modal') && e.target.id !== 'confirm-dialog') { e.target.close(); }
  });
  document.querySelectorAll('dialog[data-autoopen]').forEach(function (d) {
    var tab = d.closest('[role=tabpanel]'); if (tab) { var t = document.querySelector('[aria-controls="' + tab.id + '"]'); if (t) { t.click(); } }
    if (d.showModal) { d.showModal(); }
  });

  // Filter forms: auto-submit selects
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

  // Toggle visibility of dependent fields: data-show-when="#selector=value"
  document.querySelectorAll('[data-show-when]').forEach(function (el) {
    var parts = el.getAttribute('data-show-when').split('='); var src = document.querySelector(parts[0]);
    if (!src) { return; }
    function update() { var vals = parts[1].split('|'); el.hidden = vals.indexOf(src.value) === -1; }
    src.addEventListener('change', update); update();
  });

  // Arm <select data-arm-for="#class-select">: only show arms of the chosen class
  document.querySelectorAll('select[data-arm-for]').forEach(function (arm) {
    var cls = document.querySelector(arm.getAttribute('data-arm-for'));
    if (!cls) { return; }
    function update() {
      var chosen = cls.value;
      Array.prototype.forEach.call(arm.options, function (o) {
        var c = o.getAttribute('data-class');
        var show = !c || !chosen || c === chosen;
        o.hidden = !show; o.disabled = !show;
      });
      if (arm.selectedOptions[0] && arm.selectedOptions[0].disabled) { arm.value = ''; }
    }
    cls.addEventListener('change', update); update();
  });

  // Guardian type-ahead: <div data-guardian-search data-url="..."> with a search input, a hidden id input, .results and .chosen
  document.querySelectorAll('[data-guardian-search]').forEach(function (box) {
    var input = box.querySelector('input[type=search]'), hidden = box.querySelector('input[type=hidden]');
    var results = box.querySelector('.results'), chosen = box.querySelector('.chosen'), timer;
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    input.addEventListener('input', function () {
      clearTimeout(timer); hidden.value = ''; chosen.textContent = '';
      var q = input.value.trim();
      if (q.length < 2) { results.innerHTML = ''; return; }
      timer = setTimeout(function () {
        fetch(box.getAttribute('data-url') + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : []; })
          .then(function (list) {
            if (!list.length) { results.innerHTML = '<div class="small muted" style="padding:8px">No guardian found. Choose “Create a new guardian” above.</div>'; return; }
            results.innerHTML = list.map(function (g) {
              return '<button type="button" class="result" data-id="' + g.id + '" data-name="' + esc(g.name) + '"><strong>' + esc(g.name) + '</strong><span class="small muted"> ' + esc(g.phone || g.email || '') + ' · ' + g.students + ' student' + (g.students === 1 ? '' : 's') + '</span></button>';
            }).join('');
          });
      }, 250);
    });
    results.addEventListener('click', function (e) {
      var b = e.target.closest('.result'); if (!b) { return; }
      hidden.value = b.getAttribute('data-id'); input.value = b.getAttribute('data-name');
      chosen.innerHTML = '<span class="badge badge-ok">Selected</span>'; results.innerHTML = '';
    });
  });
})();
