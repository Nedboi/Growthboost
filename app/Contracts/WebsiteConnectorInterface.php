<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface WebsiteConnectorInterface
{
    public function connect(): bool;

    public function authenticate(): bool;

    public function publishPost(array $data): array;

    public function publishProduct(array $data): array;

    public function updatePost(string $id, array $data): bool;

    public function deletePost(string $id): bool;

    public function syncProducts(): Collection;

    public function syncCategories(): Collection;

    public function syncMedia(): Collection;
}
