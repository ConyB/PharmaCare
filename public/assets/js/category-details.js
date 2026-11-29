/* Categories page helper: the Category Details modal.
   Details data comes from the server-rendered row (data-category-details); text is set with textContent, never as HTML.
   Nothing here decides anything; the server enforces every rule. */
(() => {
  const bootstrap = window.bootstrap;
  const modal = document.getElementById('category-details');
  if (!modal) return;

  const slot = key => modal.querySelector(`[data-detail="${key}"]`);
  const text = (key, value) => { slot(key).textContent = value || '—'; };

  // The first few medicine names (set as text, never HTML), then "+N more", or the empty notice.
  function fillMedicines(category) {
    const list = modal.querySelector('[data-detail-list]');
    const more = modal.querySelector('[data-detail-more]');
    const empty = modal.querySelector('[data-detail-empty]');
    list.replaceChildren(...category.medicines.map(name => {
      const item = document.createElement('li');
      item.textContent = name;
      return item;
    }));
    more.hidden = category.more < 1;
    more.textContent = `+${category.more} more medicine${category.more === 1 ? '' : 's'}`;
    empty.hidden = category.medicine_count > 0;
  }

  function fill(category) {
    text('name', category.name);
    text('description', category.description || 'No description');
    const badge = document.createElement('span');
    badge.className = `badge-status ${category.status === 'Active' ? 'success' : 'neutral'}`;
    badge.textContent = category.status;
    slot('status').replaceChildren(badge);
    text('medicine_count', String(category.medicine_count));
    fillMedicines(category);
    text('created', category.created);
    text('updated', category.updated);
  }

  document.addEventListener('click', event => {
    const view = event.target.closest('[data-category-details]');
    if (!view) return;
    let category;
    try { category = JSON.parse(view.dataset.categoryDetails); } catch (error) { return; }
    fill(category);
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });
})();
