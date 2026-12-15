{{-- SOP side panel: list of the SOPs this user may see (HTML fragment, loaded by resources/js/app.js). --}}
<div class="p-3 border-bottom">
    <input type="search" class="form-control form-control-sm" data-sop-panel-filter
           placeholder="{{ __('Filter by code or title…') }}" aria-label="{{ __('Filter procedures') }}">
</div>

@forelse ($groups as $category => $sops)
    <div class="sop-panel-group" data-sop-panel-group>
        <div class="sop-panel-category px-3 pt-3 pb-1">{{ $category }}</div>
        <div class="list-group list-group-flush">
            @foreach ($sops as $sop)
                <a href="{{ route('sops.show', $sop) }}" class="list-group-item list-group-item-action d-flex gap-2 align-items-start"
                   data-sop-panel-open="{{ $sop->id }}" data-sop-panel-text="{{ strtolower($sop->sop_code.' '.$sop->title) }}">
                    <code class="small flex-shrink-0 mt-1">{{ $sop->sop_code }}</code>
                    <span class="flex-grow-1">{{ $sop->title }}</span>
                    @can('manage-sops')
                        @unless ($sop->isActive())
                            <span class="badge text-bg-secondary flex-shrink-0">{{ ucfirst($sop->status) }}</span>
                        @endunless
                    @endcan
                </a>
            @endforeach
        </div>
    </div>
@empty
    <p class="text-muted small p-3 mb-0">{{ __('No procedures are assigned to your role yet.') }}</p>
@endforelse
<p class="text-muted small p-3 mb-0 d-none" data-sop-panel-empty>{{ __('No procedure matches your filter.') }}</p>
