@if (! \App\Support\SiteTheme::premium())
@include('classic.shop')
@else
@php
  $cats = ['' => 'Everything', 'goods' => 'Medicine & devices', 'lab_package' => 'Lab panels', 'service_block' => 'Treatment blocks', 'consult_bundle' => 'Consult bundles'];
@endphp
<x-layout title="Pharmacy &amp; tests · Prompt Aid">
<x-site.pagehead title="Pharmacy & tests" lead="Medicine, devices, lab panels and treatment blocks from our partner pharmacies." :crumbs="['Pharmacy & tests' => null]">
  <div class="sx-pills" style="margin-top:22px">
    @foreach ($cats as $k => $label)
      <a href="{{ route('shop.index', array_filter(['c' => $k ?: null])) }}" class="pill {{ (string) request('c') === (string) $k ? 'is-on' : '' }}">{{ $label }}</a>
    @endforeach
    <a href="{{ route('pharmacies.index') }}" class="pill">Browse by pharmacy</a>
  </div>
</x-site.pagehead>
<div class="sx-wrap">
  <x-site.toolbar :total="$products->total()" noun="items" placeholder="Search products" />
  <x-site.chips :labels="['search' => 'Search', 'c' => 'Category']" />
  @if ($products->count())
    <div class="sx-cards" data-sx-key="shop">
      @php $kinds = ['goods' => ['Medicine & devices', 'pa-pill-bottle'], 'lab_package' => ['Lab panel', 'pa-test-tubes'], 'service_block' => ['Treatment block', 'pa-clipboard-plus'], 'consult_bundle' => ['Consult bundle', 'pa-stethoscope']]; @endphp
      @foreach ($products as $i => $product)
        @php
          $flags = [];
          if ($product->requires_prescription) { $flags[] = ['Rx', 'red', 'Prescription needed']; }
          if ($product->created_at && $product->created_at->gt(now()->subDays(21))) { $flags[] = ['New', 'blue']; }
        @endphp
        <x-site.card :href="route('shop.show', $product)" :title="$product->name"
          :eyebrow="$product->serviceCategories->pluck('name')->join(', ') ?: ($kinds[$product->kind][0] ?? 'Product')" :icon="$product->serviceCategories->first(fn ($c) => $c->glyph)?->glyph ?: ($kinds[$product->kind][1] ?? 'pa-shopping-bag')" :tint="$product->serviceCategories->first(fn ($c) => $c->glyph)?->gradient()"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($product->image)" :flags="$flags" :sub="$product->pharmacy->name"
          :lines="array_values(array_filter([\Illuminate\Support\Str::limit(strip_tags((string) $product->description), 140) ?: null, $product->requires_prescription ? 'Upload your script at checkout' : null]))"
          :price="'R '.number_format((float) $product->price, 2, '.', ' ')" cta="Add to order"
          :cta-href="route('pharmacies.show', $product->pharmacy).'?product='.$product->id" :delay="$i % 4" />
      @endforeach
    </div>
    {{ $products->links('pagination.pa-site') }}
  @else
    <x-site.empty title="No products found" icon="heroicon-o-shopping-bag">Try another search or category.</x-site.empty>
  @endif
</div>
</x-layout>
@endif
