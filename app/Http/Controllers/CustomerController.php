<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\Prescription;
use App\Policies\PrescriptionPolicy;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\CustomerCsvImport;
use App\Support\ActiveBranch;
use App\Support\CustomerSalesSummary;
use App\Support\ListFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Customers (full pages, as in the frozen screen). The controller authorizes, reads and answers.
 * The sales figures (L12) come from CustomerSalesSummary; the Prescription History (L14) from PrescriptionPolicy::limitToVisible.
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
            // Purchases, Last Purchase and the Sales button (L12): the sales this role may see (CustomerSalesSummary).
            'sales' => $this->salesSummary($request)->forCustomers($customers->modelKeys()),
            'hasAny' => $customers->total() > 0 || Customer::forOrganization($organizationId)->exists(),
            'search' => $search,
            // All three roles may import (Add permission), so the import modal is always on the page.
            'import' => $import,
            'importState' => $csvImport->pageState($import, $request->user()),
        ]);
    }

    public function show(Request $request, Customer $customer): View|RedirectResponse
    {
        Gate::authorize('view', $customer);

        $summary = $this->salesSummary($request);
        $sales = $summary->salesOf($customer);

        // A page number past the end of the customer's sales goes to the last real page.
        if ($sales->isEmpty() && $sales->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($sales->url($sales->lastPage()));
        }

        $prescriptions = $this->prescriptionHistory($request, $customer);

        // The same for the prescriptions' own page parameter.
        if ($prescriptions !== null && $prescriptions->isEmpty() && $prescriptions->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($prescriptions->url($prescriptions->lastPage()));
        }

        return view('customers.show', [
            'customer' => $customer,
            'figures' => $summary->forCustomer($customer),
            'sales' => $sales,
            'prescriptions' => $prescriptions,
        ]);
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

    /** The sales figures of the signed-in user, in the active branch (EnsureUserIsActive guarantees there is one). */
    /**
     * The customer's prescriptions this user may see (L14): the Administrator's of the whole organization, the
     * Pharmacist's of the active branch, newest first, 10 per page. Null for the Cashier, who has no Prescription History.
     *
     * @return LengthAwarePaginator<int, Prescription>|null
     */
    private function prescriptionHistory(Request $request, Customer $customer): ?LengthAwarePaginator
    {
        if (! $request->user()->can('viewPrescriptionHistory', Customer::class)) {
            return null;
        }

        $branch = app(ActiveBranch::class)->current($request);
        abort_if($branch === null, 403);

        return PrescriptionPolicy::limitToVisible(Prescription::query()->where('customer_id', $customer->id), $request->user(), $branch)
            ->orderByDesc('prescription_date')
            ->orderByDesc('id')
            ->paginate(10, ['id', 'prescription_reference', 'prescription_date', 'prescriber_name', 'status'], 'prescriptions_page')
            ->withQueryString()
            ->fragment('prescription-history');
    }

    private function salesSummary(Request $request): CustomerSalesSummary
    {
        $branch = app(ActiveBranch::class)->current($request);
        abort_if($branch === null, 403);

        return new CustomerSalesSummary($request->user(), $branch);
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
