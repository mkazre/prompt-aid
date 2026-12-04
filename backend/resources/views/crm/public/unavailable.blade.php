<x-layout title="Not available · Prompt Aid">
@push('meta')<meta name="robots" content="noindex, nofollow">@endpush
<div class="pa-container" style="padding-top:80px;padding-bottom:120px;max-width:640px;text-align:center">
  <h1 style="font-size:32px;margin-bottom:12px">This {{ $what }} is {{ $reason }}</h1>
  <p style="font-size:16px;color:var(--pa-ink-soft)">Please contact the person who sent you the link, or <a href="{{ route('contact') }}">get in touch with us</a>.</p>
</div>
</x-layout>
