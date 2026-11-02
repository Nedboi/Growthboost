@php
$status = $status ?? 'disconnected';
$label = match($status) {
    'connected' => 'Connected',
    'disconnected' => 'Disconnected',
    'pending_verification' => 'Pending Verification',
    default => 'Unknown',
};
$icon = match($status) {
    'connected' => 'bi bi-check-circle',
    'disconnected' => 'bi bi-x-circle',
    'pending_verification' => 'bi bi-clock',
    default => 'bi bi-question-circle',
};
$color = match($status) {
    'connected' => 'success',
    'disconnected' => 'danger',
    'pending_verification' => 'warning',
    default => 'secondary',
};
@endphp

<div class="bg-white rounded-xl shadow-sm p-4 border border-gray-100">
    <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-medium text-gray-700">WhatsApp Business</h3>
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-{{$color}}-100 text-{{$color}}-800">
            <i class="{{ $icon }} mr-1"></i>
            {{ $label }}
        </span>
    </div>

    @if($status === 'connected')
        <div class="text-xs text-gray-500">
            Connected to: <span class="font-medium">{{ $phoneNumber ?? '••••••••' }}</span>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-3">
            <button class="btn-outline btn-sm" onclick="verifyWhatsApp()">Verify</button>
            <button class="btn-outline btn-sm" onclick="disconnectWhatsApp()">Disconnect</button>
        </div>
    @elseif($status === 'pending_verification')
        <div class="text-xs text-gray-500 mb-3">
            Enter OTP to verify your WhatsApp Business number
        </div>
        <div class="space-y-3">
            <div>
                <input type="text" id="otp-code" class="input input-sm w-full" placeholder="Enter 6-digit code" maxlength="6">
            </div>
            <button class="btn-ai btn-sm w-full" onclick="submitVerification()">Verify Number</button>
            <button class="btn-outline btn-sm w-full" onclick="resendOtp()">Resend Code</button>
        </div>
        <div class="mt-2 text-xs text-gray-400">
            Attempts remaining: {{ $attemptsRemaining ?? 5 }}
        </div>
    @else
        <div class="text-xs text-gray-500 mb-3">
            Connect your WhatsApp Business number to receive AI notifications
        </div>
        <div class="space-y-3">
            <div>
                <input type="text" class="input input-sm w-full" placeholder="+1 555-123-4567" value="{{ $phoneNumber ?? '' }}">
            </div>
            <button class="btn-ai btn-sm w-full" onclick="connectWhatsApp()">Connect WhatsApp</button>
        </div>
    @endif

    @if($notificationPreferences)
        <div class="mt-4 pt-4 border-t border-gray-100">
            <p class="text-xs font-medium text-gray-600 mb-2">Notification Preferences</p>
            <div class="space-y-1">
                @foreach(['marketing_alerts' => 'Marketing', 'sales_alerts' => 'Sales', 'inventory_alerts' => 'Inventory', 'seo_alerts' => 'SEO'] as $key => $label)
                    <label class="flex items-center justify-between cursor-pointer">
                        <span class="text-xs text-gray-600">{{ $label }}</span>
                        <input type="checkbox" {{ $notificationPreferences[$key] ? 'checked' : '' }} class="checkbox" disabled>
                    </label>
                @endforeach
            </div>
        </div>
    @endif
</div>

<script>
function verifyWhatsApp() {
    // Open verification modal
}

function disconnectWhatsApp() {
    if (confirm('Are you sure you want to disconnect WhatsApp?')) {
        // Call API to disconnect
    }
}

function submitVerification() {
    const otp = document.getElementById('otp-code').value;
    if (otp.length !== 6) {
        alert('Please enter a valid 6-digit code');
        return;
    }
    // Call verification API
}

function resendOtp() {
    // Call resend OTP API
}

function connectWhatsApp() {
    const number = document.querySelector('input[type="text"]').value;
    if (!number) {
        alert('Please enter a WhatsApp number');
        return;
    }
    // Call connect API
}
</script>