<?php

namespace Tests\Concerns;

use Laravel\Sanctum\Sanctum;

trait AuthenticatesApi
{
    protected function authenticatedRequest(): static
    {
        $token = $this->actingUser->createToken('test-token')->plainTextToken;

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ]);
    }
}