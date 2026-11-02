@extends('layouts.master')
@section('content')

    <div class="i-card-md">
        <div class="card-header flex-wrap gap-2">
            <h4 class="card-title">{{ translate('Product Drafts') }}</h4>

            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('user.social-import.index') }}" class="i-btn outline-primary btn--md capsuled">
                    <i class="bi bi-instagram"></i> {{ translate('Import from Social') }}
                </a>
            </div>
        </div>

        <div class="card-body">
            <ul class="nav nav-pills gap-2 mb-3">
                @foreach(['' => 'Awaiting Review', 'draft' => 'Draft', 'review' => 'Needs Info', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $slug => $label)
                    <li class="nav-item">
                        <a href="{{ route('user.social-import.drafts', $slug ? ['status' => $slug] : []) }}"
                           class="nav-link {{ ($statusFilter ?? '') === $slug ? 'active' : '' }}">
                            {{ translate($label) }}
                        </a>
                    </li>
                @endforeach
            </ul>

            @if($drafts->count())
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ translate('Product') }}</th>
                                <th>{{ translate('Source') }}</th>
                                <th>{{ translate('Price') }}</th>
                                <th>{{ translate('Confidence') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Options') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($drafts as $draft)
                                <tr>
                                    <td data-label="{{ translate('Product') }}">
                                        <div class="d-flex align-items-center gap-2">
                                            @if(($draft->images[0] ?? null) || $draft->socialContent?->thumbnail_url)
                                                <img src="{{ $draft->images[0] ?? $draft->socialContent?->thumbnail_url }}"
                                                     class="rounded avatar-sm" alt="{{ translate('Draft image') }}"
                                                     onerror="this.style.display='none'">
                                            @endif
                                            <div>
                                                <strong>{{ \Illuminate\Support\Str::limit($draft->name ?? translate('(No name)'), 40) }}</strong>
                                                @if($draft->missing_fields)
                                                    <small class="d-block text-danger">
                                                        <i class="bi bi-exclamation-triangle"></i>
                                                        {{ translate('Missing') }}: {{ implode(', ', $draft->missing_fields) }}
                                                    </small>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="{{ translate('Source') }}">
                                        @if($draft->socialContent)
                                            <span class="i-badge secondary">
                                                {{ ucfirst($draft->socialContent->platform) }}
                                            </span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td data-label="{{ translate('Price') }}">
                                        {{ $draft->price ? ($draft->currency . ' ' . number_format((float) $draft->price, 2)) : '—' }}
                                    </td>
                                    <td data-label="{{ translate('Confidence') }}">
                                        {{ $draft->confidence_level }}%
                                    </td>
                                    <td data-label="{{ translate('Status') }}">
                                        <span class="i-badge {{ match($draft->status) {
                                            'approved' => 'success',
                                            'rejected' => 'danger',
                                            'review' => 'warning',
                                            default => 'secondary',
                                        } }}">{{ ucfirst($draft->status) }}</span>
                                    </td>
                                    <td data-label="{{ translate('Options') }}">
                                        <div class="table-action">
                                            <a href="{{ route('user.social-import.review', $draft->id) }}"
                                               class="icon-btn icon-btn-sm info" title="{{ translate('Review') }}">
                                                <i class="bi bi-pencil-square"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="Paginations mt-3">
                    {{ $drafts->links() }}
                </div>
            @else
                <div class="text-center py-5">
                    <i class="bi bi-file-earmark-text fs-1 text-muted"></i>
                    <p class="text-muted mt-2">{{ translate('No product drafts yet. Convert a social post to get started.') }}</p>
                </div>
            @endif
        </div>
    </div>

@endsection