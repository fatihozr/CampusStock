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
    private static ?ProductImageRepository $productImages = null;
    private static ?CategoryRepository $categories = null;
    private static ?UniversityRepository $universities = null;
    private static ?StoreRepository $stores = null;
    private static ?StockMovementRepository $stockMovements = null;
    private static ?CartRepository $carts = null;
    private static ?OrderRepository $orders = null;
    private static ?ReturnRepository $returns = null;
    private static ?UserRepository $users = null;
    private static ?StoreApplicationRepository $storeApplications = null;

    public static function products(): ProductRepository
    {
        return self::$products ??= new SupabaseProductRepository();
    }

    public static function useProducts(?ProductRepository $repository): void
    {
        self::$products = $repository;
    }

    public static function productImages(): ProductImageRepository
    {
        return self::$productImages ??= new SupabaseProductImageRepository();
    }

    public static function useProductImages(?ProductImageRepository $repository): void
    {
        self::$productImages = $repository;
    }

    public static function categories(): CategoryRepository
    {
        return self::$categories ??= new SupabaseCategoryRepository();
    }

    public static function useCategories(?CategoryRepository $repository): void
    {
        self::$categories = $repository;
    }

    public static function universities(): UniversityRepository
    {
        return self::$universities ??= new SupabaseUniversityRepository();
    }

    public static function useUniversities(?UniversityRepository $repository): void
    {
        self::$universities = $repository;
    }

    public static function stores(): StoreRepository
    {
        return self::$stores ??= new SupabaseStoreRepository();
    }

    public static function useStores(?StoreRepository $repository): void
    {
        self::$stores = $repository;
    }

    public static function stockMovements(): StockMovementRepository
    {
        return self::$stockMovements ??= new SupabaseStockMovementRepository();
    }

    public static function useStockMovements(?StockMovementRepository $repository): void
    {
        self::$stockMovements = $repository;
    }

    public static function carts(): CartRepository
    {
        return self::$carts ??= new SupabaseCartRepository();
    }

    public static function useCarts(?CartRepository $repository): void
    {
        self::$carts = $repository;
    }

    public static function orders(): OrderRepository
    {
        return self::$orders ??= new SupabaseOrderRepository();
    }

    public static function useOrders(?OrderRepository $repository): void
    {
        self::$orders = $repository;
    }

    public static function returns(): ReturnRepository
    {
        return self::$returns ??= new SupabaseReturnRepository();
    }

    public static function useReturns(?ReturnRepository $repository): void
    {
        self::$returns = $repository;
    }

    public static function users(): UserRepository
    {
        return self::$users ??= new SupabaseUserRepository();
    }

    public static function useUsers(?UserRepository $repository): void
    {
        self::$users = $repository;
    }

    /** Geçici: başvuru tablosu açılana kadar dosyada (FileStoreApplicationRepository). */
    public static function storeApplications(): StoreApplicationRepository
    {
        return self::$storeApplications ??= new FileStoreApplicationRepository();
    }

    public static function useStoreApplications(?StoreApplicationRepository $repository): void
    {
        self::$storeApplications = $repository;
    }
}
