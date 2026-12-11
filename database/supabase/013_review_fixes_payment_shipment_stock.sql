-- 013: 6c kod incelemesi düzeltmeleri (yalnızca fonksiyonlar; tablo ve mevcut veri değişmez).
--
-- 1. campusstock_update_order_status (012'nin yerine): sipariş durumu ödeme kaydına da yansır.
--      Teslim edildi + ödeme 'Bekliyor' (teslimde ödeme)  -> 'Ödendi'
--      İptal edildi  + ödeme 'Ödendi'   (demo kart)       -> 'İade edildi'
--    Kargo durumu eşlemesi 012 ile aynıdır.
-- 2. campusstock_create_student_order (010'un yerine): yeni kargo kaydı kargo_durumu = 'Hazırlanıyor'
--    ile başlar (siparişin başlangıç durumuyla aynı). İmza ve diğer her şey 010 ile aynıdır.
-- 3. stok_miktar_yalniz_hareketle (011'in yerine): işaret yalnızca stok_hareket trigger'ı içinde
--    geçerlidir (pg_trigger_depth() > 1). SQL Editor'da işareti elle açıp doğrudan UPDATE yapmak da reddedilir.
--
-- Mevcut kayıtlara dokunulmaz (#14 dahil). Betik tekrar çalıştırılabilir.
begin;

-- Güvenlik: beklenen fonksiyonlar, trigger ve kısıtlar yoksa betik hiçbir şey değiştirmeden durur.
do $$
begin
    if not exists (select 1 from pg_proc p join pg_namespace n on n.oid = p.pronamespace
                    where n.nspname = 'public'
                      and p.oid::regprocedure::text = 'campusstock_create_student_order(uuid,bigint,jsonb,numeric,text,numeric,text,boolean,text,text)') then
        raise exception '009/010 uygulanmamış (10 parametreli sipariş fonksiyonu yok); 013 uygulanmadı.';
    end if;
    if not exists (select 1 from pg_trigger
                    where tgrelid = 'public.stok'::regclass and tgname = 'stok_miktar_yalniz_hareketle_trg' and not tgisinternal) then
        raise exception '011 uygulanmamış (stok_miktar_yalniz_hareketle_trg yok); 013 uygulanmadı.';
    end if;
    if not exists (select 1 from pg_constraint
                    where conrelid = 'public.odeme'::regclass and conname = 'odeme_durumu_check'
                      and pg_get_constraintdef(oid) like '%''Ödendi''%'
                      and pg_get_constraintdef(oid) like '%''İade edildi''%') then
        raise exception 'odeme_durumu_check ''Ödendi'' ve ''İade edildi'' değerlerini içermiyor; 013 uygulanmadı.';
    end if;
    if not exists (select 1 from pg_constraint
                    where conrelid = 'public.kargo'::regclass and conname = 'kargo_durumu_check'
                      and pg_get_constraintdef(oid) like '%''Hazırlanıyor''%') then
        raise exception 'kargo_durumu_check ''Hazırlanıyor'' değerini içermiyor; 013 uygulanmadı.';
    end if;
end;
$$;

-- 3. Doğrudan miktar değişikliğini reddeden koruma: işaret yalnızca trigger içinden gelen güncellemede geçerli.
create or replace function public.stok_miktar_yalniz_hareketle()
returns trigger
language plpgsql
set search_path to ''
as $function$
begin
  if (new.mevcut_miktar is distinct from old.mevcut_miktar
      or new.urun_id is distinct from old.urun_id
      or new.kirtasiye_id is distinct from old.kirtasiye_id)
     and not (coalesce(current_setting('campusstock.stok_hareketten', true), '') = 'on'
              and pg_trigger_depth() > 1) then
    raise exception 'Stok miktarı doğrudan değiştirilemez (urun_id=%, kirtasiye_id=%). Stok girişi/çıkışı için stok_hareket kaydı ekleyin (panelde Stok Girişi / Stok Çıkışı).',
      old.urun_id, old.kirtasiye_id
      using errcode = 'check_violation';
  end if;
  return new;
end
$function$;

revoke all on function public.stok_miktar_yalniz_hareketle() from public, anon, authenticated;

-- 1. Sipariş durumu: kargo (012) ve ödeme kaydı aynı işlemde.
create or replace function public.campusstock_update_order_status(p_siparis_id bigint, p_yeni_durum text, p_yonetici_id uuid)
returns text
language plpgsql
security definer
set search_path to ''
as $function$
declare
    v_durum text;
    v_kirtasiye_id bigint;
    v_izinli boolean;
    v_satir record;
    v_kargolu boolean;
begin
    if p_siparis_id is null or p_siparis_id <= 0 then
        raise exception 'Geçerli bir sipariş kimliği gerekli.';
    end if;

    select siparis_durum, kirtasiye_id
      into v_durum, v_kirtasiye_id
      from public.siparis
     where siparis_id = p_siparis_id
       for update;
    if not found then
        raise exception 'Sipariş bulunamadı.';
    end if;

    perform public.campusstock_assert_kadmin_store(p_yonetici_id, v_kirtasiye_id);

    v_izinli := case v_durum
        when 'Beklemede'       then p_yeni_durum in ('Onaylandı', 'İptal edildi')
        when 'Onaylandı'       then p_yeni_durum in ('Hazırlanıyor', 'İptal edildi')
        when 'Hazırlanıyor'    then p_yeni_durum in ('Kargoya verildi', 'Teslim edildi', 'İptal edildi')
        when 'Kargoya verildi' then p_yeni_durum = 'Teslim edildi'
        else false
    end;
    if not coalesce(v_izinli, false) then
        raise exception 'Sipariş durumu "%" iken "%" yapılamaz.', v_durum, p_yeni_durum;
    end if;

    -- Kargo kaydı yalnızca kargolu siparişte vardır (Gel-Al'da yok).
    select exists (select 1 from public.kargo where siparis_id = p_siparis_id)
      into v_kargolu;
    if p_yeni_durum = 'Kargoya verildi' and not v_kargolu then
        raise exception 'Gel-Al siparişi kargoya verilemez.';
    end if;

    if p_yeni_durum = 'İptal edildi' then
        for v_satir in
            select urun_id, adet
              from public.siparis_detay
             where siparis_id = p_siparis_id
        loop
            perform public.campusstock_record_order_stock_movement(
                v_satir.urun_id,
                v_kirtasiye_id,
                v_satir.adet,
                'İptal',
                'Sipariş iptali #' || p_siparis_id,
                p_siparis_id
            );
        end loop;
    end if;

    update public.siparis
       set siparis_durum = p_yeni_durum
     where siparis_id = p_siparis_id;

    if v_kargolu and p_yeni_durum in ('Kargoya verildi', 'Teslim edildi', 'İptal edildi') then
        update public.kargo
           set kargo_durumu = case p_yeni_durum
                   when 'Kargoya verildi' then 'Kargoya verildi'
                   when 'Teslim edildi'   then 'Teslim edildi'
                   when 'İptal edildi'    then 'Teslim edilemedi'
               end
         where siparis_id = p_siparis_id;
    end if;

    -- Ödeme: teslimde ödenen sipariş teslim edilince tahsil edilmiş olur; ödenmiş sipariş iptal edilince iade.
    -- Diğer durumlarda ödeme kaydı değişmez (iptal edilen teslimde ödemeli sipariş 'Bekliyor' kalır).
    if p_yeni_durum = 'Teslim edildi' then
        update public.odeme
           set odeme_durumu = 'Ödendi'
         where siparis_id = p_siparis_id
           and odeme_durumu = 'Bekliyor';
    elsif p_yeni_durum = 'İptal edildi' then
        update public.odeme
           set odeme_durumu = 'İade edildi'
         where siparis_id = p_siparis_id
           and odeme_durumu = 'Ödendi';
    end if;

    return v_durum;
end;
$function$;

revoke all on function public.campusstock_update_order_status(bigint, text, uuid) from public, anon, authenticated;
grant execute on function public.campusstock_update_order_status(bigint, text, uuid) to service_role;

-- 2. Sipariş oluşturma: kargo kaydı 'Hazırlanıyor' ile başlar.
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
        insert into public.kargo (siparis_id, kargo_ucreti, kargo_durumu)
        values (v_siparis_id, p_shipping_fee, 'Hazırlanıyor');
    end if;

    insert into public.odeme (siparis_id, odeme_tarihi, odeme_durumu, odeme_yontemi, odeme_tutar, kart_sahibi, kart_son4)
    values (
        v_siparis_id,
        now(),
        case when p_payment_method = 'online_card_demo' then 'Ödendi' else 'Bekliyor' end,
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
