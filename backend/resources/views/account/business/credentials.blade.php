<x-layout title="Registrations & licences · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="credentials" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Registrations &amp; licences</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:660px">We keep a copy of the registrations, licences and cover that let {{ $customer->name }} work on Prompt Aid, and remind you before they expire. Upload a renewed document here; we check it and let you know.</p>
  @php $cBadge = ['valid' => 'is-go', 'no_expiry' => 'is-go', 'expiring' => 'is-wait', 'expired' => 'is-stop', 'pending' => 'is-wait', 'rejected' => 'is-stop', 'missing' => 'is-stop']; @endphp

  @if ($compliance['required'] > 0)
    <div class="pa-card pa-card-pad" style="margin-bottom:22px">
      <div class="pa-spread" style="gap:12px;flex-wrap:wrap"><div style="font-weight:700">What we need from you</div>
        <span class="pa-badge {{ $compliance['ok'] === $compliance['required'] ? 'is-go' : 'is-stop' }}">{{ $compliance['ok'] }} of {{ $compliance['required'] }} in order</span></div>
      <ul style="list-style:none;padding:0;margin:10px 0 0">
        @foreach ($compliance['items'] as $type => $item)
          <li style="display:flex;gap:10px;align-items:center;justify-content:space-between;padding:8px 0;border-top:1px solid var(--pa-line);font-size:14px">
            <span>{{ $item['label'] }}</span>
            <span class="pa-badge {{ $cBadge[$item['state']] ?? '' }}">{{ $item['state'] === 'missing' ? 'Not on file' : ($item['credential'] ? $item['credential']->stateLabel() : \App\Models\Crm\Credential::STATES[$item['state']]) }}</span>
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  <h2 style="font-size:22px;margin:0 0 12px">On file</h2>
  <div class="pa-tablewrap" style="margin-bottom:28px"><table class="pa-table">
    <thead><tr><th>Document</th><th>Number</th><th>Expires</th><th>Status</th><th></th></tr></thead>
    <tbody>
      @forelse ($items as $cr)
        @php $st = $cr->state(); @endphp
        <tr>
          <td><div class="t-main">{{ $cr->typeLabel() }}</div><div class="t-sub">{{ $cr->holder ?: $customer->name }}{{ $cr->issuer ? ' · '.$cr->issuer : '' }}</div></td>
          <td>{{ $cr->number ?: '—' }}</td>
          <td>{{ $cr->expires_on ? $cr->expires_on->format('j M Y') : 'No expiry' }}</td>
          <td><span class="pa-badge {{ $cBadge[$st] ?? '' }}">{{ $cr->stateLabel() }}</span>@if ($cr->status === 'rejected' && $cr->review_note)<div class="t-sub">{{ $cr->review_note }}</div>@endif</td>
          <td class="t-right">@if ($cr->file_path)<a class="pa-btn-ghost pa-btn-sm" href="{{ route('crm.credential.file', $cr->id) }}" target="_blank" rel="noopener">Open</a>@endif</td>
        </tr>
      @empty
        <tr><td colspan="5"><p class="pa-muted" style="padding:24px;text-align:center;font-size:14px">Nothing on file yet.</p></td></tr>
      @endforelse
    </tbody>
  </table></div>

  <h2 style="font-size:22px;margin:0 0 12px" id="upload">Upload a document</h2>
  <form method="POST" action="{{ route('account.business.credentials.store') }}" enctype="multipart/form-data" class="pa-card pa-card-pad" data-pa-once>
    @csrf
    @if ($errors->any())<div class="pa-note" style="margin-bottom:14px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>@endif
    <div class="pa-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:0 16px">
      <div class="pa-formrow"><label class="pa-label" for="cr-type">What is it?</label>
        <select class="pa-field" id="cr-type" name="type" required>
          <option value="">Choose…</option>
          @foreach ($types as $k => $label)<option value="{{ $k }}" @selected(old('type', request('type')) === $k)>{{ $label }}</option>@endforeach
        </select></div>
      <div class="pa-formrow"><label class="pa-label" for="cr-holder">Whose is it? (optional)</label>
        <input class="pa-field" id="cr-holder" name="holder" maxlength="120" value="{{ old('holder') }}" placeholder="e.g. Dr N. Dlamini; blank = the business" /></div>
      <div class="pa-formrow"><label class="pa-label" for="cr-number">Registration / policy number</label>
        <input class="pa-field" id="cr-number" name="number" maxlength="80" value="{{ old('number') }}" placeholder="e.g. MP 0123456" /></div>
      <div class="pa-formrow"><label class="pa-label" for="cr-issuer">Issued by (optional)</label>
        <input class="pa-field" id="cr-issuer" name="issuer" maxlength="120" value="{{ old('issuer') }}" placeholder="e.g. the insurer for indemnity cover" /></div>
      <div class="pa-formrow"><label class="pa-label" for="cr-issued">Issue date</label>
        <input class="pa-field" id="cr-issued" type="date" name="issued_on" value="{{ old('issued_on') }}" max="{{ now()->toDateString() }}" /></div>
      <div class="pa-formrow"><label class="pa-label" for="cr-expires">Expiry date</label>
        <input class="pa-field" id="cr-expires" type="date" name="expires_on" value="{{ old('expires_on') }}" />
        <div class="pa-muted" style="font-size:12px;margin-top:4px">HPCSA and SAPC registrations usually run to 31 March.</div></div>
    </div>
    <div class="pa-formrow"><label class="pa-label" for="cr-file">Certificate or letter</label>
      <input class="pa-field" id="cr-file" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required />
      <div class="pa-muted" style="font-size:12px;margin-top:4px">PDF or photo, up to 10 MB.</div></div>
    <button type="submit" class="pa-btn">Upload for checking</button>
  </form>
</x-business-shell>
</x-layout>
