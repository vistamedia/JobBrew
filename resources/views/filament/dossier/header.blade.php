{{--
    Head of the "Dossier de réponse" tab (decisions 0067 and 0071): Claude at work (the page
    reloads every 5 seconds), a failure and its reason, no dossier yet, the selector of the
    earlier dossiers, the "old or recycled" signal, quotes dropped. Inline styles: arbitrary
    Tailwind classes are not compiled in the theme.
--}}
@php
    $box = 'padding: 0.75rem 1rem; border-radius: 0.5rem; font-size: 0.875rem; line-height: 1.4rem;';
    $muted = 'color: rgb(107 114 128);';
@endphp

<div style="display: flex; flex-direction: column; gap: 0.75rem;">
    @if ($running)
        <div wire:poll.5s="refreshDossier" style="{{ $box }} background: rgb(254 243 199); color: rgb(120 53 15);" id="dossier-running">
            <strong>{{ $task }}</strong> en cours{{ $since ? ' depuis '.$since : '' }} : Claude travaille, comptez une à deux minutes. La page se met à jour toute seule.
        </div>
    @elseif ($failed)
        <div style="{{ $box }} background: rgb(254 226 226); color: rgb(127 29 29);" id="dossier-failed">
            <strong>{{ $task ?? 'Travail sur le dossier' }} : échec.</strong> {{ $error }}
        </div>
    @endif

    @if ($dossier === null)
        @if ($canHave)
            <div style="font-size: 0.875rem;">
                Aucun dossier de réponse pour cette offre. Le dossier sert à réfléchir avant d'écrire : la lecture de l'offre, les arguments et leurs preuves, les points faibles, deux ou trois versions de lettre avec leurs avantages et leurs inconvénients, la lettre et le CV recommandés. Claude le prépare à partir du profil maître, en une à deux minutes.
            </div>
            @unless ($running)
                <div>
                    <x-filament::button icon="heroicon-o-document-text" wire:click="mountAction('prepareDossier')" id="prepare-dossier">Préparer le dossier</x-filament::button>
                </div>
            @endunless
        @elseif ($offer->archived_at !== null)
            <div style="font-size: 0.875rem; {{ $muted }}">Offre écartée : restaurez-la pour préparer un dossier.</div>
        @else
            <div style="font-size: 0.875rem; {{ $muted }}">Le dossier de réponse se prépare pour une offre « Oui » ou « Peut-être », une fois analysée.</div>
        @endif
    @else
        @php
            $regenerated = collect($letters)->whereNotNull('basedOn')->count();
            $recommendedLetter = collect($letters)->firstWhere('recommended', true);
        @endphp
        <div style="font-size: 0.875rem;" id="dossier-contents">
            {{ count($dossier->arguments) }} arguments · {{ count($dossier->weaknesses ?? []) }} point{{ count($dossier->weaknesses ?? []) > 1 ? 's' : '' }} faible{{ count($dossier->weaknesses ?? []) > 1 ? 's' : '' }}
            · {{ count($letters) }} versions de lettre{{ $regenerated > 0 ? ', dont '.$regenerated.' régénérée'.($regenerated > 1 ? 's' : '') : '' }}
            @if ($recommendedLetter)
                · lettre conseillée : version {{ $recommendedLetter['number'] }}
            @endif
            @if ($dossier->recommendedCvVersion)
                · CV conseillé : {{ $dossier->recommendedCvVersion->name }}
            @endif
        </div>
        <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.75rem; font-size: 0.875rem;">
            @if (count($dossiers) > 1)
                <label style="display: flex; align-items: center; gap: 0.5rem;">
                    <span style="{{ $muted }}">Dossier affiché</span>
                    <select wire:model.live="dossierId" id="dossier-select" style="border: 1px solid rgb(209 213 219); border-radius: 0.375rem; padding: 0.25rem 2rem 0.25rem 0.5rem; font-size: 0.875rem; background-color: transparent;">
                        @foreach ($dossiers as $id => $label)
                            <option value="{{ $id }}" @selected($id === $dossier->id)>{{ $label }}{{ $loop->first ? ' (le plus récent)' : '' }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if ($recycled !== null)
                <x-filament::badge color="warning">Offre ancienne ou recyclée : en ligne depuis {{ $recycled }}, {{ $offer->repost_count }} republication{{ $offer->repost_count > 1 ? 's' : '' }}</x-filament::badge>
            @endif
        </div>
        @foreach ($dossier->warnings ?? [] as $warning)
            <div style="font-size: 0.8125rem; {{ $muted }}">{{ $warning }}</div>
        @endforeach
    @endif
</div>
