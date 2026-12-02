// Page switcher: navigate with ?page= so PHP keeps the right aisle active after PRG.
// (Inline jQuery in index.php also syncs #currentPage; this file is the no-jQuery fallback.)
(() => {
  const select = document.getElementById('pageSelect');
  if (!select) return;
  const pages = () => Array.from(document.querySelectorAll('.page'));
  function show(key) {
    pages().forEach((el) => el.classList.toggle('active', el.dataset.page === key));
    document.body.dataset.active = key;
    const cur = document.getElementById('currentPage');
    if (cur) cur.value = key;
  }
  select.addEventListener('change', (e) => {
    const v = e.target.value;
    if (window.jQuery) return; // jQuery handler in index.php navigates
    window.location = 'index.php?page=' + encodeURIComponent(v);
  });
  show(select.value || 'games');

  // Live product search (display-only): filters cards in the active aisle
  // by substring match on data-search (lowercased name + category).
  const search = document.getElementById('productSearch');
  function applySearch() {
    if (!search) return;
    const q = search.value.trim().toLowerCase();
    const active = document.querySelector('.page.active');
    if (!active) return;
    let visible = 0;
    active.querySelectorAll('.card.prod').forEach((card) => {
      const hay = (card.getAttribute('data-search') || '').toLowerCase();
      const hit = q === '' || hay.indexOf(q) !== -1;
      card.hidden = !hit;
      if (hit) visible++;
    });
    const empty = active.querySelector('.no-match');
    if (empty) {
      empty.hidden = visible !== 0;
      empty.textContent = 'No products match "' + search.value.trim() + '".';
    }
    const count = active.querySelector('.product-head span');
    if (count) {
      const total = active.querySelectorAll('.card.prod').length;
      count.textContent = q === '' ? (total + ' items') : (visible + ' of ' + total + ' items');
    }
  }
  if (search) {
    search.addEventListener('input', applySearch);
    // Enter must never submit the single POS form (it would trigger CALCULATE).
    search.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') e.preventDefault();
      else if (e.key === 'Escape') { search.value = ''; applySearch(); }
    });
    // Re-apply when switching aisles so the new page is filtered too.
    const _show = show;
    show = function (key) { _show(key); applySearch(); };
    applySearch();
  }
})();
