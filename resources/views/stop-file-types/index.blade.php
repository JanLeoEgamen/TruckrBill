<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Stop Files') }}">
            <x-work.button variant="secondary" :href="route('settings.index') . '#billing'">{{ __('Back to System Configuration') }}</x-work.button>
        </x-page-header>
    </x-slot>

    @php
        $accept = 'image/jpeg,image/png,image/webp,application/pdf';
        $canEdit = auth()->user()->can('edit settings');
    @endphp

    <div class="container mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ __('When the depot adds files to a stop, it adds them as one of the files below, by the sale type of the store (Consignment or Outright). A file can also be asked only of stores of one counter type (Forecounter or Autocounter) and / or only of mother accounts, or only of stores that are not. Leave those on Any to ask it of every store of the sale type. A store marked Served needs every file that applies to it, in full, before the trip can be closed. A store that no file applies to takes any files.') }}
        </p>

        @foreach ($saleTypes as $saleType)
            @php
                $rows = $types->get(mb_strtolower($saleType), collect());
            @endphp
            <x-work.card :title="$saleType">
                @if ($rows->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('No files set for :type stores: the depot can add any files.', ['type' => $saleType]) }}</p>
                @else
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach ($rows as $type)
                            @php
                                $name = 'type-' . $type->id;
                            @endphp
                            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium text-gray-900 dark:text-white">
                                        {{ $type->name }}
                                        @if ($scope = \App\Models\StopFileType::scopeLabel($type))
                                            <span class="ml-1 rounded-full border border-gray-200 px-2 py-0.5 text-xs font-medium text-gray-600 dark:border-gray-600 dark:text-gray-300">{{ $scope }}</span>
                                        @endif
                                    </p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ trans_choice(':count file|:count files', $type->files) }}</p>
                                </div>

                                @if ($type->example_path)
                                    <a href="{{ route('stop-file-types.example', $type->id) }}" target="_blank" rel="noopener" data-soft-nav="off"
                                       class="text-sm font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('View example') }}</a>
                                @else
                                    <span class="text-sm text-gray-400">{{ __('No example') }}</span>
                                @endif

                                @if ($canEdit)
                                    <div class="flex gap-2">
                                        <x-work.dialog :name="'edit-' . $name" variant="secondary" upload :title="__('Edit :name', ['name' => $type->name])" :trigger="__('Edit')" :submit="__('Save')"
                                                       :action="route('stop-file-types.update', $type->id)" class="min-h-10">
                                            @method('PUT')
                                            @php
                                                $mine = old('_dialog') === 'edit-' . $name;
                                            @endphp
                                            <input type="hidden" name="sale_type" value="{{ $type->sale_type }}">
                                            @include('stop-file-types.partials.scope', ['counter' => $mine ? old('counter_type') : $type->counter_type, 'mother' => $mine ? old('is_mother_account') : $type->is_mother_account])
                                            <x-work.field :label="__('Name of the file')">
                                                <input type="text" name="name" required maxlength="80" value="{{ $mine ? old('name') : $type->name }}" class="work-input">
                                            </x-work.field>
                                            <x-work.field :label="__('How many files')">
                                                <input type="number" name="files" required min="1" max="{{ $maxFiles }}" value="{{ $mine ? old('files') : $type->files }}" class="work-input">
                                            </x-work.field>
                                            @if ($type->example_path)
                                                <p class="text-sm text-gray-600 dark:text-gray-300">
                                                    {{ __('Example now:') }}
                                                    <a href="{{ route('stop-file-types.example', $type->id) }}" target="_blank" rel="noopener" data-soft-nav="off" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ $type->example_name }}</a>
                                                </p>
                                                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                                                    <input type="checkbox" name="remove_example" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                                    {{ __('Remove the example') }}
                                                </label>
                                            @endif
                                            <x-work.dropzone name="example" :required="false" :accept="$accept" :label="$type->example_path ? __('Replace the example') : __('Example file')" :hint="__('A picture or PDF of what is wanted. Up to 4 MB.')" />
                                        </x-work.dialog>

                                        <x-work.dialog :name="'remove-' . $name" variant="danger" :title="__('Remove :name?', ['name' => $type->name])" :trigger="__('Remove')" :submit="__('Remove')"
                                                       :intro="__('Stops will no longer ask for this file. Files already attached keep their name.')"
                                                       :action="route('stop-file-types.destroy', $type->id)" class="min-h-10">
                                            @method('DELETE')
                                        </x-work.dialog>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($canEdit)
                    <div class="mt-4">
                        @php
                            $mine = old('_dialog') === 'add-' . $saleType;
                        @endphp
                        <x-work.dialog :name="'add-' . $saleType" upload :title="__('Add a file for :type stores', ['type' => $saleType])" :trigger="__('Add a file')" :submit="__('Add')"
                                       :action="route('stop-file-types.store')">
                            <input type="hidden" name="sale_type" value="{{ $saleType }}">
                            @include('stop-file-types.partials.scope', ['counter' => $mine ? old('counter_type') : null, 'mother' => $mine ? old('is_mother_account') : null])
                            <x-work.field :label="__('Name of the file')" :hint="__('For example: Delivery receipt, Photo of the goods.')">
                                <input type="text" name="name" required maxlength="80" value="{{ $mine ? old('name') : '' }}" class="work-input">
                            </x-work.field>
                            <x-work.field :label="__('How many files')">
                                <input type="number" name="files" required min="1" max="{{ $maxFiles }}" value="{{ $mine ? old('files', 1) : 1 }}" class="work-input">
                            </x-work.field>
                            <x-work.dropzone name="example" :required="false" :accept="$accept" :label="__('Example file')" :hint="__('A picture or PDF of what is wanted. Up to 4 MB.')" />
                        </x-work.dialog>
                    </div>
                @endif
            </x-work.card>
        @endforeach
    </div>
</x-app-layout>
