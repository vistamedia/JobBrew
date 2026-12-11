{{--
    Weaknesses: the gaps of the analysis, with the possible answer or the advice not to raise
    them. A requirement with a clear gap is flagged: Emmanuel checks he can hold the position.
--}}
@php
    $gaps = ['none' => ['Aucun', 'success'], 'minor' => ['Petit écart', 'warning'], 'major' => ['Écart net', 'danger']];
    $approaches = ['address' => ['Parade', 'info'], 'avoid' => ['Ne pas l\'aborder', 'gray']];
    $cell = 'padding: 0.5rem 0.75rem; vertical-align: top; border-top: 1px solid rgb(229 231 235);';
    $head = 'padding: 0.5rem 0.75rem; text-align: left; font-weight: 600; color: rgb(75 85 99); white-space: nowrap;';
    $muted = 'color: rgb(107 114 128);';
@endphp

@if (($dossier->weaknesses ?? []) === [])
    <div style="font-size: 0.875rem; {{ $muted }}">Aucun écart dans l'analyse, et aucun point faible relevé.</div>
@else
    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem; line-height: 1.35rem;">
            <thead>
                <tr>
                    <th style="{{ $head }}">Exigence</th>
                    <th style="{{ $head }}">Point faible</th>
                    <th style="{{ $head }} min-width: 9.5rem;">Approche</th>
                    <th style="{{ $head }}">Conseil</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($dossier->weaknesses as $weakness)
                    <tr>
                        <td style="{{ $cell }} min-width: 10rem;">
                            @if ($weakness['requirement'])
                                <span style="{{ $muted }}">{{ $weakness['requirement'] }}</span> {{ $weakness['requirement_label'] }}
                                @php([$label, $color] = $gaps[$weakness['gap']] ?? [$weakness['gap'], 'gray'])
                                <div style="margin-top: 0.25rem;"><x-filament::badge :color="$color">{{ $label }}</x-filament::badge></div>
                            @else
                                <span style="{{ $muted }}">Critère</span>
                            @endif
                        </td>
                        <td style="{{ $cell }} min-width: 16rem;">
                            {{ $weakness['weakness'] }}
                            @if ($weakness['gap'] === 'major')
                                <div style="margin-top: 0.25rem; color: rgb(185 28 28); font-weight: 600;">À vérifier : pouvez-vous tenir le poste sur ce point ?</div>
                            @endif
                        </td>
                        <td style="{{ $cell }} white-space: nowrap; min-width: 9.5rem;">
                            @php([$label, $color] = $approaches[$weakness['approach']] ?? [$weakness['approach'], 'gray'])
                            <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                        </td>
                        <td style="{{ $cell }} min-width: 16rem;">{{ $weakness['advice'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
