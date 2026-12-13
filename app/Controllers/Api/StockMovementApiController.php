<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\InvalidFilter;
use App\Services\StockMovementService;
use DomainException;

/**
 * Stok hareketleri API'si (salt okunur). Hareket yazmak stok giriş/çıkış formunun ve sipariş
 * RPC'lerinin işidir; burada yalnızca süzülmüş ve sayfalanmış liste döner.
 */
class StockMovementApiController extends BaseApiController
{
    /**
     * GET /api/v1/stock-movements?store_id=&product_id=&direction=in|out&type=&from=&to=&page=
     * Genel Admin bütün kırtasiyeleri, KAdmin yalnızca kendi kırtasiyesini görür; öğrenci 403.
     */
    public function index(): void
    {
        $actor = $this->actor($this->requireAuthUser());
        try {
            $result = (new StockMovementService())->search($actor, $_GET);
        } catch (InvalidFilter $e) {
            $this->error($e->getMessage(), 422, $e->fieldErrors);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), 403);
        }

        $this->success($result, 'Stok hareketleri listelendi');
    }
}
