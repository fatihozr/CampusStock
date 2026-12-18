<?php

declare(strict_types=1);

/**
 * Sesli Oku denetimi (UI 11.2). sesli-oku.js Türkçe ses bulursa görünür hale getirir.
 * Okunacak öğeler sayfada data-sesli ile işaretlenir.
 */
?>
<div class="sesli-oku" data-sesli-oku hidden>
    <button class="btn btn-outline-primary" type="button" data-sesli-dugme aria-pressed="false">
        <i class="icon icon-volume-up" aria-hidden="true"></i> <span data-dugme-metin>Sesli Oku</span>
    </button>
    <label class="gorsel-gizli" for="sesli-hiz">Okuma hızı</label>
    <select class="form-select no-autocomplete" id="sesli-hiz" data-sesli-hiz>
        <option value="0.75">0,75×</option>
        <option value="1" selected>1×</option>
        <option value="1.25">1,25×</option>
    </select>
</div>
