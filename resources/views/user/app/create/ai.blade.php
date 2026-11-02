@extends('layouts.gbapp')

@section('content')
@php
    $toneItems = [];
    foreach ((array) $tones as $key => $value) {
        if (is_string($key) && !is_int($key)) {
            $toneItems[$value] = $key;
        } else {
            $toneItems[$value] = $value;
        }
    }
    $creativityItems = array_values((array) $creativities);
@endphp

<div class="gb-page-head">
    <div>
        <h1 class="gb-page-title">{{ translate('AI Content') }}</h1>
        <p class="gb-page-sub">{{ translate('Generate captions and copy with your AI plan') }}</p>
    </div>
    <a class="gb-btn gb-btn-sm gb-btn-outline" href="{{ route('user.create.index') }}"><i class="bi bi-arrow-left"></i> {{ translate('Back') }}</a>
</div>

@if ($remainingWords >= 0)
    <div class="gb-alert {{ $remainingWords > 0 ? 'gb-alert-info' : 'gb-alert-warning' }}" style="margin-bottom:14px">
        <i class="bi bi-stars"></i>
        @if ($remainingWords > 0)
            {{ number_format($remainingWords) }} {{ translate('AI words remaining on your plan.') }}
        @else
            {{ translate('You have no AI words left. Renew your plan to generate content.') }}
        @endif
    </div>
@endif

<form id="gbAiForm" data-gb-loading>
    @csrf
    <div class="gb-card">
        <div class="gb-section-head"><div class="gb-section-title">{{ translate('Your topic') }}</div></div>

        <div class="gb-field">
            <label class="gb-label" for="custom_prompt_input">{{ translate('What should the AI write?') }} <span class="gb-required">*</span></label>
            <textarea class="gb-textarea" id="custom_prompt_input" name="custom_prompt_input" data-autogrow maxlength="4000"
                      required placeholder="{{ translate('e.g. Write an Instagram caption for my new Ankara print t-shirt launch targeting young Nigerian professionals') }}"></textarea>
            @error('custom_prompt_input')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>

        <input type="hidden" name="custom_prompt" value="1" />
        <input type="hidden" name="language" value="English" />
        <input type="hidden" name="max_result" value="600" />

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:11px">
            <div class="gb-field">
                <label class="gb-label" for="content_tone">{{ translate('Tone') }}</label>
                <select class="gb-select" id="content_tone" name="content_tone">
                    @foreach ($toneItems as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="gb-field">
                <label class="gb-label" for="ai_creativity">{{ translate('Creativity') }}</label>
                <select class="gb-select" id="ai_creativity" name="ai_creativity">
                    @foreach ($creativityItems as $creativity)
                        <option value="{{ $creativity }}">{{ $creativity }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <button class="gb-btn gb-btn-block" id="gbAiGenerate" type="submit">
            <i class="bi bi-stars"></i> {{ translate('Generate with AI') }}
        </button>
    </div>
</form>

<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Result') }}</div>
        <button class="gb-section-link" type="button" id="gbAiCopy" style="background:none;border:none;cursor:pointer">
            {{ translate('Copy') }}
        </button>
    </div>
    <textarea class="gb-textarea" id="gbAiOutput" style="min-height:170px"
              placeholder="{{ translate('Generated content will appear here. You can edit it before saving.') }}"></textarea>

    <form method="post" action="{{ route('user.ai.content.store') }}" id="gbAiSave" style="margin-top:12px" data-gb-loading>
        @csrf
        <div class="gb-field">
            <label class="gb-label" for="name">{{ translate('Draft name') }} <span class="gb-required">*</span></label>
            <input class="gb-input" type="text" id="name" name="name" maxlength="191" required
                   placeholder="{{ translate('e.g. Ankara launch caption') }}" />
            @error('name')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        </div>
        <textarea class="gb-hidden" id="gbAiContentField" name="content"></textarea>
        @error('content')<span class="gb-hint-text" style="color:var(--color-danger)">{{ $message }}</span>@enderror
        <button class="gb-btn gb-btn-block" type="submit" data-loading-text="{{ translate('Saving…') }}">
            <i class="bi bi-save"></i> {{ translate('Save draft') }}
        </button>
    </form>
    <p class="gb-hint-text">{{ translate('Saved drafts live in your content library and can be posted from there.') }}</p>
</div>

{{-- Saved AI drafts --}}
<div class="gb-card">
    <div class="gb-section-head">
        <div class="gb-section-title">{{ translate('Saved drafts') }}</div>
        <a class="gb-section-link" href="{{ route('user.ai.content.list') }}">{{ translate('View all') }}</a>
    </div>
    @if ($saved->isEmpty())
        <div class="gb-empty">
            <span class="gb-empty-icon"><i class="bi bi-journal-text"></i></span>
            <h5>{{ translate('No drafts saved yet') }}</h5>
            <p>{{ translate('Generate content above and save it here for later.') }}</p>
        </div>
    @else
        <div class="gb-list">
            @foreach ($saved as $draft)
                <button class="gb-row" type="button" style="text-align:left;background:none;border:none;width:100%;cursor:pointer"
                        onclick="document.getElementById('gbAiOutput').value = @json(html_entity_decode($draft->content ?? '')); document.getElementById('name').value = @json($draft->name); window.scrollTo({top: 0, behavior: 'smooth'});">
                    <span class="gb-row-icon gb-kpi-pink"><i class="bi bi-stars"></i></span>
                    <span class="gb-row-body">
                        <span class="gb-row-title">{{ $draft->name }}</span>
                        <span class="gb-row-sub">{{ $draft->created_at->diffForHumans() }} · {{ \Illuminate\Support\Str::limit(strip_tags($draft->content ?? ''), 60) }}</span>
                    </span>
                    <span class="gb-row-end"><i class="bi bi-arrow-up-left"></i></span>
                </button>
            @endforeach
        </div>
    @endif
</div>

@endsection

@push('scripts')
<script nonce="{{ csp_nonce() }}">
(function () {
    var form = document.getElementById('gbAiForm');
    var output = document.getElementById('gbAiOutput');
    var generate = document.getElementById('gbAiGenerate');
    var saveForm = document.getElementById('gbAiSave');
    var contentField = document.getElementById('gbAiContentField');
    var copyBtn = document.getElementById('gbAiCopy');

    if (copyBtn && output) {
        copyBtn.addEventListener('click', function () {
            if (!output.value) { window.gbToast && gbToast('Nothing to copy yet.', 'error'); return; }
            if (navigator.clipboard) {
                navigator.clipboard.writeText(output.value).then(function () {
                    window.gbToast && gbToast('Copied to clipboard', 'success');
                });
            } else {
                output.select(); document.execCommand('copy');
                window.gbToast && gbToast('Copied to clipboard', 'success');
            }
        });
    }

    if (saveForm && output && contentField) {
        saveForm.addEventListener('submit', function () {
            contentField.value = output.value;
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var prompt = document.getElementById('custom_prompt_input');
            if (!prompt || !prompt.value.trim()) {
                window.gbToast && gbToast('Describe what you want the AI to write first.', 'error');
                return;
            }
            if (form.dataset.busy === '1') return;
            form.dataset.busy = '1';
            generate.disabled = true;
            generate.innerHTML = '<span class="spinner-border spinner-border-sm"></span> {{ translate('Generating…') }}';

            var body = new URLSearchParams(new FormData(form));

            fetch(form.getAttribute('action') || '{{ route('user.ai.generate') }}', {
                method: 'POST',
                body: body,
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
            })
                .then(function (res) { return res.text(); })
                .then(function (text) {
                    form.dataset.busy = '0';
                    generate.disabled = false;
                    generate.innerHTML = '<i class="bi bi-stars"></i> {{ translate('Generate with AI') }}';

                    var data;
                    try { data = JSON.parse(text); } catch (err) { data = null; }
                    if (!data || data.status !== true) {
                        var msg = (data && data.message) ? String(data.message) : '{{ translate('The AI service is unavailable right now. Please retry.') }}';
                        if (msg.charAt(0) === '<') msg = '{{ translate('The AI service returned an error. Please retry.') }}';
                        window.gbToast && gbToast(msg, 'error');
                        return;
                    }

                    output.value = String(data.message).replace(/<br\s*\/?>/gi, '\n').replace(/<\/p>\s*<p>/gi, '\n\n');
                    window.gbToast && gbToast('Content generated — review and save it.', 'success');
                })
                .catch(function () {
                    form.dataset.busy = '0';
                    generate.disabled = false;
                    generate.innerHTML = '<i class="bi bi-stars"></i> {{ translate('Generate with AI') }}';
                    window.gbToast && gbToast('Network error. Your prompt was kept — please retry.', 'error');
                });
        });
    }
})();
</script>
@endpush

