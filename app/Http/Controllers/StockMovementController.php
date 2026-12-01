<?php

namespace App\Http\Controllers;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inventory > Stock Movements (L11A): the read-only ledger of the ACTIVE branch, newest first. Every movement, option and
 * card is scoped to the organization and the active branch. Nothing here (or anywhere) edits or deletes a movement.
 */
class StockMovementController extends Controller
{
    private const PER_PAGE = 10;

    /** The Date select (frozen): all, today, the last 7 or 30 days (today included), or a custom range. */
    private const PRESETS = ['all', 'today', '7', '30', 'custom'];

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', StockMovement::class);

        // The active branch and ONE "today" (Africa/Kampala) for the presets, the Today card and the batch modals.
        $stock = CurrentStock::forRequest($request);
        $organizationId = $stock->organizationId;
        $today = $stock->today;
        $ledger = fn (): Builder => StockMovement::forOrganization($organizationId)->inBranch($stock->branch);

        // Filter options: only the movement types and the users that appear in this branch's movements (so no other
        // branch's staff are listed); the medicines are the organization's catalog, as frozen.
        $types = $ledger()->toBase()->distinct()->pluck('movement_type')
            ->map(fn (string $type): ?MovementType => MovementType::tryFrom($type))->filter()->sortBy(fn (MovementType $type): string => $type->label())->values();
        $medicines = Medicine::forOrganization($organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $users = User::forOrganization($organizationId)->whereIn('id', $ledger()->select('user_id'))->orderBy('name')->orderBy('id')->get(['id', 'name']);

        // Every value the browser sends is checked against what is offered; anything else is no filter.
        $search = ListFilter::text('search');
        $direction = MovementDirection::tryFrom(ListFilter::text('direction'));
        $type = $types->first(fn (MovementType $offered): bool => $offered->value === ListFilter::text('type'));
        $medicineId = $this->offeredId(ListFilter::text('medicine'), $medicines->modelKeys());
        $userId = $this->offeredId(ListFilter::text('user'), $users->modelKeys());
        $preset = in_array(ListFilter::text('date'), self::PRESETS, true) ? ListFilter::text('date') : 'all';
        $from = ListFilter::date('from');
        $to = ListFilter::date('to');
        $invalidRange = $from !== null && $to !== null && $from > $to;

        // The preset and From / To both apply (frozen); choosing a date switches the select to Custom Range in the browser.
        $presetStart = match ($preset) {
            'today' => $today,
            '7' => $today->subDays(6),
            '30' => $today->subDays(29),
            default => null,
        };

        $movements = $ledger()
            ->with([
                'medicine:id,name,generic_name,strength,dosage_form,unit,status',
                // The batch of a movement is in the movement's branch by construction; the scope makes sure of it anyway.
                'batch' => fn ($query) => $query->forOrganization($organizationId)->inBranch($stock->branch)
                    ->with(['supplier:id,name', 'purchaseItem:id,purchase_id', 'purchaseItem.purchase:id,purchase_reference']),
                'user:id,name,role_id',
                'user.role',
            ])
            ->when($invalidRange, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->whereHas('medicine', fn (Builder $medicine) => $medicine->where(fn (Builder $name) => $name->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)))
                    ->orWhereHas('batch', fn (Builder $batch) => $batch->where('batch_number', 'like', $like))
                    ->orWhere('reference_number', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)));
            })
            ->when($direction, fn (Builder $query, MovementDirection $wanted) => $query->where('direction', $wanted->value))
            ->when($type, fn (Builder $query, MovementType $wanted) => $query->where('movement_type', $wanted->value))
            ->when($medicineId, fn (Builder $query, int $id) => $query->where('medicine_id', $id))
            ->when($userId, fn (Builder $query, int $id) => $query->where('user_id', $id))
            ->when($presetStart, fn (Builder $query, CarbonImmutable $start) => $query->where('occurred_at', '>=', $start->format('Y-m-d H:i:s')))
            ->when($preset === 'today', fn (Builder $query) => $query->where('occurred_at', '<', $today->addDay()->format('Y-m-d H:i:s')))
            ->when($from, fn (Builder $query, string $date) => $query->where('occurred_at', '>=', $date.' 00:00:00'))
            ->when($to, fn (Builder $query, string $date) => $query->where('occurred_at', '<', Carbon::parse($date)->addDay()->toDateString().' 00:00:00'))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        if ($movements->isEmpty() && $movements->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($movements->url($movements->lastPage()));
        }

        // The cards count every movement of the branch, whatever the filters are (frozen).
        $cards = $ledger()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN quantity ELSE 0 END), 0) AS units_in', [MovementDirection::In->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN quantity ELSE 0 END), 0) AS units_out', [MovementDirection::Out->value])
            ->selectRaw('COALESCE(SUM(occurred_at >= ? AND occurred_at < ?), 0) AS today', [$today->format('Y-m-d H:i:s'), $today->addDay()->format('Y-m-d H:i:s')])
            ->first();

        $hasSearch = $search !== '';
        $hasFilters = $direction !== null || $type !== null || $medicineId !== null || $userId !== null || $preset !== 'all' || $from !== null || $to !== null;

        return view('inventory.stock-movements.index', [
            'stock' => $stock,
            'branch' => $stock->branch,
            'cards' => $cards,
            'movements' => $movements,
            'types' => $types,
            'medicines' => $medicines,
            'users' => $users,
            'direction' => $direction,
            'type' => $type,
            'medicineId' => $medicineId,
            'userId' => $userId,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'invalidRange' => $invalidRange,
            'hasSearch' => $hasSearch,
            'hasFilters' => $hasFilters,
        ]);
    }

    /**
     * The id when it is one of the offered options, else null (no filter).
     *
     * @param  list<int>  $offered
     */
    private function offeredId(string $wanted, array $offered): ?int
    {
        return ctype_digit($wanted) && in_array((int) $wanted, $offered, true) ? (int) $wanted : null;
    }
}
