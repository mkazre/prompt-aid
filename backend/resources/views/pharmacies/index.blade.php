@if (! \App\Support\SiteTheme::premium())
@include('classic.pharmacies-index')
@else
<x-layout title="Pharmacies · Prompt Aid">
<x-site.pagehead title="Pharmacies" :lead="number_format($pharmacies->total()).' licensed pharmacy partners. Order medicine for delivery or collection.'" :crumbs="['Pharmacy' => route('shop.index'), 'Pharmacies' => null]">
  <x-site.circles active="pharmacy" :only="['pharmacy', 'gp', 'virtual', 'laboratories', 'shuttle']" />
</x-site.pagehead>
<div class="sx-wrap">
  <x-site.toolbar :total="$pharmacies->total()" noun="pharmacies" :filters="true" placeholder="Pharmacy name or town">
    <div class="sx-filters" id="sx-filters">@include('dispatch.radius-filter')</div>
  </x-site.toolbar>
  <x-site.chips :labels="['search' => 'Search', 'radius_km' => 'Within (km)']" />
  @if ($pharmacies->count())
    <div class="sx-cards" data-sx-key="pharmacies">
      @foreach ($pharmacies as $i => $pharmacy)
        <x-site.card :href="route('pharmacies.show', $pharmacy)" :title="$pharmacy->name" eyebrow="Pharmacy"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($pharmacy->logo)"
          :flags="$pharmacy->delivery_fee !== null && (float) $pharmacy->delivery_fee == 0 ? [['Free delivery', 'green']] : []"
          :rating="$pharmacy->rating_avg" :rating-count="(int) $pharmacy->rating_count"
          :meta="[['heroicon-o-map-pin', trim($pharmacy->address.($pharmacy->city ? ', '.$pharmacy->city : ''), ', ') ?: 'Delivery area on request'], ['heroicon-o-cube', $pharmacy->products_count.' '.\Illuminate\Support\Str::plural('product', $pharmacy->products_count)]]"
          :lines="array_values(array_filter([$pharmacy->phone ? 'Phone '.$pharmacy->phone : null, \Illuminate\Support\Str::limit(strip_tags((string) $pharmacy->description), 120) ?: null]))"
          :price="(float) $pharmacy->delivery_fee > 0 ? 'R '.number_format((float) $pharmacy->delivery_fee, 0) : null" price-note="delivery" cta="Order now" :delay="$i % 4" />
      @endforeach
    </div>
    {{ $pharmacies->links('pagination.pa-site') }}
  @else
    <x-site.empty title="No pharmacies found" icon="heroicon-o-shopping-bag">Try another name or town, or widen the distance.</x-site.empty>
  @endif
  <div style="text-align:center;margin-top:30px"><a class="sx-link" href="{{ route('shop.index') }}">Browse all products {!! svg('heroicon-m-arrow-right')->toHtml() !!}</a></div>
</div>
</x-layout>
@endif
