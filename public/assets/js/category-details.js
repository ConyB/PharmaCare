/* Categories page helper: the Category Details modal.
   Details data comes from the server-rendered row (data-category-details); text is set with textContent, never as HTML.
   Nothing here decides anything; the server enforces every rule. */
(() => {
  const bootstrap = window.bootstrap;
  const modal = document.getElementById('category-details');
  if (!modal) return;

  const slot = key => modal.querySelector(`[data-detail="${key}"]`);
  const text = (key, value) => { slot(key).textContent = value || '—'; };

  function fill(category) {
    text('name', category.name);
    text('description', category.description || 'No description');
    const badge = document.createElement('span');
    badge.className = `badge-status ${category.status === 'Active' ? 'success' : 'neutral'}`;
    badge.textContent = category.status;
    slot('status').replaceChildren(badge);
    // The Medicines module (L5) supplies a real count; until then there is nothing to count.
    text('medicine_count', category.medicine_count === null ? '' : String(category.medicine_count));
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
