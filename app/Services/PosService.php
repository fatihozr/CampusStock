<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\Customer;
use Exception;

class PosService
{
    private Product $productModel;
    private Sale $saleModel;
    private Customer $customerModel;

    public function __construct()
    {
        $this->productModel = new Product();
        $this->saleModel = new Sale();
        $this->customerModel = new Customer();
    }

    public function calculateCart(array $rawItems, ?int $storeId = null): array
    {
        if (empty($rawItems)) {
            throw new Exception('Sepette ürün bulunmamaktadır.');
        }

        $requestedItems = [];
        foreach ($rawItems as $item) {
            if (!is_array($item) || !isset($item['product_id']) || !is_numeric($item['product_id'])) {
                throw new Exception('Her sepet kalemi geçerli bir ürün kimliği içermelidir.');
            }
            if (!isset($item['quantity']) || !is_numeric($item['quantity'])) {
                throw new Exception('Ürün miktarı pozitif bir tam sayı olmalıdır.');
            }

            $productId = (int)$item['product_id'];
            $quantity = (float)$item['quantity'];
            if ($productId <= 0) {
                throw new Exception('Ürün kimliği geçersiz.');
            }
            if ($quantity <= 0 || floor($quantity) !== $quantity) {
                throw new Exception('Ürün miktarı pozitif bir tam sayı olmalıdır.');
            }
            $requestedItems[$productId] = ($requestedItems[$productId] ?? 0) + $quantity;
        }

        $computedItems = [];
        $subtotal = 0.0;

        foreach ($requestedItems as $productId => $qty) {
            $product = $this->productModel->find((int)$productId, $storeId);
            if (!$product) {
                throw new Exception("Ürün bulunamadı (ID: {$productId}).");
            }

            $stock = (float)$product['current_stock'];
            if ($qty > $stock) {
                throw new Exception("Yetersiz stok: {$product['name']} için mevcut miktar {$stock}.");
            }
            $unitPrice = (float)$product['sale_price'];
            $lineTotal = round($qty * $unitPrice, 2);
            $subtotal += $lineTotal;

            $computedItems[] = [
                'product_id'      => (int)$product['id'],
                'name'            => $product['name'],
                'current_stock'   => $stock,
                'quantity'        => $qty,
                'unit_price'      => $unitPrice,
                'line_total'      => $lineTotal
            ];
        }

        $grandTotal = round($subtotal, 2);

        return [
            'items'       => $computedItems,
            'subtotal'    => $grandTotal,
            'grand_total' => $grandTotal
        ];
    }

    /** Complete a sale and deduct stock. */
    public function checkout(array $data, int|string $userId): array
    {
        $rawItems = $data['items'] ?? [];
        if (empty($rawItems)) {
            throw new Exception("Sepette ürün bulunmamaktadır.");
        }

        $customerId = !empty($data['customer_id']) ? $data['customer_id'] : null;
        $storeId = !empty($data['store_id']) ? (int)$data['store_id'] : (!empty($_SESSION['user']['kirtasiye_id']) ? (int)$_SESSION['user']['kirtasiye_id'] : 1);
        $paymentMethod = $data['payment_method'] ?? 'cash';
        if (!in_array($paymentMethod, ['cash', 'credit_card'], true)) {
            throw new Exception('Desteklenmeyen ödeme yöntemi.');
        }

        $cart = $this->calculateCart($rawItems, $storeId);
        if (empty($cart['items'])) {
            throw new Exception("Sepetteki ürünler geçerli değil.");
        }

        $grandTotal = $cart['grand_total'];

        $receiptNo = 'KRT-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $customer = $customerId ? $this->customerModel->find($customerId) : null;
        $customerName = $customer
            ? trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''))
            : 'Peşin Kasa Müşterisi';

        $saleItems = [];
        foreach ($cart['items'] as $item) {
            $saleItems[] = [
                'product_id'   => $item['product_id'],
                'product_name' => $item['name'],
                'quantity'     => $item['quantity'],
                'unit_price'   => $item['unit_price'],
                'line_total'   => $item['line_total']
            ];

            $this->productModel->adjustStock(
                (int)$item['product_id'],
                -(float)$item['quantity'],
                'sale',
                'sale',
                $receiptNo,
                "Kırtasiye Satışı (Fiş No: {$receiptNo})",
                is_int($userId) ? $userId : null,
                $storeId
            );
        }

        $saleId = $this->saleModel->create([
            'receipt_no'     => $receiptNo,
            'customer_id'    => $customerId,
            'customer_name'  => $customerName,
            'store_id'       => $storeId,
            'payment_method' => $paymentMethod,
            'subtotal'       => $cart['subtotal'],
            'grand_total'    => $grandTotal
        ], $saleItems);

        return [
            'success'     => true,
            'sale_id'     => $saleId,
            'receipt_no'  => $receiptNo,
            'grand_total' => $grandTotal
        ];
    }

    /**
     * Process return of an item
     */
    public function processReturn(int $saleId, int $saleItemId, float $returnQuantity, string $reason, int|string $userId): array
    {
        $sale = $this->saleModel->find($saleId);
        if (!$sale) {
            throw new Exception("Satış kaydı bulunamadı.");
        }

        $saleItem = null;
        foreach ($sale['items'] as $item) {
            if ((int)$item['id'] === $saleItemId || (int)$item['product_id'] === $saleItemId) {
                $saleItem = $item;
                break;
            }
        }

        if (!$saleItem) {
            throw new Exception("Satış kalemi bulunamadı.");
        }

        $availableToReturn = (float)$saleItem['quantity'] - (float)$saleItem['returned_quantity'];
        if ($returnQuantity <= 0 || $returnQuantity > $availableToReturn) {
            throw new Exception("İade miktarı geçersiz. İade edilebilir maksimum adet: {$availableToReturn}");
        }

        $returnNo = 'IAD-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $unitPrice = (float)$saleItem['unit_price'];
        $refundAmount = round($returnQuantity * $unitPrice, 2);

        if (SupabaseClient::isEnabled()) {
            $sb = SupabaseClient::getInstance();
            $sb->insert('iade', [
                'siparis_id'  => $saleId,
                'urun_id'     => (int)$saleItem['product_id'],
                'iade_nedeni' => $reason,
                'iade_tarihi' => date('c'),
                'iade_durumu' => 'Onaylandı',
                'iade_tutari' => $refundAmount,
            ]);

            $this->productModel->adjustStock(
                (int)$saleItem['product_id'],
                $returnQuantity,
                'sale_return',
                'return',
                $returnNo,
                "Satış İadesi ({$returnNo}): {$reason}",
                null,
                (int)($sale['store_id'] ?? 1)
            );

            return [
                'success'       => true,
                'return_no'     => $returnNo,
                'refund_amount' => $refundAmount
            ];
        }

        $sales = MockDataService::all('sales');
        $allReturned = true;
        $anyReturned = false;
        foreach ($sales as &$s) {
            if ((int)$s['id'] === $saleId) {
                foreach ($s['items'] as &$si) {
                    if ((int)$si['id'] === $saleItemId) {
                        $si['returned_quantity'] = (float)$si['returned_quantity'] + $returnQuantity;
                    }
                    if ((float)$si['returned_quantity'] < (float)$si['quantity']) {
                        $allReturned = false;
                    }
                    if ((float)$si['returned_quantity'] > 0) {
                        $anyReturned = true;
                    }
                }
                $s['status'] = $allReturned ? 'refunded' : ($anyReturned ? 'partially_refunded' : 'completed');
                break;
            }
        }
        MockDataService::saveAll('sales', $sales);

        $returns = MockDataService::all('returns');
        $returns[] = [
            'id'            => MockDataService::nextId('returns'),
            'sale_id'       => $saleId,
            'receipt_no'    => $sale['receipt_no'],
            'product_name'  => $saleItem['product_name'],
            'customer_name' => $sale['customer_name'] ?? 'Müşteri',
            'reason'        => $reason,
            'return_amount' => $refundAmount,
            'status'        => 'Onaylandı',
            'created_at'    => date('Y-m-d H:i:s')
        ];
        MockDataService::saveAll('returns', $returns);

        $this->productModel->adjustStock(
            (int)$saleItem['product_id'],
            $returnQuantity,
            'sale_return',
            'return',
            $returnNo,
            "Satış İadesi ({$returnNo}): {$reason}",
            is_int($userId) ? $userId : null
        );

        return [
            'success'       => true,
            'return_no'     => $returnNo,
            'refund_amount' => $refundAmount
        ];
    }
}
