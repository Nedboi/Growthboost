@extends('layouts.master')
@section('content')
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="card-title mb-0">{{ translate('WhatsApp Templates') }}</h4>
        <div class="d-flex gap-2">
            @if($integration && $integration->is_active)
                <button class="i-btn btn--primary btn--sm" data-bs-toggle="modal" data-bs-target="#createTemplateModal">
                    <i class="bi bi-plus"></i> {{ translate('Create Template') }}
                </button>
                <button class="i-btn btn--outline-secondary btn--sm" id="syncTemplatesBtn">
                    <i class="bi bi-arrow-clockwise"></i> {{ translate('Sync') }}
                </button>
            @else
                <a href="{{ route('user.whatsapp.index') }}" class="i-btn btn--primary btn--sm">
                    <i class="bi bi-gear"></i> {{ translate('Connect WhatsApp') }}
                </a>
            @endif
        </div>
    </div>
    <div class="card-body">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        <div class="mb-3">
            <span class="badge {{ $syncStatus === 'synced' ? 'bg-success' : ($syncStatus === 'failed' ? 'bg-danger' : 'bg-secondary') }}">
                {{ translate('Sync status: ') . ucfirst($syncStatus) }}
            </span>
        </div>

        @if(!$integration || !$integration->is_active)
            <div class="text-center py-5 text-muted">
                <i class="bi bi-gear fs-4 mb-2 opacity-50"></i><br>
                {{ translate('Connect your WhatsApp account to manage templates.') }}
            </div>
        @elseif(empty($templates))
            <div class="text-center py-5 text-muted">
                <i class="bi bi-chat-text fs-4 mb-2 opacity-50"></i><br>
                {{ translate('No templates found. Create your first template below.') }}
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>{{ translate('Name') }}</th>
                            <th>{{ translate('Language') }}</th>
                            <th>{{ translate('Category') }}</th>
                            <th>{{ translate('Status') }}</th>
                            <th>{{ translate('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($templates as $template)
                        <tr>
                            <td>{{ $template['name'] ?? $template['template_name'] ?? translate('Unnamed') }}</td>
                            <td>{{ $template['language'] ?? 'en' }}</td>
                            <td><span class="badge bg-info">{{ $template['category'] ?? '-' }}</span></td>
                            <td>
                                <span class="badge {{ ($template['approval_status'] ?? '') === 'APPROVED' ? 'bg-success' : (($template['approval_status'] ?? '') === 'REJECTED' ? 'bg-danger' : 'bg-warning text-dark') }}">
                                    {{ $template['approval_status'] ?? translate('Pending') }}
                                </span>
                            </td>
                            <td>
                                @if($template['approval_status'] === 'APPROVED')
                                    <button class="i-btn btn--success btn--sm" onclick="useTemplate({{ json_encode($template) }})">
                                        <i class="bi bi-send"></i> {{ translate('Use') }}
                                    </button>
                                @elseif($template['approval_status'] === 'REJECTED')
                                    <span class="badge bg-danger small">{{ $template['rejection_reason'] ?? translate('Rejected') }}</span>
                                @else
                                    <span class="badge bg-secondary small">{{ translate('Pending review') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<!-- Create Template Modal -->
<div class="modal fade" id="createTemplateModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form action="{{ route('user.whatsapp.templates.create') }}" method="POST">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ translate('Create WhatsApp Template') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">{{ translate('Template Name') }}</label>
                            <input type="text" name="template_name" class="form-control" required placeholder="e.g. welcome_message">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">{{ translate('Language') }}</label>
                            <input type="text" name="language" class="form-control" value="en" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">{{ translate('Category') }}</label>
                            <select name="category" class="form-select" required>
                                <option value="MARKETING">{{ translate('Marketing') }}</option>
                                <option value="UTILITY">{{ translate('Utility') }}</option>
                                <option value="AUTHENTICATION">{{ translate('Authentication') }}</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">{{ translate('Body Content') }}</label>
                            <textarea name="body_content" class="form-control" rows="4" required
                                      placeholder="Use {{1}}, {{2}} for dynamic variables."></textarea>
                            <div class="form-text">{{ translate('Use double curly braces for dynamic variables (e.g. {{1}}).') }}</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ translate('Header (optional)') }}</label>
                            <input type="text" name="header_content" class="form-control" placeholder="Header text">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ translate('Footer (optional)') }}</label>
                            <input type="text" name="footer_content" class="form-control" placeholder="Footer text">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">{{ translate('Buttons (optional)') }}</label>
                            <input type="text" name="buttons" class="form-control" placeholder='JSON: [{"type":"url","text":"Visit","url":"https://..."}]'>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="i-btn btn--outline-secondary" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
                    <button type="submit" class="i-btn btn--primary">{{ translate('Submit for Approval') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function useTemplate(template) {
        // Open a conversation or pre-fill message with template content
        const content = template.body_content || template.content || '';
        console.log('Template selected:', template);
        alert('Template "' + (template.name || template.template_name) + '" is approved and ready to use in conversations.');
    }

    document.getElementById('syncTemplatesBtn')?.addEventListener('click', function () {
        const btn = this;
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> {{ translate('Syncing...') }}';
        btn.disabled = true;

        fetch("{{ route('user.whatsapp.templates.sync') }}", {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
            },
        })
        .then(r => r.json())
        .then(data => {
            if (data.status === 'synced') {
                location.reload();
            } else {
                alert('{{ translate('Sync failed: ') }}' + (data.error || 'unknown'));
            }
        })
        .catch(() => alert('{{ translate('Sync failed') }}'))
        .finally(() => {
            btn.innerHTML = original;
            btn.disabled = false;
        });
    });
</script>
<style>
    .spin { animation: spin 1s linear infinite; }
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>
@endsection