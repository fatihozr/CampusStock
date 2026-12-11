<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Repository'lerin tek erişim noktası. Uygulama yalnızca Supabase uygulamalarını kullanır;
 * testler bellek içi uygulamaları use* metotlarıyla yerleştirir.
 */
final class Repositories
{
    private static ?ProductRepository $products = null;
    private static ?CategoryRepository $categories = null;

    public static function products(): ProductRepository
    {
        return self::$products ??= new SupabaseProductRepository();
    }

    public static function useProducts(?ProductRepository $repository): void
    {
        self::$products = $repository;
    }

    public static function categories(): CategoryRepository
    {
        return self::$categories ??= new SupabaseCategoryRepository();
    }

    public static function useCategories(?CategoryRepository $repository): void
    {
        self::$categories = $repository;
    }
}
