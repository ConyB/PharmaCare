<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Models\Supplier;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Procurement > Suppliers. The list is one page; Details, Add and Edit are modals on it (as in the frozen screen).
 * The controller authorizes, reads and answers. Purchase history does not exist until L9.
 */
class SupplierController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        $user = $request->user();
        $organizationId = $user->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        $suppliers = Supplier::forOrganization($organizationId)
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)
                    ->orWhere('contact_person', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($suppliers->isEmpty() && $suppliers->total() > 0) {
            // Keep the flashed toast (and the import modal's state) alive for the page we are redirected to.
            $request->session()->reflash();

            return redirect()->to($suppliers->url($suppliers->lastPage()));
        }

        // The summary counts the whole organization, whatever the filters are.
        $counts = Supplier::forOrganization($organizationId)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $active = (int) ($counts[RecordStatus::Active->value] ?? 0);
        $inactive = (int) ($counts[RecordStatus::Inactive->value] ?? 0);

        return view('procurement.suppliers.index', [
            'suppliers' => $suppliers,
            'total' => $active + $inactive,
            'active' => $active,
            'inactive' => $inactive,
            // The Add, Edit and status buttons exist only for a user who may change suppliers.
            'canManage' => $user->can('create', Supplier::class),
        ]);
    }
}
