/* Reports (L17A, plan D26): the Print Report button opens the browser's print dialog, as the frozen reports.js did.
   reports.css shows the print header and footer and hides the shell, toolbar, tabs, row buttons and pager. Nothing else:
   no request, no counter. */
document.querySelectorAll('[data-report-action="print"]').forEach(button => button.addEventListener('click', () => window.print()));
