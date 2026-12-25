@php($basis = $bill->detail->basis)
<p>{{ \App\Models\RentalBillDetail::LABELS[$bill->detail->particulars] }}</p>
@if(!empty($basis['business_name']))<p>{{ $basis['business_name'] }}</p>@endif
<p>{{ $basis['section_name'] ?? '—' }} · {{ $basis['stall_category_name'] ?? '—' }} · {{ $basis['business_category_name'] ?? '—' }}</p>
<p>{{ ucfirst($basis['location_type'] ?? 'Unclassified') }} · {{ $basis['floor_area'] ?? '—' }} sq. m.</p>
@if(isset($basis['rental_rate_sqm'], $basis['daily_rental']))
    <p>Base rate PHP {{ $basis['rental_rate_sqm'] }}/sq. m/day · PHP {{ $basis['daily_rental'] }} daily</p>
@endif
@if($bill->detail->computed_amount !== null)
    <p>{{ $bill->detail->billing_days }} billing days · Computed PHP {{ $bill->detail->computed_amount }}</p>
    @if($bill->detail->amount_overridden)<p class="font-semibold">Manual final amount PHP {{ $bill->amount }}</p>@endif
@endif
@if($bill->detail->remarks !== null)<p class="mt-2">{{ $bill->detail->remarks }}</p>@endif
@foreach($basis['warnings'] ?? [] as $warning)
    <p class="notice mt-2">{{ $warning }}</p>
@endforeach
