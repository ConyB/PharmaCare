<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\CustomerCsvImport;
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

    public function index(Request $request, CsvImportService $csvImport, CustomerCsvImport $import): View|RedirectResponse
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
            // All three roles may import (Add permission), so the import modal is always on the page.
            'import' => $import,
            'importState' => $csvImport->pageState($import, $request->user()),
        ]);
    }

    public function show(Customer $customer): View
    {
        Gate::authorize('view', $customer);

        return view('customers.show', ['customer' => $customer]);
    }

    public function create(): View
    {
        Gate::authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        // organization_id comes from the signed-in user and a new customer is always Active (Customer::addTo).
        $customer = Customer::addTo($request->user()->organization_id, $request->customerData());

        return redirect()->route('customers.show', $customer)->with('toast', ['type' => 'success', 'message' => 'Customer added successfully.']);
    }

    public function edit(Customer $customer): View
    {
        Gate::authorize('update', $customer);

        return view('customers.edit', ['customer' => $customer]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        // Eloquent saves only the columns that changed, so the status is never written by an edit (an Administrator
        // may have deactivated this customer while the form was open), and a Cashier's data has no notes at all.
        $customer->fill($request->customerData())->save();

        return redirect()->route('customers.show', $customer)->with('toast', ['type' => 'success', 'message' => 'Customer updated successfully.']);
    }

    public function deactivate(Customer $customer): RedirectResponse
    {
        return $this->changeStatus($customer, RecordStatus::Inactive, 'Customer deactivated successfully.', 'This customer is already inactive.');
    }

    public function activate(Customer $customer): RedirectResponse
    {
        return $this->changeStatus($customer, RecordStatus::Active, 'Customer activated successfully.', 'This customer is already active.');
    }

    /**
     * One conditional UPDATE: it changes the row only if it is not already in the wanted status, so repeating the
     * request (or two at once) can never flip the status back.
     */
    private function changeStatus(Customer $customer, RecordStatus $wanted, string $success, string $already): RedirectResponse
    {
        Gate::authorize('changeStatus', $customer);

        $changed = Customer::forOrganization($customer->organization_id)
            ->whereKey($customer->id)
            ->where('status', '!=', $wanted->value)
            ->update(['status' => $wanted->value, 'updated_at' => now()]);

        return back()->with('toast', $changed > 0
            ? ['type' => 'success', 'message' => $success]
            : ['type' => 'info', 'message' => $already]);
    }
}
