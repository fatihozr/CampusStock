/**
 * İstemci tarafı form doğrulaması.
 *
 * Kurallar ve mesajlar sunucudaki App\Helpers\Validator ile aynıdır; böylece kullanıcı aynı
 * metni hem tarayıcıda hem sunucu yanıtında görür. Asıl kontrol sunucudadır; bu dosya yalnızca
 * kullanıcıya erken geri bildirim verir.
 *
 * Erişilebilirlik (UI 8, WCAG 3.3.1):
 * - Hata metni alanın altındaki #<ad>-hata öğesine yazılır; alan buna aria-describedby ile bağlıdır.
 * - Geçersiz alan aria-invalid="true" alır; renk yanında metin ve simge de vardır.
 * - Gönderimde formun üstünde role="alert" özet çıkar ve odak ilk hatalı alana gider.
 */

const KURALLAR = {
    required: () => null, // boşluk kontrolü aşağıda ayrıca yapılır
    email: (d) => (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d) ? null : "Geçerli bir e-posta adresi girin."),
    min: (d, p, etiket) => ([...d].length >= Number(p) ? null : `${etiket} en az ${p} karakter olmalıdır.`),
    max: (d, p, etiket) => ([...d].length <= Number(p) ? null : `${etiket} en fazla ${p} karakter olabilir.`),
    password: (d) => (/\p{L}/u.test(d) && /\d/.test(d) ? null : "Parola en az bir harf ve bir rakam içermelidir."),
    phone: (d) => (telefonNormalize(d) !== null ? null : "Telefon numarası 05XX XXX XX XX biçiminde olmalıdır."),
    zipcode: (d) => (/^\d{5}$/.test(d) ? null : "Posta kodu 5 haneli olmalıdır."),
    int: (d, _p, etiket) => (/^[1-9]\d{0,9}$/.test(d) ? null : `Geçerli bir ${etiket.toLocaleLowerCase("tr-TR")} seçin.`),
    price: (d, _p, etiket) => (/^\d{1,6}([.,]\d{1,2})?$/.test(d) ? null : `${etiket} 0 veya pozitif bir tutar olmalıdır (ör. 12,50).`),
    count: (d, _p, etiket) => (/^\d{1,6}$/.test(d) ? null : `${etiket} 0 veya pozitif bir tam sayı olmalıdır.`),
    taxno: (d, _p, etiket) => (/^\d{10,11}$/.test(d) ? null : `${etiket} 10 veya 11 haneli olmalıdır.`),
    time: (d, _p, etiket) => (/^([01]\d|2[0-3]):[0-5]\d$/.test(d) ? null : `${etiket} SS:DD biçiminde olmalıdır (ör. 08:30).`),
    same: (d, p, _etiket, form) => (form.elements[p]?.value === d ? null : "Parolalar eşleşmiyor."),
    // Ödeme formu (FR-44): mesajlar suçlamaz, ne yapılacağını söyler (UI 9.2)
    kartno: (d) => kartNoHatasi(d),
    skt: (d) => (sktGecerli(d) ? null : "Son kullanma tarihini AA/YY biçiminde ve geçmemiş olarak yazın."),
    cvv: (d) => (/^\d{3}$/.test(d) ? null : "CVV kartın arkasındaki 3 hanedir."),
};

/** Kart numarası mesajı: önce uzunluk, sonra Luhn; geçerliyse null */
export function kartNoHatasi(no) {
    const rakamlar = String(no).replace(/\D+/g, "");
    if (rakamlar.length !== 16) {
        return "Kart numarası 16 haneli olmalıdır.";
    }
    return luhnGecerli(rakamlar) ? null : "Kart numarasını kontrol edin; rakamlardan biri hatalı görünüyor.";
}

/** 16 haneli kart numarası için Luhn denetimi */
export function luhnGecerli(no) {
    const rakamlar = String(no).replace(/\D+/g, "");
    if (rakamlar.length !== 16) {
        return false;
    }
    let toplam = 0;
    for (let i = 0; i < 16; i++) {
        let d = Number(rakamlar[15 - i]);
        if (i % 2 === 1) {
            d *= 2;
            if (d > 9) d -= 9;
        }
        toplam += d;
    }
    return toplam % 10 === 0;
}

/** "AA/YY" biçiminde ve bu aydan önce olmayan son kullanma tarihi */
export function sktGecerli(skt) {
    const m = /^(\d{2})\/(\d{2})$/.exec(String(skt).trim());
    if (!m) {
        return false;
    }
    const ay = Number(m[1]);
    const yil = 2000 + Number(m[2]);
    if (ay < 1 || ay > 12) {
        return false;
    }
    const simdi = new Date();
    return yil > simdi.getFullYear() || (yil === simdi.getFullYear() && ay >= simdi.getMonth() + 1);
}

/** Sunucudaki Validator::normalizePhone ile aynı: 05XXXXXXXXX ya da null */
export function telefonNormalize(deger) {
    let rakam = String(deger).replace(/\D+/g, "");
    if (rakam.length === 12 && rakam.startsWith("90")) {
        rakam = "0" + rakam.slice(2);
    } else if (rakam.length === 10 && rakam.startsWith("5")) {
        rakam = "0" + rakam;
    }
    return /^05\d{9}$/.test(rakam) ? rakam : null;
}

/** Yazarken "05XX XXX XX XX" biçimine sokar; "+90 5…" ve "5…" ile başlayana 0 eklenir; en fazla 11 rakam */
export function telefonBicimle(deger) {
    let r = String(deger).replace(/\D+/g, "");
    if (r.startsWith("90") && r.length > 2) {
        r = "0" + r.slice(2);
    } else if (r.startsWith("5")) {
        r = "0" + r;
    }
    r = r.slice(0, 11);
    return [r.slice(0, 4), r.slice(4, 7), r.slice(7, 9), r.slice(9, 11)].filter(Boolean).join(" ");
}

/**
 * @param {HTMLFormElement} form
 * @param {Record<string, {kurallar: string, etiket: string}>} tanimlar alan adı => kurallar
 * @param {HTMLElement} ozet role="alert" özet kutusu
 */
export function formDogrulayici(form, tanimlar, ozet) {
    const dokunulan = new Set();

    function alanHatasi(ad) {
        const tanim = tanimlar[ad];
        const alan = form.elements[ad];
        if (!tanim || !alan) {
            return null;
        }
        const kurallar = tanim.kurallar.split("|");
        // Parola ve parola tekrarı (same:) kırpılmaz; sunucudaki Validator ile aynı
        const hamKalsin = kurallar.includes("password") || kurallar.some((k) => k.startsWith("same:"));
        // Onay kutusunun değeri işaretliyse "1", değilse boştur (required: "... zorunludur")
        const deger = alan.type === "checkbox"
            ? (alan.checked ? "1" : "")
            : (hamKalsin ? alan.value : alan.value.trim());

        if (deger === "") {
            return kurallar.includes("required") ? `${tanim.etiket} zorunludur.` : null;
        }
        for (const kural of kurallar) {
            const [isim, parametre] = kural.split(":");
            const mesaj = KURALLAR[isim]?.(deger, parametre, tanim.etiket, form) ?? null;
            if (mesaj !== null) {
                return mesaj;
            }
        }
        return null;
    }

    function alaniIsaretle(ad, mesaj) {
        const alan = form.elements[ad];
        const hata = document.getElementById(`${ad}-hata`);
        if (!alan) {
            return;
        }
        if (mesaj) {
            alan.classList.add("is-invalid");
            alan.classList.remove("is-valid");
            alan.setAttribute("aria-invalid", "true");
            if (hata) {
                hata.textContent = mesaj;
                hata.hidden = false;
            }
        } else {
            alan.classList.remove("is-invalid");
            alan.removeAttribute("aria-invalid");
            // Doldurulmuş ve geçerli alanda yeşil onay (UI 9.1)
            alan.classList.toggle("is-valid", alan.type === "checkbox" ? alan.checked : alan.value.trim() !== "");
            if (hata) {
                hata.textContent = "";
                hata.hidden = true;
            }
        }
    }

    function ozetiGoster(hatalar, genelMesaj = null) {
        const adlar = Object.keys(hatalar);
        ozet.replaceChildren();
        if (adlar.length === 0 && !genelMesaj) {
            ozet.hidden = true;
            return;
        }
        const baslik = document.createElement("p");
        baslik.textContent = genelMesaj ?? `${adlar.length} alanı düzeltmeniz gerekiyor.`;
        ozet.append(baslik);

        if (adlar.length > 0) {
            const liste = document.createElement("ul");
            for (const ad of adlar) {
                const li = document.createElement("li");
                const a = document.createElement("a");
                a.href = `#${ad}`;
                // "Parola: Parola zorunludur." tekrarı olmasın; etiket mesajda yoksa başa eklenir
                const etiket = tanimlar[ad]?.etiket ?? ad;
                a.textContent = hatalar[ad].includes(etiket) ? hatalar[ad] : `${etiket}: ${hatalar[ad]}`;
                a.addEventListener("click", (olay) => {
                    olay.preventDefault();
                    form.elements[ad]?.focus();
                });
                li.append(a);
                liste.append(li);
            }
            ozet.append(liste);
        }
        ozet.hidden = false;
    }

    // Alandan çıkınca denetle; hatalı alanı yazarken yeniden denetle ki hata düzelince hemen kalksın
    for (const ad of Object.keys(tanimlar)) {
        const alan = form.elements[ad];
        if (!alan) {
            continue;
        }
        alan.addEventListener("input", () => {
            dokunulan.add(ad);
            if (alan.getAttribute("aria-invalid") === "true") {
                alaniIsaretle(ad, alanHatasi(ad));
            }
        });
        alan.addEventListener("change", () => dokunulan.add(ad));
        alan.addEventListener("blur", () => {
            if (dokunulan.has(ad)) {
                alaniIsaretle(ad, alanHatasi(ad));
            }
        });
    }

    return {
        /**
         * Alanları denetler; hatalı alan varsa gösterir, özeti yazar ve odağı ilk hatalı alana verir.
         * @param {string[]} [adlar] yalnızca bu alanlar (ör. ödeme yöntemi kapıda ödemeyse kart alanları atlanır)
         */
        dogrula(adlar = Object.keys(tanimlar)) {
            const hatalar = {};
            for (const ad of adlar) {
                const mesaj = alanHatasi(ad);
                alaniIsaretle(ad, mesaj);
                if (mesaj) {
                    hatalar[ad] = mesaj;
                }
            }
            this.hatalariGoster(hatalar);
            return Object.keys(hatalar).length === 0;
        },

        /** Sunucudan gelen alan hatalarını (422, 409) aynı biçimde gösterir. */
        hatalariGoster(hatalar, genelMesaj = null) {
            const adlar = Object.keys(hatalar).filter((ad) => form.elements[ad]);
            const gosterilen = {};
            for (const ad of adlar) {
                alaniIsaretle(ad, hatalar[ad]);
                gosterilen[ad] = hatalar[ad];
            }
            ozetiGoster(gosterilen, adlar.length === 0 ? genelMesaj : null);
            if (adlar.length > 0) {
                form.elements[adlar[0]].focus();
            } else if (genelMesaj) {
                ozet.focus();
            }
        },

        /** Alana bağlı olmayan bir hata (bağlantı, 403, 500): yalnızca özette gösterilir. */
        genelHata(mesaj) {
            ozetiGoster({}, mesaj);
            ozet.focus();
        },
    };
}
