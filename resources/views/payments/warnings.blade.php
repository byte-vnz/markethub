@if(session('payment_warnings'))
    <ul class="notice warning mb-5 list-disc list-inside" aria-label="Payment warnings">
        @foreach(session('payment_warnings') as $warning)
            <li>{{ $warning }}</li>
        @endforeach
    </ul>
@endif
