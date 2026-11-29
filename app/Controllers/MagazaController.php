<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\Cart;
use App\Models\Store;

/**
 * Legacy storefront URLs forward students to the Supabase-backed shop flow.
 */
final class MagazaController
{
    /** GET /kirtasiyeler */
    public function kirtasiyeler(): void
    {
        redirect('/shop');
    }

    /** GET /kirtasiye/{id}/urunler */
    public function urunler(string $id = ''): void
    {
        if (preg_match('/^[1-9]\d{0,9}$/', $id) !== 1) {
            redirect('/shop');
        }

        redirect('/shop?store_id=' . (int)$id . '#products');
    }

    /** GET /urun/{id}?kirtasiye={storeId} */
    public function urun(string $id = ''): void
    {
        $storeId = $_GET['kirtasiye'] ?? null;
        if (
            preg_match('/^[1-9]\d{0,9}$/', $id) !== 1 ||
            !is_scalar($storeId) ||
            preg_match('/^[1-9]\d{0,9}$/', (string)$storeId) !== 1
        ) {
            redirect('/shop');
        }

        redirect('/shop?store_id=' . (int)$storeId . '#products');
    }

    /** GET /sepet */
    public function sepet(): void
    {
        $this->redirectToCurrentCart();
    }

    /** GET /odeme */
    public function odeme(): void
    {
        $this->redirectToCurrentCart();
    }

    /** GET /siparis/{id}/tamamlandi */
    public function siparisTamamlandi(string $id = ''): void
    {
        redirect('/account/orders');
    }

    /** GET /siparisler */
    public function siparisler(): void
    {
        redirect('/account/orders');
    }

    /** GET /siparis/{id} */
    public function siparis(string $id = ''): void
    {
        redirect('/account/orders');
    }

    /** GET /iadeler */
    public function iadeler(): void
    {
        redirect('/account/orders');
    }

    /** GET /profil */
    public function profil(): void
    {
        redirect('/dashboard');
    }

    private function redirectToCurrentCart(): void
    {
        Auth::requireRole('uye');
        $user = Auth::user() ?? [];
        $universityId = (int)($user['universite_id'] ?? 0);
        if ($universityId <= 0) {
            redirect('/account/university');
        }

        $cart = new Cart();
        foreach ((new Store())->getAll($universityId) as $store) {
            $storeId = (int)($store['id'] ?? 0);
            if ($storeId > 0 && !empty($cart->getForStore($user['id'], $storeId)['items'])) {
                redirect('/shop?store_id=' . $storeId . '#cart');
            }
        }

        redirect('/shop');
    }
}
