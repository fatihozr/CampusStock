<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\ShopService;
use DomainException;
use Throwable;

/**
 * Öğrenci mağazası okuma uçları. Fiyat ve stok stok tablosundan okunur; yalnızca öğrencinin
 * üniversitesindeki kırtasiyeler görünür.
 *
 * GET /api/v1/products/{id}/stores   ürünü stokta tutan kırtasiyeler, fiyata göre artan
 */
class ShopApiController extends BaseApiController
{
    public function productStores(mixed $id = null): void
    {
        $user = $this->requireRoleUser('uye');
        $productId = $this->requirePathId($id, 'Geçersiz ürün kimliği.');
        $universityId = (int)($user['university_id'] ?? 0);
        if ($universityId <= 0) {
            $this->error('Kırtasiyeleri görmek için önce üniversitenizi seçin.', 422);
        }

        try {
            $result = (new ShopService())->productOffers($universityId, $productId);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), $e->getCode() === 404 ? 404 : 422);
        } catch (Throwable $e) {
            error_log('Ürünün kırtasiyeleri okunamadı: ' . $e->getMessage());
            $this->error('Kırtasiye bilgileri şu anda getirilemiyor.', 500);
        }

        $this->success([
            'product' => $result['product'],
            'stores'  => array_map(static fn (array $offer): array => [
                'store_id'      => $offer['store_id'],
                'store_name'    => $offer['store_name'],
                'store_address' => $offer['store_address'],
                'price'         => $offer['price'],
                'stock'         => $offer['stock'],
            ], $result['offers']),
        ], 'Ürünü satan kırtasiyeler getirildi.');
    }
}
