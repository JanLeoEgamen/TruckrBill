<x-app-layout>
    <x-slot name="header">
        <x-page-header title="{{ __('Announcements') }}">
            <x-work.dialog name="announce" variant="primary" class="max-sm:flex-1" :title="__('New announcement')" :submit="__('Send')" :action="route('announcements.store')"
                           :intro="__('It reaches the bell of each person, and their email when email notifications are on.')">
                <x-work.field :label="__('Title')">
                    <input type="text" name="title" required maxlength="160" value="{{ old('title') }}" class="work-input">
                </x-work.field>
                <x-work.field :label="__('Message')">
                    <textarea name="message" rows="4" required maxlength="500" class="work-input">{{ old('message') }}</textarea>
                </x-work.field>
                <div x-data="{ audience: '{{ old('audience') === 'roles' ? 'roles' : 'all' }}' }" class="space-y-3">
                    <x-work.field :label="__('To')">
                        <select name="audience" x-model="audience" class="work-input pr-10">
                            <option value="all">{{ __('Everyone') }}</option>
                            <option value="roles" @selected(old('audience') === 'roles')>{{ __('Chosen roles') }}</option>
                        </select>
                    </x-work.field>
                    <div x-show="audience === 'roles'" x-cloak class="flex flex-wrap gap-2">
                        @foreach ($roles as $id => $name)
                            <label class="inline-flex min-h-11 items-center gap-2 rounded-full border border-gray-200 px-3 text-sm text-gray-700 dark:border-gray-600 dark:text-gray-200">
                                <input type="checkbox" name="roles[]" value="{{ $id }}" @checked(in_array($id, array_map('intval', (array) old('roles', [])), true)) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-300">
                                {{ $name }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <x-work.field :label="__('Send later (optional)')">
                    <input type="datetime-local" name="send_at" value="{{ old('send_at') }}" min="{{ now()->format('Y-m-d\TH:i') }}" class="work-input">
                </x-work.field>
            </x-work.dialog>
        </x-page-header>
    </x-slot>

    <div class="container mx-auto max-w-3xl space-y-4 px-4 py-6 sm:px-6 lg:px-8">
        <x-work.errors />

        @if ($announcements->isEmpty())
            <x-work.empty icon="announcements" :message="__('No announcements yet.')" />
        @else
            <ul data-stagger class="space-y-2.5">
                @foreach ($announcements as $announcement)
                    <li class="rounded-2xl bg-white p-4 shadow-card sm:px-5 dark:bg-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="font-semibold text-gray-900 dark:text-white">{{ $announcement->title }}</p>
                            <x-work.status :status="$announcement->sent_at ? 'verified' : 'pending'" :label="$announcement->sent_at ? __('Sent') : __('Scheduled')" />
                        </div>
                        <p class="mt-1 whitespace-pre-line text-sm text-gray-600 dark:text-gray-300">{{ $announcement->message }}</p>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            {{ $announcement->audience === 'all' ? __('Everyone') : collect(\App\Models\Announcement::audienceIds($announcement))->map(fn ($id) => $roles[$id] ?? __('a removed role'))->implode(', ') }}
                            · {{ \Illuminate\Support\Carbon::parse($announcement->sent_at ?? $announcement->send_at)->format('M j, g:i A') }}
                            · {{ trim((string) $announcement->sender_name) }}
                            @if ($announcement->recipients_count !== null)
                                · {{ trans_choice(':count person|:count people', $announcement->recipients_count) }}
                            @endif
                        </p>
                        @unless ($announcement->sent_at)
                            <form method="POST" action="{{ route('announcements.destroy', $announcement->id) }}" class="mt-2"
                                  data-confirm="{{ __('It will not be sent.') }}" data-confirm-title="{{ __('Cancel this announcement?') }}" data-confirm-yes="{{ __('Cancel it') }}" data-confirm-danger>
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline dark:text-red-400">{{ __('Cancel') }}</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ul>
        @endif

        {{ $announcements->links('pagination.numbered') }}
    </div>
</x-app-layout>
