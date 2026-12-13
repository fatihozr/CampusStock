<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\OrderStatus;
use App\Models\Order;

/** Testler için bellek içi sipariş kaynağı: durum değişikliklerini kaydeder, ortak test verisine dokunmaz. */
final class FakeOrderModel extends Order
{
    /** @var list<array{0: int, 1: OrderStatus, 2: ?string}> */
    public array $changes = [];

    /** @param array<int, array<string, mixed>> $orders */
    public function __construct(public array $orders)
    {
    }

    public function findById(int $id): ?array
    {
        return $this->orders[$id] ?? null;
    }

    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void
    {
        $this->orders[$id]['order_status'] = $next->value;
        $this->changes[] = [$id, $next, $managerId];
    }

    public function ship(int $id, string $carrier, string $trackingNo, ?string $estimatedDelivery, ?string $managerId): void
    {
        $this->orders[$id] = ['carrier' => $carrier, 'tracking_no' => $trackingNo, 'estimated_delivery' => $estimatedDelivery] + $this->orders[$id];
        $this->changeStatus($id, OrderStatus::Shipped, $managerId);
    }
}
