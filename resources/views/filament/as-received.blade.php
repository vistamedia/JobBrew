{{-- A text shown as received: line breaks and spaces kept, no template whitespace added (decision 0043). --}}
@php($state = $getState())
@if (blank($state))
<div style="font-size: 0.875rem; color: rgb(107 114 128);">{{ $placeholder ?? '—' }}</div>
@else
<div style="white-space: pre-wrap; overflow-wrap: anywhere; font-size: {{ ($mono ?? false) ? '0.75rem' : '0.875rem' }}; line-height: {{ ($mono ?? false) ? '1.1rem' : '1.5rem' }};{{ ($mono ?? false) ? ' font-family: ui-monospace, SFMono-Regular, Menlo, monospace;' : '' }}">{{ $state }}</div>
@endif
