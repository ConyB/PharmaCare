/* The receipt print page (L13, plan D22): open the browser's print dialog once, after the page and the logo have loaded.
   Nothing else: no counter, no request, no redirect. Reloading the page opens the dialog again. */
window.addEventListener('load', () => window.print(), { once: true });
