{{-- Dashboard: new offers since yesterday by verdict, applications by status, follow-ups due (decision 0071). --}}
@php
    $tile = 'display: flex; flex-direction: column; gap: 0.25rem; padding: 0.625rem 0.875rem; border-radius: 0.5rem; border: 1px solid rgb(229 231 235); min-width: 7.5rem; text-decoration: none;';
    $number = 'font-size: 1.5rem; font-weight: 600; line-height: 1.75rem; font-variant-numeric: tabular-nums;';
@endphp

<x-filament-widgets::widget>
    <div style="display: grid; gap: 1.5rem;">
        <x-filament::section heading="Nouvelles offres depuis hier" :description="'Vues depuis le '.$since->translatedFormat('l j F').', hors offres écartées.'">
            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;" id="new-offers">
                @foreach ($offers as $item)
                    <a href="{{ $item['url'] }}" style="{{ $tile }}">
                        <x-filament::badge :color="$item['color']">{{ $item['label'] }}</x-filament::badge>
                        <span style="{{ $number }}">{{ $item['count'] }}</span>
                    </a>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Candidatures">
            <x-slot name="afterHeader">
                <x-filament::link :href="$applicationsUrl" size="sm">Toutes les candidatures</x-filament::link>
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;" id="applications-by-status">
                @foreach ($applications as $item)
                    <a href="{{ $item['url'] }}" style="{{ $tile }}">
                        <x-filament::badge :color="$item['color']">{{ $item['label'] }}</x-filament::badge>
                        <span style="{{ $number }}">{{ $item['count'] }}</span>
                    </a>
                @endforeach
            </div>

            <div style="margin-top: 1.25rem; font-weight: 600; font-size: 0.875rem;">Relances dues</div>
            @if ($due->isEmpty())
                <p style="font-size: 0.875rem; color: rgb(107 114 128); margin-top: 0.25rem;">Aucune relance due aujourd'hui.</p>
            @else
                <ul style="margin: 0.375rem 0 0; padding: 0; list-style: none; display: grid; gap: 0.375rem; font-size: 0.875rem;" id="follow-ups-due">
                    @foreach ($due as $application)
                        <li style="display: flex; flex-wrap: wrap; gap: 0.25rem 0.75rem; align-items: baseline;">
                            <x-filament::link :href="\App\Filament\Resources\Applications\ApplicationResource::dossierUrl($application)" weight="semibold">{{ $application->offer->title }}</x-filament::link>
                            <span>{{ $application->offer->company }}</span>
                            <span style="color: rgb(107 114 128);">envoyée le {{ $application->sent_at?->format('d/m/Y') }}</span>
                            <span style="color: rgb(185 28 28);">relance prévue le {{ $application->follow_up_at->format('d/m/Y') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
