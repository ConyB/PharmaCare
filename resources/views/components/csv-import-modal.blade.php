{{--
  The large CSV import modal (a list page's "Import CSV" button opens it). It has its own markup because the
  Blade layout has no shared #appModal. No fetch or JSON: choosing a file submits the upload form (csv-upload.js),
  the server redirects back and this modal reopens with the preview, and Confirm is a normal POST.
  <x-csv-import-modal :module="$import" :state="$importState" />
  The page's header gets: <button type="button" class="btn btn-outline-primary" data-csv-open><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button>
                          <a class="btn btn-outline-primary" href="{{ route('imports.template', $import->slug()) }}"><i data-lucide="download" aria-hidden="true"></i>Download Template</a>
  $module is the page's CsvImportModule; $state is CsvImportService::pageState() (open, preview, error).
  Everything shown comes from the server and is escaped.
--}}
@props(['module', 'state'])
@php
    $preview = $state['preview'];
    $error = $state['error'] ?? $errors->getBag('csv_import')->first('file');
    $required = array_keys(array_filter($module->columns()));
    $optional = array_keys(array_filter($module->columns(), fn (bool $isRequired): bool => ! $isRequired));
    $label = 'Import '.$module->title();
@endphp
@push('scripts')
  <script src="{{ asset('assets/js/csv-upload.js') }}"></script>
@endpush
@push('modals')
  <div class="modal fade" id="csv-import" tabindex="-1" aria-labelledby="csv-import-title" aria-hidden="true" data-csv-modal @if ($state['open']) data-reopen @endif>
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content app-modal-content">
        <div class="modal-header">
          <h2 class="modal-title h5" id="csv-import-title">Import {{ $module->title() }} CSV</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <p class="mb-2">{{ $module->helpText() }}</p>
          <p class="small mb-3">Required: {{ implode(', ', $required) }}. Optional: {{ $optional ? implode(', ', $optional) : 'none' }}.</p>

          <form method="POST" action="{{ route('imports.upload', $module->slug()) }}" enctype="multipart/form-data" data-csv-upload>
            @csrf
            <label class="form-label" for="csvImportFile">Choose CSV file</label>
            <input class="form-control" id="csvImportFile" type="file" name="file" accept=".csv,text/csv">
          </form>

          <div class="mt-3" id="csvImportResult" aria-live="polite" data-csv-result>
            @if ($error)
              <div class="alert alert-danger py-2 mb-3" role="alert">{{ $error }}</div>
            @endif
            @if ($preview)
              <p class="mb-2">{{ $preview->total() }} total · {{ $preview->validCount() }} valid · {{ $preview->invalidCount() }} invalid</p>
              <div class="table-responsive csv-import-preview">
                <table class="table app-table">
                  <thead>
                    <tr>
                      <th>Row</th>
                      @foreach ($module->previewColumns() as $column)<th>{{ $column }}</th>@endforeach
                      <th>Status</th><th>Reason</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($preview->rows as $row)
                      <tr>
                        <td>{{ $row['number'] }}</td>
                        @foreach ($module->previewColumns() as $column)<td>{{ $row['cells'][$column] !== '' ? $row['cells'][$column] : '—' }}</td>@endforeach
                        <td><span class="badge-status {{ $row['error'] ? 'danger' : 'success' }}">{{ $row['error'] ? 'Error' : 'Valid' }}</span></td>
                        <td>{{ $row['error'] ?? '—' }}</td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            @endif
          </div>
        </div>

        @if ($preview)
          {{-- Confirm sends only the upload's token. The server re-reads and re-checks the file itself. --}}
          <form method="POST" action="{{ route('imports.confirm', $module->slug()) }}" data-once>
            @csrf
            <input type="hidden" name="token" value="{{ $preview->token }}">
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary" data-csv-import-button data-busy-label="Importing..." @disabled($preview->validCount() === 0)>{{ $label }}</button>
            </div>
          </form>
        @else
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="button" class="btn btn-primary" disabled>{{ $label }}</button>
          </div>
        @endif
      </div>
    </div>
  </div>
@endpush
