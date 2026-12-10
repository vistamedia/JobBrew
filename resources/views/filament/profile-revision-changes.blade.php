{{-- Field by field comparison of a profile revision (decision 0029). --}}
@php
    use App\Filament\Resources\ProfileRevisions\Tables\ProfileRevisionFieldLabel;

    $record = $getRecord();
    $old = $record->old_values ?? [];
    $new = $record->new_values;
@endphp

<table style="width: 100%; border-collapse: collapse; font-size: 0.875rem;">
    <thead>
        <tr style="text-align: left; border-bottom: 1px solid rgb(229 231 235);">
            <th style="padding: 0.5rem; width: 18%;">Champ</th>
            <th style="padding: 0.5rem; width: 41%;">Avant</th>
            <th style="padding: 0.5rem; width: 41%;">{{ $new === null ? 'Après (supprimé)' : 'Après' }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($old as $field => $value)
            <tr style="vertical-align: top; border-bottom: 1px solid rgb(243 244 246);">
                <td style="padding: 0.5rem; font-weight: 600;">{{ ProfileRevisionFieldLabel::for($field) }}</td>
                <td style="padding: 0.5rem;"><pre style="white-space: pre-wrap; margin: 0; font-family: inherit;">{{ ProfileRevisionFieldLabel::format($field, $value) }}</pre></td>
                <td style="padding: 0.5rem;"><pre style="white-space: pre-wrap; margin: 0; font-family: inherit;">{{ $new === null ? '—' : ProfileRevisionFieldLabel::format($field, $new[$field] ?? null) }}</pre></td>
            </tr>
        @endforeach
    </tbody>
</table>
