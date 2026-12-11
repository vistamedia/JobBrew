{{--
    Kanban board of the applications (decision 0071): one column per status; a card is dragged
    to another column, or moved with its menu. Inline styles: arbitrary Tailwind classes are not
    compiled in the theme.
--}}
<x-filament-panels::page>
    <div
        x-data="{ dragging: null, over: null }"
        style="display: grid; grid-auto-flow: column; grid-auto-columns: minmax(12rem, 1fr); gap: 0.75rem; overflow-x: auto; padding-bottom: 0.5rem;"
    >
        @foreach ($this->columns() as $value => $column)
            <section
                id="column-{{ $value }}"
                x-on:dragover.prevent="over = '{{ $value }}'"
                x-on:dragleave="over = null"
                x-on:drop.prevent="over = null; if (dragging !== null) { $wire.moveApplication(dragging, '{{ $value }}') }; dragging = null"
                x-bind:style="over === '{{ $value }}' ? { outline: '2px dashed rgb(245 158 11)', outlineOffset: '2px' } : { outline: 'none' }"
                style="display: flex; flex-direction: column; gap: 0.5rem; min-height: 12rem; padding: 0.75rem; border-radius: 0.75rem; background: rgba(156, 163, 175, 0.12);"
            >
                <header style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                    <x-filament::badge :color="$column['status']->getColor()">{{ $column['status']->getLabel() }}</x-filament::badge>
                    <span style="font-size: 0.875rem; color: rgb(107 114 128);">{{ $column['applications']->count() }}</span>
                </header>

                @foreach ($column['applications'] as $application)
                    <article
                        id="card-{{ $application->id }}"
                        draggable="true"
                        x-on:dragstart="dragging = {{ $application->id }}; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', '{{ $application->id }}')"
                        x-on:dragend="dragging = null"
                        style="display: flex; flex-direction: column; gap: 0.375rem; padding: 0.625rem 0.75rem; border-radius: 0.5rem; background: white; border: 1px solid rgb(229 231 235); cursor: grab; font-size: 0.8125rem; line-height: 1.25rem; color: rgb(17 24 39);"
                    >
                        <a href="{{ \App\Filament\Resources\Applications\ApplicationResource::dossierUrl($application) }}" style="font-weight: 600; font-size: 0.875rem;">{{ $application->offer->title }}</a>
                        <div style="color: rgb(75 85 99);">{{ implode(' · ', array_filter([$application->offer->company, $application->offer->location])) }}</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 0.25rem;">
                            @if ($application->offer->verdict)
                                <x-filament::badge size="sm" :color="$application->offer->verdict->getColor()">{{ $application->offer->verdict->getLabel() }}</x-filament::badge>
                            @endif
                            @if ($application->letter_version_id)
                                <x-filament::badge size="sm" color="gray" icon="heroicon-m-document-text">Lettre choisie</x-filament::badge>
                            @endif
                        </div>
                        @if ($application->sent_at)
                            <div style="color: rgb(75 85 99);">Envoyée le {{ $application->sent_at->format('d/m/Y') }}</div>
                        @endif
                        @if ($application->follow_up_at && $application->status === \App\Enums\ApplicationStatus::Sent)
                            <div style="{{ $application->isFollowUpDue() ? 'color: rgb(185 28 28); font-weight: 600;' : 'color: rgb(75 85 99);' }}">
                                Relance le {{ $application->follow_up_at->format('d/m/Y') }}{{ $application->isFollowUpDue() ? ' : due' : '' }}
                            </div>
                        @endif
                        <label style="display: block;">
                            <span style="position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0);">Déplacer vers</span>
                            <select
                                id="move-{{ $application->id }}"
                                x-on:change="$wire.moveApplication({{ $application->id }}, $event.target.value)"
                                style="width: 100%; font-size: 0.75rem; padding: 0.125rem 1.75rem 0.125rem 0.375rem; border: 1px solid rgb(229 231 235); border-radius: 0.375rem; background-color: transparent; color: rgb(75 85 99);"
                            >
                                @foreach (\App\Enums\ApplicationStatus::cases() as $status)
                                    <option value="{{ $status->value }}" @selected($status === $application->status)>{{ $status === $application->status ? 'Déplacer vers…' : $status->getLabel() }}</option>
                                @endforeach
                            </select>
                        </label>
                    </article>
                @endforeach
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
