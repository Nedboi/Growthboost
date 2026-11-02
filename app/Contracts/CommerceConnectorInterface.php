<?php

namespace App\Contracts;

interface CommerceConnectorInterface
{
    public function createStore(array $data): object;

    public function createProduct(array $productData): object;

    public function updateProduct(string $productId, array $productData): object;

    public function deleteProduct(string $productId): bool;

    public function getProducts(array $filters = []): array;

    public function getOrders(array $filters = []): array;

    public function getCustomers(array $filters = []): array;

    public function getInventory(string $productId): array;

    public function searchProducts(string $query, array $filters = []): array;

    public function getAnalytics(array $period, array $metrics): array;

    public function getProductUrl(string $productId): string;

    public function connect(string $credentials): bool;

    public function isConnected(): bool;

    public function disconnect(): bool;

    public function testConnection(): array;
}