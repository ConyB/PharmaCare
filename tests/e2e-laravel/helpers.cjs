// Helpers shared by the Laravel browser specs (L20B, plan D30). Not a spec: playwright.config.cjs runs *.spec.cjs only.
const { expect } = require('playwright/test');

// Wait until a Bootstrap modal is READY: fully shown, with focus inside it.
//
// Why: Bootstrap shows a modal at once (display: block, so toBeVisible() is already true) and then fades the backdrop
// and the modal in, about 0.45 s. Only at the end of the fade, in ONE callback, does it clear _isTransitioning, move
// focus into the modal (focustrap.activate()) and fire shown.bs.modal, on which forms.js focuses the first field (or
// the first field with an error). Two things go wrong before that callback:
//  * Playwright's fill() selects a field, then types into whatever is focused in a SECOND step, so text typed during
//    the fade can land in the field that receives focus at its end (the password went into "Full name": F7);
//  * hide() does nothing while _isTransitioning is true, so a Close click during the fade is ignored (branches.spec).
// :focus-within becomes true in that same callback (the modal itself is focused, then forms.js may focus a field
// inside it), so once it matches, typing and closing are safe. It also works for the confirm dialog and the details
// modals, where the modal itself holds the focus.
async function modalReady(page, selector) {
  await expect(page.locator(`${selector}:focus-within`)).toHaveCount(1);
  return page.locator(selector);
}

// Click what opens a modal, then wait until the modal is ready (see modalReady).
async function openModal(page, opener, selector) {
  await opener.click();
  return modalReady(page, selector);
}

module.exports = { modalReady, openModal };
