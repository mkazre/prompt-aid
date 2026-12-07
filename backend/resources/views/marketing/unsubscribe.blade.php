<x-layout title="Email preferences · Prompt Aid">
<div class="pa-container" style="padding-top:60px;padding-bottom:90px;max-width:640px;text-align:center">
  @if (! $m)
    <h1 style="font-size:30px;margin-bottom:10px">This link is not valid</h1>
    <p class="pa-muted" style="font-size:15px">To stop our emails, reply to any of them with "unsubscribe" and we will take you off the list.</p>
  @elseif ($done)
    <h1 style="font-size:30px;margin-bottom:10px">You've been unsubscribed</h1>
    <p class="pa-muted" style="font-size:15px">{{ $m->email }} will no longer get Prompt Aid marketing emails. Messages about bookings, accounts and invoices are not affected.</p>
  @else
    <h1 style="font-size:30px;margin-bottom:10px">Unsubscribe?</h1>
    <p class="pa-muted" style="font-size:15px;margin-bottom:22px">Stop Prompt Aid marketing emails to {{ $m->email }}.</p>
    <form method="POST" action="{{ route('mkt.unsubscribe.store', $m->token) }}">
      @csrf
      <button type="submit" class="pa-btn">Unsubscribe me</button>
    </form>
  @endif
  <p style="margin-top:22px"><a href="{{ url('/') }}">Back to Prompt Aid</a></p>
</div>
</x-layout>
