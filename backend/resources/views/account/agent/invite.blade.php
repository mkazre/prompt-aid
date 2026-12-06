<x-layout title="Agent portal invitation · Prompt Aid">
<div class="pa-container" style="padding-top:56px;padding-bottom:80px;max-width:560px">
  @if (! $a)
    <h1 style="font-size:30px;margin-bottom:10px">This invitation link has expired</h1>
    <p class="pa-muted">Invitation links work for {{ \App\Services\Sales\AgentService::INVITE_DAYS }} days and only once. Ask your Prompt Aid contact to send a new one, or <a href="{{ route('login') }}">log in</a> if you have already set up your login.</p>
  @else
    <div class="pa-row" style="margin-bottom:14px"><span class="pa-tick"></span><span class="pa-eyebrow">Agent portal</span></div>
    <h1 style="font-size:30px;margin-bottom:10px">Welcome, {{ \Illuminate\Support\Str::before($a->name, ' ') ?: $a->name }}</h1>
    <p class="pa-muted" style="margin-bottom:24px">You have been invited to the Prompt Aid agent portal: refer businesses, follow your referrals and see your commission.</p>
    <form method="POST" action="{{ route('agent-invite.store', $a->portal_token) }}" class="pa-pop" style="padding:28px" data-pa-once>
      @csrf
      @if ($errors->any())<div class="pa-note" style="margin-bottom:16px;border-color:var(--pa-signal);color:var(--pa-signal)">{{ $errors->first() }}</div>@endif
      <div class="pa-formrow"><label class="pa-label">Your login email</label><input class="pa-field" value="{{ $a->email }}" readonly aria-readonly="true" /></div>
      @if ($existing)
        <p style="font-size:14px">There is already a Prompt Aid login for this email. Continue, then log in with your usual password; the agent portal will be added to it.</p>
        <button type="submit" class="pa-btn pa-btn-block">Continue</button>
      @else
        <div class="pa-formrow"><label class="pa-label" for="ag-pass">Choose a password</label>
          <input class="pa-field" id="ag-pass" type="password" name="password" minlength="8" required autocomplete="new-password" /></div>
        <div class="pa-formrow"><label class="pa-label" for="ag-pass2">Type it again</label>
          <input class="pa-field" id="ag-pass2" type="password" name="password_confirmation" minlength="8" required autocomplete="new-password" /></div>
        <label class="pa-check" style="display:block;margin-bottom:16px"><input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms')) style="margin-right:6px">I accept the <a href="{{ route('terms') }}">terms of use</a> and <a href="{{ route('privacy') }}">privacy policy</a>.</label>
        <button type="submit" class="pa-btn pa-btn-block">Set up my login</button>
      @endif
    </form>
  @endif
</div>
</x-layout>
