<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\OrderStatus;
use DateTimeImmutable;

/**
 * Öğrenci siparişi veri erişimi: siparis, siparis_detay, siparis_toplam, odeme, kargo.
 * Kargo kaydı olan sipariş kargolu, olmayan Gel-Al'dır.
 *
 * Sipariş satırı (findAll): id, delivery_type, shipping_fee, student_id, student_full_name,
 * student_phone, student_email, shipping_address (yalnızca kargolu siparişte: street, neighborhood,
 * district, city, zip_code; öğrencinin profilindeki güncel adres), store_id, store_name, total_amount, payment_status,
 * payment_method, order_status, created_at, carrier, tracking_no, estimated_delivery (Y-m-d),
 * shipment_status. Bilinmeyen alan (ödeme kaydı, öğrenci, kırtasiye adı, girilmemiş kargo bilgisi)
 * null döner; Gel-Al siparişinde kargo alanları null'dır.
 */
interface OrderRepository
{
    /**
     * Siparişi tek işlemde yazar: kalemler, stok düşme (sipariş hareketi), ödeme, kargo kaydı
     * ve istenirse sepetten sipariş edilen ürünlerin silinmesi. Fiyat kilit altında yeniden
     * okunur; ara toplam uyuşmazsa "CS_PRICE_CHANGED", stok yetmezse "Yetersiz stok" içeren
     * hata verir ve hiçbir şey yazılmaz.
     *
     * @param array{student_id: string, store_id: int, subtotal: float, shipping_fee: float,
     *              delivery_type: \App\Enums\DeliveryType, payment_method: \App\Enums\PaymentMethod,
     *              clear_cart: bool, card_holder: ?string, card_last4: ?string} $order
     * @param list<array{product_id: int, quantity: int}> $items
     * @return int sipariş kimliği
     */
    public function create(array $order, array $items): int;

    /**
     * Sepetten, her kırtasiye için ayrı sipariş yazar; hepsi tek işlemdir (Supabase:
     * campusstock_create_student_orders, 017). Siparişlerden biri reddedilirse (fiyat değişti,
     * stok yetmedi) hiçbiri yazılmaz; hata create() ile aynı işaretleri taşır. Sipariş edilen
     * ürünler sepetten aynı işlemde silinir. Öğrenci, teslimat, ödeme ve kart bilgisi her
     * siparişte aynıdır.
     *
     * @param list<array{order: array{student_id: string, store_id: int, subtotal: float, shipping_fee: float,
     *              delivery_type: \App\Enums\DeliveryType, payment_method: \App\Enums\PaymentMethod,
     *              clear_cart: bool, card_holder: ?string, card_last4: ?string},
     *              items: list<array{product_id: int, quantity: int}>}> $orders
     * @return list<int> sipariş kimlikleri, verilen sırayla
     */
    public function createMany(array $orders): array;

    /**
     * Siparişler, en yeniden eskiye.
     *
     * @param array{order_id?: int, student_id?: string, store_id?: int, store_ids?: list<int>, order_status?: string} $filters
     *        student_id verildiyse yalnızca o öğrencinin; store_ids verildiyse yalnızca o kırtasiyelerin siparişleri
     * @return list<array<string, mixed>>
     */
    public function findAll(array $filters, int $limit, int $offset): array;

    /**
     * Sipariş kalemleri: order_id, product_id, product_name, quantity, unit_price, line_total, image_url,
     * rating (1-5), comment, reviewed_at. Ürün bulunamazsa product_name, değerlendirme yoksa son üçü null olur.
     * Birden çok siparişin kalemleri tek seferde okunur (sipariş listesinde sipariş başına ayrı istek atılmaz).
     *
     * @param list<int> $orderIds
     * @return array<int, list<array<string, mixed>>> [sipariş id] => kalemler; kalemi olmayan sipariş anahtarda yoktur
     */
    public function findItems(array $orderIds): array;

    /**
     * Durumu değiştirir; iptalde stok geri eklenir, ödeme ve kargo durumu aynı işlemde güncellenir.
     *
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function changeStatus(int $id, OrderStatus $next, ?string $managerId): void;

    /**
     * Kargo firmasını, takip numarasını ve tahmini teslimi yazar, siparişi "Kargoya verildi" yapar;
     * ikisi tek işlemdir (Supabase: campusstock_ship_order, 018).
     *
     * @param string|null $estimatedDelivery Y-m-d
     * @param string|null $managerId KAdmin kimliği; Genel Admin için null
     */
    public function ship(int $id, string $carrier, string $trackingNo, ?string $estimatedDelivery, ?string $managerId): void;

    /** Sipariş satırının puanını ve yorumunu yazar (siparis_detay.puan, yorum, yorum_tarihi = şimdi). */
    public function saveReview(int $orderId, int $productId, int $rating, ?string $comment): void;

    /** Sipariş satırının puanını, yorumunu ve yorum tarihini siler (null yapar). */
    public function deleteReview(int $orderId, int $productId): void;

    /**
     * Ürüne verilmiş puanlar, en yeniden eskiye: rating, comment, reviewed_at, student_name, store_name.
     * Öğrenci veya kırtasiye bulunamazsa adı null'dır.
     *
     * @return list<array{rating: int, comment: ?string, reviewed_at: ?string, student_name: ?string, store_name: ?string}>
     */
    public function productReviews(int $productId): array;

    /**
     * Raporlar için hafif sipariş satırları, en yeniden eskiye: id, student_name, store_id,
     * store_name, payment_method, payment_status, order_status, total_amount, created_at.
     * Tarih sınırları saat dilimli anlardır (uygulama dilimi Europe/Istanbul); bitiş hariçtir.
     *
     * @return list<array<string, mixed>>
     */
    public function summaries(?int $storeId, ?DateTimeImmutable $from, ?DateTimeImmutable $toExclusive, ?int $limit, int $offset): array;

    /**
     * Verilen siparişlerin kalem satırları: order_id, product_id, quantity, unit_price.
     *
     * @param list<int> $orderIds
     * @return list<array{order_id: int, product_id: int, quantity: float, unit_price: float}>
     */
    public function itemLines(array $orderIds): array;
}
