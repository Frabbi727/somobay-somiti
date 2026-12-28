@php
    use App\Filament\Support\Display;
@endphp

<x-filament-panels::page>
    <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('approvals.filter') }}">
        <x-filament::button size="sm" :color="$this->type === null ? 'primary' : 'gray'" wire:click="filterBy(null)" :aria-pressed="$this->type === null ? 'true' : 'false'">
            {{ __('approvals.all') }} ({{ Display::digits($total) }})
        </x-filament::button>
        @foreach ($counts as $type => $count)
            <x-filament::button size="sm" :color="$this->type === $type ? 'primary' : 'gray'" wire:key="filter-{{ $type }}" wire:click="filterBy('{{ $type }}')" :aria-pressed="$this->type === $type ? 'true' : 'false'">
                {{ __('dashboard.type.'.$type) }} ({{ Display::digits($count) }})
            </x-filament::button>
        @endforeach
    </div>

    <x-filament::section :heading="__('approvals.pending')" icon="heroicon-o-clock">
        @if ($pending === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('dashboard.nothing_waiting') }}</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($pending as $row)
                    <li class="flex flex-col gap-3 py-3 lg:flex-row lg:items-center lg:justify-between" wire:key="pending-{{ $row['key'] }}">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-filament::badge color="gray">{{ $row['type'] }}</x-filament::badge>
                                <span class="font-medium">{{ $row['reference'] }}</span>
                                @if ($row['amount'] !== '')
                                    <span class="font-semibold tabular-nums">{{ $row['amount'] }}</span>
                                @endif
                            </div>
                            <div class="text-sm text-gray-500 dark:text-gray-400">
                                @if ($row['party'] !== '')
                                    {{ $row['party'] }} ·
                                @endif
                                {{ __('approvals.waiting_since', ['date' => Display::dateTime($row['since'])]) }}
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-eye" :href="$row['url']">{{ __('approvals.review') }}</x-filament::button>
                            @foreach ($row['actions'] as $action)
                                {{ $action }}
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-filament::section>

    <div class="grid gap-6 lg:grid-cols-2">
        @foreach (['approved' => $approved, 'rejected' => $rejected] as $kind => $rows)
            <x-filament::section :heading="__('approvals.recent_'.$kind)" :icon="$kind === 'approved' ? 'heroicon-o-check-circle' : 'heroicon-o-no-symbol'" wire:key="recent-{{ $kind }}">
                @if ($rows === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('approvals.none_yet') }}</p>
                @else
                    <ul class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($rows as $row)
                            <li class="py-3">
                                <a href="{{ $row['url'] }}" class="block space-y-1 hover:opacity-80">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-filament::badge color="gray">{{ $row['type'] }}</x-filament::badge>
                                        <span class="font-medium">{{ $row['reference'] }}</span>
                                        <span class="tabular-nums">{{ $row['amount'] }}</span>
                                        @if ($row['item']->selfDecided)
                                            <x-filament::badge color="warning">{{ __('approvals.own_entry') }}</x-filament::badge>
                                        @endif
                                    </div>
                                    <div class="text-sm text-gray-500 dark:text-gray-400">
                                        {{ $row['item']->by ?? '—' }} · {{ Display::dateTime($row['item']->at) }}
                                        @if (filled($row['item']->reason))
                                            · {{ $row['item']->reason }}
                                        @endif
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        @endforeach
    </div>

    @if ($historyUrl !== null)
        <div>
            <x-filament::button tag="a" color="gray" icon="heroicon-o-clipboard-document-list" :href="$historyUrl">{{ __('approvals.history') }}</x-filament::button>
        </div>
    @endif
</x-filament-panels::page>
