{{-- Cancel before dispensing (Pending or Processing), with the frozen confirmation. $prescription; $class and $text: the
     list's small "Cancel" or the details page's "Cancel Prescription". --}}
<x-confirm-form :action="route('prescriptions.cancel', $prescription)" method="PATCH" title="Cancel prescription?"
  message="This cancels the prescription before dispensing. No stock or sales records will change."
  confirm-label="Cancel Prescription" :label="'Cancel '.$prescription->prescription_reference" :class="$class">
  <i data-lucide="circle-x" aria-hidden="true"></i><span>{{ $text }}</span>
</x-confirm-form>
