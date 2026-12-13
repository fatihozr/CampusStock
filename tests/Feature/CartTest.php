<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;
use Throwable;

/** Öğrenci sepeti: kalıcılık, öğrenci başına tek sepet ve kırtasiyeye göre gruplama. */
final class CartTest extends TestCase
{
    private const USER = 'cart-test-student';

    protected function setUp(): void
    {
        parent::setUp();
        // 2 numaralı kırtasiye (aynı üniversite) 1 numaralı ürünü daha ucuza satıyor.
        $this->data->stocks['1:2'] = ['product_id' => 1, 'store_id' => 2, 'price' => 170.0, 'quantity' => 10];
    }

    private function cartWithTwoPens(): Cart
    {
        $cartModel = new Cart();
        $cartModel->addItem(self::USER, 1, 1, 2);
        return $cartModel;
    }

    #[TestDox('Öğrenci sepeti yeniden yüklemede korunur')]
    public function testCartPersistsAcrossReload(): void
    {
        $productOne = (new Product())->find(1, 1);
        $this->cartWithTwoPens();
        $storedCart = (new Cart())->getForStore(self::USER, 1);
        $this->assertTrue(
            (int)($storedCart['items'][1]['quantity'] ?? 0) === 2 &&
            (float)$storedCart['total'] === round((float)$productOne['sale_price'] * 2, 2)
        );
    }

    #[TestDox('Sepet miktarı güncellenir; kırtasiye satırları birbirinden ayrıdır')]
    public function testQuantityUpdateIsPerStore(): void
    {
        $cartModel = $this->cartWithTwoPens();
        $cartModel->setQuantity(self::USER, 1, 1, 3);
        $cartAfterUpdate = $cartModel->getForStore(self::USER, 1);
        $cartOtherStore = $cartModel->getForStore(self::USER, 2);
        $this->assertTrue(
            (int)($cartAfterUpdate['items'][1]['quantity'] ?? 0) === 3 && empty($cartOtherStore['items'])
        );
    }

    #[TestDox('Aynı sepette iki kırtasiyeden ürün: tek sepet, kırtasiyeye göre iki grup, her grupta kendi kırtasiyesinin fiyatı')]
    public function testOneCartGroupedByStore(): void
    {
        $cartModel = $this->cartWithTwoPens();
        $cartModel->addItem(self::USER, 2, 1, 1);
        $cart = $cartModel->getAll(self::USER);

        $this->assertCount(1, array_filter($this->data->carts, fn (array $c): bool => $c['user_id'] === self::USER));
        $this->assertSame([1, 2], array_keys($cart['groups']));
        $this->assertSame(370.0, $cart['groups'][1]['total']);
        $this->assertSame(170.0, $cart['groups'][2]['total']);
        $this->assertSame(2, $cart['groups'][2]['items'][1]['store_id']);
    }

    #[TestDox('Sepetten ürün çıkarma yalnızca o kırtasiyenin satırını siler')]
    public function testRemoveItem(): void
    {
        $cartModel = $this->cartWithTwoPens();
        $cartModel->addItem(self::USER, 2, 1, 1);
        $cartModel->removeItem(self::USER, 1, 1);
        $this->assertTrue(empty($cartModel->getForStore(self::USER, 1)['items']));
        $this->assertSame(1, $cartModel->getForStore(self::USER, 2)['items'][1]['quantity']);
    }

    #[TestDox('Sepete stok üstü miktar eklenemez; ürünü satmayan kırtasiyeden eklenemez')]
    public function testCannotAddMoreThanStock(): void
    {
        $cartModel = new Cart();
        $messages = [];
        foreach ([[1, (int)(new Product())->find(1, 1)['current_stock'] + 1], [3, 1]] as [$storeId, $quantity]) {
            try {
                $cartModel->addItem(self::USER, $storeId, 1, $quantity);
                $messages[] = 'eklendi';
            } catch (Throwable $e) {
                $messages[] = $e->getMessage();
            }
        }
        $this->assertStringContainsString('Yetersiz stok', $messages[0]);
        $this->assertSame('Ürün bu kırtasiyede bulunamadı veya satışta değil.', $messages[1]);
    }
}
