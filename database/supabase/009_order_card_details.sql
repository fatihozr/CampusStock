-- 009: Demo kart ödemesinde kart sahibi ve kartın son 4 hanesi ödeme kaydına yazılır.
--
-- 008'deki campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean)
-- kaldırılır, yerine aynı adla iki parametresi fazla yeni imza gelir: p_card_holder, p_card_last4.
-- Diğer her şey 008 ile aynıdır (fiyat kilitli stok satırından, ara toplam doğrulaması, kargo kaydı,
-- sepet temizliği tek işlemde).
--
-- Kurallar: demo kartta (online_card_demo) kart sahibi 1-100 karakter ve son 4 hane tam 4 rakam olmalı;
-- teslimde ödemede ikisi de boş (null) olmalı. Tam kart numarası ve güvenlik kodu hiçbir zaman gelmez.
-- odeme.kart_son4 char(4), odeme.kart_sahibi text (tablo değişmez).
-- Yeni parametrelerin varsayılanı null: uygulama kart bilgisini yalnızca kartla ödemede gönderir, böylece
-- kod 009'dan önce yayınlansa da teslimde ödemeli siparişler 008'in fonksiyonuyla çalışır.
begin;

-- Güvenlik: kargo_id otomatik artan değilse kargo kaydı yazılamaz; betik hiçbir şey değiştirmeden durur.
do $$
begin
    if not exists (
        select 1
          from information_schema.columns
         where table_schema = 'public'
           and table_name = 'kargo'
           and column_name = 'kargo_id'
           and (is_identity = 'YES' or column_default is not null)
    ) then
        raise exception 'kargo.kargo_id otomatik artan değil (identity/default yok); 009 uygulanmadı.';
    end if;
    if (
        select count(*)
          from information_schema.columns
         where table_schema = 'public'
           and table_name = 'odeme'
           and column_name in ('kart_sahibi', 'kart_son4')
    ) <> 2 then
        raise exception 'odeme tablosunda kart_sahibi ve kart_son4 kolonları yok; 009 uygulanmadı.';
    end if;
end;
$$;

drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric);
drop function if exists public.campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean);

create or replace function public.campusstock_create_student_order(
    p_kullanici_id uuid,
    p_kirtasiye_id bigint,
    p_items jsonb,
    p_expected_subtotal numeric,
    p_delivery_type text,
    p_shipping_fee numeric,
    p_payment_method text,
    p_clear_cart boolean,
    p_card_holder text default null,
    p_card_last4 text default null
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_siparis_id bigint;
    v_item jsonb;
    v_urun_id bigint;
    v_adet bigint;
    v_fiyat numeric;
    v_ara_toplam numeric := 0;
    v_urun_idleri bigint[] := '{}';
begin
    if p_kullanici_id is null then
        raise exception 'Sipariş için öğrenci kimliği gerekli.';
    end if;
    if p_kirtasiye_id is null or p_kirtasiye_id <= 0 then
        raise exception 'Sipariş için kırtasiye kimliği gerekli.';
    end if;
    if p_items is null or jsonb_typeof(p_items) <> 'array' or jsonb_array_length(p_items) = 0 then
        raise exception 'Siparişte en az bir ürün bulunmalıdır.';
    end if;
    if p_delivery_type is null or p_delivery_type not in ('pickup', 'shipping') then
        raise exception 'Desteklenmeyen teslimat türü.';
    end if;
    if p_shipping_fee is null or p_shipping_fee < 0
        or (p_delivery_type = 'pickup' and p_shipping_fee <> 0) then
        raise exception 'Kargo ücreti geçersiz.';
    end if;
    if p_payment_method is null or p_payment_method not in ('pay_on_delivery', 'online_card_demo') then
        raise exception 'Desteklenmeyen ödeme yöntemi.';
    end if;
    if p_expected_subtotal is null or p_expected_subtotal < 0 then
        raise exception 'Sipariş tutarı geçersiz.';
    end if;
    if p_payment_method = 'online_card_demo' then
        if p_card_holder is null or length(btrim(p_card_holder)) = 0 or length(p_card_holder) > 100 then
            raise exception 'Kart sahibi geçersiz.';
        end if;
        if p_card_last4 is null or p_card_last4 !~ '^[0-9]{4}$' then
            raise exception 'Kartın son 4 hanesi geçersiz.';
        end if;
    elsif p_card_holder is not null or p_card_last4 is not null then
        raise exception 'Kart bilgisi yalnızca kartla ödemede gönderilir.';
    end if;

    insert into public.siparis (kullanici_id, kirtasiye_id, tarih, siparis_durum)
    values (p_kullanici_id, p_kirtasiye_id, now(), 'Hazırlanıyor')
    returning siparis_id into v_siparis_id;

    for v_item in select value from jsonb_array_elements(p_items)
    loop
        v_urun_id := (v_item->>'product_id')::bigint;
        v_adet := (v_item->>'quantity')::bigint;
        if v_urun_id is null or v_urun_id <= 0 or v_adet is null or v_adet <= 0 then
            raise exception 'Sipariş kalemi geçersiz.';
        end if;
        if v_urun_id = any(v_urun_idleri) then
            raise exception 'Aynı ürün siparişte birden fazla kez geçiyor (urun_id=%).', v_urun_id;
        end if;
        v_urun_idleri := v_urun_idleri || v_urun_id;

        -- Fiyat kilit altında stok satırından okunur; stok düşme aynı satırı yeniden kilitler.
        select fiyat
          into v_fiyat
          from public.stok
         where urun_id = v_urun_id
           and kirtasiye_id = p_kirtasiye_id
         for update;
        if not found then
            raise exception 'Ürün için kırtasiye stok kaydı bulunamadı (urun_id=%).', v_urun_id;
        end if;
        if v_fiyat is null or v_fiyat < 0 then
            raise exception 'Ürünün fiyatı tanımsız (urun_id=%).', v_urun_id;
        end if;

        insert into public.siparis_detay (siparis_id, urun_id, kirtasiye_id, adet, birim_fiyat)
        values (v_siparis_id, v_urun_id, p_kirtasiye_id, v_adet, v_fiyat);

        v_ara_toplam := v_ara_toplam + round(v_fiyat * v_adet, 2);

        perform public.campusstock_record_order_stock_movement(
            v_urun_id,
            p_kirtasiye_id,
            -v_adet,
            'Satış',
            'Öğrenci siparişi #' || v_siparis_id,
            v_siparis_id
        );
    end loop;

    if round(v_ara_toplam, 2) is distinct from round(p_expected_subtotal, 2) then
        raise exception 'CS_PRICE_CHANGED: ara toplam %, beklenen %.', v_ara_toplam, p_expected_subtotal;
    end if;

    if p_delivery_type = 'shipping' then
        insert into public.kargo (siparis_id, kargo_ucreti)
        values (v_siparis_id, p_shipping_fee);
    end if;

    insert into public.odeme (siparis_id, odeme_tarihi, odeme_durumu, odeme_yontemi, odeme_tutar, kart_sahibi, kart_son4)
    values (
        v_siparis_id,
        now(),
        case when p_payment_method = 'online_card_demo' then 'Simülasyon' else 'Bekliyor' end,
        case
            when p_payment_method = 'online_card_demo' then 'Kart (Demo)'
            when p_delivery_type = 'shipping' then 'Kapıda Ödeme'
            else 'Gel-Al (Teslimde)'
        end,
        v_ara_toplam + p_shipping_fee,
        btrim(p_card_holder),
        p_card_last4
    );

    if p_clear_cart then
        delete from public.sepet_urun
         where kullanici_id = p_kullanici_id
           and kirtasiye_id = p_kirtasiye_id
           and urun_id = any(v_urun_idleri);
    end if;

    return v_siparis_id;
end;
$$;

revoke all on function public.campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean, text, text)
    from public, anon, authenticated;
grant execute on function public.campusstock_create_student_order(uuid, bigint, jsonb, numeric, text, numeric, text, boolean, text, text)
    to service_role;

commit;
