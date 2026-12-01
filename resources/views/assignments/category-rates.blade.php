@php
    $rateField = $rateField ?? 'category_rate_id';
    $rateId = $rateId ?? 'category-rate';
    $rateValue = $rateValue ?? old($rateField);
@endphp
<div data-rate-field>
    <label for="{{ $rateId }}">Tagged category rate</label>
    <select id="{{ $rateId }}" name="{{ $rateField }}" data-category-rate
        @include('components.field-error-attributes', ['field'=>$rateField,'id'=>$rateId,'hint'=>$rateId.'-hint'])>
        <option value="">Use the only tagged rate</option>
        @foreach($rateCategories as $category)
            @foreach($category->rentalRates as $rate)
                <option value="{{ $rate->id }}" data-category="{{ $category->id }}" @if($rateValue == $rate->id) selected @endif>
                    {{ $category->name }} · #{{ $rate->id }} · PHP {{ $rate->minimum_rate }}–{{ $rate->maximum_rate }}/sqm{{ $rate->reference_document ? ' · '.$rate->reference_document : '' }}
                </option>
            @endforeach
        @endforeach
    </select>
    <p id="{{ $rateId }}-hint" class="mt-1 text-sm text-slate-600">Choose a rate if the business category has more than one.</p>
    @include('components.field-error', ['field'=>$rateField,'id'=>$rateId])
</div>
