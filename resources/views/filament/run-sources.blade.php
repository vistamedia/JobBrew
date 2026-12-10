{{-- Counters of a run per source (decision 0047): one row per source, one column per counter. --}}
@php($rows = $getState() ?? [])
@if ($rows === [])
<div style="font-size: 0.875rem; color: rgb(107 114 128);">Aucune offre reçue pendant ce passage.</div>
@else
<div style="overflow-x: auto;">
    <table style="width: 100%; font-size: 0.875rem; border-collapse: collapse;">
        <thead>
            <tr style="text-align: left; color: rgb(107 114 128);">
                <th style="padding: 0.375rem 0.75rem 0.375rem 0;">Source</th>
                @foreach (\App\Filament\Resources\Runs\RunFormat::SOURCE_COLUMNS as $label)
                    <th style="padding: 0.375rem 0.75rem; text-align: right; font-weight: 500;">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr style="border-top: 1px solid rgb(229 231 235 / 0.6);">
                    <td style="padding: 0.375rem 0.75rem 0.375rem 0; font-weight: 500;">{{ $row['label'] }}</td>
                    @foreach ($row['values'] as $value)
                        <td style="padding: 0.375rem 0.75rem; text-align: right; font-variant-numeric: tabular-nums;">{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif
