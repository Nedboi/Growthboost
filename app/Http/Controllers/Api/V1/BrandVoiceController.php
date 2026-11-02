<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TenantBrandProfile;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * BrandVoiceController (Phase 4 — tenant-specific brand voice).
 *
 * Merchant can review and edit their own brand voice profile.
 * Tenant is resolved server-side from the authenticated user — never from input.
 */
class BrandVoiceController extends Controller
{
    /**
     * GET /api/brand/voice — Return the calling tenant's brand voice profile.
     */
    public function show(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);

        $profile = TenantBrandProfile::where('tenant_id', $tenant->id)->first();

        return response()->json([
            'status' => 'success',
            'data' => [
                'tenant_id' => $tenant->id,
                'has_profile' => (bool) $profile,
                'profile' => $profile ? [
                    'brand_name' => $profile->brand_name,
                    'tagline' => $profile->tagline,
                    'about_business' => $profile->about_business,
                    'target_audience' => $profile->target_audience,
                    'preferred_language' => $profile->preferred_language,
                    'regional_expressions' => $profile->regional_expressions,
                    'tone' => $profile->tone,
                    'vocabulary' => $profile->vocabulary,
                    'avoid_words' => $profile->avoid_words,
                    'preferred_ctas' => $profile->preferred_ctas,
                    'approved_product_claims' => $profile->approved_product_claims,
                    'preferred_content_formats' => $profile->preferred_content_formats,
                    'platform_formatting' => $profile->platform_formatting,
                    'logo_path' => $profile->logo_path,
                    'primary_color' => $profile->primary_color,
                    'secondary_color' => $profile->secondary_color,
                ] : null,
            ],
        ]);
    }

    /**
     * PUT /api/brand/voice — Update the calling tenant's brand voice profile.
     * Only provided fields are changed. All fields are optional.
     */
    public function update(Request $request): JsonResponse
    {
        $tenant = $this->resolveTenant($request);

        $validated = $request->validate([
            'brand_name' => ['nullable', 'string', 'max:200'],
            'tagline' => ['nullable', 'string', 'max:300'],
            'about_business' => ['nullable', 'string', 'max:2000'],
            'target_audience' => ['nullable', 'string', 'max:1000'],
            'preferred_language' => ['nullable', 'string', 'max:10'],
            'regional_expressions' => ['nullable', 'string', 'max:1000'],
            'tone' => ['nullable', 'string', 'max:50'],
            'vocabulary' => ['nullable', 'array'],
            'vocabulary.*' => ['string'],
            'avoid_words' => ['nullable', 'array'],
            'avoid_words.*' => ['string'],
            'preferred_ctas' => ['nullable', 'array'],
            'preferred_ctas.*' => ['string'],
            'approved_product_claims' => ['nullable', 'array'],
            'approved_product_claims.*' => ['string'],
            'preferred_content_formats' => ['nullable', 'array'],
            'preferred_content_formats.*' => ['string'],
            'platform_formatting' => ['nullable', 'array'],
        ]);

        $profile = TenantBrandProfile::firstOrCreate(
            ['tenant_id' => $tenant->id],
            ['tenant_id' => $tenant->id]
        );

        $profile->fill($validated);
        $profile->save();

        return response()->json([
            'status' => 'success',
            'data' => [
                'tenant_id' => $tenant->id,
                'updated_fields' => array_keys(array_filter($validated, fn ($v) => $v !== null)),
            ],
        ]);
    }

    /**
     * Resolve the tenant from the authenticated user (never user input).
     */
    protected function resolveTenant(Request $request): Tenant
    {
        $user = Auth::user() ?? $request->user('web') ?? $request->user();

        if ($user && $user->tenant_id) {
            return $user->tenant;
        }

        $tenant = app('tenant');

        if ($tenant) {
            return $tenant;
        }

        abort(403, 'Tenant not resolved');
    }
}
