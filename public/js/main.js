/**
 * Her sayfada çalışan ortak davranışlar.
 * Şimdilik: mobil menü düğmesi. JS çalışmazsa menü açık kalır (aşamalı geliştirme).
 */

document.documentElement.classList.add("js");

const menuDugmesi = document.querySelector(".menu-dugmesi");
const menu = document.getElementById("ana-menu");

function menuyuAyarla(acik) {
    menu.classList.toggle("acik", acik);
    menuDugmesi.setAttribute("aria-expanded", String(acik));
}

if (menuDugmesi && menu) {
    menuDugmesi.addEventListener("click", () => {
        menuyuAyarla(menuDugmesi.getAttribute("aria-expanded") !== "true");
    });

    // Esc menüyü kapatır ve odağı düğmeye geri verir
    document.addEventListener("keydown", (olay) => {
        if (olay.key === "Escape" && menu.classList.contains("acik")) {
            menuyuAyarla(false);
            menuDugmesi.focus();
        }
    });
}
