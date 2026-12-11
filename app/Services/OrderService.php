<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use DomainException;
use Throwable;

/**
 * Öğrenci siparişi oluşturma. Birim fiyat ve stok her zaman sunucuda stok tablosundan
 * (kırtasiye × ürün) okunur; istekte gelen fiyat, indirim veya tutar kullanılmaz.
 * Kargo ücreti DeliveryType kuralıyla burada belirlenir.
 *
 * Supabase'de sipariş, kalemler, stok düşme, kargo, ödeme ve sepet temizliği tek RPC'de (008)
 * atomik yapılır; RPC fiyatı kilit altında yeniden okur ve buradaki ara toplamla uyuşmazsa reddeder.
 *
 * DomainException mesajları kullanıcıya gösterilebilir.
 */
final class OrderService
{
    private Order $orderModel;
    private Product $productModel;

    public function __construct(?Order $orderModel = null, ?Product $productModel = null)
    {
        $this->orderModel = $orderModel ?? new Order();
        $this->productModel = $productModel ?? new Product();
    }

    /**
     * @param list<mixed> $items her kalem ['product_id' => int, 'quantity' => int]; başka alanlar yok sayılır
     * @param bool $clearCart sipariş edilen ürünler öğrencinin bu kırtasiyedeki sepetinden aynı işlemde silinir
     * @param string|null $cardHolder demo kartta kart sahibi; teslimde ödemede yok sayılır
     * @param string|null $cardLast4 demo kartta kartın son 4 hanesi (tam numara ve CVV hiçbir zaman gelmez)
     */
    public function createOrder(
        string $studentId,
        int $storeId,
        array $items,
        DeliveryType $delivery,
        PaymentMethod $payment,
        bool $clearCart = false,
        ?string $cardHolder = null,
        ?string $cardLast4 = null
    ): array {
        if (trim($studentId) === '') {
            throw new DomainException('Oturum açmış öğrenci bulunamadı.', 403);
        }
        if ($storeId <= 0) {
            throw new DomainException('Sipariş için geçerli bir kırtasiye seçilmelidir.', 422);
        }

        [$cardHolder, $cardLast4] = $this->cardDetails($payment, $cardHolder, $cardLast4);
        $validatedItems = $this->priceItems($this->normalizeItems($items), $storeId);
        $subtotal = round(array_sum(array_column($validatedItems, 'line_total')), 2);
        $shippingFee = $delivery->feeFor($subtotal);

        $orderPayload = [
            'student_id'     => $studentId,
            'store_id'       => $storeId,
            'subtotal'       => $subtotal,
            'shipping_fee'   => $shippingFee,
            'delivery_type'  => $delivery,
            'payment_method' => $payment,
            'clear_cart'     => $clearCart,
            'card_holder'    => $cardHolder,
            'card_last4'     => $cardLast4,
        ];

        if (SupabaseClient::isEnabled()) {
            return $this->orderModel->createOrder($orderPayload, $validatedItems);
        }

        return $this->createLocalOrder($orderPayload, $validatedItems);
    }

    /**
     * Demo kartta kart sahibi (1-100 karakter) ve son 4 hane (4 rakam) zorunludur; teslimde ödemede
     * kart bilgisi kaydedilmez. Kurallar 009 RPC'siyle aynıdır.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function cardDetails(PaymentMethod $payment, ?string $cardHolder, ?string $cardLast4): array
    {
        if ($payment !== PaymentMethod::CardDemo) {
            return [null, null];
        }
        $cardHolder = trim((string)$cardHolder);
        if ($cardHolder === '' || mb_strlen($cardHolder, 'UTF-8') > 100) {
            throw new DomainException('Kart üzerindeki adı girin (en fazla 100 karakter).', 422);
        }
        if (preg_match('/^[0-9]{4}$/', (string)$cardLast4) !== 1) {
            throw new DomainException('Kart numarasını kontrol edin.', 422);
        }
        return [$cardHolder, (string)$cardLast4];
    }

    /**
     * Kalemleri doğrular ve aynı ürünü tek kalemde birleştirir.
     *
     * @param list<mixed> $items
     * @return array<int, int> ürün kimliği => adet
     */
    private function normalizeItems(array $items): array
    {
        if ($items === []) {
            throw new DomainException('Siparişte en az bir ürün bulunmalıdır.', 422);
        }

        $quantities = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new DomainException('Sipariş kalemi geçersiz.', 422);
            }
            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($productId === false) {
                throw new DomainException('Ürün kimliği geçersiz.', 422);
            }
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($quantity === false) {
                throw new DomainException('Ürün miktarı pozitif bir tam sayı olmalıdır.', 422);
            }
            $quantities[$productId] = ($quantities[$productId] ?? 0) + $quantity;
        }
        return $quantities;
    }

    /**
     * Fiyatı ve stoğu kırtasiyenin stok kaydından okur.
     *
     * @param array<int, int> $quantities
     * @return list<array{product_id: int, product_name: string, quantity: int, unit_price: float, line_total: float}>
     */
    private function priceItems(array $quantities, int $storeId): array
    {
        $validated = [];
        foreach ($quantities as $productId => $quantity) {
            $product = $this->productModel->find($productId, $storeId);
            if (!$product || ($product['status'] ?? 'active') !== 'active') {
                throw new DomainException("Ürün bu kırtasiyede bulunamadı veya satışta değil (ID: {$productId}).", 422);
            }
            $stock = (int)floor((float)($product['current_stock'] ?? 0));
            if ($quantity > $stock) {
                throw new DomainException("Yetersiz stok: {$product['name']} için mevcut stok {$stock}.", 422);
            }

            $unitPrice = (float)($product['sale_price'] ?? 0.0);
            $validated[] = [
                'product_id'   => $productId,
                'product_name' => (string)$product['name'],
                'quantity'     => $quantity,
                'unit_price'   => $unitPrice,
                'line_total'   => round($unitPrice * $quantity, 2),
            ];
        }
        return $validated;
    }

    /**
     * Yerel mod (mock): stok düşülür, hata olursa geri eklenir; sipariş mock tabloya yazılır.
     * Supabase'deki RPC'nin atomikliğinin yerel karşılığıdır.
     */
    private function createLocalOrder(array $orderPayload, array $validatedItems): array
    {
        $storeId = (int)$orderPayload['store_id'];
        $reservedItems = [];
        try {
            foreach ($validatedItems as $item) {
                if (!$this->productModel->decreaseStock($item['product_id'], $item['quantity'], 'order', null, $storeId)) {
                    throw new DomainException("Stok güncellenemedi: {$item['product_name']}.", 422);
                }
                $reservedItems[] = $item;
            }
            $order = $this->orderModel->createOrder($orderPayload, $validatedItems);
        } catch (Throwable $e) {
            foreach (array_reverse($reservedItems) as $item) {
                try {
                    if (!$this->productModel->increaseStock($item['product_id'], $item['quantity'], 'order_rollback', null, $storeId)) {
                        error_log("Sipariş stoku geri alınamadı: {$item['product_name']}.");
                    }
                } catch (Throwable $rollbackError) {
                    error_log('Sipariş stoku geri alınamadı: ' . $rollbackError->getMessage());
                }
            }
            throw $e;
        }

        if ($orderPayload['clear_cart']) {
            // Sipariş yazıldı; sepet temizlenemezse sipariş yine başarılıdır, hata loglanır.
            try {
                $cart = new Cart();
                foreach ($validatedItems as $item) {
                    $cart->removeItem((string)$orderPayload['student_id'], $storeId, $item['product_id']);
                }
            } catch (Throwable $e) {
                error_log('Sipariş #' . ($order['id'] ?? '?') . ' sonrası sepet temizlenemedi: ' . $e->getMessage());
            }
        }
        return $order;
    }
}
