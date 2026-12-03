{{-- Process (Pending only), with the frozen confirmation. $prescription. --}}
<x-confirm-form :action="route('prescriptions.process', $prescription)" method="PATCH" title="Start processing prescription?"
  message="This updates the prescription workflow status only. No stock or sales records will change."
  confirm-label="Start Processing" :label="'Process '.$prescription->prescription_reference" class="btn btn-outline-primary prescription-action">
  <i data-lucide="loader-circle" aria-hidden="true"></i><span>Process</span>
</x-confirm-form>
