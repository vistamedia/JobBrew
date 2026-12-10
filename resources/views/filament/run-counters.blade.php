{{-- A group of counters of a run, label and value side by side. --}}
@php($counters = $getState() ?? [])
<dl style="display: grid; grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr)); gap: 0.75rem 1.5rem; font-size: 0.875rem;">
    @foreach ($counters as $label => $value)
        <div>
            <dt style="color: rgb(107 114 128);">{{ $label }}</dt>
            <dd style="font-size: 1.25rem; font-weight: 600; font-variant-numeric: tabular-nums;">{{ $value }}</dd>
        </div>
    @endforeach
</dl>
