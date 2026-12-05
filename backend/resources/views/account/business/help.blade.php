<x-layout title="Knowledge base · {{ $customer->name }} · Prompt Aid">
<x-business-shell active="help" :customer="$customer" :me="$me" :people="$people">
  <h1 style="font-size:32px">Knowledge base</h1>
  <p class="pa-muted" style="margin:6px 0 18px;max-width:640px">Answers for practices, pharmacies and other business customers.</p>
  <form method="GET" action="{{ route('account.business.help') }}" style="display:flex;gap:8px;margin-bottom:22px;max-width:520px">
    <input class="pa-field" type="search" name="q" value="{{ $q }}" placeholder="Search, e.g. invoice, HPCSA, contract" aria-label="Search the knowledge base" />
    <button class="pa-btn pa-btn-sm" type="submit">Search</button>
  </form>
  @forelse ($faqs as $group => $list)
    <h2 style="font-size:20px;margin:18px 0 10px">{{ $group }}</h2>
    <div class="pa-card">
      @foreach ($list as $f)
        <details style="padding:14px 18px;border-top:1px solid var(--pa-line)">
          <summary style="cursor:pointer;font-weight:600">{{ $f->question }}</summary>
          <div class="pa-prose" style="margin-top:8px;font-size:14px;line-height:1.6">{!! \Illuminate\Support\Str::of($f->answer)->stripTags('<p><br><strong><b><em><i><ul><ol><li><a><h3><h4><blockquote>') !!}</div>
        </details>
      @endforeach
    </div>
  @empty
    <div class="pa-card pa-card-pad" style="text-align:center"><p class="pa-muted" style="margin:0">{{ $q ? 'Nothing found for "'.$q.'".' : 'No articles yet.' }} <a href="{{ route('account.business.support') }}">Ask us instead</a>.</p></div>
  @endforelse
</x-business-shell>
</x-layout>
