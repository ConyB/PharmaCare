<?php

namespace App\Http\Controllers;

use App\Enums\PrescriptionStatus;
use App\Enums\RecordStatus;
use App\Enums\SaleStatus;
use App\Exceptions\PrescriptionRuleViolation;
use App\Http\Requests\StorePrescriptionRequest;
use App\Http\Requests\UpdatePrescriptionRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Sale;
use App\Services\PrescriptionService;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\PrescriptionBranchGuard;
use App\Support\PrescriptionFieldRules;
use App\Support\PrescriptionSaveToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Pharmacy > Prescriptions (L14, plan D23): full pages, as in the frozen screen, for the Administrator and the
 * Pharmacist in the ACTIVE branch (PrescriptionBranchGuard). The Cashier never gets here (role middleware). The
 * controller authorizes, reads and answers; every write is PrescriptionService's, and nothing here touches stock.
 */
class PrescriptionController extends Controller
{
    private const PER_PAGE = 5;

    public function __construct(private readonly PrescriptionBranchGuard $guard) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Prescription::class);

        $branch = $this->guard->branch($request);
        $organizationId = $request->user()->organization_id;

        $search = ListFilter::text('search');
        $status = PrescriptionStatus::tryFrom(ListFilter::text('status'));
        $from = ListFilter::date('from');
        $to = ListFilter::date('to');
        $invalidRange = $from !== null && $to !== null && $from > $to;

        $prescriptions = Prescription::forOrganization($organizationId)
            ->inBranch($branch)
            ->with(['customer:id,name', 'completedSale:id,prescription_id,sale_reference'])
            ->withCount('items')
            ->when($invalidRange, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                // The frozen search: reference, customer ("Walk-in / unlinked" when there is none), prescriber and the
                // prescribed medicines' names.
                $query->where(fn (Builder $match) => $match
                    ->where('prescription_reference', 'like', $like)
                    ->orWhere('prescriber_name', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('items.medicine', fn (Builder $medicine) => $medicine->where('name', 'like', $like))
                    ->when(str_contains('walk-in / unlinked', mb_strtolower($search)), fn (Builder $unlinked) => $unlinked->orWhereNull('customer_id')));
            })
            ->when($status, fn (Builder $query, PrescriptionStatus $wanted) => $query->where('status', $wanted->value))
            ->when($from, fn (Builder $query, string $date) => $query->where('prescription_date', '>=', $date))
            ->when($to, fn (Builder $query, string $date) => $query->where('prescription_date', '<=', $date))
            // Newest prescription date first; the id keeps equal dates in a stable order (the frozen sort).
            ->orderByDesc('prescription_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($prescriptions->isEmpty() && $prescriptions->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($prescriptions->url($prescriptions->lastPage()));
        }

        $filtered = $search !== '' || $status !== null || $from !== null || $to !== null;

        return view('prescriptions.index', [
            'prescriptions' => $prescriptions,
            'branch' => $branch,
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'invalidRange' => $invalidRange,
            'filtered' => $filtered,
            // The frozen empty state differs when the branch has no prescriptions at all.
            'anyRecorded' => ! $filtered ? $prescriptions->total() > 0 : Prescription::forOrganization($organizationId)->inBranch($branch)->exists(),
        ]);
    }

    public function show(Request $request, Prescription $prescription): View
    {
        Gate::authorize('view', $prescription);

        $this->guard->sameBranch($request, $prescription);

        // Its sales are in its own branch (the checkout's), which is the active one here, so every role that gets here
        // may open them (SalePolicy: the Cashier never gets here).
        $prescription->load([
            'branch:id,name', 'customer', 'creator:id,name', 'items.medicine',
            'sales:id,prescription_id,sale_reference,status,cancelled_at', 'sales.receipt:id,sale_id,receipt_number',
        ]);
        $completedSale = $prescription->sales->first(fn (Sale $sale): bool => $sale->status === SaleStatus::Completed);

        return view('prescriptions.show', [
            'prescription' => $prescription,
            'completedSale' => $completedSale,
            'cancelledSales' => $prescription->sales->filter(fn (Sale $sale): bool => $sale->status === SaleStatus::Cancelled)->values(),
            // The frozen details(): Dispense while Pending or Processing and no sale was completed.
            'canDispense' => $prescription->isOpen() && $completedSale === null,
            // The active branch's saleable units of each prescribed medicine (informational; checkout decides).
            'stock' => $this->saleableStock($request, $prescription),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Prescription::class);

        $branch = $this->guard->branch($request);

        return view('prescriptions.create', [
            ...$this->formData($request, $branch, null),
            'token' => PrescriptionSaveToken::issue(),
        ]);
    }

    public function store(StorePrescriptionRequest $request, PrescriptionService $service): RedirectResponse
    {
        $branch = $this->guard->branch($request);
        $user = $request->user();

        // The branch the form showed may differ from the working branch now (the Administrator switched branch in another
        // tab). The posted value is only COMPARED with the server's branch, never used to choose it.
        $shown = $request->input('form_branch_id');

        if (! is_string($shown) || $shown !== (string) $branch->id) {
            return $this->rejected(new PrescriptionRuleViolation('The working branch changed after you opened this form. It is now '.$branch->name.'. Check the branch, then save again.', 'form'));
        }

        $token = new PrescriptionSaveToken($user, $request->saveToken());

        if (! $token->claim()) {
            return $this->repeated($request, $token);
        }

        try {
            $prescription = $service->create($user, $branch, $request->prescriptionData(), $request->prescriptionItems());
        } catch (PrescriptionRuleViolation $violation) {
            $token->release();

            return $this->rejected($violation);
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        // Only now, after the commit, is the token remembered as saved.
        $token->markSaved($prescription->id);

        return redirect()->route('prescriptions.show', $prescription)->with('toast', ['type' => 'success', 'message' => 'Prescription recorded successfully.']);
    }

    public function edit(Request $request, Prescription $prescription): View
    {
        Gate::authorize('update', $prescription);

        $branch = $this->guard->sameBranch($request, $prescription);

        // Dispensed and cancelled prescriptions are history: the frozen "cannot be edited" page, never the form.
        if (! $prescription->isOpen()) {
            return view('prescriptions.locked', ['prescription' => $prescription]);
        }

        $prescription->load('items');

        return view('prescriptions.edit', [
            ...$this->formData($request, $branch, $prescription),
            'fingerprint' => PrescriptionFieldRules::fingerprint($prescription->customer_id, $prescription->items),
        ]);
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription, PrescriptionService $service): RedirectResponse
    {
        $branch = $this->guard->sameBranch($request, $prescription);

        try {
            $service->update($request->user(), $branch, $prescription, $request->prescriptionData(), $request->prescriptionItems(), $request->fingerprint());
        } catch (PrescriptionRuleViolation $violation) {
            if ($violation->toast) {
                return redirect()->route('prescriptions.show', $prescription)->with('toast', ['type' => 'error', 'message' => $violation->getMessage()]);
            }

            return $this->rejected($violation);
        }

        return redirect()->route('prescriptions.show', $prescription)->with('toast', ['type' => 'success', 'message' => 'Prescription updated successfully.']);
    }

    /** Start processing (Pending to Processing). A second click is a warning toast; nothing changes. */
    public function process(Request $request, Prescription $prescription, PrescriptionService $service): RedirectResponse
    {
        Gate::authorize('changeStatus', $prescription);

        $branch = $this->guard->sameBranch($request, $prescription);

        try {
            $service->process($request->user(), $branch, $prescription);
        } catch (PrescriptionRuleViolation $violation) {
            return $this->backTo($prescription)->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return $this->backTo($prescription)->with('toast', ['type' => 'success', 'message' => 'Prescription marked as processing.']);
    }

    /** Cancel before dispensing (Pending or Processing to Cancelled, for good). A second click is a warning toast. */
    public function cancel(Request $request, Prescription $prescription, PrescriptionService $service): RedirectResponse
    {
        Gate::authorize('changeStatus', $prescription);

        $branch = $this->guard->sameBranch($request, $prescription);

        try {
            $service->cancel($request->user(), $branch, $prescription);
        } catch (PrescriptionRuleViolation $violation) {
            return $this->backTo($prescription)->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return $this->backTo($prescription)->with('toast', ['type' => 'success', 'message' => 'Prescription cancelled.']);
    }

    /** Back to the page the button was on (the list keeps its filters), else the prescription. */
    private function backTo(Prescription $prescription): RedirectResponse
    {
        return back(fallback: route('prescriptions.show', $prescription));
    }

    /**
     * Back to the form with what was typed. A rule with a field shows under that field (`items` is the line under the
     * items, `form` the top of the form); the cells mark the item rows. The shared toast says "Please correct the
     * highlighted fields."
     */
    private function rejected(PrescriptionRuleViolation $violation): RedirectResponse
    {
        return back()->withInput()->withErrors([$violation->field ?? 'form' => $violation->getMessage(), ...$violation->cells]);
    }

    /**
     * The token was already used. If it made a prescription of this user's own, go there; if the first request is still
     * saving, say so. Never a second prescription, never somebody else's.
     */
    private function repeated(Request $request, PrescriptionSaveToken $token): RedirectResponse
    {
        $savedId = $token->savedPrescriptionId();

        $saved = $savedId === null ? null : Prescription::forOrganization($request->user()->organization_id)
            ->where('created_by', $request->user()->id)
            ->whereKey($savedId)
            ->first();

        if ($saved !== null) {
            return redirect()->route('prescriptions.show', $saved)->with('toast', ['type' => 'info', 'message' => 'This prescription was already saved.']);
        }

        return $this->rejected(new PrescriptionRuleViolation('This prescription is already being saved. Wait a moment, then check the Prescriptions list before saving again.', 'form'));
    }

    /**
     * What the Add / Edit form shows. Customers: the Active ones plus the prescription's current one ("Inactive — current
     * link"). Medicines: the Active ones plus the prescription's current ones ("(Inactive)"). The rows start from what
     * was typed when a save failed, else the prescription's items, else one empty row.
     *
     * @return array<string, mixed>
     */
    private function formData(Request $request, Branch $branch, ?Prescription $prescription): array
    {
        $organizationId = $request->user()->organization_id;
        $currentMedicineIds = $prescription?->items->pluck('medicine_id')->all() ?? [];

        $customers = Customer::forOrganization($organizationId)
            ->where(fn (Builder $query) => $query->where('status', RecordStatus::Active)->when($prescription?->customer_id, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'status']);

        $medicines = Medicine::forOrganization($organizationId)
            ->where(fn (Builder $query) => $query->where('status', RecordStatus::Active)->when($currentMedicineIds !== [], fn (Builder $q) => $q->orWhereIn('id', $currentMedicineIds)))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'strength', 'status']);

        return [
            'branch' => $branch,
            'prescription' => $prescription,
            'customers' => $customers,
            'medicines' => $medicines,
            'rows' => $this->rows($prescription),
            'maxItems' => PrescriptionFieldRules::MAX_ITEMS,
        ];
    }

    /**
     * The item rows to show. Every value is plain text (old input from a hand-made request is never printed as an array).
     *
     * @return list<array{medicine_id: string, quantity: string, dosage_instructions: string, duration: string, notes: string}>
     */
    private function rows(?Prescription $prescription): array
    {
        $fields = ['medicine_id', 'quantity', 'dosage_instructions', 'duration', 'notes'];
        $empty = array_fill_keys($fields, '');
        $old = old('items');

        if (is_array($old)) {
            $rows = array_map(
                fn (mixed $row): array => array_combine($fields, array_map(fn (string $field): string => is_array($row) && is_scalar($row[$field] ?? null) ? (string) $row[$field] : '', $fields)),
                array_slice(array_values($old), 0, PrescriptionFieldRules::MAX_ITEMS),
            );

            return $rows === [] ? [$empty] : $rows;
        }

        if ($prescription !== null && $prescription->items->isNotEmpty()) {
            return $prescription->items->map(fn ($item): array => [
                'medicine_id' => (string) $item->medicine_id,
                'quantity' => (string) $item->quantity,
                'dosage_instructions' => (string) $item->dosage_instructions,
                'duration' => (string) $item->duration,
                'notes' => (string) $item->notes,
            ])->all();
        }

        return [$empty];
    }

    /**
     * Saleable units per prescribed medicine in the active branch (the Current Stock figure).
     *
     * @return Collection<int, int>
     */
    private function saleableStock(Request $request, Prescription $prescription): Collection
    {
        $ids = $prescription->items->pluck('medicine_id')->unique()->values()->all();

        if ($ids === []) {
            return collect();
        }

        $stock = CurrentStock::forRequest($request);

        return $stock->addTo(Medicine::forOrganization($stock->organizationId)->whereIn('medicines.id', $ids))
            ->get()
            ->mapWithKeys(fn (Medicine $medicine): array => [$medicine->id => (int) $medicine->saleable_stock]);
    }
}
