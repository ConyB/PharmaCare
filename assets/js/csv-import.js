/* Shared CSV template, parser, and bounded import preview for approved master data. */
window.PharmaCareCsvImport = (() => {
  const maxBytes = 2 * 1024 * 1024;
  const maxRows = 1000;

  function download(config) {
    const headers = config.columns.map(column => column.name).join(',') + '\r\n';
    const url = URL.createObjectURL(new Blob([headers], { type: 'text/csv;charset=utf-8' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `${config.slug}-import-template.csv`;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  function parse(text) {
    const records = [];
    let record = [], field = '', quoted = false, afterQuote = false;
    const source = text.replace(/^\uFEFF/, '');
    for (let index = 0; index < source.length; index += 1) {
      const char = source[index];
      if (quoted) {
        if (char === '"' && source[index + 1] === '"') { field += '"'; index += 1; }
        else if (char === '"') { quoted = false; afterQuote = true; }
        else field += char;
      } else if (afterQuote) {
        if (char === ',') { record.push(field); field = ''; afterQuote = false; }
        else if (char === '\n' || char === '\r') { record.push(field); records.push(record); record = []; field = ''; afterQuote = false; if (char === '\r' && source[index + 1] === '\n') index += 1; }
        else if (char !== ' ' && char !== '\t') throw new Error('Invalid text after a quoted CSV value.');
      } else if (char === '"') {
        if (field.trim()) throw new Error('Unexpected quote in a CSV value.');
        field = ''; quoted = true;
      } else if (char === ',') { record.push(field); field = ''; }
      else if (char === '\n' || char === '\r') { record.push(field); records.push(record); record = []; field = ''; if (char === '\r' && source[index + 1] === '\n') index += 1; }
      else field += char;
    }
    if (quoted) throw new Error('A quoted CSV value is not closed.');
    if (field || record.length || afterQuote) { record.push(field); records.push(record); }
    return records.filter(row => row.some(value => value.trim() !== ''));
  }

  function prepare(text, config) {
    const records = parse(text);
    if (!records.length) throw new Error('The CSV file is empty.');
    const headers = records.shift().map(value => value.trim().toLowerCase());
    if (new Set(headers).size !== headers.length) throw new Error('CSV column headers must be unique.');
    const missing = config.columns.filter(column => column.required && !headers.includes(column.name));
    if (missing.length) throw new Error(`Missing required column${missing.length === 1 ? '' : 's'}: ${missing.map(column => column.name).join(', ')}.`);
    const unsupported = headers.filter(name => !config.columns.some(column => column.name === name));
    if (unsupported.length) throw new Error(`Unsupported column${unsupported.length === 1 ? '' : 's'}: ${unsupported.join(', ')}.`);
    if (records.length > maxRows) throw new Error(`CSV files may contain at most ${maxRows.toLocaleString()} data rows.`);
    const accepted = [];
    return records.map((cells, index) => {
      const data = {};
      config.columns.forEach(column => { const position = headers.indexOf(column.name); data[column.name] = position < 0 ? '' : (cells[position] || '').trim(); });
      const result = cells.length > headers.length
        ? { error: 'This row has more values than column headers.' }
        : config.validate(data, accepted);
      if (!result.error) accepted.push(result.value);
      return { number: index + 2, data, value: result.value, error: result.error || '' };
    });
  }

  function open(config) {
    const modal = document.getElementById('appModal');
    const dialog = modal.querySelector('.modal-dialog');
    dialog.classList.add('modal-lg');
    document.getElementById('appModalTitle').textContent = `Import ${config.title} CSV`;
    const body = document.getElementById('appModalBody');
    body.replaceChildren();
    const help = document.createElement('p');
    help.className = 'mb-2';
    help.textContent = config.help;
    const required = document.createElement('p');
    required.className = 'small mb-3';
    required.textContent = `Required: ${config.columns.filter(column => column.required).map(column => column.name).join(', ')}. Optional: ${config.columns.filter(column => !column.required).map(column => column.name).join(', ') || 'none'}.`;
    const label = document.createElement('label');
    label.className = 'form-label'; label.htmlFor = 'csvImportFile'; label.textContent = 'Choose CSV file';
    const input = document.createElement('input');
    input.className = 'form-control'; input.id = 'csvImportFile'; input.type = 'file'; input.accept = '.csv,text/csv';
    const result = document.createElement('div');
    result.id = 'csvImportResult'; result.className = 'mt-3'; result.setAttribute('aria-live', 'polite');
    body.append(help, required, label, input, result);
    const footer = document.getElementById('appModalFooter'); footer.replaceChildren();
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn btn-secondary'; cancel.dataset.bsDismiss = 'modal'; cancel.textContent = 'Cancel';
    const confirm = document.createElement('button'); confirm.type = 'button'; confirm.className = 'btn btn-primary'; confirm.textContent = `Import ${config.title}`; confirm.disabled = true;
    footer.append(cancel, confirm);
    let rows = [];

    function showPreview() {
      const valid = rows.filter(row => !row.error).length;
      const summary = document.createElement('p');
      summary.className = 'mb-2'; summary.textContent = `${rows.length} total · ${valid} valid · ${rows.length - valid} invalid`;
      const wrap = document.createElement('div'); wrap.className = 'table-responsive csv-import-preview';
      const table = document.createElement('table'); table.className = 'table app-table';
      const head = document.createElement('thead');
      const heading = document.createElement('tr');
      ['Row', ...config.preview, 'Status', 'Reason'].forEach(value => { const th = document.createElement('th'); th.textContent = value; heading.append(th); });
      head.append(heading);
      const tableBody = document.createElement('tbody');
      rows.forEach(row => {
        const tr = document.createElement('tr');
        const values = [row.number, ...config.preview.map(name => row.data[name]), row.error ? 'Error' : 'Valid', row.error || '—'];
        values.forEach((value, index) => {
          const td = document.createElement('td');
          if (index === values.length - 2) {
            const badge = document.createElement('span');
            badge.className = `badge-status ${row.error ? 'danger' : 'success'}`;
            badge.textContent = value;
            td.append(badge);
          } else td.textContent = value;
          tr.append(td);
        });
        tableBody.append(tr);
      });
      table.append(head, tableBody); wrap.append(table);
      result.replaceChildren(summary, wrap);
      confirm.disabled = valid === 0;
    }

    input.addEventListener('change', async () => {
      rows = []; confirm.disabled = true; result.textContent = '';
      const file = input.files[0]; if (!file) return;
      if (!/\.csv$/i.test(file.name) || (file.type && !['text/csv', 'text/plain', 'application/vnd.ms-excel'].includes(file.type))) { result.textContent = 'Choose a .csv file.'; return; }
      if (file.size > maxBytes) { result.textContent = 'CSV file must be 2 MB or smaller.'; return; }
      try { rows = prepare(await file.text(), config); showPreview(); }
      catch (error) { result.textContent = error.message; }
    });
    confirm.addEventListener('click', () => {
      if (confirm.disabled || !config.allowed()) return;
      const valid = rows.filter(row => !row.error);
      if (!valid.length) return;
      confirm.disabled = true; confirm.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Importing...';
      window.setTimeout(() => {
        try {
          valid.forEach(row => config.save(row.value));
          config.afterImport();
          window.bootstrap.Modal.getOrCreateInstance(modal).hide();
          window.PharmaCareComponents.showToast('success', `${valid.length} ${config.title.toLowerCase()} imported; ${rows.length - valid.length} invalid row${rows.length - valid.length === 1 ? '' : 's'} skipped.`);
        } catch (error) {
          confirm.disabled = false; confirm.textContent = `Import ${config.title}`;
          result.textContent = `Import failed: ${error.message}`;
        }
      }, 120);
    });
    modal.addEventListener('hidden.bs.modal', () => { dialog.classList.remove('modal-lg'); }, { once: true });
    modal.addEventListener('shown.bs.modal', () => input.focus(), { once: true });
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
  }

  return { download, open };
})();
