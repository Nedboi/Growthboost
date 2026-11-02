@extends('layouts.master')
@section('content')

<div class="gb-main-content">
    <div class="gb-section-title">
        <h3>{{translate('Growth Exchange') ?? 'Growth Exchange'}}</h3>
    </div>

    <div class="card mb-4">
        <div class="card-header">
            <h5 class="card-title">{{translate('Exchange Requests') ?? 'Exchange Requests'}}</h5>
        </div>
        <div class="card-body">
            @if($requests->isNotEmpty())
            @foreach($requests as $request)
            <div class="mb-3 p-3 border rounded">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h6 class="mb-1">
                            @php
                            $partner = \App\Models\Tenant::find(
                                $request->tenant_one->id === auth_user('web')->tenant_id 
                                    ? $request->tenant_two->id 
                                    : $request->tenant_one->id
                            );
                            @endphp
                            @if($partner)
                            {{ $partner->company_name }}
                            @else
                            {{ $request->message ?? translate('Cross-promotion opportunity') }}
                            @endif
                        </h6>
                        <p class="text-muted small">{{ Str::limit($request->message ?? '', 60) }}</p>
                        <span class="badge bg-{{ $request->status === 'pending' ? 'warning' : ($request->status === 'accepted' ? 'success' : 'secondary') }}">
                            {{ strtoupper($request->status) }}
                        </span>
                    </div>
                </div>
            </div>
            @endforeach
            @else
            <p class="text-muted">{{translate('No exchange requests found.') ?? 'No exchange requests found.'}}</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">{{translate('Send Exchange Request') ?? 'Send Exchange Request'}}</h5>
        </div>
        <div class="card-body">
            <form action="{{ route('user.growth-network.exchange.send') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label class="form-label">{{ translate('Partner Business') . ' ' }}</label>
                    <select name="partner_id" class="form-select" required>
                        <option value="">{{ translate('Select Partner') . ' ' }}</option>
                        @foreach($partners as $partner)
                        <option value="{{ $partner->id }}">{{ $partner->tenant->company_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">{{ translate('Message') . ' ' }}</label>
                    <textarea name="message" class="form-control" rows="3" placeholder="{{ translate('Describe your collaboration proposal') . ' ' }}"></textarea>
                </div>
                <button type="submit" class="btn btn-primary">{{ translate('Send Request') . ' ' }}</button>
            </form>
        </div>
    </div>
</div>

@endsection