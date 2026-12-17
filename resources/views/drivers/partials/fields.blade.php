{{-- The fields of the add and edit dialogs. After a refused save, only the dialog that was sent shows what was typed. --}}
@php($value = fn (string $field) => old('_dialog') === $dialog ? old($field) : ($driver->{$field} ?? ''))

<x-work.field :label="__('Name')">
    <input type="text" name="name" value="{{ $value('name') }}" required maxlength="150" autocomplete="off" class="work-input">
</x-work.field>
<x-work.field :label="__('Role')">
    <select name="role" required class="work-input pr-10">
        @foreach ($roles as $role)
            <option value="{{ $role }}" @selected($value('role') === $role)>{{ __($role) }}</option>
        @endforeach
    </select>
</x-work.field>
<x-work.field :label="__('Mobile')">
    <input type="tel" name="mobile" value="{{ $value('mobile') }}" maxlength="40" autocomplete="off" class="work-input">
</x-work.field>
<x-work.field :label="__('Email')">
    <input type="email" name="email" value="{{ $value('email') }}" maxlength="150" autocomplete="off" class="work-input">
</x-work.field>
