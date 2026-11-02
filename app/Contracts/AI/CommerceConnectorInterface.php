<?php

namespace App\Contracts\AI;

interface CommerceConnectorInterface
{
    public function getProducts(array $filters = []): array;
    
    public function getProduct(string $id): ?array;
    
    public function searchProducts(string $query, array $filters = []): array;
    
    public function getOrders(array $filters = []): array;
    
    public function getOrder(string $id): ?array;
    
    public function getCustomer(string $id): ?array;
    
    public function getCustomers(array $filters = []): array;
    
    public function getInventory(string $productId): ?array;
    
    public function updateInventory(string $productId, int $quantity): bool;
    
    public function createCoupon(array $data): ?string;
    
    public function sendNotification(array $data): bool;
    
    public function getRecommendations(string $customerId, int $limit = 10): array;
    
    public function trackEvent(string $event, array $data): bool;
    
    public function searchCustomers(string $query): array;
    
    public function getCustomerPurchaseHistory(string $customerId): array;
    
    public function getCustomerBehavior(string $customerId): array;
}