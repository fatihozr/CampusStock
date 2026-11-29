begin;

drop trigger if exists stok_hareket_alt_tip_zorunlu on public.stok_hareket;

create constraint trigger stok_hareket_alt_tip_zorunlu
after insert on public.stok_hareket
deferrable initially deferred
for each row
execute function public.stok_hareket_alt_tip_kontrol();

create or replace function public.campusstock_record_order_stock_movement(
    p_urun_id bigint,
    p_kirtasiye_id bigint,
    p_miktar bigint,
    p_hareket_tipi text,
    p_aciklama text,
    p_siparis_id bigint
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_mevcut_miktar bigint;
    v_hareket_id bigint;
begin
    if p_urun_id is null or p_urun_id <= 0 or p_kirtasiye_id is null or p_kirtasiye_id <= 0 then
        raise exception 'Ürün ve kırtasiye kimliği geçerli olmalıdır.';
    end if;
    if p_miktar is null or p_miktar = 0 then
        raise exception 'Stok hareketi miktarı sıfır olamaz.';
    end if;
    if p_siparis_id is null or p_siparis_id <= 0 then
        raise exception 'Sipariş stok hareketi için geçerli sipariş kimliği gerekli.';
    end if;

    perform 1
      from public.siparis
     where siparis_id = p_siparis_id
       and kirtasiye_id = p_kirtasiye_id
     for update;
    if not found then
        raise exception 'Stok hareketi için sipariş veya kırtasiye bulunamadı.';
    end if;

    select mevcut_miktar
      into v_mevcut_miktar
      from public.stok
     where urun_id = p_urun_id
       and kirtasiye_id = p_kirtasiye_id
     for update;
    if not found then
        raise exception 'Ürün için kırtasiye stok kaydı bulunamadı (urun_id=%).', p_urun_id;
    end if;
    if v_mevcut_miktar + p_miktar < 0 then
        raise exception 'Yetersiz stok (urun_id=%, mevcut=%, degisim=%).',
            p_urun_id, v_mevcut_miktar, p_miktar;
    end if;

    insert into public.stok_hareket (
        urun_id, kirtasiye_id, tarih, miktar, hareket_tipi, aciklama
    )
    values (
        p_urun_id, p_kirtasiye_id, now(), p_miktar, p_hareket_tipi, p_aciklama
    )
    returning hareket_id into v_hareket_id;

    insert into public.siparis_hareket (
        urun_id, kirtasiye_id, hareket_id, hareket_tipi, siparis_id
    )
    values (
        p_urun_id, p_kirtasiye_id, v_hareket_id, p_hareket_tipi, p_siparis_id
    );

    return v_hareket_id;
end;
$$;

create or replace function public.campusstock_record_admin_stock_movement(
    p_urun_id bigint,
    p_kirtasiye_id bigint,
    p_miktar bigint,
    p_hareket_tipi text,
    p_aciklama text,
    p_yonetici_id uuid
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_mevcut_miktar bigint;
    v_hareket_id bigint;
begin
    if p_urun_id is null or p_urun_id <= 0 or p_kirtasiye_id is null or p_kirtasiye_id <= 0 then
        raise exception 'Ürün ve kırtasiye kimliği geçerli olmalıdır.';
    end if;
    if p_miktar is null or p_miktar = 0 then
        raise exception 'Stok hareketi miktarı sıfır olamaz.';
    end if;
    if p_yonetici_id is null then
        raise exception 'Yönetici stok hareketi için yönetici kimliği gerekli.';
    end if;

    select mevcut_miktar
      into v_mevcut_miktar
      from public.stok
     where urun_id = p_urun_id
       and kirtasiye_id = p_kirtasiye_id
     for update;
    if not found then
        raise exception 'Ürün için kırtasiye stok kaydı bulunamadı (urun_id=%).', p_urun_id;
    end if;
    if v_mevcut_miktar + p_miktar < 0 then
        raise exception 'Yetersiz stok (urun_id=%, mevcut=%, degisim=%).',
            p_urun_id, v_mevcut_miktar, p_miktar;
    end if;

    insert into public.stok_hareket (
        urun_id, kirtasiye_id, tarih, miktar, hareket_tipi, aciklama
    )
    values (
        p_urun_id, p_kirtasiye_id, now(), p_miktar, p_hareket_tipi, p_aciklama
    )
    returning hareket_id into v_hareket_id;

    insert into public.admin_hareket (
        urun_id, kirtasiye_id, hareket_id, hareket_tipi, yonetici_id
    )
    values (
        p_urun_id, p_kirtasiye_id, v_hareket_id, p_hareket_tipi, p_yonetici_id
    );

    return v_hareket_id;
end;
$$;

create or replace function public.campusstock_create_student_order(
    p_kullanici_id uuid,
    p_kirtasiye_id bigint,
    p_items jsonb,
    p_payment_method text,
    p_final_amount numeric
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
    v_birim_fiyat numeric;
begin
    if p_kullanici_id is null then
        raise exception 'Sipariş için öğrenci kimliği gerekli.';
    end if;
    if p_kirtasiye_id is null or p_kirtasiye_id <= 0 then
        raise exception 'Sipariş için kırtasiye kimliği gerekli.';
    end if;
    if p_items is null or jsonb_typeof(p_items) <> 'array' then
        raise exception 'Sipariş kalemleri geçersiz.';
    end if;
    if jsonb_array_length(p_items) = 0 then
        raise exception 'Siparişte en az bir ürün bulunmalıdır.';
    end if;
    if p_payment_method is null or p_payment_method not in ('cash_pickup', 'online_card_demo') then
        raise exception 'Desteklenmeyen ödeme yöntemi.';
    end if;
    if p_final_amount is null or p_final_amount < 0 then
        raise exception 'Sipariş tutarı geçersiz.';
    end if;

    insert into public.siparis (
        kullanici_id, kirtasiye_id, tarih, siparis_durum
    )
    values (
        p_kullanici_id, p_kirtasiye_id, now(), 'Hazırlanıyor'
    )
    returning siparis_id into v_siparis_id;

    for v_item in select value from jsonb_array_elements(p_items)
    loop
        v_urun_id := (v_item->>'product_id')::bigint;
        v_adet := (v_item->>'quantity')::bigint;
        v_birim_fiyat := (v_item->>'unit_price')::numeric;

        if v_urun_id is null or v_urun_id <= 0 or v_adet is null or v_adet <= 0
            or v_birim_fiyat is null or v_birim_fiyat < 0 then
            raise exception 'Sipariş kalemi geçersiz.';
        end if;

        insert into public.siparis_detay (
            siparis_id, urun_id, kirtasiye_id, adet, birim_fiyat
        )
        values (
            v_siparis_id, v_urun_id, p_kirtasiye_id, v_adet, v_birim_fiyat
        );

        perform public.campusstock_record_order_stock_movement(
            v_urun_id,
            p_kirtasiye_id,
            -v_adet,
            'Satış',
            'Öğrenci siparişi #' || v_siparis_id,
            v_siparis_id
        );
    end loop;

    insert into public.odeme (
        siparis_id, odeme_tarihi, odeme_durumu, odeme_yontemi, odeme_tutar
    )
    values (
        v_siparis_id,
        now(),
        case when p_payment_method = 'online_card_demo' then 'Simülasyon' else 'Bekliyor' end,
        case when p_payment_method = 'online_card_demo' then 'Kart (Demo)' else 'Gel-Al (Teslimde)' end,
        p_final_amount
    );

    return v_siparis_id;
end;
$$;

revoke all on function public.campusstock_record_order_stock_movement(bigint, bigint, bigint, text, text, bigint)
    from public, anon, authenticated;
revoke all on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    from public, anon, authenticated;
revoke all on function public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)
    from public, anon, authenticated;

grant execute on function public.campusstock_record_order_stock_movement(bigint, bigint, bigint, text, text, bigint)
    to service_role;
grant execute on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    to service_role;
grant execute on function public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)
    to service_role;

commit;
