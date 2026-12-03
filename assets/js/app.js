// App-wide UI glue: toast auto-dismiss, confirm modal wiring, sidebar toggle.

(function () {
  // --- Toast auto-dismiss after 3s ---
  function initToast() {
    var toast = document.querySelector('.toast-host .toast-card');
    if (!toast) return;
    setTimeout(function () {
      toast.classList.add('toast-leaving');
      setTimeout(function () {
        var host = document.querySelector('.toast-host');
        if (host) host.remove();
      }, 220);
    }, 3000);
  }

  // --- Confirm modal: any element with [data-confirm] opens the shared modal ---
  function initConfirm() {
    var modal = document.getElementById('confirmModal');
    if (!modal) return;
    var okBtn = modal.querySelector('#confirmModalOk');
    var body  = modal.querySelector('#confirmModalBody');
    var pendingForm = null;
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
      el.addEventListener('click', function (ev) {
        ev.preventDefault();
        body.textContent = el.getAttribute('data-confirm') || 'Are you sure?';
        pendingForm = document.querySelector(el.getAttribute('data-confirm-form'));
        if (window.jQuery) jQuery(modal).modal('show');
      });
    });
    okBtn.addEventListener('click', function () {
      if (window.jQuery) jQuery(modal).modal('hide');
      if (pendingForm) pendingForm.submit();
    });
  }

  // --- Sidebar toggle ---
  // On desktop (>= 901px): toggles the 'sidebar-collapsed' class to hide the sidebar.
  // On mobile (<= 900px):  toggles the 'sidebar-open' class to slide the sidebar in over content.
  function initSidebarToggle() {
    var btn      = document.querySelector('.nav-menu-btn');
    var backdrop = document.getElementById('sidebarBackdrop');
    if (!btn) return;
    function isMobile() { return window.innerWidth <= 900; }

    btn.addEventListener('click', function () {
      if (isMobile()) {
        document.body.classList.toggle('sidebar-open');
      } else {
        document.body.classList.toggle('sidebar-collapsed');
      }
    });

    // Close the mobile sidebar when tapping the backdrop or a nav link
    if (backdrop) backdrop.addEventListener('click', function () {
      document.body.classList.remove('sidebar-open');
    });
    document.querySelectorAll('.sidebar-nav a.nav-item').forEach(function (a) {
      a.addEventListener('click', function () {
        if (isMobile()) document.body.classList.remove('sidebar-open');
      });
    });

    // Resize handler: leave mobile state cleanly when the viewport grows
    window.addEventListener('resize', function () {
      if (!isMobile()) document.body.classList.remove('sidebar-open');
    });
  }

  // --- Auto-logout (Phase 11) ---
  function initAutoLogout() {
    var mins = parseInt(document.body.getAttribute('data-auto-logout-min') || '0', 10);
    if (!mins || mins < 1) return;
    var ms = mins * 60 * 1000;
    var warnMs = Math.max(30000, Math.min(60000, ms / 4));
    var timer, warnTimer, warned = false;
    function reset() {
      clearTimeout(timer); clearTimeout(warnTimer); warned = false;
      warnTimer = setTimeout(function () {
        warned = true;
        console.log('[auto-logout] ' + Math.round(warnMs / 1000) + 's until logout');
      }, ms - warnMs);
      timer = setTimeout(function () {
        // Trigger logout by submitting the global form-logout
        var f = document.getElementById('form-logout');
        if (f) f.submit();
        else window.location = 'index.php?page=logout';
      }, ms);
    }
    ['mousemove','keydown','click','scroll','touchstart'].forEach(function (ev) {
      window.addEventListener(ev, reset, { passive: true });
    });
    reset();
  }

  // --- Autosuggest picker (Phase 11.1) ---
  function initAutosuggest() {
    document.querySelectorAll('[data-autosuggest="employees"]').forEach(function (input) {
      var menu = document.getElementById(input.id + '-menu');
      if (!menu) return;
      var fills = (input.getAttribute('data-fill-targets') || '').split(',').filter(Boolean);
      var debounce;

      function escapeHtml(s) {
        return (s == null ? '' : String(s)).replace(/[&<>"']/g, function (c) {
          return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
      }
      function closeMenu() { menu.hidden = true; menu.innerHTML = ''; }
      function pickRow(row) {
        input.value = row ? row.employee_no : '';
        fills.forEach(function (f) {
          var el = document.querySelector('[name="' + f + '"]');
          if (!el) return;
          if (row) {
            el.value = row[f] || '';
          } else {
            // "Skip" was chosen: only wipe the Employee-sourced fields, not the whole form
            if (f !== 'first_name' && f !== 'last_name') el.value = '';
          }
        });
        closeMenu();
      }

      input.addEventListener('focus', function () {
        if (input.value.trim().length >= 2) search(input.value.trim());
      });
      input.addEventListener('blur', function () {
        setTimeout(closeMenu, 180);   // let mousedown on a row fire first
      });
      input.addEventListener('input', function () {
        clearTimeout(debounce);
        var q = input.value.trim();
        if (q.length < 2) { closeMenu(); return; }
        debounce = setTimeout(function () { search(q); }, 180);
      });

      function search(q) {
        fetch('index.php?page=api_employees&q=' + encodeURIComponent(q))
          .then(function (r) { return r.ok ? r.json() : []; })
          .then(renderMenu)
          .catch(closeMenu);
      }

      function renderMenu(results) {
        menu.innerHTML = '';

        // Always-present "Skip" row at the top
        var skip = document.createElement('div');
        skip.className = 'autosuggest-item autosuggest-skip';
        skip.innerHTML =
          '<span class="autosuggest-skip-icon">⊘</span>' +
          '<div><div class="autosuggest-name">Skip — create without employee link</div>' +
          '<div class="autosuggest-meta">For service, admin, or bootstrap accounts.</div></div>';
        skip.addEventListener('mousedown', function (e) { e.preventDefault(); pickRow(null); });
        menu.appendChild(skip);

        if (!results.length) {
          var none = document.createElement('div');
          none.className = 'autosuggest-item autosuggest-empty';
          none.textContent = 'No employees match “' + input.value.trim() + '” — register them first in HR.';
          menu.appendChild(none);
        } else {
          results.forEach(function (row) {
            var item = document.createElement('div');
            item.className = 'autosuggest-item' + (row.has_account ? ' autosuggest-taken' : '');
            var name = [row.first_name,
                        row.middle_name ? (row.middle_name.charAt(0) + '.') : '',
                        row.last_name,
                        row.suffix].filter(Boolean).join(' ');
            item.innerHTML =
              '<div class="autosuggest-name">' + escapeHtml(name) + '</div>' +
              '<div class="autosuggest-meta">' + escapeHtml(row.employee_no) +
                ' · ' + escapeHtml(row.department || '—') +
                ' · ' + escapeHtml(row.designation || '—') + '</div>' +
              (row.has_account ? '<div class="autosuggest-taken-note">⚠ already has a user account</div>' : '');
            item.addEventListener('mousedown', function (e) { e.preventDefault(); pickRow(row); });
            menu.appendChild(item);
          });
        }
        menu.hidden = false;
      }
    });
  }

  // --- Global search autosuggest (nav header) ---
  function initGlobalSearch() {
    var input = document.getElementById('globalSearch');
    var menu  = document.getElementById('globalSearchMenu');
    if (!input || !menu || !window.fetch) return;

    var debounce, lastQuery = '', cursor = -1, current = [];

    function escapeHtml(s) {
      return (s == null ? '' : String(s)).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }
    function highlight(text, q) {
      if (!q) return escapeHtml(text);
      var i = text.toLowerCase().indexOf(q.toLowerCase());
      if (i < 0) return escapeHtml(text);
      return escapeHtml(text.slice(0, i)) +
             '<mark>' + escapeHtml(text.slice(i, i + q.length)) + '</mark>' +
             escapeHtml(text.slice(i + q.length));
    }
    function closeMenu() { menu.hidden = true; menu.innerHTML = ''; cursor = -1; current = []; }

    function render(items, q) {
      current = items;
      menu.innerHTML = '';
      if (!items.length) {
        var empty = document.createElement('div');
        empty.className = 'nav-search-item nav-search-empty';
        empty.textContent = 'No matches — press Enter to open the full search.';
        menu.appendChild(empty);
      } else {
        items.forEach(function (it, idx) {
          var a = document.createElement('a');
          a.className = 'nav-search-item';
          a.href = it.href;
          a.setAttribute('role', 'option');
          a.setAttribute('data-index', String(idx));
          a.innerHTML =
            '<span class="nav-search-ic">' + escapeHtml(it.icon || '•') + '</span>' +
            '<span class="nav-search-body">' +
              '<span class="nav-search-label">' + highlight(it.label, q) + '</span>' +
              '<span class="nav-search-sub">' + highlight(it.sub || '', q) + '</span>' +
            '</span>' +
            '<span class="nav-search-type">' + escapeHtml(it.type || '') + '</span>';
          menu.appendChild(a);
        });
        var more = document.createElement('a');
        more.className = 'nav-search-item nav-search-more';
        more.href = 'index.php?page=search&q=' + encodeURIComponent(q);
        more.textContent = '↵  See all results for "' + q + '"';
        menu.appendChild(more);
      }
      menu.hidden = false;
      cursor = -1;
    }

    function search(q) {
      if (q === lastQuery) return;
      lastQuery = q;
      fetch('index.php?page=api_search&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : { items: [] }; })
        .then(function (data) { render(data.items || [], q); })
        .catch(function () { closeMenu(); });
    }

    input.addEventListener('input', function () {
      clearTimeout(debounce);
      var q = input.value.trim();
      if (q.length < 2) { closeMenu(); lastQuery = ''; return; }
      debounce = setTimeout(function () { search(q); }, 160);
    });

    input.addEventListener('focus', function () {
      var q = input.value.trim();
      if (q.length >= 2) search(q);
    });

    // Close on blur (with delay so clicks register)
    input.addEventListener('blur', function () {
      setTimeout(closeMenu, 180);
    });

    // Keyboard navigation
    input.addEventListener('keydown', function (e) {
      var items = menu.querySelectorAll('.nav-search-item');
      if (e.key === 'ArrowDown') {
        if (menu.hidden || !items.length) return;
        e.preventDefault();
        cursor = Math.min(cursor + 1, items.length - 1);
        focusItem(items);
      } else if (e.key === 'ArrowUp') {
        if (menu.hidden || !items.length) return;
        e.preventDefault();
        cursor = Math.max(cursor - 1, -1);
        if (cursor === -1) {
          items.forEach(function (it) { it.classList.remove('is-focus'); });
          input.focus();
        } else { focusItem(items); }
      } else if (e.key === 'Enter' && cursor >= 0 && items[cursor]) {
        // Navigate to the highlighted item
        e.preventDefault();
        window.location = items[cursor].getAttribute('href');
      } else if (e.key === 'Escape') {
        closeMenu();
      }
    });

    function focusItem(items) {
      items.forEach(function (it, i) { it.classList.toggle('is-focus', i === cursor); });
      var active = items[cursor];
      if (active && active.scrollIntoView) active.scrollIntoView({ block: 'nearest' });
    }
  }

  // --- Confirm-unsaved (Phase 11) ---
  function initConfirmUnsaved() {
    if (document.body.getAttribute('data-confirm-unsaved') !== '1') return;
    var forms = document.querySelectorAll('.employee-form, .payroll-form, .user-account-form');
    if (!forms.length) return;
    var dirty = false;
    forms.forEach(function (f) {
      // Snapshot initial values
      var initial = new FormData(f);
      f.addEventListener('input', function () { dirty = true; });
      f.addEventListener('change', function () { dirty = true; });
      f.addEventListener('submit', function () { dirty = false; });
    });
    window.addEventListener('beforeunload', function (e) {
      if (!dirty) return;
      e.preventDefault();
      e.returnValue = 'You have unsaved changes. Leave anyway?';
      return e.returnValue;
    });
  }

  // --- Nav-header avatar dropdown ---
  function initAvatarMenu() {
    var btn  = document.getElementById('navAvatarBtn');
    var menu = document.getElementById('navAvatarMenu');
    if (!btn || !menu) return;
    function close() { menu.hidden = true; btn.setAttribute('aria-expanded', 'false'); }
    function open()  { menu.hidden = false; btn.setAttribute('aria-expanded', 'true'); }
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      if (menu.hidden) open(); else close();
    });
    document.addEventListener('click', function (e) {
      if (!menu.hidden && !menu.contains(e.target) && e.target !== btn) close();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !menu.hidden) close();
    });
  }

  // --- Keyboard shortcuts legend (press "?" anywhere outside an input) ---
  function initKbdShortcuts() {
    var overlay = null;
    function openLegend() {
      if (overlay) return;
      overlay = document.createElement('div');
      overlay.className = 'kbd-overlay';
      overlay.innerHTML = '<div class="kbd-dialog" role="dialog" aria-modal="true" aria-label="Keyboard shortcuts">' +
        '<header><h2>Keyboard shortcuts</h2><button type="button" aria-label="Close">×</button></header>' +
        '<dl>' +
          '<dt>?</dt><dd>Open this shortcuts dialog</dd>' +
          '<dt>/</dt><dd>Focus the global search bar</dd>' +
          '<dt>Esc</dt><dd>Close dialogs, menus, and autosuggest</dd>' +
          '<dt>Enter</dt><dd>In nav search: open full results page</dd>' +
          '<dt>↑ / ↓</dt><dd>Move through search / autosuggest suggestions</dd>' +
          '<dt>Ctrl / ⌘ + P</dt><dd>On a payslip page: print or save as PDF</dd>' +
        '</dl>' +
        '<p class="kbd-foot">Shortcuts are ignored while typing in form fields.</p>' +
      '</div>';
      document.body.appendChild(overlay);
      function closeNow() { if (overlay) { overlay.remove(); overlay = null; } }
      overlay.addEventListener('click', function (e) { if (e.target === overlay) closeNow(); });
      overlay.querySelector('button').addEventListener('click', closeNow);
      document.addEventListener('keydown', function esc(e) {
        if (e.key === 'Escape') { closeNow(); document.removeEventListener('keydown', esc); }
      });
    }
    document.addEventListener('click', function (e) {
      var t = e.target.closest('[data-kbd-shortcuts]');
      if (t) { e.preventDefault(); openLegend(); }
    });
    document.addEventListener('keydown', function (e) {
      if (e.defaultPrevented) return;
      var tag = (e.target && e.target.tagName || '').toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;
      if (e.key === '?') { e.preventDefault(); openLegend(); }
      else if (e.key === '/') {
        var gs = document.getElementById('globalSearch');
        if (gs) { e.preventDefault(); gs.focus(); gs.select(); }
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initToast(); initConfirm(); initSidebarToggle(); initAutoLogout(); initConfirmUnsaved(); initAutosuggest(); initGlobalSearch(); initAvatarMenu(); initKbdShortcuts();
    });
  } else {
    initToast(); initConfirm(); initSidebarToggle(); initAutoLogout(); initConfirmUnsaved(); initAutosuggest(); initGlobalSearch(); initAvatarMenu(); initKbdShortcuts();
  }
})();
