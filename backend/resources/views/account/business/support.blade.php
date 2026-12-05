<x-layout title="Support · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="support" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Support</h1>
  <p class="pa-muted" style="margin:6px 0 22px;max-width:640px">Tickets opened for {{ $customer->name }}. Everyone at {{ $customer->name }} with portal access can follow them.</p>
  <div class="pa-card" style="margin-bottom:28px">
    @forelse ($tickets as $t)
      <a class="pa-sup-row" href="{{ route('account.support.show', $t) }}">
        <div style="min-width:0;flex:1">
          <div class="pa-sup-subject">{{ $t->subject }}</div>
          <div class="pa-sup-meta">{{ $t->reference }} · by {{ $t->user?->name }} · updated {{ ($t->last_reply_at ?? $t->created_at)?->diffForHumans() }}</div>
        </div>
        <span class="pa-badge {{ ['open' => 'is-wait', 'awaiting_reply' => 'is-stop', 'resolved' => 'is-go', 'closed' => ''][$t->status] ?? '' }}">{{ $t->statusLabel() }}</span>
      </a>
    @empty
      <p class="pa-muted" style="padding:24px;text-align:center;font-size:14px;margin:0">No tickets yet. Many answers are in the <a href="{{ route('account.business.help') }}">knowledge base</a>.</p>
    @endforelse
  </div>
  @include('account.business._pager', ['items' => $tickets])

  @if ($ticketsOn)
    <h2 style="font-size:22px;margin:0 0 12px">Open a ticket</h2>
    <form method="POST" action="{{ route('account.business.support.store') }}" enctype="multipart/form-data" class="pa-card pa-card-pad" data-pa-once>
      @csrf
      <div class="pa-formrow"><label class="pa-label" for="bs-subject">Subject</label>
        <input class="pa-field" id="bs-subject" name="subject" maxlength="150" required value="{{ old('subject') }}" placeholder="e.g. Question about invoice INV-0042" />
        @error('subject')<div class="pa-sup-err">{{ $message }}</div>@enderror</div>
      <div class="pa-formrow"><label class="pa-label" for="bs-category">About</label>
        <select class="pa-field" id="bs-category" name="category" required>
          @foreach ($categories as $key => $label)<option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>@endforeach
        </select>
        @error('category')<div class="pa-sup-err">{{ $message }}</div>@enderror</div>
      <div class="pa-formrow"><label class="pa-label" for="bs-message">Message</label>
        <textarea class="pa-field" id="bs-message" name="message" rows="6" maxlength="5000" required>{{ old('message') }}</textarea>
        @error('message')<div class="pa-sup-err">{{ $message }}</div>@enderror</div>
      <div class="pa-formrow"><label class="pa-label" for="bs-file">Attachment (optional)</label>
        <input class="pa-field" id="bs-file" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.heic,.heif,.gif,.pdf" />
        @error('attachment')<div class="pa-sup-err">{{ $message }}</div>@enderror</div>
      <p class="pa-muted" style="font-size:13px;margin:0 0 12px">Please don't put patients' medical details in a ticket.</p>
      <button type="submit" class="pa-btn">Send ticket</button>
    </form>
  @endif
</x-business-shell>
</x-layout>
