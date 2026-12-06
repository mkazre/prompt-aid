@if (! \App\Support\SiteTheme::premium())
@include('classic.provider-directory')
@else
@php $shuttleOn = \App\Support\Features::all()['shuttle']; @endphp
<x-layout :title="$meta['heading'].' · Prompt Aid'">
<x-site.pagehead :title="$meta['heading']" :lead="$meta['description'] ?: null" :crumbs="['Find care' => route('doctors.index'), $meta['label'] => null]">
  <x-site.circles :active="$tab" :only="['gp', 'dentists', 'specialists', 'virtual', 'allied', 'radiology', 'laboratories']" />
</x-site.pagehead>
<div class="sx-wrap">
  <x-site.toolbar :total="$providers->total()" noun="providers" :placeholder="$placeholder" />
  <x-site.chips :labels="['search' => 'Search']" />
  @if ($providers->count())
    <div class="sx-cards" data-sx-key="directory">
      @foreach ($providers as $i => $provider)
        <x-site.card :href="route($showRoute, $provider)" :title="$provider->company_name" :eyebrow="ucfirst(str_replace('_', ' ', (string) $provider->category))"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($provider->logo)" :sub="$provider->service_type"
          :flags="$provider->accepts_walk_ins ? [['Walk-in', 'green']] : []"
          :rating="$provider->rating_avg" :rating-count="(int) $provider->rating_count"
          :meta="$provider->service_area ? [['heroicon-o-map-pin', $provider->service_area]] : []"
          :lines="array_values(array_filter([\Illuminate\Support\Str::limit(strip_tags((string) $provider->description), 140) ?: null, $provider->accepts_walk_ins ? 'Walk-ins welcome' : null]))"
          :cta="$cta" :secondary="$shuttleOn ? 'Add a shuttle' : null" :secondary-href="route('shuttle').'?to='.urlencode($provider->company_name)" :delay="$i % 4" />
      @endforeach
    </div>
    {{ $providers->links('pagination.pa-site') }}
  @else
    <x-site.empty title="Nothing listed here yet" icon="heroicon-o-beaker">New providers join every week. Try another category above.</x-site.empty>
  @endif
</div>
</x-layout>
@endif
