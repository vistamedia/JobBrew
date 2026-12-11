{{--
    Table of gaps of an offer (specification, "Fiche offre"): requirement, required level,
    level of the master profile (from the database, never from the model), proof, gap;
    then the criteria. Inline styles: arbitrary Tailwind classes are not compiled in the theme.
--}}
@php
    $analysis = $getState() ?? [];
    $levels = ['beginner' => 'Débutant', 'intermediate' => 'Intermédiaire', 'advanced' => 'Avancé', 'expert' => 'Expert', 'unspecified' => 'Non précisé'];
    $gaps = ['none' => ['Aucun', 'success'], 'minor' => ['Petit écart', 'warning'], 'major' => ['Écart net', 'danger']];
    $criteria = ['location' => 'Lieu', 'contract' => 'Contrat', 'salary' => 'Salaire', 'remote' => 'Télétravail', 'role' => 'Poste et technologies'];
    $statuses = ['ok' => ['Conforme', 'success'], 'negotiable' => ['À négocier', 'warning'], 'blocking' => ['Rédhibitoire', 'danger']];
    $cell = 'padding: 0.5rem 0.75rem; vertical-align: top; border-top: 1px solid rgb(229 231 235);';
    $head = 'padding: 0.5rem 0.75rem; text-align: left; font-weight: 600; color: rgb(75 85 99); white-space: nowrap;';
    $muted = 'color: rgb(107 114 128);';
@endphp

@if (($analysis['requirements'] ?? []) === [])
    <div style="font-size: 0.875rem; {{ $muted }}">Pas encore d'analyse.</div>
@else
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem; line-height: 1.35rem;">
            <thead>
                <tr>
                    <th style="{{ $head }}">Exigence</th>
                    <th style="{{ $head }}">Niveau demandé</th>
                    <th style="{{ $head }}">Niveau du profil</th>
                    <th style="{{ $head }}">Preuve</th>
                    <th style="{{ $head }} min-width: 7.5rem;">Écart</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analysis['requirements'] as $requirement)
                    <tr>
                        <td style="{{ $cell }} min-width: 12rem;">
                            <div style="font-weight: 600;">{{ $requirement['requirement'] }}</div>
                            @if (filled($requirement['quote'] ?? null))
                                <div style="{{ $muted }} font-style: italic;">« {{ $requirement['quote'] }} »</div>
                            @endif
                        </td>
                        <td style="{{ $cell }} white-space: nowrap;">{{ $levels[$requirement['required_level']] ?? $requirement['required_level'] }}</td>
                        <td style="{{ $cell }} white-space: nowrap;">
                            @if ($requirement['profile_level'] ?? null)
                                {{ $levels[$requirement['profile_level']] ?? $requirement['profile_level'] }}
                                <div style="{{ $muted }} font-size: 0.75rem;">{{ $requirement['skill_name'] }} ({{ $requirement['skill'] }})</div>
                            @else
                                <span style="{{ $muted }}">Non listé</span>
                            @endif
                        </td>
                        <td style="{{ $cell }} min-width: 14rem;">
                            @forelse ($requirement['proofs'] ?? [] as $proof)
                                <div><span style="{{ $muted }} font-variant-numeric: tabular-nums;">[{{ $proof['id'] }}]</span> {{ $proof['text'] }}</div>
                            @empty
                                <span style="{{ $muted }}">Aucune preuve dans le profil.</span>
                            @endforelse
                            @if (filled($requirement['comment'] ?? null))
                                <div style="{{ $muted }} margin-top: 0.25rem;">{{ $requirement['comment'] }}</div>
                            @endif
                        </td>
                        <td style="{{ $cell }} white-space: nowrap; min-width: 7.5rem;">
                            @php([$label, $color] = $gaps[$requirement['gap']] ?? [$requirement['gap'], 'gray'])
                            <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div style="margin-top: 1.25rem; font-weight: 600; font-size: 0.875rem;">Critères</div>
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem; line-height: 1.35rem;">
            <tbody>
                @foreach ($criteria as $key => $title)
                    @continue(! isset($analysis['criteria'][$key]))
                    @php([$label, $color] = $statuses[$analysis['criteria'][$key]['status']] ?? [$analysis['criteria'][$key]['status'], 'gray'])
                    <tr>
                        <td style="{{ $cell }} width: 12rem; font-weight: 600;">{{ $title }}</td>
                        <td style="{{ $cell }} width: 9rem; min-width: 8rem;"><x-filament::badge :color="$color">{{ $label }}</x-filament::badge></td>
                        <td style="{{ $cell }}">{{ $analysis['criteria'][$key]['comment'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if (($analysis['warnings'] ?? []) !== [])
        <div style="margin-top: 1rem; font-size: 0.8125rem; {{ $muted }}">
            @foreach ($analysis['warnings'] as $warning)
                <div>{{ $warning }}</div>
            @endforeach
        </div>
    @endif
@endif
