<?php

namespace App\Http\Controllers;

use App\Services\CsvImport\CsvImportException;
use App\Services\CsvImport\CsvImportModule;
use App\Services\CsvImport\CsvImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The shared CSV import for every module that offers it (the {module} in the URL is a CsvImportModule
 * from config/csv_import.php). The controller checks the module's Add permission, calls the service and
 * redirects back to the module's list page, where the import modal shows the preview.
 */
class CsvImportController extends Controller
{
    /** Headers only, as the prototype's template download. */
    public function template(Request $request, CsvImportModule $module): Response
    {
        abort_unless($module->authorize($request->user()), 403);

        return response(implode(',', array_keys($module->columns()))."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$module->slug().'-import-template.csv"',
        ]);
    }

    public function upload(Request $request, CsvImportModule $module, CsvImportService $service): RedirectResponse
    {
        abort_unless($module->authorize($request->user()), 403);

        try {
            $service->store($module, $request->user(), $request->file('file'));
        } catch (CsvImportException $exception) {
            // A bad FILE is shown inside the reopened modal (its own error bag, so the shared
            // "Please correct the highlighted fields." toast does not appear).
            return $this->back($module, 'error')->withErrors(['file' => $exception->getMessage()], 'csv_import');
        }

        return $this->back($module, 'preview');
    }

    public function confirm(Request $request, CsvImportModule $module, CsvImportService $service): RedirectResponse
    {
        abort_unless($module->authorize($request->user()), 403);

        $token = $request->input('token');

        try {
            $result = $service->confirm($module, $request->user(), is_string($token) ? $token : '');
        } catch (CsvImportException $exception) {
            return match ($exception->kind) {
                // A newer upload exists: say so and open the modal on the newest preview.
                'stale' => $this->back($module, 'preview')->with('toast', ['type' => 'warning', 'message' => $exception->getMessage()]),
                'expired' => $this->back($module, null)->with('toast', ['type' => 'warning', 'message' => $exception->getMessage()]),
                'done' => $this->back($module, null)->with('toast', ['type' => 'info', 'message' => $exception->getMessage()]),
                // A failed import or no valid row: back to the modal with the message and the file kept.
                default => $this->back($module, 'preview')->withErrors(['file' => $exception->getMessage()], 'csv_import'),
            };
        }

        $skipped = $result->invalidCount();
        $imported = $result->validCount();

        // The success toast is flashed only now, after the transaction has committed.
        return $this->back($module, null)->with('toast', ['type' => 'success', 'message' => sprintf(
            '%d %s imported; %d invalid %s skipped.',
            $imported,
            $imported === 1 ? $module->singular() : mb_strtolower($module->title()),
            $skipped,
            $skipped === 1 ? 'row' : 'rows',
        )]);
    }

    /**
     * Back to the module's list page. $show says what the page should do with the import modal:
     * 'preview' (open it on the preview), 'error' (open it with the error) or null (leave it closed).
     */
    private function back(CsvImportModule $module, ?string $show): RedirectResponse
    {
        $redirect = redirect()->route($module->indexRoute());

        return $show === null ? $redirect : $redirect->with('csv_import_open', [$module->slug() => $show]);
    }
}
