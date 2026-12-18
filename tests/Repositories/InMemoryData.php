<?php

declare(strict_types=1);

namespace Tests\Repositories;

/**
 * Testlerin bellek içi veritabanı. Bellek içi repository'ler bu tabloları paylaşır; böylece
 * birleştirmeler (kategori adı, ürün adı...) Supabase'deki gibi tablolar üzerinden yapılır.
 * Satırlar kimliğe göre anahtarlıdır ve İngilizce alan adları kullanır.
 */
final class InMemoryData
{
    /** @var array<int, array{id: int, name: string, city: string, address: string|null, phone: string|null}> */
    public array $universities = [];

    /** @var array<int, array{id: int, university_id: int|null, name: string, address: string|null, phone: string|null, tax_number: string|null, opens_at: string|null, closes_at: string|null}> */
    public array $stores = [];

    /** @var array<int, array{id: int, name: string}> */
    public array $categories = [];

    /** @var array<int, array{id: int, name: string, description: string, image_url: string, category_id: int}> */
    public array $products = [];

    /** @var array<string, array{product_id: int, store_id: int, price: float, quantity: int}> "ürün:kırtasiye" => satır */
    public array $stocks = [];

    /** @var array<int, array{id: int, product_id: int, store_id: int, movement_type: string, quantity: int, notes: string, reference_type: string, reference_id: string|null, user_id: string|null, created_at: string}> */
    public array $movements = [];

    /** @var array<int, array{id: int, user_id: string, lines: array<int, array<int, int>>}> öğrenci başına tek sepet; lines: kırtasiye => (ürün => adet) */
    public array $carts = [];

    /**
     * Siparişler; ödeme, kargo ve kalemler satırın içinde (Supabase: siparis, odeme, kargo, siparis_detay).
     * shipping_fee null ise Gel-Al'dır (kargo kaydı yok).
     *
     * @var array<int, array{id: int, student_id: string, store_id: int, order_status: string, payment_method: string,
     *     payment_status: ?string, card_holder: ?string, card_last4: ?string, shipping_fee: ?float, shipment_status: ?string, carrier?: ?string, tracking_no?: ?string, estimated_delivery?: ?string,
     *     total_amount: float, created_at: string, items: list<array{product_id: int, quantity: int, unit_price: float, rating?: ?int, comment?: ?string, reviewed_at?: ?string}>}>
     */
    public array $orders = [];

    /** @var array<int, array{id: int, order_id: int, product_id: int, reason: string, return_amount: float, status: string, created_at: string}> */
    public array $returns = [];

    /**
     * Kullanıcılar (Supabase: Auth + yonetici/genel_admin/kadmin veya kullanici). Yöneticide
     * is_general_admin ve store_ids, üyede adres ve university_id dolu olur. password yalnızca
     * testteki Auth benzetimi içindir; Supabase'de şifre profil tablosunda tutulmaz.
     *
     * @var array<string, array{id: string, is_manager: bool, is_general_admin: bool, store_ids: list<int>,
     *     first_name: string, last_name: string, email: string, password: string, phone: ?string, city: ?string,
     *     district: ?string, neighborhood: ?string, street: ?string, zip_code: ?string, university_id: ?int}>
     */
    public array $users = [];

    /**
     * Posta kodu tablosu (Supabase: posta_kodu): posta kodu => il ve ilçe. Aynı posta kodu iki farklı
     * il/ilçeyle yazılamaz; il ve ilçe kullanıcı satırında değil burada tutulur (3NF).
     *
     * @var array<string, array{il: string, ilce: string}>
     */
    public array $postalCodes = [];

    public function __construct()
    {
        $this->reset();
    }

    /** Tohum veriye döner. */
    public function reset(): void
    {
        $this->postalCodes = [];
        $this->universities = [];
        foreach (self::universitySeed() as [$id, $name, $city, $address, $phone]) {
            $this->universities[$id] = ['id' => $id, 'name' => $name, 'city' => $city, 'address' => $address, 'phone' => $phone];
        }

        $this->stores = [];
        foreach (self::storeSeed() as [$id, $universityId, $name, $address, $phone, $taxNumber, $opensAt, $closesAt]) {
            $this->stores[$id] = [
                'id'            => $id,
                'university_id' => $universityId,
                'name'          => $name,
                'address'       => $address,
                'phone'         => $phone,
                'tax_number'    => $taxNumber,
                'opens_at'      => $opensAt,
                'closes_at'     => $closesAt,
            ];
        }

        $this->categories = [];
        foreach (self::categorySeed() as [$id, $name]) {
            $this->categories[$id] = ['id' => $id, 'name' => $name];
        }

        $this->products = [];
        $this->stocks = [];
        foreach (self::productSeed() as [$id, $categoryId, $name, $description, $price, $quantity]) {
            $this->products[$id] = [
                'id'          => $id,
                'name'        => $name,
                'description' => $description,
                'image_url'   => '',
                'category_id' => $categoryId,
            ];
            $this->stocks[$id . ':1'] = ['product_id' => $id, 'store_id' => 1, 'price' => $price, 'quantity' => $quantity];
        }

        // Tohum hareketleri stoğu değiştirmez; yalnızca geçmişi gösterir.
        $today = date('Y-m-d');
        $this->carts = [];
        $this->returns = [
            1 => [
                'id' => 1, 'order_id' => 1, 'product_id' => 3, 'reason' => 'Kapakta yırtık vardı', 'return_amount' => 115.00,
                'status' => 'Onaylandı', 'created_at' => date('Y-m-d 16:00:00', strtotime('-1 day')),
            ],
        ];
        $this->orders = [
            1 => [
                'id' => 1, 'student_id' => '3', 'store_id' => 1, 'order_status' => 'Teslim edildi',
                'payment_method' => 'Kart (Demo)', 'payment_status' => 'Ödendi', 'card_holder' => 'Ali Kaya', 'card_last4' => '4242',
                'shipping_fee' => null, 'shipment_status' => null, 'total_amount' => 300.00, 'created_at' => $today . ' 09:30:00',
                'items' => [
                    ['product_id' => 1, 'quantity' => 1, 'unit_price' => 185.00],
                    ['product_id' => 3, 'quantity' => 1, 'unit_price' => 115.00],
                ],
            ],
            2 => [
                'id' => 2, 'student_id' => '4', 'store_id' => 1, 'order_status' => 'Hazırlanıyor',
                'payment_method' => 'Gel-Al (Teslimde)', 'payment_status' => 'Bekliyor', 'card_holder' => null, 'card_last4' => null,
                'shipping_fee' => null, 'shipment_status' => null, 'total_amount' => 750.00, 'created_at' => $today . ' 11:15:00',
                'items' => [['product_id' => 9, 'quantity' => 1, 'unit_price' => 750.00]],
            ],
        ];
        $this->users = [];
        foreach (self::userSeed() as $user) {
            $this->users[$user['id']] = $user;
        }

        $this->movements = [];
        foreach ([
            [1, 1, 'Giriş', 50, 'Açılış girişi', date('Y-m-d 09:15:00', strtotime('-2 days'))],
            [2, 1, 'Satış', -5, 'Öğrenci siparişi çıkışı', date('Y-m-d 14:20:00', strtotime('-1 day'))],
            [3, 9, 'Satış', -2, 'Vize haftası yoğun satış', $today . ' 10:05:00'],
            [4, 3, 'Giriş', 40, 'Dönem başı stok takviyesi', $today . ' 08:45:00'],
        ] as [$id, $productId, $type, $quantity, $notes, $createdAt]) {
            $this->movements[$id] = [
                'id'             => $id,
                'product_id'     => $productId,
                'store_id'       => 1,
                'movement_type'  => $type,
                'quantity'       => $quantity,
                'notes'          => $notes,
                'reference_type' => 'manual',
                'reference_id'   => null,
                'user_id'        => null,
                'created_at'     => $createdAt,
            ];
        }
    }

    /** @param array<int, mixed> $rows */
    public static function nextId(array $rows): int
    {
        return $rows === [] ? 1 : max(array_keys($rows)) + 1;
    }

    /** @return list<array{int, string, string, string, string}> id, ad, il, adres, telefon */
    private static function universitySeed(): array
    {
        return [
            [1, 'İstanbul Teknik Üniversitesi (İTÜ)', 'İstanbul', 'Ayazağa Kampüsü, Maslak, Sarıyer', '0212 285 30 00'],
            [2, 'Orta Doğu Teknik Üniversitesi (ODTÜ)', 'Ankara', 'Üniversiteler Mah. Dumlupınar Blv. No:1, Çankaya', '0312 210 20 00'],
            [3, 'Boğaziçi Üniversitesi', 'İstanbul', 'Bebek, Beşiktaş', '0212 359 54 00'],
        ];
    }

    /** @return list<array{int, int, string, string, string, string, string, string}> id, üniversite, ad, adres, telefon, vergi no, açılış, kapanış */
    private static function storeSeed(): array
    {
        return [
            [1, 1, 'İTÜ Ayazağa Merkez Kırtasiye', '75. Yıl Öğrenci Merkezi Zemin Kat, Sarıyer/İstanbul', '0212 285 30 10', '1234567890', '08:30', '19:30'],
            [2, 1, 'İTÜ Maçka Kampüs Kırtasiyesi', 'Yabancı Diller Yüksekokulu Karşısı, Şişli/İstanbul', '0212 293 13 05', '1234567891', '09:00', '18:00'],
            [3, 2, 'ODTÜ Çarşı Kırtasiye', 'ODTÜ Çarşı Binası No:14, Çankaya/Ankara', '0312 210 40 50', '9876543210', '08:30', '18:30'],
        ];
    }

    /** @return list<array{int, string}> id, ad */
    private static function categorySeed(): array
    {
        return [
            [1, 'Kalem & Yazı Gereçleri'],
            [2, 'Defter & Kağıt Ürünleri'],
            [3, 'Boya & Teknik Çizim'],
            [4, 'Dosyalama & Arşivleme'],
            [5, 'Ofis & Okul Gereçleri'],
        ];
    }

    /** @return list<array{int, int, string, string, float, int}> id, kategori, ad, açıklama, 1. kırtasiyedeki fiyat, miktar */
    private static function productSeed(): array
    {
        return [
            [1, 1, 'Faber-Castell Grip 2011 0.7mm Versatil Kalem - Gece Mavisi', 'Ergonomik üçgen gövde, kaymaz grip noktaları ve gizlenebilir uç.', 185.00, 45],
            [2, 1, 'Rotring Tikky 0.7mm Mekanik Kurşun Kalem - Siyah', 'Teknik çizim ve günlük notlar için hassas pirinç mekanizma.', 160.00, 6],
            [3, 2, 'Gıpta A4 120 Yaprak PP Kapak Spiralli Kareli Defter', '80 gr 1. hamur kağıt, dayanıklı polipropilen kapak.', 115.00, 84],
            [4, 2, 'Mopak A4 80gr Fotokopi Kağıdı (500 Yaprak)', 'Lazer ve mürekkep püskürtmeli yazıcılar için yüksek beyazlık.', 175.00, 120],
            [5, 1, 'Stabilo Boss Original Pastel 6\'lı Fosforlu Kalem Seti', 'Kurumaya karşı 4 saat kapaksız koruma teknolojisi.', 270.00, 4],
            [6, 1, 'Bic Cristal Medium 1.0mm Tükenmez Kalem - Mavi', '2 km yazım uzunluğu, şeffaf altıgen gövde.', 22.50, 230],
            [7, 3, 'Faber-Castell 24\'lü Tam Boy Metal Kutu Kuru Boya', 'SV yapıştırma sistemi ile kırılmaya dirençli uç.', 345.00, 18],
            [8, 4, 'Leitz 1010 Geniş Plastik Klasör A4 - Lacivert', '180 derece açılabilen patentli mekanizma, 600 sayfa kapasite.', 145.00, 32],
            [9, 5, 'Casio FX-82MS 240 Fonksiyonlu Bilimsel Hesap Makinesi', 'Mühendislik sınavları onaylı 2 satır LCD ekranlı bilimsel hesap makinesi.', 750.00, 3],
            [10, 5, 'Faber-Castell Dust-Free Sınav Silgisi (Beyaz)', 'İz bırakmayan, PVC içermeyen tozsuz silgi.', 28.00, 140],
        ];
    }

    /** @return list<array<string, mixed>> Genel Admin, bir KAdmin (1 numaralı kırtasiye) ve üç üye. */
    private static function userSeed(): array
    {
        $manager = static fn (string $id, string $first, string $last, string $email, bool $isGeneral, array $storeIds): array => [
            'id' => $id, 'is_manager' => true, 'is_general_admin' => $isGeneral, 'store_ids' => $storeIds,
            'first_name' => $first, 'last_name' => $last, 'email' => $email, 'password' => 'Test.1234',
            'phone' => null, 'city' => null, 'district' => null, 'neighborhood' => null, 'street' => null,
            'zip_code' => null, 'university_id' => null,
        ];
        $member = static fn (
            string $id,
            string $first,
            string $last,
            string $email,
            string $phone,
            string $district,
            string $neighborhood,
            string $street,
            string $zip
        ): array => [
            'id' => $id, 'is_manager' => false, 'is_general_admin' => false, 'store_ids' => [],
            'first_name' => $first, 'last_name' => $last, 'email' => $email, 'password' => 'Test.1234',
            'phone' => $phone, 'city' => 'İstanbul', 'district' => $district, 'neighborhood' => $neighborhood,
            'street' => $street, 'zip_code' => $zip, 'university_id' => 1,
        ];

        return [
            $manager('1', 'Genel', 'Yönetici', 'admin@kampus.test', true, []),
            $manager('2', 'Ayşe', 'Demir', 'kadmin@kampus.test', false, [1]),
            $member('3', 'Ali', 'Kaya', 'ali.kaya@itu.edu.tr', '0532 111 22 33', 'Sarıyer', 'Maslak Mah.', 'Ayazağa Cad. No:4', '34469'),
            $member('4', 'Zeynep', 'Yılmaz', 'zeynep.yilmaz@itu.edu.tr', '0544 222 33 44', 'Beşiktaş', 'Sinanpaşa Mah.', 'Barbaros Blv. No:12', '34353'),
            $member('5', 'Ahmet', 'Çelik', 'acelik@itu.edu.tr', '0505 333 44 55', 'Sarıyer', 'Reşitpaşa Mah.', 'Tuncay Artun Cad. No:22', '34467'),
        ];
    }
}
