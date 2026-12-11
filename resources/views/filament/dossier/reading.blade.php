{{-- Reading of the offer (specification, "Dossier de réponse"): expectations written or implied, probable reader, what matters most. --}}
@php
    $reading = $dossier->reading;
    $readers = ['hr' => 'RH ou recruteur', 'tech_lead' => 'Responsable technique', 'sme_owner' => 'Dirigeant de PME', 'other' => 'Autre'];
    $muted = 'color: rgb(107 114 128);';
@endphp

<div style="display: grid; gap: 1rem; font-size: 0.875rem; line-height: 1.4rem;">
    <div>
        <div style="font-weight: 600; margin-bottom: 0.375rem;">Ce que le recruteur cherche</div>
        <ul style="display: grid; gap: 0.5rem; margin: 0; padding: 0; list-style: none;">
            @foreach ($reading['expectations'] as $expectation)
                <li style="display: flex; gap: 0.5rem; align-items: flex-start;">
                    <x-filament::badge :color="$expectation['kind'] === 'written' ? 'info' : 'gray'" style="flex-shrink: 0;">{{ $expectation['kind'] === 'written' ? 'Écrite' : 'Sous-entendue' }}</x-filament::badge>
                    <div>
                        {{ $expectation['expectation'] }}
                        @if (filled($expectation['quote']))
                            <div style="{{ $muted }} font-style: italic;">« {{ $expectation['quote'] }} »</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: 1rem;">
        <div>
            <div style="font-weight: 600; margin-bottom: 0.375rem;">Lecteur probable</div>
            <x-filament::badge color="primary">{{ $readers[$reading['probable_reader']] ?? $reading['probable_reader'] }}</x-filament::badge>
            <div style="margin-top: 0.375rem;">{{ $reading['reader_detail'] }}</div>
        </div>
        <div>
            <div style="font-weight: 600; margin-bottom: 0.375rem;">Ce qui compte le plus pour lui</div>
            <div>{{ $reading['what_matters'] }}</div>
        </div>
    </div>
</div>
