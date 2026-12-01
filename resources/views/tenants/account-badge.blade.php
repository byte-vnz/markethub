<span class="{{ $record->isActiveAccount() ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }} inline-block rounded-full px-2.5 py-1 text-xs font-semibold">
    {{ $record->isActiveAccount() ? 'Active' : 'Inactive' }}
</span>
