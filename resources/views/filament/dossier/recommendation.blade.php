{{-- Recommendation: the letter version advised and why, the CV version to send and why, with its download. --}}
@php
    $recommendedLetter = collect($letters)->firstWhere('recommended', true);
    $cv = $dossier->recommendedCvVersion;
    $muted = 'color: rgb(107 114 128);';
@endphp

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); gap: 1.25rem; font-size: 0.875rem; line-height: 1.4rem;">
    <div>
        <div style="font-weight: 600; margin-bottom: 0.375rem;">Lettre conseillée</div>
        @if ($recommendedLetter)
            <x-filament::badge color="success">Version {{ $recommendedLetter['number'] }} · {{ $recommendedLetter['model']->angle }}</x-filament::badge>
        @endif
        <div style="margin-top: 0.375rem;">{{ $dossier->recommendation }}</div>
    </div>
    <div>
        <div style="font-weight: 600; margin-bottom: 0.375rem;">CV recommandé</div>
        @if ($cv)
            <x-filament::badge color="primary">{{ $cv->name }}</x-filament::badge>
            @if (filled($dossier->cv_recommendation))
                <div style="margin-top: 0.375rem;">{{ $dossier->cv_recommendation }}</div>
            @endif
            <div style="margin-top: 0.625rem;">
                @if ($cv->fileExists())
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-down-tray" wire:click="mountAction('downloadCv', { cv: {{ $cv->id }} })" id="download-cv">Télécharger le CV recommandé</x-filament::button>
                @else
                    <span style="{{ $muted }}">Le PDF de cette version manque : déposez-le dans « Profil maître » > « Versions du CV ».</span>
                @endif
            </div>
        @else
            <div style="{{ $muted }}">Aucune version du CV dans le profil maître.</div>
        @endif
    </div>
</div>
