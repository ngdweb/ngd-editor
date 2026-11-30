{{-- Apps that get a flat-module item (Font, Doodle). @param \Illuminate\Support\Collection $apps --}}
@if ($apps->isEmpty())
    <span class="chip chip-warn" title="Not selected by any app yet — hidden from every API. Assign it from Apps → Edit app → Categories.">Unassigned</span>
@else
    @php $shownApps = $apps->take(3); $moreApps = $apps->count() - $shownApps->count(); @endphp
    <div class="app-chips">
        @foreach ($shownApps as $a)
            <span class="chip chip-brand" title="{{ $a->package_name }}">{{ $a->app_name }}</span>
        @endforeach
        @if ($moreApps > 0)
            <span class="chip" title="{{ $apps->pluck('app_name')->implode(', ') }}">+{{ $moreApps }} more</span>
        @endif
    </div>
@endif
