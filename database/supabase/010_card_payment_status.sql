-- 010: Demo kart ödemesinin durumu odeme_durumu_check'e uyar hale getirilir.
--
-- 003, 008 ve 009 demo kartta odeme_durumu = 'Simülasyon' yazıyordu. odeme_durumu_check yalnızca
-- 'Bekliyor', 'Ödendi', 'Başarısız', 'İade edildi' değerlerine izin verdiği için demo kartlı her
-- sipariş kısıt hatasıyla geri alınıyordu (Supabase'de hiç kartlı sipariş yazılamadı).
-- Demo akışta kart ödemesi anında tamamlanmış sayılır: durum 'Ödendi'. Teslimde ödeme 'Bekliyor' kalır.
--
-- Fonksiyonun imzası ve geri kalanı 009 ile aynıdır; yalnızca bu değer değişir.
begin;

-- Güvenlik: kısıt 'Ödendi'ye izin vermiyorsa betik hiçbir şey değiştirmeden durur.
do $$
begin
    if not exists (
        select 1
          from pg_constraint
         where conrelid = 'public.odeme'::regclass
           and conname = 'odeme_durumu_check'
           and pg_get_constraintdef(oid) like '%''Ödendi''%'
    ) then
        raise exception 'odeme_durumu_check ''Ödendi'' değerine izin vermiyor; 010 uygulanmadı.';
    end if;
    if not exists (
        select 1
          from pg_proc p
          join pg_namespace n on n.oid = p.pronamespace
         where n.nspname = 'public'
           and p.oid::regprocedure::text = 'campusstock_create_student_order(uuid,bigint,jsonb,numeric,text,numeric,text,boolean,text,text)'
    ) then
        raise exception '009 uygulanmamış (10 parametreli fonksiyon yok); önce 009 çalıştırılır. 010 uygulanmadı.';
    end if;
end;
$$;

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
