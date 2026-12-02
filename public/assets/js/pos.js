/* Point of Sale (L12, plan D20 decision 5). The server renders the catalog; this script only:
     1. filters the rendered tiles (search and category), showing at most 60 matches;
     2. keeps the cart in page memory (as the frozen sales.js did) and draws its lines;
     3. shows the total, the change and the frozen payment messages, in integer cents (never a float sum);
     4. at Complete Sale, after the frozen confirm dialog, writes the hidden items[...] fields (medicine id and quantity
        only) and posts the ONE normal form.
   It decides nothing: the server reads the prices, stock, customer and batches again from locked rows, and the total
   posted here is only compared with the server's. */
(() => {
  const form = document.getElementById('posForm');
  if (!form) return;

  const ui = window.PharmaCareComponents;
  const MAX_SHOWN = 60;
  const DRAFT_KEY = 'pharmacarePosDraftBranch';
  const EMPTY_MESSAGE = 'Your cart is empty.';
  const SHORT_CASH_MESSAGE = 'Cash received must cover the total.';
  const LIVE_SHORT_MESSAGE = 'Insufficient amount paid.';

  const el = id => document.getElementById(id);
  const search = el('posSearch');
  const category = el('posCategory');
  const lines = el('posCartLines');
  const emptyCart = el('posEmptyCart');
  const itemInputs = el('posItemInputs');
  const payment = el('posPayment');
  const amount = el('posAmount');
  const errorBox = el('posError');
  const completeButton = el('completeSale');
  const clearButton = el('clearSale');
  const template = el('posLineTemplate');
  const branchId = form.elements.form_branch_id.value;

  const tiles = [...document.querySelectorAll('.pos-medicine')];
  const tileOf = new Map(tiles.map(tile => [tile.dataset.medicineId, tile]));
  const priceOf = id => Number(tileOf.get(id).dataset.priceCents);
  const saleableOf = id => Number(tileOf.get(id).dataset.saleable);

  // Medicine id (text) -> quantity, in the order the medicines were added (Map keeps that order).
  const cart = new Map();
  let processing = false;

  // "UGX 25,000" or "UGX 25,000.50", exactly as App\Support\Money::ugx writes it.
  const money = cents => `UGX ${Math.floor(cents / 100).toLocaleString('en-US')}${cents % 100 ? `.${String(cents % 100).padStart(2, '0')}` : ''}`;
  const plain = cents => `${Math.floor(cents / 100)}${cents % 100 ? `.${String(cents % 100).padStart(2, '0')}` : ''}`;
  // A typed amount in cents; anything that is not digits with at most two decimals counts as nothing paid.
  const toCents = text => {
    const value = String(text).trim();
    if (!/^[0-9]{1,13}(\.[0-9]{1,2})?$/.test(value)) return 0;
    const [whole, cents = ''] = value.split('.');
    return Number(whole) * 100 + Number(cents.padEnd(2, '0'));
  };

  // A sessionStorage note (a branch id only) while the cart has lines, so a reload in another branch can say why it is empty.
  const storage = {
    get: () => { try { return window.sessionStorage.getItem(DRAFT_KEY); } catch (error) { return null; } },
    set: value => { try { if (value) window.sessionStorage.setItem(DRAFT_KEY, value); else window.sessionStorage.removeItem(DRAFT_KEY); } catch (error) { /* storage unavailable */ } }
  };

  /* 1. Filter ------------------------------------------------------------------------------------------------------- */
  function filter() {
    const term = search.value.trim().toLowerCase();
    let matches = 0;
    tiles.forEach(tile => {
      const match = (category.value === 'all' || tile.dataset.category === category.value) && tile.dataset.search.includes(term);
      if (match) matches += 1;
      tile.hidden = !match || matches > MAX_SHOWN;
    });
    el('posNoMatch').hidden = matches > 0;
    const note = el('posCapNote');
    note.hidden = matches <= MAX_SHOWN;
    note.textContent = `Showing ${MAX_SHOWN} of ${matches} matching medicines. Type more of the name to narrow the list.`;
  }

  /* 2. Cart --------------------------------------------------------------------------------------------------------- */
  // Sets a line to a quantity the branch can sell, or shows the frozen warning and changes nothing.
  function setQuantity(id, quantity) {
    if (quantity < 1) return false;
    if (quantity > saleableOf(id)) {
      ui.showToast('warning', `Only ${saleableOf(id)} saleable units are currently available.`);
      return false;
    }
    cart.set(id, quantity);
    return true;
  }

  function drawCart() {
    lines.querySelectorAll('.cart-line').forEach(line => line.remove());
    emptyCart.hidden = cart.size > 0;
    cart.forEach((quantity, id) => {
      const line = template.content.firstElementChild.cloneNode(true);
      line.dataset.line = id;
      line.querySelector('[data-line-name]').textContent = tileOf.get(id).dataset.name;
      line.querySelector('[data-line-price]').textContent = `${money(priceOf(id))} each`;
      line.querySelector('[data-quantity]').value = quantity;
      line.querySelector('[data-line-total]').textContent = money(priceOf(id) * quantity);
      lines.append(line);
    });
    ui.refreshIcons(lines);
    storage.set(cart.size ? branchId : null);
    updateTotals();
  }

  /* 3. Totals ------------------------------------------------------------------------------------------------------- */
  function totals() {
    let total = 0;
    cart.forEach((quantity, id) => { total += priceOf(id) * quantity; });
    const mobile = payment.value === 'Mobile Money';
    const paid = mobile ? total : toCents(amount.value);
    return { total, paid, change: mobile ? 0 : Math.max(0, paid - total), short: cart.size > 0 && !mobile && paid < total };
  }

  function showError(message) {
    errorBox.textContent = message;
    errorBox.classList.toggle('d-block', Boolean(message));
    errorBox.classList.toggle('d-none', !message);
  }

  function updateTotals(message = '') {
    const summary = totals();
    const mobile = payment.value === 'Mobile Money';
    el('posTotal').textContent = money(summary.total);
    // Mobile Money: the amount is the total, shown read-only (the server ignores whatever is posted).
    amount.readOnly = mobile;
    if (mobile) amount.value = plain(summary.total);
    el('posChange').textContent = money(summary.change);
    showError(message || (summary.short ? LIVE_SHORT_MESSAGE : ''));
    completeButton.disabled = processing || cart.size === 0 || summary.short;
    completeButton.classList.toggle('is-loading', processing);
    clearButton.disabled = processing || cart.size === 0;
    return summary;
  }

  /* 4. Submit ------------------------------------------------------------------------------------------------------- */
  function hiddenField(name, value) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = name;
    input.value = String(value);
    itemInputs.append(input);
  }

  function submitSale() {
    if (processing) return;   // a second click on the dialog's button does nothing
    const summary = totals();
    if (!cart.size || summary.short) return;
    processing = true;
    itemInputs.replaceChildren();
    let index = 0;
    cart.forEach((quantity, id) => {
      hiddenField(`items[${index}][medicine_id]`, id);
      hiddenField(`items[${index}][quantity]`, quantity);
      index += 1;
    });
    form.elements.shown_total_cents.value = String(summary.total);
    storage.set(null);
    updateTotals();
    form.submit();
  }

  /* Events ---------------------------------------------------------------------------------------------------------- */
  search.addEventListener('input', filter);
  category.addEventListener('change', filter);

  tiles.forEach(tile => tile.addEventListener('click', () => {
    if (processing) return;
    if (setQuantity(tile.dataset.medicineId, (cart.get(tile.dataset.medicineId) || 0) + 1)) drawCart();
  }));

  lines.addEventListener('click', event => {
    const line = event.target.closest('.cart-line');
    if (!line || processing) return;
    const id = line.dataset.line;
    if (event.target.closest('[data-remove]')) {
      cart.delete(id);
      drawCart();
    } else if (event.target.closest('[data-qty]')) {
      if (setQuantity(id, cart.get(id) + Number(event.target.closest('[data-qty]').dataset.qty))) drawCart();
    }
  });

  // A typed quantity is rounded down and at least 1 (frozen); above the saleable units it is refused and put back.
  lines.addEventListener('change', event => {
    const input = event.target.closest('[data-quantity]');
    if (!input || processing) return;
    const id = input.closest('.cart-line').dataset.line;
    if (!setQuantity(id, Math.max(1, Math.floor(Number(input.value) || 1)))) input.value = cart.get(id);
    drawCart();
  });

  payment.addEventListener('change', () => {
    if (processing) return;
    amount.value = '';
    updateTotals();
  });
  amount.addEventListener('input', () => updateTotals());

  completeButton.addEventListener('click', () => {
    if (processing) return;
    const summary = updateTotals();
    if (!cart.size) { updateTotals(EMPTY_MESSAGE); return; }
    if (summary.short) { updateTotals(SHORT_CASH_MESSAGE); return; }
    ui.confirmAction({
      title: 'Complete Sale?',
      message: 'This will reduce FEFO batches and create immutable sale, movement and receipt records.',
      confirmLabel: 'Complete Sale',
      onConfirm: submitSale
    });
  });

  clearButton.addEventListener('click', () => {
    if (processing) return;
    ui.confirmAction({
      title: 'Clear current sale?',
      message: 'This only clears the uncommitted cart. No inventory will change.',
      confirmLabel: 'Clear Cart',
      onConfirm: () => {
        cart.clear();
        form.elements.customer_id.value = '';
        payment.value = 'Cash';
        amount.value = '';
        drawCart();
      }
    });
  });

  // Enter in a field must never post the form by itself: only Complete Sale does (form.submit() skips this event).
  form.addEventListener('submit', event => event.preventDefault());

  // Coming back with the browser Back button must not leave the page locked.
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    processing = false;
    updateTotals();
  });

  /* Start ----------------------------------------------------------------------------------------------------------- */
  // A reload in another branch (the topbar switch) after the cart had lines: the frozen warning.
  const draftBranch = storage.get();
  storage.set(null);
  if (draftBranch && draftBranch !== branchId) ui.showToast('warning', 'The uncommitted sale was cleared when the branch changed.');

  // A refused checkout: rebuild its cart, each line capped at what the branch can sell now.
  const serverMessage = errorBox.textContent.trim();
  let oldCart = [];
  try { oldCart = JSON.parse(el('posOldCart')?.textContent || '[]'); } catch (error) { oldCart = []; }
  oldCart.forEach(([medicineId, quantity]) => {
    const id = String(medicineId);
    if (!tileOf.has(id) || saleableOf(id) < 1) return;
    if (quantity > saleableOf(id)) ui.showToast('warning', `Only ${saleableOf(id)} saleable units are currently available.`);
    cart.set(id, Math.min(quantity, saleableOf(id)));
  });

  filter();
  drawCart();
  if (serverMessage) {
    updateTotals(serverMessage);
    errorBox.focus();
  }
})();
