/* Stock Details (L11B): the Administrator's Adjust / Write Off and Record Opening Stock modals.
   - filters the batch options by type, shows Reason only for Adjustment In / Out, fills in the Expired quantity
   - the confirm step: Save hides the form and opens the shared confirm dialog (components.js confirmAction), so two
     modals are never stacked; Cancel brings the form back with what was typed; Confirm posts it (forms.js then blocks a
     second submit). A form that is not filled in enough to describe the change is posted without the confirm step: the
     server refuses it with its messages, and a refused form changes nothing.
   Nothing here decides anything: every rule is enforced by the server, which ignores what this script does. */
(() => {
  const ui = window.PharmaCareComponents;
  const bootstrap = window.bootstrap;
  const confirmModal = document.getElementById('confirmModal');
  const wholeNumber = value => /^[0-9]{1,10}$/.test(value) && Number(value) >= 1;

  // Save -> (form hidden) confirm dialog -> Confirm posts, Cancel shows the form again.
  function withConfirmStep(modal, describe) {
    const form = modal.querySelector('form');
    let pending = false;
    let confirmed = false;

    form.addEventListener('submit', event => {
      if (confirmed) return;
      if (pending) { event.preventDefault(); event.stopPropagation(); return; }
      const details = describe();
      if (!details) return;
      event.preventDefault();
      event.stopPropagation();
      pending = true;

      modal.addEventListener('hidden.bs.modal', () => {
        const text = document.getElementById('confirmModalText');
        let accepted = false;
        text.style.whiteSpace = details.lines ? 'pre-line' : '';
        confirmModal.addEventListener('hidden.bs.modal', () => {
          text.style.whiteSpace = '';
          if (accepted) return;
          pending = false;
          bootstrap.Modal.getOrCreateInstance(modal).show();
        }, { once: true });
        ui.confirmAction({
          title: details.title,
          message: details.message,
          confirmLabel: details.confirmLabel,
          onConfirm: () => { accepted = true; confirmed = true; form.requestSubmit(); }
        });
      }, { once: true });
      bootstrap.Modal.getOrCreateInstance(modal).hide();
    });
  }

  const adjust = document.getElementById('stock-adjust');
  if (adjust) {
    const form = adjust.querySelector('form');
    const context = form.querySelector('[data-adjust-context]').dataset;
    const { type, batch_id: batch, quantity, shown_remaining: shown } = form.elements;
    const reasonField = form.querySelector('[data-reason-field]');
    const hint = form.querySelector('[data-quantity-hint]');
    const withReason = ['ADJUSTMENT_IN', 'ADJUSTMENT_OUT'];

    const chosen = () => (batch.value ? batch.selectedOptions[0] : null);
    const limitOf = (option, kind) => (kind === 'ADJUSTMENT_IN'
      ? Number(option.dataset.received) - Number(option.dataset.remaining)
      : Number(option.dataset.remaining));
    // The batches a type can use (plan D18): In any batch below what it received; Expired an expired batch with stock;
    // Out and Damaged any batch with stock.
    const fits = (option, kind) => {
      if (!option.value || !kind) return true;
      if (kind === 'EXPIRED' && option.dataset.expired !== '1') return false;
      return limitOf(option, kind) > 0;
    };

    function sync({ prefill = false } = {}) {
      const kind = type.value;
      [...batch.options].forEach(option => { option.disabled = !fits(option, kind); });
      if (chosen()?.disabled) batch.value = '';
      reasonField.hidden = !withReason.includes(kind);
      const option = chosen();
      if (option && kind) {
        hint.textContent = `Up to ${limitOf(option, kind)}.`;
        hint.hidden = false;
        if (prefill && kind === 'EXPIRED') quantity.value = option.dataset.remaining;
      } else {
        hint.hidden = true;
      }
    }

    type.addEventListener('change', () => sync({ prefill: true }));
    batch.addEventListener('change', () => sync({ prefill: true }));
    adjust.addEventListener('show.bs.modal', () => sync());
    sync();

    withConfirmStep(adjust, () => {
      const kind = type.value;
      const option = chosen();
      const amount = quantity.value.trim();
      if (!kind || !option || !wholeNumber(amount) || Number(amount) > limitOf(option, kind)) return null;

      const from = Number(option.dataset.remaining);
      const change = Number(amount);
      const incoming = kind === 'ADJUSTMENT_IN';
      const writeOff = { EXPIRED: ', Expired Stock', DAMAGED: ', Damaged Stock' }[kind] ?? '';
      shown.value = option.dataset.remaining;

      return {
        title: { ADJUSTMENT_IN: 'Record Adjustment In?', ADJUSTMENT_OUT: 'Record Adjustment Out?', EXPIRED: 'Write Off Expired Stock?', DAMAGED: 'Write Off Damaged Stock?' }[kind],
        message: `Batch ${option.dataset.number} of ${context.medicine} in ${context.branch} goes from ${from} to ${incoming ? from + change : from - change} units (${incoming ? '+' : '−'}${change}${writeOff}). This cannot be undone; a mistake is corrected with another adjustment.`,
        confirmLabel: withReason.includes(kind) ? 'Record Adjustment' : 'Write Off'
      };
    });
  }

  // Record Opening Stock. The confirm step lists every value that can never be changed later (plan D19): a wrong expiry
  // would also make the lot rule refuse every later delivery of that lot.
  const opening = document.getElementById('stock-opening');
  if (opening) {
    const form = opening.querySelector('form');
    const { batch_number: number, quantity, manufacture_date: made, expiry_date: expiry, unit_cost: cost } = form.elements;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    // "2027-09-01" -> "01 Sep 2027", read as text (no time zone can shift the day).
    const day = value => {
      const parts = /^([0-9]{4})-([0-9]{2})-([0-9]{2})$/.exec(value);
      return parts && months[Number(parts[2]) - 1] ? `${parts[3]} ${months[Number(parts[2]) - 1]} ${parts[1]}` : null;
    };
    // As App\Support\Money::ugx: "UGX 2,500", "UGX 2,500.50".
    const ugx = value => {
      const [whole, cents = ''] = value.split('.');
      const padded = cents.padEnd(2, '0');
      return `UGX ${(whole.replace(/^0+(?=[0-9])/, '')).replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${padded === '00' ? '' : `.${padded}`}`;
    };

    withConfirmStep(opening, () => {
      const batchNumber = number.value.trim();
      const amount = quantity.value.trim();
      const price = cost.value.trim();
      const expires = day(expiry.value);
      const madeOn = made.value ? day(made.value) : 'none';
      if (!batchNumber || !wholeNumber(amount) || !expires || !madeOn || !/^[0-9]{1,13}(\.[0-9]{1,2})?$/.test(price) || !/[1-9]/.test(price)) return null;

      return {
        title: 'Record Opening Stock?',
        lines: true,
        message: [
          `${form.querySelector('[data-opening-context]').dataset.medicine} · ${form.querySelector('[data-opening-context]').dataset.branch}`,
          `Batch Number: ${batchNumber}`,
          `Quantity: ${Number(amount)}`,
          `Expiry Date: ${expires}`,
          `Manufacture Date: ${madeOn}`,
          `Unit Cost: ${ugx(price)}`,
          '',
          'Check these carefully: the batch number, dates and cost cannot be changed later. Only the quantity can be corrected with an adjustment.'
        ].join('\n'),
        confirmLabel: 'Record Opening Stock'
      };
    });
  }
})();
