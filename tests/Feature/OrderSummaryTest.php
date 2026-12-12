<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OrderSummary;
use App\Models\ReturnRequest;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/** İadeler ve sipariş özetleri (OrderSummary). */
final class OrderSummaryTest extends TestCase
{
    #[TestDox('Tohum İade & Sipariş Kayıtları')]
    public function testSeedReturnsAndOrders(): void
    {
        $returns = (new ReturnRequest())->getAll();
        $orderRows = (new OrderSummary())->getAll();
        $this->assertTrue(count($returns) >= 1 && count($orderRows) === 2);
    }

    #[TestDox('Aylık sipariş özeti kırtasiye bazında sayım ve tutarı toplar')]
    public function testMonthlySummaryPerStore(): void
    {
        $summaryModel = new OrderSummary();
        $orderRows = $summaryModel->getAll();
        $currentMonth = date('Y-m');
        $monthlySummary = $summaryModel->getMonthlySummary($currentMonth, 1);
        $storeOneOrders = array_filter($orderRows, fn (array $o): bool => $o['store_id'] === 1 && str_starts_with((string)$o['created_at'], $currentMonth));
        $this->assertTrue(
            $monthlySummary['total_orders_count'] === count($storeOneOrders)
                && abs($monthlySummary['total_revenue'] - array_sum(array_column($storeOneOrders, 'total_amount'))) < 0.001
                && $summaryModel->getMonthlySummary($currentMonth, 2)['total_orders_count'] === 0
        );
    }

    #[TestDox('İptal edilen sipariş günlük/aylık ciroya ve en çok satanlara katılmaz')]
    public function testCancelledOrdersAreExcluded(): void
    {
        $summaryModel = new OrderSummary();
        $this->data->orders[99] = ['id' => 99, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'İptal edildi', 'payment_method' => 'Kart (Demo)',
            'payment_status' => 'İade edildi', 'card_holder' => null, 'card_last4' => null, 'shipping_fee' => null, 'shipment_status' => null,
            'total_amount' => 1000.0, 'created_at' => date('Y-m-d 12:00:00'), 'items' => [['product_id' => 1, 'quantity' => 5, 'unit_price' => 200.0]]];
        $dailyWithCancelled = $summaryModel->getDailySummary();
        $topWithCancelled = array_column($summaryModel->getProductTotals(), 'total_sold_qty', 'product_id');
        $this->assertTrue(
            $dailyWithCancelled['total_orders_count'] === 2 && abs($dailyWithCancelled['total_revenue'] - 1050.0) < 0.001 &&
            ($topWithCancelled[1] ?? 0) == 1
        );
    }

    #[TestDox('Sipariş özetinde alan dışı alan yok (KDV, kargo, POS müşterisi, fiş no)')]
    public function testSummaryHasNoOutOfScopeFields(): void
    {
        $orderRows = (new OrderSummary())->getAll();
        $this->assertTrue(
            array_intersect(['tax_total', 'cargo_company', 'cargo_fee', 'receipt_no', 'customer_name', 'sale_type'], array_keys($orderRows[0])) === [] &&
            !in_array('Peşin Kasa Müşterisi', array_column($orderRows, 'student_name'), true) &&
            !class_exists('App\\Models\\Sale')
        );
    }
}
