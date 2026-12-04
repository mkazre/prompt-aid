<div class="head">
    <div>
        <div class="brand">{{ $company['company_name'] ?: 'Prompt Aid' }}</div>
        <div class="muted" style="white-space:pre-line">{{ $company['company_address'] ?? '' }}</div>
        @if (! empty($company['company_phone']) || ! empty($company['company_email']))<div class="muted">{{ collect([$company['company_phone'] ?? null, $company['company_email'] ?? null])->filter()->implode(' · ') }}</div>@endif
    </div>
    <div style="text-align:right">
        <h1>{{ $heading }}</h1>
        @if (! empty($sub))<div class="muted">{{ $sub }}</div>@endif
        <div class="muted">{{ $date ?? now()->format('j F Y') }}</div>
    </div>
</div>
