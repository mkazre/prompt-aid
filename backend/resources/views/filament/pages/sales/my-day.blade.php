{{-- Staff → Sales → My day (App\Filament\Pages\Sales\MyDayPage): start / end the day, today's visits with GPS check-in / check-out. --}}
@php
    // Directions and "where" for any kind of visit (customer, lead, provider, outreach venue).
    $maps = function ($v) {
        if ($t = $v->target()) return 'https://www.google.com/maps/dir/?api=1&destination='.$t[0].','.$t[1];
        $c = $v->customer;
        $q = match ($v->kind ?? 'customer') {
            'outreach' => $v->venue_name,
            'lead', 'provider' => collect([$v->lead?->company, $v->lead?->city])->filter()->implode(', '),
            default => $c ? collect([$c->address, $c->city])->filter()->implode(', ') : null,
        };
        return trim((string) $q) !== '' ? 'https://www.google.com/maps/search/?api=1&query='.urlencode(trim($q)) : null;
    };
    $where = function ($v) {
        $o = ($v->kind ?? 'customer') === 'customer' ? $v->customer : $v->lead;
        return collect([$o?->city, $o?->province ? (\App\Services\Crm\Crm::PROVINCES[$o->province] ?? $o->province) : null])->filter()->implode(', ');
    };
@endphp
<x-filament-panels::page>
<style>
    .pa-day{display:flex;flex-direction:column;gap:18px}
    .pa-day h3{margin:4px 0 0;font-size:13px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#64748b}
    .pa-day-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px}
    .pa-vcard{position:relative;background:#fff;border-radius:20px;padding:16px 18px;box-shadow:0 0 0 1px #e6eaf2,0 10px 24px -18px rgba(10,31,77,.35);display:flex;flex-direction:column;gap:10px;overflow:hidden}
    .pa-vcard::before{content:"";position:absolute;left:0;right:0;top:0;height:4px;background:linear-gradient(90deg,var(--a,#2563EB),var(--b,#0EA5E9))}
    .pa-vcard.is-missed{--a:#E0362F;--b:#F43F5E}
    .pa-vcard.is-done{--a:#12805C;--b:#22C38E}
    .pa-vcard-top{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
    .pa-vtime{font-size:22px;font-weight:800;letter-spacing:-.03em;color:#0A1F4D;font-variant-numeric:tabular-nums}
    .pa-vtime small{display:block;font-size:12px;font-weight:600;letter-spacing:0;color:#64748b}
    .pa-vname{font-size:16px;font-weight:800;color:#0f172a}
    .pa-vmeta{font-size:13px;color:#64748b;line-height:1.45}
    .pa-vtag{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:3px 9px;border-radius:999px;background:#eef3ff;color:#1d4ed8;white-space:nowrap}
    .pa-vtag.warn{background:#fff4e0;color:#b45309}.pa-vtag.bad{background:#fdeeed;color:#b91c1c}.pa-vtag.ok{background:#e3f6ee;color:#047857}
    .pa-vbtns{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
    .pa-vbtn{appearance:none;border:0;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:46px;padding:0 20px;border-radius:999px;font-weight:800;font-size:14px;color:#fff;
        background:linear-gradient(135deg,#D0211C,#F43F5E);box-shadow:0 12px 22px -14px rgba(208,33,28,.9);flex:1 1 auto}
    .pa-vbtn.navy{background:linear-gradient(135deg,#0A1F4D,#2563EB);box-shadow:0 12px 22px -14px rgba(10,31,77,.9)}
    .pa-vbtn.ghost{background:#fff;color:#0A1F4D;box-shadow:0 0 0 1px #dbe2ee;flex:0 0 auto}
    .pa-vbtn[disabled]{opacity:.6;cursor:wait}
    .pa-vbtn svg{width:18px;height:18px}
    .pa-vsave{display:flex;gap:8px;align-items:center;font-size:12.5px;color:#475569}
    .pa-verr{font-size:12.5px;color:#b91c1c;background:#fdeeed;border-radius:12px;padding:8px 12px}
    .pa-onsite{border-radius:24px;padding:20px 22px;color:#fff;background:linear-gradient(135deg,#0A1F4D 0%,#12307A 60%,#2563EB 130%);box-shadow:0 22px 40px -24px rgba(10,31,77,.9);display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;position:relative;overflow:hidden}
    .pa-onsite::after{content:"";position:absolute;right:-60px;top:-80px;width:240px;height:240px;border-radius:999px;background:radial-gradient(circle,#2563EB,transparent 70%);opacity:.6}
    .pa-onsite > *{position:relative;z-index:1}
    .pa-onsite .k{font-size:11.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#FBBF24;display:flex;align-items:center;gap:8px}
    .pa-onsite .k i{width:8px;height:8px;border-radius:99px;background:#22C38E;box-shadow:0 0 0 4px rgba(34,195,142,.25)}
    .pa-onsite .n{font-size:22px;font-weight:800;margin-top:4px}
    .pa-onsite .m{font-size:13px;color:#C9D3EA;margin-top:2px}
    .pa-day-empty{border-radius:20px;padding:22px;text-align:center;color:#64748b;background:linear-gradient(135deg,#fff 30%,#eef3ff);box-shadow:0 0 0 1px #e6eaf2}
    .pa-shift{border-radius:22px;padding:16px 20px;display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between;background:#fff;box-shadow:0 0 0 1px #e6eaf2,0 10px 24px -18px rgba(10,31,77,.35)}
    .pa-shift .t{font-size:17px;font-weight:800;color:#0A1F4D}
    .pa-shift .s{font-size:13px;color:#64748b;margin-top:2px}
    .pa-shift.on{background:linear-gradient(135deg,#e3f6ee,#fff 70%)}
    .pa-shift.off{background:linear-gradient(135deg,#fff4e0,#fff 70%)}
    .dark .pa-shift{background:#0f172a;box-shadow:0 0 0 1px #1e293b}.dark .pa-shift .t{color:#f1f5f9}
    .dark .pa-vcard{background:#0f172a;box-shadow:0 0 0 1px #1e293b}.dark .pa-vname{color:#f1f5f9}.dark .pa-vtime{color:#e2e8f0}
</style>

<div class="pa-day"
     x-data="{
        busy: null, err: null, save: {},
        locate(id, cb, soft) {
            if (! navigator.geolocation) { if (soft) return cb(null); this.err = 'This browser can\'t share your location.'; return; }
            this.busy = id; this.err = null;
            navigator.geolocation.getCurrentPosition(
                (p) => { this.busy = null; cb(p.coords); },
                (e) => { this.busy = null; if (soft) return cb(null);
                         this.err = e.code === 1 ? 'Location is blocked. Allow location for this site in your browser settings, then tap again.' : 'We couldn\'t get your location. Step outside or try again.'; },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 });
        },
        checkIn(id) { this.locate(id, (c) => $wire.checkIn(id, c.latitude, c.longitude, c.accuracy, !! this.save[id])); },
        startDay() { this.locate('day', (c) => $wire.startDay(c.latitude, c.longitude, c.accuracy)); },
        endDay() { this.locate('day', (c) => $wire.mountAction('endDay', { lat: c.latitude, lng: c.longitude, acc: c.accuracy })); },
        checkOut(id) { this.locate(id, (c) => $wire.mountAction('checkOut', { visit: id, lat: c ? c.latitude : null, lng: c ? c.longitude : null }), true); },
     }">

    <template x-if="err"><div class="pa-verr" x-text="err"></div></template>

    @if ($field)
        @if (! $consented)
            <div class="pa-verr" style="background:#eef3ff;color:#1d4ed8">Before your first check-in, please read how we use your location: tap <b>Location notice</b> above.</div>
        @endif
        <div class="pa-shift {{ $shift?->status === 'on_duty' ? 'on' : ($shift ? '' : 'off') }}">
            <div>
                @if ($shift?->status === 'on_duty')
                    <div class="t">On duty since {{ $shift->started_at->format('H:i') }}</div>
                    <div class="s">{{ \App\Models\Field\Shift::hours($shift->minutes()) }} so far{{ $territories ? ' · '.implode(', ', $territories) : '' }}</div>
                @elseif ($shift)
                    <div class="t">Day ended at {{ $shift->ended_at?->format('H:i') }}</div>
                    <div class="s">{{ \App\Models\Field\Shift::hours($shift->minutes()) }} on duty today. Tap "Back on duty" if you are still working.</div>
                @else
                    <div class="t">You have not started your day</div>
                    <div class="s">{{ $territories ? 'Your territory: '.implode(', ', $territories).' · ' : '' }}Tap when you start work; checking in to a visit also starts it.</div>
                @endif
            </div>
            @if ($shift?->status === 'on_duty')
                <button type="button" class="pa-vbtn ghost" style="min-width:170px" @click="endDay()" :disabled="busy === 'day'">
                    <span x-show="busy !== 'day'">End my day</span><span x-show="busy === 'day'">Getting location…</span>
                </button>
            @else
                <button type="button" class="pa-vbtn navy" style="flex:0 0 auto;min-width:190px" @click="startDay()" :disabled="busy === 'day'">
                    <span x-show="busy !== 'day'">{{ $shift ? 'Back on duty' : 'Start my day' }}</span><span x-show="busy === 'day'">Getting location…</span>
                </button>
            @endif
        </div>
    @endif

    @if ($onSite)
        <div class="pa-onsite">
            <div>
                <div class="k"><i></i>On site since {{ $onSite->checked_in_at->format('H:i') }}</div>
                <div class="n">{{ $onSite->placeName() }}</div>
                <div class="m">{{ $onSite->purpose }}@if ($onSite->opportunity) · {{ $onSite->opportunity->label() }}@endif
                    @if ($onSite->off_site) · <b style="color:#FBBF24">{{ number_format((int) $onSite->check_in_distance) }} m from the address</b>@endif</div>
            </div>
            <button type="button" class="pa-vbtn" style="flex:0 0 auto;min-width:180px" @click="checkOut({{ $onSite->id }})" :disabled="busy === {{ $onSite->id }}">
                <span x-show="busy !== {{ $onSite->id }}">Check out</span><span x-show="busy === {{ $onSite->id }}">Getting location…</span>
            </button>
        </div>
    @endif

    <h3>Today</h3>
    @if ($today->isEmpty())
        <div class="pa-day-empty">{{ $onSite ? 'No other visits planned for today.' : 'No visits planned for today. Use "Plan a visit" to add one.' }}</div>
    @else
        <div class="pa-day-list">
            @foreach ($today as $v)
                @include('filament.pages.sales.partials.visit-card', ['v' => $v, 'kind' => 'today'])
            @endforeach
        </div>
    @endif

    @if ($missed->isNotEmpty())
        <h3>Missed · last 14 days</h3>
        <div class="pa-day-list">
            @foreach ($missed as $v)
                @include('filament.pages.sales.partials.visit-card', ['v' => $v, 'kind' => 'missed'])
            @endforeach
        </div>
    @endif

    @if ($done->isNotEmpty())
        <h3>Done today</h3>
        <div class="pa-day-list">
            @foreach ($done as $v)
                @include('filament.pages.sales.partials.visit-card', ['v' => $v, 'kind' => 'done'])
            @endforeach
        </div>
    @endif

    @if ($upcoming->isNotEmpty())
        <h3>Next 7 days</h3>
        <div class="pa-day-list">
            @foreach ($upcoming as $v)
                @include('filament.pages.sales.partials.visit-card', ['v' => $v, 'kind' => 'upcoming'])
            @endforeach
        </div>
    @endif

    <p class="pa-vmeta">A check-in more than {{ number_format($radius) }} m from the saved address is marked "off site". If a place has no saved location yet, tick "Save this as their location" when you check in on site.</p>
</div>
</x-filament-panels::page>
