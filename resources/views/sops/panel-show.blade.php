{{-- SOP side panel: one procedure (HTML fragment, loaded by resources/js/app.js). --}}
<article class="p-3" data-sop-panel-title="{{ $sop->sop_code }}">
    <div class="small text-muted mb-1"><code>{{ $sop->sop_code }}</code> · {{ $sop->category }} · {{ __('Version') }} {{ $sop->version_no }}</div>
    <h3 class="h6 fw-semibold mb-1">{{ $sop->title }}</h3>
    @if ($sop->description)
        <p class="small text-muted mb-2">{{ $sop->description }}</p>
    @endif
    <div class="d-flex gap-2 mb-3">
        <a href="{{ route('sops.show', $sop) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Full page') }}</a>
        <a href="{{ route('sops.print', $sop) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer me-1"></i>{{ __('Print') }}</a>
    </div>
    <div class="sop-content small">{{ $sop->renderedContent() }}</div>
</article>
