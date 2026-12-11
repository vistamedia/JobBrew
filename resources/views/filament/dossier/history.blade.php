{{-- History of an application (decision 0069): each status change with its date and note. --}}
@php($events = $getState() ?? [])

<div style="font-size: 0.875rem; font-weight: 500; margin-bottom: 0.5rem;">Historique</div>
@if ($events === [])
    <div style="font-size: 0.875rem; color: rgb(107 114 128);">—</div>
@else
    <ol style="display: flex; flex-wrap: wrap; gap: 0.5rem 1.25rem; margin: 0; padding: 0; list-style: none; font-size: 0.875rem;">
        @foreach ($events as $event)
            <li style="display: flex; align-items: center; gap: 0.375rem;">
                <span style="color: rgb(107 114 128); font-variant-numeric: tabular-nums;">{{ $event->occurred_at->format('d/m/Y H:i') }}</span>
                <x-filament::badge :color="$event->status->getColor()">{{ $event->status->getLabel() }}</x-filament::badge>
                @if (filled($event->note))
                    <span>{{ $event->note }}</span>
                @endif
            </li>
        @endforeach
    </ol>
@endif
