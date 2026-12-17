/**
 * Kayıtlı koyu temayı sayfa çizilmeden uygular; açık tema önce görünüp sonra kararmasın diye
 * <head> içinde ertelenmeden (modül olmadan) yüklenir. Yalnızca yönetim panelinde yüklenir
 * (partials/header.php). Global değişken bırakmaz.
 */
(function () {
    let theme = 'light';
    try {
        theme = localStorage.getItem('campusstock_theme') === 'dark' ? 'dark' : 'light';
    } catch (e) {
        // Depolama kapalıysa açık tema kalır.
    }
    document.documentElement.setAttribute('data-bs-theme', theme);
    document.documentElement.setAttribute('data-theme', theme);
    if (theme === 'dark') {
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', '#17211d');
    }
})();
