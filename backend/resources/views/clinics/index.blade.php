@if (! \App\Support\SiteTheme::premium())
@include('classic.clinics-index')
@else
@php $shuttleOn = \App\Support\Features::all()['shuttle']; @endphp
<x-layout title="Clinics · Prompt Aid">
<x-site.pagehead title="Clinics" :lead="number_format($clinics->total()).' day hospitals, family practices and walk-in rooms.'" :crumbs="['Find care' => route('doctors.index'), 'Clinics' => null]">
  <x-site.circles active="clinics" :only="['gp', 'specialists', 'clinics', 'pharmacy', 'laboratories', 'radiology', 'shuttle']" />
</x-site.pagehead>
<div class="sx-wrap">
  <x-site.toolbar :total="$clinics->total()" noun="clinics" :filters="true" placeholder="Search clinics">
    <div class="sx-filters" id="sx-filters">@include('dispatch.radius-filter')</div>
  </x-site.toolbar>
  <x-site.chips :labels="['search' => 'Search', 'radius_km' => 'Within (km)']" />
  @if ($clinics->count())
    <div class="sx-cards" data-sx-key="clinics">
      @foreach ($clinics as $i => $clinic)
        @php $u = \App\Support\Widgets\WidgetDataService::class; @endphp
        <x-site.card :href="route('clinics.show', $clinic)" :title="$clinic->name" eyebrow="Clinic"
          :photo="$u::mediaUrl($clinic->cover_image ?: $clinic->logo)"
          :meta="array_values(array_filter([[ 'heroicon-o-map-pin', trim($clinic->address.($clinic->city ? ', '.$clinic->city : ''), ', ') ?: 'Address on request'], ['heroicon-o-user-group', $clinic->doctors_count.' '.\Illuminate\Support\Str::plural('doctor', $clinic->doctors_count)]]))"
          :lines="array_values(array_filter([$clinic->phone ? 'Phone '.$clinic->phone : null, \Illuminate\Support\Str::limit(strip_tags((string) $clinic->description), 120) ?: null]))"
          cta="View clinic" :secondary="$shuttleOn ? 'Add a shuttle' : null" :secondary-href="route('shuttle').'?to='.urlencode($clinic->name)" :delay="$i % 4" />
      @endforeach
    </div>
    {{ $clinics->links('pagination.pa-site') }}
  @else
    <x-site.empty title="No clinics found" icon="heroicon-o-building-office-2">Try another name or widen the distance.</x-site.empty>
  @endif
</div>
</x-layout>
@endif
