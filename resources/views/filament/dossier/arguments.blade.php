{{-- Arguments of the dossier: each tied to a requirement of the analysis and proved by lines of the master profile, with its strength. --}}
@php
    $strengths = ['strong' => ['Forte', 'success'], 'medium' => ['Moyenne', 'warning'], 'weak' => ['Faible', 'gray']];
    $cell = 'padding: 0.5rem 0.75rem; vertical-align: top; border-top: 1px solid rgb(229 231 235);';
    $head = 'padding: 0.5rem 0.75rem; text-align: left; font-weight: 600; color: rgb(75 85 99); white-space: nowrap;';
    $muted = 'color: rgb(107 114 128);';
@endphp

<div style="overflow-x: auto;">
    <table style="width: 100%; border-collapse: collapse; font-size: 0.875rem; line-height: 1.35rem;">
        <thead>
            <tr>
                <th style="{{ $head }}">Argument</th>
                <th style="{{ $head }}">Exigence de l'offre</th>
                <th style="{{ $head }}">Preuves du profil</th>
                <th style="{{ $head }} min-width: 6.5rem;">Force</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($dossier->arguments as $argument)
                <tr>
                    <td style="{{ $cell }} min-width: 14rem;">
                        <span style="{{ $muted }} font-variant-numeric: tabular-nums;">{{ $argument['id'] }}</span>
                        {{ $argument['claim'] }}
                    </td>
                    <td style="{{ $cell }} min-width: 10rem;">
                        <span style="{{ $muted }}">{{ $argument['requirement'] }}</span> {{ $argument['requirement_label'] }}
                    </td>
                    <td style="{{ $cell }} min-width: 16rem;">
                        @foreach ($argument['proofs'] as $proof)
                            <div><span style="{{ $muted }} font-variant-numeric: tabular-nums;">[{{ $proof['id'] }}]</span> {{ $proof['text'] }}</div>
                        @endforeach
                    </td>
                    <td style="{{ $cell }} white-space: nowrap; min-width: 6.5rem;">
                        @php([$label, $color] = $strengths[$argument['strength']] ?? [$argument['strength'], 'gray'])
                        <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
