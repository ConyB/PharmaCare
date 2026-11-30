<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Customers (full pages, as in the frozen screen). The controller authorizes, reads and answers.
 * Sales and prescriptions do not exist until L12-L14, so every figure that comes from them shows a dash.
 */
class CustomerController extends Controller
{
    private const PER_PAGE = 5;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Customer::class);

        $organizationId = $request->user()->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        $customers = Customer::forOrganization($organizationId)
            // Notes are never read for the list (nor searched): a customer's notes may hold medical details.
            ->select(['id', 'organization_id', 'name', 'phone', 'email', 'address', 'status'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($customers->isEmpty() && $customers->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($customers->url($customers->lastPage()));
        }

        return view('customers.index', [
            'customers' => $customers,
            'hasAny' => $customers->total() > 0 || Customer::forOrganization($organizationId)->exists(),
            'search' => $search,
        ]);
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        return view('customers.show', ['customer' => $customer]);
    }
}
