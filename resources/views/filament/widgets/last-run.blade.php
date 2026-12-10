<x-filament-widgets::widget>
    <x-filament::section heading="Dernier passage">
        <x-slot name="afterHeader">
            {{ $this->runNowAction }}
        </x-slot>

        @if ($run === null)
            <p style="font-size: 0.875rem;">Aucun passage pour l'instant. Le premier part au prochain horaire, ou tout de suite avec « Lancer un passage ».</p>
        @else
            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem 2rem; align-items: center; font-size: 0.875rem;">
                <x-filament::link :href="$url" weight="semibold">Passage n° {{ $run->id }}</x-filament::link>
                <span>{{ $run->started_at->format('d/m/Y à H:i') }}</span>
                <x-filament::badge :color="$run->status->getColor()">{{ $run->status->getLabel() }}</x-filament::badge>
                <span>France Travail : {{ $franceTravail ?? '—' }}</span>
                <span>Alertes e-mail : {{ $alerts ?? '—' }}</span>
                @if ($errors > 0)
                    <span style="color: rgb(220 38 38);">{{ $errors }} {{ $errors > 1 ? 'erreurs' : 'erreur' }}</span>
                @endif
            </div>
        @endif

        <p style="margin-top: 0.75rem; font-size: 0.875rem; color: rgb(107 114 128);">
            {{ $next === null ? 'Aucun horaire de passage n\'est réglé.' : 'Prochain passage planifié : '.$next.'.' }}
            <x-filament::link :href="$listUrl" size="sm">Journal des passages</x-filament::link>
        </p>
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
