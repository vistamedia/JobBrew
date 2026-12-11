{{--
    Letter versions side by side (specification, "Fiche offre"; decision 0068): angle, reader,
    arguments put forward, the letter as it would be sent (Emmanuel's edit, or Claude's text with
    the signature), its length, the forbidden terms found, pros and cons; "Copier" (in the
    browser), "Choisir", "Modifier", "Régénérer". A letter with a forbidden term can be neither
    copied nor chosen before it is corrected.
--}}
@php
    $arguments = $dossier->argumentsById();
    $open = \App\Filament\Resources\Offers\Schemas\DossierTab::isOpen($offer->application);
    $muted = 'color: rgb(107 114 128);';
    $label = 'font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: rgb(107 114 128); margin-bottom: 0.25rem;';
@endphp

<div
    x-data="{
        copied: null,
        async copy(id, text) {
            try {
                await navigator.clipboard.writeText(text)
            } catch (error) {
                const area = document.createElement('textarea')
                area.value = text
                document.body.appendChild(area)
                area.select()
                document.execCommand('copy')
                area.remove()
            }
            this.copied = id
            setTimeout(() => this.copied = null, 2500)
        },
    }"
    style="display: grid; grid-template-columns: repeat(auto-fill, minmax(22rem, 1fr)); gap: 1rem; align-items: start;"
>
    @foreach ($letters as $letter)
        @php($model = $letter['model'])
        <article
            id="letter-{{ $letter['number'] }}"
            style="display: flex; flex-direction: column; gap: 0.75rem; padding: 1rem; border-radius: 0.75rem; border: 1px solid {{ $model->id === $chosenId ? 'rgb(245 158 11)' : 'rgb(229 231 235)' }}; {{ $model->id === $chosenId ? 'box-shadow: 0 0 0 1px rgb(245 158 11);' : '' }} font-size: 0.875rem; line-height: 1.4rem;"
        >
            <header style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.375rem;">
                <strong style="font-size: 1rem;">Version {{ $letter['number'] }}</strong>
                @if ($letter['recommended'])
                    <x-filament::badge color="success">Recommandée</x-filament::badge>
                @endif
                @if ($model->id === $chosenId)
                    <x-filament::badge color="primary" icon="heroicon-m-check">Choisie</x-filament::badge>
                @endif
                @if ($model->isEdited())
                    <x-filament::badge color="info">Modifiée</x-filament::badge>
                @endif
            </header>

            <div>
                <div style="font-weight: 600;">{{ $model->angle }}</div>
                <div style="{{ $muted }}">Pour : {{ $model->target_reader ?? '—' }}</div>
                @if ($letter['basedOn'] !== null)
                    <div style="{{ $muted }} margin-top: 0.25rem;">Régénérée depuis la version {{ $letter['basedOn'] }} le {{ $model->created_at->format('d/m/Y à H:i') }}, consigne « {{ $model->instruction }} »</div>
                @endif
            </div>

            <div>
                <div style="{{ $label }}">Arguments mis en avant</div>
                <ul style="margin: 0; padding-left: 1.1rem;">
                    @foreach ($model->highlighted_arguments ?? [] as $id)
                        <li><span style="{{ $muted }}">{{ $id }}</span> {{ $arguments[$id]['claim'] ?? '' }}</li>
                    @endforeach
                </ul>
            </div>

            @if ($letter['forbidden'] !== [])
                <div style="padding: 0.5rem 0.75rem; border-radius: 0.5rem; background: rgb(254 226 226); color: rgb(127 29 29);" class="forbidden-warning">
                    <strong>Terme{{ count($letter['forbidden']) > 1 ? 's' : '' }} interdit{{ count($letter['forbidden']) > 1 ? 's' : '' }} du profil : « {{ implode(' », « ', $letter['forbidden']) }} ».</strong>
                    Corrigez la lettre (« Modifier ») avant de la copier ou de la choisir.
                </div>
            @endif

            <div style="white-space: pre-wrap; padding: 0.75rem; border-radius: 0.5rem; background: rgba(156, 163, 175, 0.1);" class="letter-text">{{ $letter['text'] }}</div>

            <div style="{{ $letter['lengthOk'] ? $muted : 'color: rgb(185 28 28); font-weight: 600;' }}">
                {{ $letter['words'] }} mots, signature comprise{{ $letter['lengthOk'] ? '' : ' : hors des '.$rules->minWords.' à '.$rules->maxWords.' mots du profil' }}
            </div>

            @if (filled($model->offer_quote))
                <div>
                    <div style="{{ $label }}">S'appuie sur l'offre</div>
                    <div style="{{ $muted }} font-style: italic;">« {{ $model->offer_quote }} »</div>
                </div>
            @endif

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem;">
                <div>
                    <div style="{{ $label }} color: rgb(21 128 61);">Avantages</div>
                    <ul style="margin: 0; padding-left: 1.1rem;">
                        @foreach ($model->pros as $pro)
                            <li>{{ $pro }}</li>
                        @endforeach
                    </ul>
                </div>
                <div>
                    <div style="{{ $label }} color: rgb(185 28 28);">Inconvénients</div>
                    <ul style="margin: 0; padding-left: 1.1rem;">
                        @foreach ($model->cons as $con)
                            <li>{{ $con }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <footer style="display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: auto; padding-top: 0.25rem;">
                @if ($letter['forbidden'] === [])
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-clipboard-document" id="copy-letter-{{ $letter['number'] }}" x-on:click="copy({{ $model->id }}, {{ \Illuminate\Support\Js::from($letter['text']) }})">
                        <span x-show="copied !== {{ $model->id }}">Copier</span>
                        <span x-show="copied === {{ $model->id }}" x-cloak>Lettre copiée</span>
                    </x-filament::button>
                    @if ($open && $model->id !== $chosenId)
                        <x-filament::button size="sm" icon="heroicon-o-check" id="choose-letter-{{ $letter['number'] }}" wire:click="mountAction('chooseLetter', { letter: {{ $model->id }} })">Choisir</x-filament::button>
                    @endif
                @else
                    <x-filament::button size="sm" color="gray" disabled id="copy-letter-{{ $letter['number'] }}" tooltip="Terme interdit : corrigez d'abord la lettre">Corrigez d'abord</x-filament::button>
                @endif
                <x-filament::button size="sm" color="gray" icon="heroicon-o-pencil-square" id="edit-letter-{{ $letter['number'] }}" wire:click="mountAction('editLetter', { letter: {{ $model->id }} })">Modifier</x-filament::button>
                @unless ($running)
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-path" id="regenerate-letter-{{ $letter['number'] }}" wire:click="mountAction('regenerateLetter', { letter: {{ $model->id }} })">Régénérer</x-filament::button>
                @endunless
            </footer>
        </article>
    @endforeach
</div>
