/**
 * Mağazanın her sayfasında çalışan davranışlar:
 * mobil menü, sepet rozeti, seçili kırtasiye şeridi ve önceki sayfadan taşınan bildirim.
 * JS çalışmazsa menü açık kalır (aşamalı geliştirme).
 */

import { bekleyenMesajiGoster } from "../ui.js";
import { kirtasiye, sepetAdedi } from "./veri.js";

document.documentElement.classList.add("js");

/* ---------- Mobil menü ---------- */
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

/* ---------- Sepet rozeti ---------- */

/**
 * Üst menüdeki sepet rozetini günceller. aria-label ekran okuyucuya "Sepet, 3 ürün" der;
 * animasyon yalnızca ekleme sonrası istenir (UI 9.1).
 */
function sepetRozetiniGuncelle({ animasyon = false } = {}) {
    const rozet = document.querySelector("[data-sepet-rozeti]");
    if (!rozet) {
        return;
    }
    const adet = sepetAdedi();
    rozet.textContent = adet > 99 ? "99+" : String(adet);
    rozet.hidden = adet === 0;
    rozet.closest("a")?.setAttribute("aria-label", adet > 0 ? `Sepetim, ${adet} ürün` : "Sepetim, boş");
    if (animasyon) {
        rozet.classList.remove("sepet-rozeti--atla");
        void rozet.offsetWidth; // animasyonu yeniden başlat
        rozet.classList.add("sepet-rozeti--atla");
    }
}

/* ---------- Seçili kırtasiye şeridi ---------- */
async function seridiDoldur() {
    const serit = document.querySelector("[data-kirtasiye-seridi]");
    const id = document.body.dataset.kirtasiyeId;
    if (!serit || !id) {
        return;
    }
    try {
        const k = await kirtasiye(id);
        serit.querySelector("[data-kirtasiye-adi]").textContent = k.ad;
        serit.hidden = false;
    } catch {
        // Kırtasiye bulunamazsa sayfanın kendisi hata durumunu gösterir; şerit gizli kalır
    }
}

// Sepet her değiştiğinde rozet güncellenir; ekleme sonrası kısa büyüme animasyonu yapılır
window.addEventListener("sepet-degisti", () => sepetRozetiniGuncelle());
window.addEventListener("sepet-rozet-atla", () => sepetRozetiniGuncelle({ animasyon: true }));

sepetRozetiniGuncelle();
seridiDoldur();
bekleyenMesajiGoster();
