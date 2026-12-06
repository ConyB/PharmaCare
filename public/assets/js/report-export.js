/* Reports (L17C, plan D26): the frozen Export CSV toasts (reports.js exportCsv()). The link itself downloads the file from
   the server. With no rows on the report (data-report-empty) the click makes no request and shows the warning; otherwise
   the download starts and the success toast shows. Without JavaScript the link still downloads, with no toast. */
document.querySelectorAll('[data-report-export]').forEach(link => link.addEventListener('click', event => {
  if (link.hasAttribute('data-report-empty')) {
    event.preventDefault();
    window.PharmaCareComponents.showToast('warning', 'There are no filtered report rows to export.');
    return;
  }
  window.PharmaCareComponents.showToast('success', 'Filtered report CSV prepared.');
}));
