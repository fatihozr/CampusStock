<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Product;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;
use Throwable;

/** Öğrenci sepeti: kalıcılık ve kırtasiye bazında ayrım. */
final class CartTest extends TestCase
{
    private const USER = 'cart-test-student';

    private function cartWithTwoPens(): Cart
    {
        $cartModel = new Cart();
        $cartModel->clearStore(self::USER, 1);
        $cartModel->addItem(self::USER, 1, 1, 2);
        return $cartModel;
    }

    #[TestDox('Öğrenci sepeti yeniden yüklemede korunur')]
    public function testCartPersistsAcrossReload(): void
    {
        $productOne = (new Product())->find(1);
        $this->cartWithTwoPens();
        $storedCart = (new Cart())->getForStore(self::USER, 1);
        $this->assertTrue(
            (int)($storedCart['items'][1]['quantity'] ?? 0) === 2 &&
            (float)$storedCart['total'] === round((float)$productOne['sale_price'] * 2, 2)
        );
    }

    #[TestDox('Sepet miktarı güncellenir ve kırtasiye bazında ayrılır')]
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

    #[TestDox('Sepetten ürün çıkarma')]
    public function testRemoveItem(): void
    {
        $cartModel = $this->cartWithTwoPens();
        $cartModel->setQuantity(self::USER, 1, 1, 3);
        $cartModel->removeItem(self::USER, 1, 1);
        $this->assertTrue(empty($cartModel->getForStore(self::USER, 1)['items']));
    }

    #[TestDox('Sepete stok üstü miktar eklenemez')]
    public function testCannotAddMoreThanStock(): void
    {
        $cartModel = new Cart();
        $overstockCartCaught = false;
        try {
            $currentProduct = (new Product())->find(1, 1);
            $cartModel->addItem(self::USER, 1, 1, (int)$currentProduct['current_stock'] + 1);
        } catch (Throwable $e) {
            $overstockCartCaught = str_contains($e->getMessage(), 'Yetersiz stok');
        }
        $this->assertTrue($overstockCartCaught);
    }
}
