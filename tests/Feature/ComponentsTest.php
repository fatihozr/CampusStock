<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\StoreApplicationStatus;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

/**
 * Ortak bileşenler (app/Views/partials): flash mesajı, sayfa başlığı, boş durum ve durum rozeti.
 * Aynı parça sayfalarda kopyalanmaz; bileşen değerleri kaçırarak basar.
 */
final class ComponentsTest extends TestCase
{
    /** @param array<string, mixed> $vars */
    private static function renderPartial(string $name, array $vars): string
    {
        $file = self::root() . '/app/Views/partials/' . $name . '.php';
        return (static function (string $__file, array $__vars): string {
            extract($__vars);
            ob_start();
            include $__file;
            return (string)ob_get_clean();
        })($file, $vars);
    }

    #[TestDox('Flash: başarı role="status", hata role="alert" ile çıkar; metin kaçırılır; mesaj yoksa hiçbir şey basılmaz')]
    public function testFlashRendersEscapedMessagesWithRoles(): void
    {
        $html = self::renderPartial('flash', ['flashSuccess' => 'Kaydedildi <b>', 'flashError' => '<script>x</script>']);

        $this->assertStringContainsString('alert-success', $html);
        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('alert-danger', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('Kaydedildi &lt;b&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('aria-label="Mesajı kapat"', $html);

        $this->assertSame('', trim(self::renderPartial('flash', ['flashSuccess' => null, 'flashError' => ''])));
    }

    #[TestDox('Sayfa başlığı tek <h1> basar; açıklama ve geri bağlantısı isteğe bağlıdır ve kaçırılır')]
    public function testPageHeaderRendersOneHeading(): void
    {
        $html = self::renderPartial('page-header', ['heading' => 'Başlık <i>', 'lead' => 'Açıklama & not', 'backUrl' => 'products', 'backLabel' => 'Ürünlere dön']);

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Başlık &lt;i&gt;', $html);
        $this->assertStringContainsString('Açıklama &amp; not', $html);
        $this->assertStringContainsString('Ürünlere dön', $html);

        $plain = self::renderPartial('page-header', ['heading' => 'Yalın']);
        $this->assertStringNotContainsString('ds-page-lead', $plain);
        $this->assertStringNotContainsString('ds-page-back', $plain);
    }

    #[TestDox('Boş durum role="status" ile çıkar; eylem bağlantısı yalnızca adres ve metin birlikte verilince görünür')]
    public function testEmptyStateRendersMessageAndOptionalAction(): void
    {
        $html = self::renderPartial('empty-state', ['emptyTitle' => 'Henüz <yok>', 'emptyActionUrl' => 'store-application', 'emptyActionLabel' => 'Başvur']);

        $this->assertStringContainsString('role="status"', $html);
        $this->assertStringContainsString('Henüz &lt;yok&gt;', $html);
        $this->assertStringContainsString('bi-inbox', $html);
        $this->assertStringContainsString('Başvur</a>', $html);

        $noAction = self::renderPartial('empty-state', ['emptyTitle' => 'Boş', 'emptyActionUrl' => 'x']);
        $this->assertStringNotContainsString('<a ', $noAction);
    }

    #[TestDox('Durum rozeti: bekleyen sarı, süren mavi, olumlu yeşil, olumsuz kırmızı; boş durumda "—" yazar')]
    public function testStatusBadgeColorFollowsMeaning(): void
    {
        $cases = [
            OrderStatus::Pending->value                => 'ds-badge-warning',
            ReturnStatus::Requested->value             => 'ds-badge-warning',
            OrderStatus::Preparing->value              => 'ds-badge-primary',
            OrderStatus::Shipped->value                => 'ds-badge-primary',
            OrderStatus::Delivered->value              => 'ds-badge-success',
            StoreApplicationStatus::Approved->value    => 'ds-badge-success',
            OrderStatus::Cancelled->value              => 'ds-badge-danger',
            StoreApplicationStatus::Rejected->value    => 'ds-badge-danger',
            'Bilinmeyen'                               => 'ds-badge-neutral',
        ];
        foreach ($cases as $status => $class) {
            $html = self::renderPartial('status-badge', ['status' => $status]);
            $this->assertStringContainsString($class, $html, $status);
            $this->assertStringContainsString(e($status), $html);
        }

        $this->assertStringContainsString('>—<', self::renderPartial('status-badge', ['status' => null]));
        $this->assertStringContainsString('İade: Onaylandı', self::renderPartial('status-badge', ['status' => 'Onaylandı', 'statusPrefix' => 'İade: ']));
        $this->assertStringContainsString('&lt;b&gt;', self::renderPartial('status-badge', ['status' => '<b>']));
    }

    #[TestDox('Flash ve durum rozeti sayfalarda kopyalanmaz: mesaj değişkenleri ve rozet sınıfları yalnızca bileşenlerde basılır')]
    public function testPagesUseComponentsInsteadOfCopies(): void
    {
        foreach (self::filesIn('app/Views') as $file) {
            if ($file->getExtension() !== 'php' || str_contains(str_replace('\\', '/', $file->getPathname()), '/partials/flash.php')) {
                continue;
            }
            $src = (string)file_get_contents($file->getPathname());
            $name = $file->getFilename();
            $this->assertDoesNotMatchRegularExpression('/e\(\$flash(Success|Error)\)/', $src, $name . ' flash mesajını kendisi basıyor');
            $this->assertStringNotContainsString('text-bg-secondary', $src, $name . ' durum için gri rozet kullanıyor');
        }

        foreach (['account/orders', 'dashboard/student', 'orders/index', 'orders/detail', 'returns/index', 'account/partials/return-item', 'store-applications/index', 'store-applications/apply'] as $view) {
            $this->assertStringContainsString("/partials/status-badge.php'", self::source('app/Views/' . $view . '.php'), $view);
        }
    }
}
