@props(['name', 'value' => null, 'fromYear', 'toYear', 'required' => false, 'label' => null, 'before' => null, 'beforeMessage' => null])
{{--
    A date as three drop-downs, day first, the month as a word in the page's language (R4). Sent as
    <name>_day, <name>_month and <name>_year; App\Support\Admissions\DateParts puts them together.
--}}
@php
    [$d, $m, $y] = \App\Support\Admissions\DateParts::split($value);
    $d = old($name.'_day', $d);
    $m = old($name.'_month', $m);
    $y = old($name.'_year', $y);
    $select = 'rounded-lg border border-neutral-300 bg-white px-2 py-2 text-base min-h-[44px] focus:border-brand focus:ring-brand';
@endphp
<div class="grid grid-cols-[4.5rem_1fr_6rem] gap-2 mt-1" data-date-parts="{{ $name }}" @if ($before) data-before="{{ $before }}" data-before-message="{{ $beforeMessage }}" @endif role="group" @if ($label) aria-label="{{ $label }}" @endif>
    <select id="{{ $name }}" name="{{ $name }}_day" @required($required) aria-label="{{ __('apply.date.day') }}" class="{{ $select }}" data-part="day" data-label="{{ $label }}">
        <option value="">{{ __('apply.date.day') }}</option>
        @for ($i = 1; $i <= 31; $i++)<option value="{{ $i }}" @selected((int) $d === $i)>{{ $i }}</option>@endfor
    </select>
    <select name="{{ $name }}_month" @required($required) aria-label="{{ __('apply.date.month') }}" class="{{ $select }}" data-part="month" data-label="{{ $label }}">
        <option value="">{{ __('apply.date.month') }}</option>
        @foreach (__('apply.months') as $i => $month)<option value="{{ $i + 1 }}" @selected((int) $m === $i + 1)>{{ $month }}</option>@endforeach
    </select>
    <select name="{{ $name }}_year" @required($required) aria-label="{{ __('apply.date.year') }}" class="{{ $select }}" data-part="year" data-label="{{ $label }}">
        <option value="">{{ __('apply.date.year') }}</option>
        @for ($i = $toYear; $i >= $fromYear; $i--)<option value="{{ $i }}" @selected((int) $y === $i)>{{ $i }}</option>@endfor
    </select>
</div>
