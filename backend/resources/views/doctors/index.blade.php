@if (! \App\Support\SiteTheme::premium())
@include('classic.doctors-index')
@else
@php
  $shuttleOn = \App\Support\Features::all()['shuttle'];
  $careKey = in_array($group, ['gp', 'dentists', 'specialists', 'video'], true) ? ($group === 'video' ? 'virtual' : $group) : null;
  $toneOf = ['green' => 'green', 'orange' => 'amber', 'red' => 'red'];
@endphp
<x-layout :title="$heading.' · Prompt Aid'">
<x-site.pagehead :title="$heading" :lead="$description ?: number_format($doctors->total()).' practitioners across South Africa.'"
  :crumbs="$group ? ['Find care' => route('doctors.index'), $heading => null] : ['Find care' => null]">
  <x-site.circles :active="$careKey" :only="['gp', 'dentists', 'specialists', 'virtual', 'allied', 'radiology', 'laboratories']" />
</x-site.pagehead>

<div class="sx-wrap">
  <x-see-doctor-now />
  <x-site.toolbar :total="$doctors->total()" noun="practitioners" :filters="true" placeholder="Doctor name or speciality">
    <div class="sx-filters" id="sx-filters">
      <form method="GET" class="grid">
        <div><label class="pa-label" for="f-name">Name</label><input class="pa-field" id="f-name" name="search" value="{{ request('search') }}" placeholder="e.g. Dr Smith" /></div>
        <div><label class="pa-label" for="f-spec">Speciality</label><input class="pa-field" id="f-spec" name="specialization" value="{{ request('specialization') }}" placeholder="e.g. Cardiology" /></div>
        <div style="display:flex;gap:8px"><button type="submit" class="pa-btn">Apply filters</button><a class="pa-btn-ghost" href="{{ url()->current() }}">Clear</a></div>
      </form>
      <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--pa-line-soft)">@include('dispatch.radius-filter')</div>
      <div style="margin-top:14px;display:flex;gap:16px;flex-wrap:wrap;font-size:12.5px;color:var(--pa-ink-soft)">
        @foreach (['green', 'orange', 'red'] as $c)
          <span><span class="pa-status is-{{ $c }}" style="font-size:10px;padding:3px 8px">{{ \App\Support\SiteContent::get("status.$c.label") }}</span> {{ \App\Support\SiteContent::get("status.$c.description") }}</span>
        @endforeach
      </div>
    </div>
  </x-site.toolbar>
  <x-site.chips :labels="['search' => 'Search', 'specialization' => 'Speciality', 'radius_km' => 'Within (km)']" />

  @if ($doctors->count())
    <div class="sx-cards" data-sx-key="doctors">
      @foreach ($doctors as $i => $doctor)
        @php
          $st = $doctor->liveStatus();
          $flags = [[$doctor->liveStatusLabel(), $toneOf[$st] ?? '', $doctor->liveStatusDescription()]];
          if ($doctor->offers_video) { $flags[] = ['Video', 'blue']; }
          $clinic = $doctor->clinics->first();
          $meta = [[$clinic ? 'heroicon-o-map-pin' : 'heroicon-o-video-camera', $clinic ? trim($clinic->name.($clinic->city ? ', '.$clinic->city : '')) : 'Video consultation available']];
          if ($sched = $doctor->availabilitySummary()) { $meta[] = ['heroicon-o-clock', $sched]; }
          $lines = array_values(array_filter([
            $doctor->qualification,
            $doctor->experience_years ? $doctor->experience_years.' years of experience' : null,
            $doctor->clinics->count() > 1 ? 'Practises at '.$doctor->clinics->take(3)->pluck('name')->join(', ') : null,
          ]));
        @endphp
        <x-site.card :href="route('doctors.show', $doctor)" :title="$doctor->displayName()" :eyebrow="$doctor->specialization"
          :photo="\App\Support\Widgets\WidgetDataService::mediaUrl($doctor->user?->avatar)" :initials="\App\Support\SiteNav::initials($doctor->user?->name ?? $doctor->displayName())"
          :flags="$flags" :rating="$doctor->rating_avg" :rating-count="(int) $doctor->rating_count" :meta="$meta" :lines="$lines"
          :price="'R '.number_format((float) $doctor->consultation_fee, 0, '.', ' ')" price-note="per consult" cta="Book appointment"
          :secondary="$shuttleOn ? 'Add a shuttle' : null" :secondary-href="route('shuttle').'?to='.urlencode($doctor->displayName())" :delay="$i % 4" />
      @endforeach
    </div>
    {{ $doctors->links('pagination.pa-site') }}
  @else
    <x-site.empty title="No practitioners found" icon="heroicon-o-user-group">Try a different name or speciality, or widen the distance.</x-site.empty>
  @endif

  @if ($dentalPractices->isNotEmpty())
    <div class="sx-head2" style="margin-top:56px"><div><h2>Dental practices</h2></div></div>
    <div class="sx-cards">
      @foreach ($dentalPractices as $i => $provider)
        <x-site.card :href="route('allied.show', $provider)" :title="$provider->company_name" eyebrow="Dental practice" :sub="$provider->service_type"
          :rating="$provider->rating_avg ?? null" :rating-count="(int) ($provider->rating_count ?? 0)" cta="View practice" :delay="$i % 4" />
      @endforeach
    </div>
  @endif
</div>
</x-layout>
@endif
