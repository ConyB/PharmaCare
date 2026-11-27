<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Http\Requests\PreviewItemRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Developer-only page (local and testing) to try the shared components in a browser.
 * It lists invented placeholder rows, validates the demo forms and flashes a toast.
 * It never writes a record: nothing here touches the database.
 */
class ComponentPreviewController extends Controller
{
    private const PER_PAGE = 5;

    private const ITEM_COUNT = 12;

    public function show(): View
    {
        $search = mb_strtolower(trim((string) request('search', '')));
        $status = (string) request('status', 'all');

        $items = $this->items()
            ->when($search !== '', fn (Collection $rows) => $rows->filter(
                fn (array $row) => str_contains(mb_strtolower($row['name'].' '.$row['description']), $search),
            ))
            ->when(RecordStatus::tryFrom($status), fn (Collection $rows, RecordStatus $wanted) => $rows->where('status', $wanted->value))
            ->values();

        $page = max(1, (int) request('page', 1));
        $paginator = (new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
            ['path' => request()->url()],
        ))->appends(request()->except('page'));

        return view('preview.components', ['items' => $paginator]);
    }

    public function store(PreviewItemRequest $request): RedirectResponse
    {
        return $this->demoToast('"'.$request->validated('name').'" would be added.');
    }

    public function update(PreviewItemRequest $request, int $item): RedirectResponse
    {
        abort_unless($this->items()->contains('id', $item), 404);

        return $this->demoToast('"'.$request->validated('name').'" would be saved.');
    }

    public function toggle(int $item): RedirectResponse
    {
        $row = $this->items()->firstWhere('id', $item);
        abort_if($row === null, 404);

        return $this->demoToast('"'.$row['name'].'" would be '.($row['status'] === 'Active' ? 'deactivated' : 'activated').'.');
    }

    private function demoToast(string $message): RedirectResponse
    {
        return redirect()->route('preview.components')->with('toast', [
            'type' => 'success',
            'message' => 'Demo only: '.$message.' Nothing was saved.',
        ]);
    }

    /**
     * Invented placeholder rows, not application data.
     *
     * @return Collection<int, array{id: int, name: string, description: string, status: string}>
     */
    private function items(): Collection
    {
        return collect(range(1, self::ITEM_COUNT))->map(fn (int $number) => [
            'id' => $number,
            'name' => 'Sample item '.chr(64 + $number),
            'description' => 'Placeholder description '.$number,
            'status' => $number % 2 === 0 ? 'Inactive' : 'Active',
        ]);
    }
}
