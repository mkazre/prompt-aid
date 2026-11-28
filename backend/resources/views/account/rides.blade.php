<x-layout title="Shuttle trips · Prompt Aid">
<div class="pa-account">
<x-account-nav active="rides" />
<div>
  <div class="pa-spread" style="margin-bottom:22px">
    <div><h1 style="font-size:32px">Shuttle trips</h1><p class="pa-muted" style="margin:6px 0 0">One-off trips and return legs.</p></div>
    <div style="display:flex;gap:10px;flex-wrap:wrap"><a class="pa-btn" href="{{ route('shuttle') }}">Request a trip</a></div>
  </div>

  @php
    $completedRides = $rides->where('status', \App\Models\Ride::STATUS_COMPLETED);
    $activeRidesCount = $rides->filter->isActive()->count();
    // Trip audio recordings per ride (safety): ride_id => count.
    $recordingCounts = \Illuminate\Support\Facades\Schema::hasTable('ride_recordings') ? \App\Models\RideRecording::query()->whereIn('ride_id', $rides->pluck('id'))->selectRaw('ride_id, count(*) as n')->groupBy('ride_id')->pluck('n', 'ride_id') : collect();
  @endphp
  <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));margin-bottom:24px">
    <div class="pa-stat"><div class="k">Trips this year</div><div class="v">{{ $rides->count() }}</div><div class="d flat">R{{ number_format($completedRides->sum('fare_final'), 0) }} spent</div></div>
    <div class="pa-stat"><div class="k">Active now</div><div class="v">{{ $activeRidesCount }}</div><div class="d {{ $activeRidesCount ? 'wait' : 'go' }}">{{ $activeRidesCount ? 'In progress' : 'None active' }}</div></div>
    <div class="pa-stat"><div class="k">Completed</div><div class="v">{{ $completedRides->count() }}</div><div class="d flat">All time</div></div>
  </div>

  <div class="pa-tablewrap"><table class="pa-table">
    <thead><tr><th>Trip</th><th>Route</th><th>Vehicle</th><th>Status</th><th>Fare</th><th></th></tr></thead>
    <tbody>
      @forelse ($rides as $ride)
        <tr>
          <td><div class="t-main">{{ $ride->ride_ref }}</div><div class="t-sub">{{ $ride->requested_at?->format('d M Y H:i') }}</div></td>
          <td>{{ $ride->pickup_address }} → {{ $ride->dropoff_address }}</td>
          <td>{{ str($ride->vehicle_type)->headline() }}</td>
          <td><span class="pa-badge {{ $ride->status === 'completed' ? 'is-go' : ($ride->status === 'cancelled' ? 'is-stop' : 'is-wait') }}">{{ str($ride->status)->headline() }}</span></td>
          <td>{{ $ride->fare_final ? 'R'.number_format($ride->fare_final, 2) : ($ride->fare_estimate ? 'est. R'.number_format($ride->fare_estimate, 2) : '—') }}</td>
          <td class="t-right">
            @if ($recordingCounts->get($ride->id))
              <a class="pa-btn-ghost pa-btn-sm" href="{{ route('account.rides.recordings', $ride) }}">Recordings ({{ $recordingCounts->get($ride->id) }})</a>
            @endif
            @if ($ride->isActive())
              <a class="pa-btn-ghost pa-btn-sm" href="{{ route('rides.track', $ride) }}">Track</a>
            @elseif (in_array($ride->status, ['completed', 'cancelled'], true))
              {{-- Same trip again, or the way back, pre-filled on the shuttle form. --}}
              <a class="pa-btn-ghost pa-btn-sm" href="{{ route('shuttle', ['from' => $ride->pickup_address, 'from_lat' => $ride->pickup_lat, 'from_lng' => $ride->pickup_lng, 'to' => $ride->dropoff_address, 'to_lat' => $ride->dropoff_lat, 'to_lng' => $ride->dropoff_lng]) }}#request">Ride again</a>
              <a class="pa-btn-ghost pa-btn-sm" href="{{ route('shuttle', ['from' => $ride->dropoff_address, 'from_lat' => $ride->dropoff_lat, 'from_lng' => $ride->dropoff_lng, 'to' => $ride->pickup_address, 'to_lat' => $ride->pickup_lat, 'to_lng' => $ride->pickup_lng]) }}#request">Return trip</a>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">No shuttle trips yet. <a href="{{ route('shuttle') }}">Request one</a>.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>

  @php
    $savedPlaces = \Illuminate\Support\Facades\Schema::hasTable('saved_places')
        ? \App\Models\SavedPlace::query()->where('user_id', auth()->id())->orderByRaw("CASE kind WHEN 'home' THEN 0 WHEN 'work' THEN 1 ELSE 2 END")->orderBy('label')->get()
        : collect();
  @endphp
  <section class="pa-card" style="margin-top:24px" id="saved-places">
    <div class="pa-spread" style="margin-bottom:12px">
      <div><h2 style="font-size:20px;margin:0">Saved places</h2><p class="pa-muted" style="margin:4px 0 0;font-size:13px">Home, Work and places you go often show first when you book a shuttle (website and app).</p></div>
    </div>
    @if ($savedPlaces->isNotEmpty())
      <div class="pa-tablewrap" style="margin-bottom:14px"><table class="pa-table">
        <tbody>
          @foreach ($savedPlaces as $place)
            <tr>
              <td><div class="t-main">{{ $place->label }}</div><div class="t-sub">{{ ucfirst($place->kind) }}</div></td>
              <td>{{ $place->address }}</td>
              <td class="t-right">
                <a class="pa-btn-ghost pa-btn-sm" href="{{ route('shuttle', ['to' => $place->address, 'to_lat' => $place->lat, 'to_lng' => $place->lng]) }}#request">Go here</a>
                <form method="POST" action="{{ route('account.saved-places.destroy', $place->id) }}" style="display:inline" onsubmit="return confirm('Remove this place?');">
                  @csrf @method('DELETE')
                  <button class="pa-btn-ghost pa-btn-sm" type="submit">Remove</button>
                </form>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table></div>
    @endif
    <form method="POST" action="{{ route('account.saved-places.store') }}" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;align-items:end">
      @csrf
      <div>
        <label class="pa-label" for="sp-kind">Type</label>
        <select class="pa-field" name="kind" id="sp-kind">
          <option value="home">Home</option>
          <option value="work">Work</option>
          <option value="custom" selected>Other place</option>
        </select>
      </div>
      <div>
        <label class="pa-label" for="sp-label">Name (optional)</label>
        <input class="pa-field" name="label" id="sp-label" maxlength="60" placeholder="e.g. Dialysis centre">
      </div>
      <div style="grid-column:span 2;min-width:0">
        <label class="pa-label" for="sp-address">Address</label>
        <input class="pa-field" name="place_address" id="sp-address" required maxlength="255" placeholder="Start typing the address" data-pa-address-autocomplete>
        <input type="hidden" name="place_lat"><input type="hidden" name="place_lng">
      </div>
      <div><button class="pa-btn" type="submit">Save place</button></div>
    </form>
    @if ($errors->has('place_lat') || $errors->has('place_address'))
      <div style="color:var(--pa-signal);font-size:12px;margin-top:6px">{{ $errors->first('place_lat') ?: $errors->first('place_address') }}</div>
    @endif
  </section>

  @include('payments.plan-offer', ['scope' => 'shuttle_pass', 'heading' => 'Regular trips (e.g. dialysis)? Get a shuttle pass'])
</div>
</div>
</x-layout>
