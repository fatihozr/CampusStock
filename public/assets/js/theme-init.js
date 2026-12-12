/**
 * Kayıtlı koyu temayı sayfa çizilmeden uygular; açık tema önce görünüp sonra kararmasın diye
 * <head> içinde ertelenmeden (modül olmadan) yüklenir. Global değişken bırakmaz.
 */
(function () {
    if (localStorage.getItem('campusstock_theme') === 'dark') {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
        document.documentElement.setAttribute('data-theme', 'dark');
    }
})();
