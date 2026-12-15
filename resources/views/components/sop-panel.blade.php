{{--
    SOP side panel: opens from the "Procedures" button in the header on every page.
    No backdrop and page scrolling allowed, so the user can keep working in other modules while reading.
    It stays open (with the same SOP) when they move to another page; see resources/js/app.js.
    Content comes from SopController@panelList / @panelShow, checked with the same rules as the SOP Library.
--}}
@can('view-sops')
    <aside class="offcanvas offcanvas-end sop-panel" id="sopPanel" tabindex="-1" aria-labelledby="sopPanelTitle"
           data-bs-backdrop="false" data-bs-scroll="true"
           data-list-url="{{ route('sops.panel') }}" data-show-url="{{ route('sops.panel.show', ['sop' => '__ID__']) }}">
        <div class="offcanvas-header border-bottom py-2 gap-2">
            <button type="button" class="btn btn-sm header-icon-btn d-none" data-sop-panel-back aria-label="{{ __('Back to all procedures') }}" title="{{ __('All procedures') }}">
                <i class="bi bi-arrow-left"></i>
            </button>
            <h2 class="offcanvas-title h6 mb-0 flex-grow-1 text-truncate" id="sopPanelTitle">
                <i class="bi bi-journal-text me-1 text-brand" aria-hidden="true"></i><span data-sop-panel-heading>{{ __('Procedures') }}</span>
            </h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
        </div>
        <div class="offcanvas-body p-0" data-sop-panel-body aria-live="polite">
            <div class="p-3 text-muted small">{{ __('Loading…') }}</div>
        </div>
        <div class="border-top px-3 py-2 small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('The panel stays open while you move between pages.') }}
        </div>
    </aside>
@endcan
