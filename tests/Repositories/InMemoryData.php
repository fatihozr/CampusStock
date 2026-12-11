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
    /** @var array<int, array{id: int, name: string, city: string, address: string, phone: string}> */
    public array $universities = [];

    /** @var array<int, array{id: int, university_id: int|null, name: string, address: string, phone: string, tax_number: string, opens_at: string, closes_at: string}> */
    public array $stores = [];

    /** @var array<int, array{id: int, name: string, description: string}> */
    public array $categories = [];

    /** @var array<int, array{id: int, name: string, description: string, image_url: string, category_id: int}> */
    public array $products = [];

    /** @var array<string, array{product_id: int, store_id: int, price: float, quantity: int}> "ürün:kırtasiye" => satır */
    public array $stocks = [];

    /** @var array<int, array{id: int, product_id: int, store_id: int, movement_type: string, quantity: int, notes: string, reference_type: string, reference_id: string|null, user_id: string|null, created_at: string}> */
    public array $movements = [];

    /** @var array<int, array{id: int, user_id: string, store_id: int, lines: array<int, int>}> */
    public array $carts = [];

    public function __construct()
    {
        $this->reset();
    }

    /** Tohum veriye döner. */
    public function reset(): void
    {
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
        foreach (self::categorySeed() as [$id, $name, $description]) {
            $this->categories[$id] = ['id' => $id, 'name' => $name, 'description' => $description];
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

    /** @return list<array{int, string, string}> id, ad, açıklama */
    private static function categorySeed(): array
    {
        return [
            [1, 'Kalem & Yazı Gereçleri', 'Versatil, tükenmez, dolma ve fosforlu kalemler'],
            [2, 'Defter & Kağıt Ürünleri', 'Spiralli defterler, bloknotlar, A4 fotokopi kağıtları'],
            [3, 'Boya & Teknik Çizim', 'Kuru boya, guaj, T-cetveli ve teknik çizim setleri'],
            [4, 'Dosyalama & Arşivleme', 'Klasörler, sunum dosyaları ve ayraçlar'],
            [5, 'Ofis & Okul Gereçleri', 'Hesap makineleri, yapıştırıcı, silgi ve zımba'],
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
}
