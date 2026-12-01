@php($fallback = request()->boolean('deactivate') || $errors->has('reason'))
@if($fallback)
    <section id="tenant-deactivation" class="panel mb-5 max-w-xl" aria-labelledby="tenant-deactivation-title">
@else
    <dialog id="tenant-deactivation" class="w-11/12 max-w-lg max-h-[90vh] overflow-y-auto overscroll-contain rounded-xl p-5 sm:p-6 backdrop:bg-slate-900/50"
        aria-labelledby="tenant-deactivation-title" aria-describedby="tenant-deactivation-description">
@endif
    <h2 id="tenant-deactivation-title">Deactivate Tenant Account?</h2>
    <p id="tenant-deactivation-description" class="mt-3 text-sm text-slate-700">This tenant will become inactive and will no longer be available for new stall assignments. Existing records and transaction history will be preserved.</p>
    @if($hasAccountObligations)
        <p class="notice mt-3">This tenant has active stall assignments, lease history or an outstanding balance. Deactivation leaves these records and obligations in place.</p>
    @endif
    <form id="deactivate-tenant-form" method="post" action="{{ route('tenants.account-status', $record->id) }}" class="mt-4">
        @csrf
        <input type="hidden" name="status" value="inactive">
        <label for="deactivate-reason">Reason (optional)</label>
        <textarea id="deactivate-reason" name="reason" rows="2" maxlength="1000" @include('components.field-error-attributes', ['field'=>'reason','id'=>'deactivate-reason'])>{{ old('reason') }}</textarea>
        @include('components.field-error', ['field'=>'reason','id'=>'deactivate-reason'])
    </form>
    <div class="flex flex-wrap gap-2 mt-4">
        <button form="deactivate-tenant-form" type="submit" class="btn danger">Deactivate Account</button>
        @if($fallback)
            <a class="btn secondary" href="{{ route('records.show', ['tenants',$record->id,'tab'=>$tab]) }}">Cancel</a>
        @else
            <form method="dialog"><button type="submit" class="btn secondary" autofocus>Cancel</button></form>
        @endif
    </div>
@if($fallback)
    </section>
@else
    </dialog>
@endif
