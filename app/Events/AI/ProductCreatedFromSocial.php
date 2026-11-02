<?php

namespace App\Events\AI;

use App\Models\Tenant;

class ProductCreatedFromSocial extends AiEvent
{
    public function __construct(
        Tenant $tenant,
        public readonly int $productId,
        public readonly string $socialContentId,
        public readonly string $platform,
        public readonly array $productData
    ) {
        parent::__construct($tenant, 'social-publish-worker', [
            'product_id' => $productId,
            'social_content_id' => $socialContentId,
            'platform' => $platform,
            'product_data' => $productData,
        ]);
    }
}