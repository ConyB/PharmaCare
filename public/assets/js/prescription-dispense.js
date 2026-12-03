/* Prescription Dispensing (L14, plan D23; the frozen prescriptionPos()). The server renders the locked lines and the
   total; this script only:
     1. shows the change and the frozen payment messages, in integer cents (Mobile Money: the amount is the total);
     2. at Complete Sale, after the frozen confirm dialog, posts the ONE normal form (a second click does nothing);
     3. at Cancel Dispensing, after the frozen confirm dialog, goes back to the prescription.
   It decides nothing: the server takes the medicines, quantities and customer from the prescription and works out the
   prices, stock and batches again from locked rows. */
(() => {
  const form = document.getElementById('dispenseForm');
  if (!form) return;

  const ui = window.PharmaCareComponents;
  const SHORT_CASH_MESSAGE = 'Cash received must cover the total.';
  const LIVE_SHORT_MESSAGE = 'Insufficient amount paid.';

  const el = id => document.getElementById(id);
  const payment = el('posPayment');
  const amount = el('posAmount');
  const errorBox = el('posError');
  const completeButton = el('completeSale');
  const cancelButton = el('clearSale');
  const total = Number(form.dataset.totalCents);
  const stockShort = form.dataset.short === '1';
  let processing = false;

  // "UGX 25,000" or "UGX 25,000.50", exactly as App\Support\Money::ugx writes it (the same helpers as pos.js).
  const money = cents => `UGX ${Math.floor(cents / 100).toLocaleString('en-US')}${cents % 100 ? `.${String(cents % 100).padStart(2, '0')}` : ''}`;
  const plain = cents => `${Math.floor(cents / 100)}${cents % 100 ? `.${String(cents % 100).padStart(2, '0')}` : ''}`;
  const toCents = text => {
    const value = String(text).trim();
    if (!/^[0-9]{1,13}(\.[0-9]{1,2})?$/.test(value)) return 0;
    const [whole, cents = ''] = value.split('.');
    return Number(whole) * 100 + Number(cents.padEnd(2, '0'));
  };

  function showError(message) {
    errorBox.textContent = message;
    errorBox.classList.toggle('d-block', Boolean(message));
    errorBox.classList.toggle('d-none', !message);
  }

  // The stock message from the server stays while a prescribed quantity is above the saleable units.
  const stockMessage = stockShort ? errorBox.textContent.trim() : '';

  function update(message = '') {
    const mobile = payment.value === 'Mobile Money';
    amount.readOnly = mobile;
    if (mobile) amount.value = plain(total);
    const paid = mobile ? total : toCents(amount.value);
    const short = !mobile && paid < total;
    el('posChange').textContent = money(mobile ? 0 : Math.max(0, paid - total));
    showError(message || stockMessage || (short ? LIVE_SHORT_MESSAGE : ''));
    completeButton.disabled = processing || stockShort || short;
    completeButton.classList.toggle('is-loading', processing);
    cancelButton.disabled = processing;
    return { short };
  }

  payment.addEventListener('change', () => {
    if (processing) return;
    amount.value = '';
    update();
  });
  amount.addEventListener('input', () => update());

  completeButton.addEventListener('click', () => {
    if (processing || stockShort) return;
    if (update().short) { update(SHORT_CASH_MESSAGE); return; }
    ui.confirmAction({
      title: 'Complete Sale?',
      message: 'This will reduce FEFO batches and create immutable sale, movement and receipt records.',
      confirmLabel: 'Complete Sale',
      onConfirm: () => {
        if (processing) return;   // a second click on the dialog's button does nothing
        processing = true;
        update();
        form.submit();
      }
    });
  });

  cancelButton.addEventListener('click', () => {
    if (processing) return;
    ui.confirmAction({
      title: 'Cancel prescription dispensing?',
      message: 'This returns to the prescription without completing a sale. No inventory or prescription status will change.',
      confirmLabel: 'Cancel Dispensing',
      onConfirm: () => { window.location.href = form.dataset.returnUrl; }
    });
  });

  // Enter in a field must never post the form by itself: only Complete Sale does (form.submit() skips this event).
  form.addEventListener('submit', event => event.preventDefault());

  // Coming back with the browser Back button must not leave the page locked.
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    processing = false;
    update();
  });

  // A refused dispense: keep the server's message in #posError and bring it into view.
  const serverMessage = errorBox.textContent.trim();
  update(serverMessage !== stockMessage ? serverMessage : '');
  if (serverMessage) errorBox.focus();
})();
