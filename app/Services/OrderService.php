<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DeliveryType;
use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Product;
use DomainException;

/**
 * Öğrenci siparişi oluşturma. Birim fiyat ve stok her zaman sunucuda stok tablosundan
 * (kırtasiye × ürün) okunur; istekte gelen fiyat, indirim veya tutar kullanılmaz.
 * Kargo ücreti DeliveryType kuralıyla burada belirlenir.
 *
 * Sipariş, kalemler, stok düşme, kargo, ödeme ve sepet temizliği tek işlemde yazılır (Supabase'de
 * RPC, 009); fiyat kilit altında yeniden okunur ve buradaki ara toplamla uyuşmazsa reddedilir.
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
        $order = $this->buildOrder($studentId, $storeId, $items, $delivery, $payment, $clearCart, $cardHolder, $cardLast4);

        return $this->orderModel->createOrder($order['order'], $order['items']);
    }

    /**
     * Sepetten tek onayla her kırtasiyeye ayrı sipariş. Her siparişin fiyatı kendi kırtasiyesinin
     * stok satırından, kargo ücreti kendi ara toplamından hesaplanır. Teslimat, ödeme ve kart bilgisi
     * bütün siparişlerde aynıdır. Siparişler tek işlemde yazılır: biri reddedilirse hiçbiri oluşmaz;
     * sipariş edilen ürünler sepetten aynı işlemde silinir.
     *
     * @param array<int, list<mixed>> $itemsByStore kırtasiye kimliği => kalemler (createOrder() biçiminde)
     * @return list<array<string, mixed>> oluşan siparişler
     */
    public function createOrders(
        string $studentId,
        array $itemsByStore,
        DeliveryType $delivery,
        PaymentMethod $payment,
        ?string $cardHolder = null,
        ?string $cardLast4 = null
    ): array {
        if (trim($studentId) === '') {
            throw new DomainException('Oturum açmış öğrenci bulunamadı.', 403);
        }
        if ($itemsByStore === []) {
            throw new DomainException('Siparişte en az bir ürün bulunmalıdır.', 422);
        }

        [$cardHolder, $cardLast4] = $this->cardDetails($payment, $cardHolder, $cardLast4);
        $orders = [];
        foreach ($itemsByStore as $storeId => $items) {
            if ((int)$storeId <= 0) {
                throw new DomainException('Sipariş için geçerli bir kırtasiye seçilmelidir.', 422);
            }
            $orders[] = $this->buildOrder($studentId, (int)$storeId, $items, $delivery, $payment, true, $cardHolder, $cardLast4);
        }

        return $this->orderModel->createOrders($orders);
    }

    /**
     * Kalemleri doğrular, fiyatı stok tablosundan okur, kargo ücretini ara toplama göre belirler.
     *
     * @param list<mixed> $items
     * @return array{order: array<string, mixed>, items: list<array<string, mixed>>}
     */
    private function buildOrder(
        string $studentId,
        int $storeId,
        array $items,
        DeliveryType $delivery,
        PaymentMethod $payment,
        bool $clearCart,
        ?string $cardHolder,
        ?string $cardLast4
    ): array {
        $validatedItems = $this->priceItems($this->normalizeItems($items), $storeId);
        $subtotal = round(array_sum(array_column($validatedItems, 'line_total')), 2);

        return [
            'order' => [
                'student_id'     => $studentId,
                'store_id'       => $storeId,
                'subtotal'       => $subtotal,
                'shipping_fee'   => $delivery->feeFor($subtotal),
                'delivery_type'  => $delivery,
                'payment_method' => $payment,
                'clear_cart'     => $clearCart,
                'card_holder'    => $cardHolder,
                'card_last4'     => $cardLast4,
            ],
            'items' => $validatedItems,
        ];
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
            if (!$product) {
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
}
