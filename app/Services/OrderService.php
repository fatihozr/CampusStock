<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Exception;
use Throwable;

class OrderService
{
    private Order $orderModel;
    private Product $productModel;

    public function __construct()
    {
        $this->orderModel = new Order();
        $this->productModel = new Product();
    }

    /**
     * Create an online student order for campus pickup
     */
    public function createOrder(int|string $studentId, array $data): array
    {
        $items = $data['items'] ?? [];
        if (empty($items) || !is_array($items)) {
            throw new Exception("Siparişte en az bir ürün bulunmalıdır.");
        }

        $paymentMethod = (string)($data['payment_method'] ?? 'cash_pickup');
        if (!in_array($paymentMethod, ['cash_pickup', 'online_card_demo'], true)) {
            throw new Exception("Desteklenmeyen ödeme yöntemi.");
        }

        $storeId = (int)($data['store_id'] ?? ($_SESSION['user']['kirtasiye_id'] ?? 1));
        $validatedItems = [];
        $totalAmount = 0.0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new Exception("Sipariş kalemi geçersiz.");
            }

            $rawProductId = $item['product_id'] ?? null;
            if (!is_scalar($rawProductId) || !ctype_digit((string)$rawProductId)) {
                throw new Exception("Ürün kimliği geçersiz.");
            }
            $productId = (int)$rawProductId;
            if ($productId <= 0) {
                throw new Exception("Ürün kimliği geçersiz.");
            }

            $rawQuantity = $item['quantity'] ?? null;
            if (!is_numeric($rawQuantity)) {
                throw new Exception("Ürün miktarı pozitif bir tam sayı olmalıdır.");
            }
            $qty = (float)$rawQuantity;
            if ($qty <= 0 || $qty > PHP_FLOAT_MAX || floor($qty) !== $qty) {
                throw new Exception("Ürün miktarı pozitif bir tam sayı olmalıdır.");
            }

            $product = $this->productModel->find($productId, $storeId);
            if (!$product) {
                throw new Exception("Ürün bulunamadı (ID: {$productId}).");
            }
            if ($qty > (float)($product['current_stock'] ?? 0)) {
                throw new Exception("Yetersiz stok: {$product['name']} için mevcut stok {$product['current_stock']}.");
            }

            $unitPrice = (float)($product['sale_price'] ?? 0.0);
            $lineTotal = round($unitPrice * $qty, 2);
            $totalAmount += $lineTotal;

            $validatedItems[] = [
                'product_id'   => $productId,
                'product_name' => $product['name'],
                'quantity'     => $qty,
                'unit_price'   => $unitPrice,
                'line_total'   => $lineTotal
            ];
        }

        if (empty($validatedItems)) {
            throw new Exception("Geçerli ürün bulunamadı.");
        }

        $discountAmount = max(0.0, (float)($data['discount_amount'] ?? 0.0));
        $finalAmount = max(0.0, $totalAmount - $discountAmount);

        $orderPayload = [
            'student_id'      => $studentId,
            'store_id'        => $storeId,
            'total_amount'    => $totalAmount,
            'discount_amount' => $discountAmount,
            'final_amount'    => $finalAmount,
            'payment_method'  => $paymentMethod,
            'payment_status'  => $paymentMethod === 'online_card_demo' ? 'simulated' : 'pending',
            'notes'           => $data['notes'] ?? null
        ];

        if (SupabaseClient::isEnabled()) {
            return $this->orderModel->createOrder($orderPayload, $validatedItems);
        }

        $reservedItems = [];
        try {
            foreach ($validatedItems as $item) {
                if (!$this->productModel->decreaseStock($item['product_id'], $item['quantity'], 'order', null, $storeId)) {
                    throw new Exception("Stok güncellenemedi: {$item['product_name']}.");
                }
                $reservedItems[] = $item;
            }

            return $this->orderModel->createOrder($orderPayload, $validatedItems);
        } catch (Throwable $e) {
            foreach (array_reverse($reservedItems) as $item) {
                try {
                    if (!$this->productModel->increaseStock($item['product_id'], $item['quantity'], 'order_rollback', null, $storeId)) {
                        throw new Exception("Stok geri alınamadı: {$item['product_name']}.");
                    }
                } catch (Throwable $rollbackError) {
                    error_log('Sipariş stoku geri alınamadı: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }
    }
}
