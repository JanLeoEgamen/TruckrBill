{{-- Which stores of the sale type a file is asked of. $counter / $mother = what is picked now (null = Any). --}}
<x-work.field :label="__('Counter type')">
    <select name="counter_type" class="work-input pr-10">
        <option value="">{{ __('Any') }}</option>
        @foreach (\App\Models\StopFileType::COUNTER_TYPES as $option)
            <option value="{{ $option }}" @selected($counter === $option)>{{ $option }}</option>
        @endforeach
    </select>
</x-work.field>
<x-work.field :label="__('Mother account')">
    <select name="is_mother_account" class="work-input pr-10">
        <option value="">{{ __('Any') }}</option>
        <option value="Yes" @selected($mother === 'Yes')>{{ __('Yes: only mother accounts') }}</option>
        <option value="No" @selected($mother === 'No')>{{ __('No: only stores that are not') }}</option>
    </select>
</x-work.field>
