<?php
/**
 * Ödeme (FR-36 – FR-46, UI 7.6, UI 9.2): teslimat adresi, ödeme yöntemi, kart bilgileri ve
 * sipariş özeti tek ekranda. Kart numarasının yalnızca son 4 hanesi saklanır; CVV saklanmaz.
 * Davranışı odeme.js yönetir.
 */
?>
        <div class="sayfa-baslik">
            <h1>Ödeme</h1>
            <p>Siparişinizi onaylamadan önce adresinizi, ödeme yönteminizi ve tutarı kontrol edin.</p>
        </div>

        <div id="odeme-durum"></div>

        <form class="odeme-duzen" id="odeme-formu" novalidate hidden>
            <div class="odeme-bolumleri">
                <div class="form-ozet" id="form-ozet" role="alert" tabindex="-1" hidden></div>

                <!-- 1. Teslimat adresi -->
                <section class="kart odeme-bolumu" aria-labelledby="teslimat-baslik">
                    <div class="odeme-bolumu__baslik">
                        <h2 id="teslimat-baslik"><span class="adim-no" aria-hidden="true">1</span> Teslimat adresi</h2>
                        <button class="btn btn-link" type="button" id="adres-duzenle" aria-expanded="false" aria-controls="adres-alanlari">Düzenle</button>
                    </div>
                    <address class="adres-ozeti" id="adres-ozeti"></address>

                    <div class="form-izgara" id="adres-alanlari" hidden>
                        <div class="form-alan">
                            <label class="form-label" for="phone">Telefon <span class="zorunlu" aria-hidden="true">*</span></label>
                            <input class="form-control" id="phone" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" required aria-describedby="phone-hata">
                            <p class="alan-hatasi" id="phone-hata" hidden></p>
                        </div>
                        <div class="form-alan">
                            <label class="form-label" for="city">İl <span class="zorunlu" aria-hidden="true">*</span></label>
                            <input class="form-control" id="city" name="city" autocomplete="address-level1" required aria-describedby="city-hata">
                            <p class="alan-hatasi" id="city-hata" hidden></p>
                        </div>
                        <div class="form-alan">
                            <label class="form-label" for="district">İlçe <span class="zorunlu" aria-hidden="true">*</span></label>
                            <input class="form-control" id="district" name="district" autocomplete="address-level2" required aria-describedby="district-hata">
                            <p class="alan-hatasi" id="district-hata" hidden></p>
                        </div>
                        <div class="form-alan">
                            <label class="form-label" for="neighborhood">Mahalle <span class="zorunlu" aria-hidden="true">*</span></label>
                            <input class="form-control" id="neighborhood" name="neighborhood" autocomplete="address-level3" required aria-describedby="neighborhood-hata">
                            <p class="alan-hatasi" id="neighborhood-hata" hidden></p>
                        </div>
                        <div class="form-alan form-alan--genis">
                            <label class="form-label" for="street">Açık adres <span class="zorunlu" aria-hidden="true">*</span></label>
                            <textarea class="form-control" id="street" name="street" rows="2" autocomplete="street-address" required aria-describedby="street-hata"></textarea>
                            <p class="alan-hatasi" id="street-hata" hidden></p>
                        </div>
                        <div class="form-alan">
                            <label class="form-label" for="zipcode">Posta kodu <span class="zorunlu" aria-hidden="true">*</span></label>
                            <input class="form-control" id="zipcode" name="zipcode" inputmode="numeric" autocomplete="postal-code" required aria-describedby="zipcode-hata">
                            <p class="alan-hatasi" id="zipcode-hata" hidden></p>
                        </div>
                        <div class="form-alan form-alan--genis form-check">
                            <input class="form-check-input" type="checkbox" id="profile-kaydet" checked>
                            <label class="form-check-label" for="profile-kaydet">Bu adresi profilime de kaydet</label>
                        </div>
                    </div>
                </section>

                <!-- 2. Ödeme yöntemi ve kart bilgileri -->
                <section class="kart odeme-bolumu" aria-labelledby="odeme-baslik">
                    <h2 id="odeme-baslik"><span class="adim-no" aria-hidden="true">2</span> Ödeme yöntemi</h2>

                    <p class="guven-notu guven-notu--bilgi"><i class="bi bi-info-circle" aria-hidden="true"></i> Bu bir simülasyondur; gerçek ödeme alınmaz.</p>

                    <fieldset class="odeme-yontemleri">
                        <legend class="gorsel-gizli">Ödeme yöntemi</legend>
                        <label class="odeme-yontemi">
                            <input class="form-check-input" type="radio" name="odeme_yontemi" value="Kredi Kartı" checked>
                            <span><i class="bi bi-credit-card" aria-hidden="true"></i> Kredi / Banka Kartı</span>
                        </label>
                        <label class="odeme-yontemi">
                            <input class="form-check-input" type="radio" name="odeme_yontemi" value="Kapıda Ödeme">
                            <span><i class="bi bi-cash-coin" aria-hidden="true"></i> Kapıda Ödeme</span>
                        </label>
                    </fieldset>

                    <div id="kart-alanlari">
                        <p class="guven-notu"><i class="bi bi-lock-fill" aria-hidden="true"></i> Kart numaranız saklanmaz; yalnızca son 4 hanesi kaydedilir. CVV hiçbir yerde tutulmaz.</p>
                        <div class="form-izgara">
                            <div class="form-alan form-alan--genis">
                                <label class="form-label" for="kart_no">Kart numarası <span class="zorunlu" aria-hidden="true">*</span></label>
                                <input class="form-control kart-no" id="kart_no" name="kart_no" inputmode="numeric" autocomplete="cc-number" placeholder="0000 0000 0000 0000" required aria-describedby="kart_no-ipucu kart_no-hata">
                                <p class="alan-ipucu" id="kart_no-ipucu">Deneme kartları: 4242 4242 4242 4242 onaylanır; 0000 ile biten kartlar (ör. 4242 4242 0000 0000) reddedilir.</p>
                                <p class="alan-hatasi" id="kart_no-hata" hidden></p>
                            </div>
                            <div class="form-alan form-alan--genis">
                                <label class="form-label" for="kart_sahip">Kart üzerindeki ad <span class="zorunlu" aria-hidden="true">*</span></label>
                                <input class="form-control" id="kart_sahip" name="kart_sahip" autocomplete="cc-name" required aria-describedby="kart_sahip-hata">
                                <p class="alan-hatasi" id="kart_sahip-hata" hidden></p>
                            </div>
                            <div class="form-alan">
                                <label class="form-label" for="kart_skt">Son kullanma (AA/YY) <span class="zorunlu" aria-hidden="true">*</span></label>
                                <input class="form-control" id="kart_skt" name="kart_skt" inputmode="numeric" autocomplete="cc-exp" placeholder="AA/YY" required aria-describedby="kart_skt-hata">
                                <p class="alan-hatasi" id="kart_skt-hata" hidden></p>
                            </div>
                            <div class="form-alan">
                                <label class="form-label" for="kart_cvv">CVV <span class="zorunlu" aria-hidden="true">*</span></label>
                                <input class="form-control" id="kart_cvv" name="kart_cvv" type="password" inputmode="numeric" autocomplete="cc-csc" required aria-describedby="kart_cvv-ipucu kart_cvv-hata">
                                <p class="alan-ipucu" id="kart_cvv-ipucu">Kartın arkasındaki 3 hane</p>
                                <p class="alan-hatasi" id="kart_cvv-hata" hidden></p>
                            </div>
                        </div>
                    </div>
                    <p class="guven-notu" id="kapida-notu" hidden><i class="bi bi-truck" aria-hidden="true"></i> Ödemeyi sipariş teslim edilirken nakit veya kartla yaparsınız.</p>
                </section>
            </div>

            <!-- 3. Sipariş özeti -->
            <aside class="kart siparis-ozeti" aria-labelledby="ozet-baslik">
                <h2 id="ozet-baslik"><span class="adim-no" aria-hidden="true">3</span> Sipariş özeti</h2>
                <p class="ozet-kirtasiye" id="ozet-kirtasiye"></p>
                <ul class="ozet-kalemleri" id="ozet-kalemleri"></ul>
                <dl class="ozet-satirlari">
                    <div><dt>Ara toplam</dt><dd id="ozet-ara-toplam"></dd></div>
                    <div><dt>Kargo</dt><dd id="ozet-kargo"></dd></div>
                    <div class="ozet-satirlari__toplam"><dt>Ödenecek tutar</dt><dd id="ozet-toplam"></dd></div>
                </dl>
                <button class="btn btn-primary btn-lg w-100" type="submit" id="siparisi-onayla">
                    <i class="bi bi-shield-check" aria-hidden="true"></i> <span data-dugme-metin>Siparişi Onayla</span>
                </button>
                <a class="btn btn-link w-100" href="<?= e(base_url('sepet')) ?>">Sepete dön</a>
            </aside>
        </form>
