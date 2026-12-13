<?php

declare(strict_types=1);

/**
 * Ortak bileşen: sayfalama. Tek sayfa varsa hiçbir şey çizmez. Bağlantılar mevcut sorguyu korur,
 * yalnızca page değişir.
 *
 * Kullanım:
 *   $pagination = ['page' => 2, 'page_count' => 5, 'path' => 'products/movements', 'query' => $_GET];
 *   include dirname(__DIR__) . '/partials/pagination.php';
 *
 * @var array{page: int, page_count: int, path: string, query: array<string, mixed>} $pagination
 */
$pageUrl = static function (int $page) use ($pagination): string {
    $query = array_filter(
        array_merge($pagination['query'], ['page' => $page > 1 ? $page : null]),
        static fn (mixed $value): bool => is_scalar($value) && (string)$value !== ''
    );
    return base_url($pagination['path'] . ($query !== [] ? '?' . http_build_query($query) : ''));
};
$last = max(1, $pagination['page_count']);
$current = min(max(1, $pagination['page']), $last); // sınır dışı sayfa ters aralık çizmesin
?>
<?php if ($last > 1): ?>
<nav aria-label="Sayfalar" class="mt-3">
    <ul class="pagination pagination-sm flex-wrap justify-content-center mb-0">
        <li class="page-item<?= $current <= 1 ? ' disabled' : '' ?>">
            <a class="page-link" href="<?= e($pageUrl(max(1, $current - 1))) ?>" aria-label="Önceki sayfa"<?= $current <= 1 ? ' tabindex="-1" aria-disabled="true"' : '' ?>>&laquo;</a>
        </li>
        <?php foreach (range(max(1, $current - 2), min($last, $current + 2)) as $number): ?>
            <li class="page-item<?= $number === $current ? ' active' : '' ?>">
                <a class="page-link" href="<?= e($pageUrl($number)) ?>"<?= $number === $current ? ' aria-current="page"' : '' ?>><?= e((string)$number) ?></a>
            </li>
        <?php endforeach; ?>
        <li class="page-item<?= $current >= $last ? ' disabled' : '' ?>">
            <a class="page-link" href="<?= e($pageUrl(min($last, $current + 1))) ?>" aria-label="Sonraki sayfa"<?= $current >= $last ? ' tabindex="-1" aria-disabled="true"' : '' ?>>&raquo;</a>
        </li>
    </ul>
    <p class="text-center text-muted small mt-2 mb-0">Sayfa <?= e((string)$current) ?> / <?= e((string)$last) ?></p>
</nav>
<?php endif; ?>
<?php unset($pagination, $pageUrl, $current, $last);
