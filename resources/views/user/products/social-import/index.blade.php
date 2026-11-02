@extends('layouts.master')
@section('content')

    <div class="i-card-md">
        <div class="card-header flex-wrap gap-2">
            <h4 class="card-title">
                {{ translate('Import from Social') }}
            </h4>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="{{ route('user.social-import.drafts') }}" class="i-btn outline-primary btn--md capsuled">
                    <i class="bi bi-file-earmark-text"></i> {{ translate('Product Drafts') }}
                </a>

                {{-- Bulk convert (drafts only — never direct publishing) --}}
                <form action="{{ route('user.social-import.bulk-convert') }}" method="post" id="bulkConvertForm"
                      class="d-none" data-selected="[]">
                    @csrf
                    <input type="hidden" name="social_content_ids" id="bulkConvertIds">
                </form>
                <button type="button" id="bulkConvertBtn" class="i-btn primary btn--md capsuled" disabled>
                    <i class="bi bi-collection"></i> {{ translate('Convert Selected to Drafts') }} (<span id="bulkCount">0</span>)
                </button>
            </div>
        </div>

        {{-- Connection status per platform --}}
        <div class="card-body pb-0">
            <div class="row g-3 mb-3">
                @foreach(['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok'] as $slug => $label)
                    @php $platformAccounts = $connectionStatus[$slug]; @endphp
                    <div class="col-md-4 col-sm-6">
                        <div class="i-card-sm h-100 {{ $platformAccounts?->count() ? 'border-success' : '' }}">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="fs-5">
                                        @if($slug === 'instagram')<i class="bi bi-instagram"></i>
                                        @elseif($slug === 'facebook')<i class="bi bi-facebook"></i>
                                        @else<i class="bi bi-tiktok"></i>@endif
                                    </span>
                                    <strong>{{ $label }}</strong>
                                </div>
                                @if($platformAccounts?->count())
                                    <span class="i-badge success">{{ translate('Connected') }}</span>
                                @else
                                    <a href="{{ route('user.social.account.platform') }}" class="i-badge warning text-decoration-none">
                                        {{ translate('Connect') }}
                                    </a>
                                @endif
                            </div>
                            @if($platformAccounts?->count())
                                <small class="text-muted d-block mt-1">
                                    {{ $platformAccounts->pluck('name')->implode(', ') }}
                                </small>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Platform tabs: All / Instagram / Facebook / TikTok --}}
        <div class="card-body pt-0">
            <ul class="nav nav-pills gap-2 mb-3">
                @foreach(['all' => 'All', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok'] as $slug => $label)
                    <li class="nav-item">
                        <a href="{{ route('user.social-import.index', ['platform' => $slug]) }}"
                           class="nav-link {{ $activePlatform === $slug ? 'active' : '' }}">
                            {{ translate($label) }}
                        </a>
                    </li>
                @endforeach
            </ul>

            @if($contents->count())
                <div class="row g-3">
                    @foreach($contents as $content)
                        <div class="col-md-6 col-xl-4">
                            <div class="i-card-sm h-100 d-flex flex-column">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="fs-5">
                                        @if($content->platform === 'instagram')<i class="bi bi-instagram"></i>
                                        @elseif($content->platform === 'facebook')<i class="bi bi-facebook"></i>
                                        @else<i class="bi bi-tiktok"></i>@endif
                                    </span>
                                    <strong>{{ $content->socialAccount?->name ?? ucfirst($content->platform) }}</strong>
                                    <span class="ms-auto i-badge secondary">{{ ucfirst($content->post_type ?? 'post') }}</span>
                                    @if($content->can_convert)
                                        <input type="checkbox" class="form-check-input ms-1 bulk-select-post"
                                               data-id="{{ $content->id }}" title="{{ translate('Select for bulk import') }}">
                                    @endif
                                </div>

                                <div class="text-center bg-light rounded p-2 mb-2" style="min-height:140px;">
                                    @if($content->thumbnail_url || $content->media_url)
                                        <img src="{{ $content->thumbnail_url ?: $content->media_url }}"
                                             alt="{{ translate('Social post media') }}"
                                             class="img-fluid rounded" style="max-height:180px; object-fit:cover;"
                                             onerror="this.style.display='none'">
                                    @else
                                        <span class="text-muted"><i class="bi bi-image fs-1"></i></span>
                                    @endif
                                </div>

                                <p class="mb-2 small text-truncate-2">
                                    {{ \Illuminate\Support\Str::limit($content->caption ?? '', 120) }}
                                </p>

                                <small class="text-muted mb-2">
                                    {{ $content->published_at?->diffForHumans() ?? '' }}
                                </small>

                                <div class="mt-auto">
                                    @if($content->isConverted() && $content->product)
                                        <span class="i-badge success w-100 py-2 d-block text-center">
                                            <i class="bi bi-check-circle"></i> {{ translate('Product Created ✓') }}
                                        </span>
                                        @if($content->latestImport?->product_url)
                                            <a href="{{ $content->latestImport->product_url }}" target="_blank"
                                               class="btn btn-link btn-sm mt-1 p-0">{{ translate('View Product') }}</a>
                                        @endif
                                    @elseif(in_array($content->conversion_status, ['queued','processing']))
                                        <button class="i-btn secondary btn--md capsuled w-100" disabled>
                                            <i class="bi bi-hourglass-split"></i> {{ translate('AI Processing…') }}
                                        </button>
                                    @elseif($content->conversion_status === 'ready_for_review')
                                        <a href="{{ route('user.social-import.review', $content->latestImport?->product_draft_id ?? 0) }}"
                                           class="i-btn info btn--md capsuled w-100">
                                            <i class="bi bi-pencil-square"></i> {{ translate('Review Draft') }}
                                        </a>
                                    @elseif($content->can_convert)
                                        <form action="{{ route('user.social-import.convert', $content->id) }}" method="post">
                                            @csrf
                                            <button type="submit" class="i-btn primary btn--md capsuled w-100">
                                                <i class="bi bi-magic"></i> {{ translate('Turn into Product') }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="i-badge danger w-100 py-2 d-block text-center">
                                            {{ translate('Import failed — retry sync') }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="Paginations mt-3">
                    {{ $contents->links() }}
                </div>
            @else
                <div class="text-center py-5">
                    <i class="bi bi-inbox fs-1 text-muted"></i>
                    <p class="text-muted mt-2">{{ translate('No social posts synced yet. Connect an account and run a sync.') }}</p>
                    <a href="{{ route('user.social.account.platform') }}" class="i-btn primary btn--md capsuled">
                        {{ translate('Connect Accounts') }}
                    </a>
                </div>
            @endif
        </div>
    </div>

@endsection

@push('script-push')
<script nonce="{{ csp_nonce() }}">
(function ($) {
    "use strict";

    var selected = [];

    function refreshBulkState() {
        $('#bulkCount').text(selected.length);
        $('#bulkConvertBtn').prop('disabled', selected.length === 0);
    }

    $(document).on('change', '.bulk-select-post', function () {
        var id = String($(this).data('id'));
        if ($(this).is(':checked')) {
            if (selected.indexOf(id) === -1) { selected.push(id); }
        } else {
            selected = selected.filter(function (v) { return v !== id; });
        }
        refreshBulkState();
    });

    $('#bulkConvertBtn').on('click', function () {
        if (!selected.length) { return; }
        $('#bulkConvertIds').val(selected.join(','));
        $('#bulkConvertForm')[0].submit();
    });
})(jQuery);
</script>
@endpush