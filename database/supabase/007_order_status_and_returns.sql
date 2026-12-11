-- 007: Sipariş durum geçişleri ve sipariş bazlı iade akışı (Aşama 4)
--
-- CHECK kuralları: siparis_durum_check, iade_durumu_check, stok_hareket_tipi_check ve
-- siparis_hareket_tipi_check veritabanında zaten var. Mevcut veriler bu kurallara uyuyor
-- (tüm siparişler 'Hazırlanıyor', iade tablosu boş). Bu yüzden düzeltme UPDATE'i veya
-- yeni CHECK kuralı eklenmez; betik yalnızca fonksiyon tanımlar, tablo ve kolon değiştirmez.
--
-- Stok miktarı campusstock_record_order_stock_movement (003) ile yazılan stok hareketi
-- üzerinden değişir. İade onayında stoğun gerçekten arttığı ayrıca doğrulanır; artmazsa
-- işlem tamamen geri alınır.
--
-- p_yonetici_id: KAdmin için dolu gelir ve kadmin tablosundaki atama kontrol edilir.
-- Genel Admin için null gelir; rol kontrolü PHP tarafında (ReturnService/OrderStatusService)
-- yapılır. Fonksiyonları yalnızca service_role çalıştırabilir.

begin;

-- KAdmin'in siparişin kırtasiyesine atanmış olduğunu doğrular.
create or replace function public.campusstock_assert_kadmin_store(
    p_yonetici_id uuid,
    p_kirtasiye_id bigint
)
returns void
language plpgsql
security definer
set search_path = ''
as $$
begin
    if p_yonetici_id is null then
        return;
    end if;
    perform 1
      from public.kadmin
     where yonetici_id = p_yonetici_id
       and kirtasiye_id = p_kirtasiye_id;
    if not found then
        raise exception 'Bu kırtasiyenin siparişlerini yönetme yetkiniz yok.';
    end if;
end;
$$;

-- Sipariş durumunu izinli geçişlere göre değiştirir. İptalde stok geri eklenir.
-- Geçişler:
--   Beklemede       -> Onaylandı, İptal edildi
--   Onaylandı       -> Hazırlanıyor, İptal edildi
--   Hazırlanıyor    -> Kargoya verildi, Teslim edildi, İptal edildi
--   Kargoya verildi -> Teslim edildi
--   Teslim edildi, İptal edildi -> (son durum)
create or replace function public.campusstock_update_order_status(
    p_siparis_id bigint,
    p_yeni_durum text,
    p_yonetici_id uuid
)
returns text
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_durum text;
    v_kirtasiye_id bigint;
    v_izinli boolean;
    v_satir record;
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

    return v_durum;
end;
$$;

-- Öğrencinin teslim edilmiş kendi siparişindeki bir ürün satırı için iade talebi açar.
-- İade satırın tamamını kapsar; tutar adet × birim fiyat olarak burada hesaplanır.
-- Aynı satır için ikinci talep açılamaz (reddedilmiş olsa bile).
create or replace function public.campusstock_create_return_request(
    p_kullanici_id uuid,
    p_siparis_id bigint,
    p_urun_id bigint,
    p_neden text
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_durum text;
    v_adet bigint;
    v_birim_fiyat numeric;
    v_iade_id bigint;
    v_neden text := nullif(btrim(coalesce(p_neden, '')), '');
begin
    if p_kullanici_id is null then
        raise exception 'İade talebi için öğrenci kimliği gerekli.';
    end if;
    if v_neden is null or char_length(v_neden) > 500 then
        raise exception 'İade nedeni 1-500 karakter olmalıdır.';
    end if;

    select siparis_durum
      into v_durum
      from public.siparis
     where siparis_id = p_siparis_id
       and kullanici_id = p_kullanici_id
       for update;
    if not found then
        raise exception 'Sipariş bulunamadı.';
    end if;
    if v_durum <> 'Teslim edildi' then
        raise exception 'Yalnızca teslim edilmiş siparişler için iade talebi açılabilir.';
    end if;

    select adet, birim_fiyat
      into v_adet, v_birim_fiyat
      from public.siparis_detay
     where siparis_id = p_siparis_id
       and urun_id = p_urun_id;
    if not found then
        raise exception 'Ürün bu siparişte bulunamadı.';
    end if;

    perform 1
      from public.iade
     where siparis_id = p_siparis_id
       and urun_id = p_urun_id;
    if found then
        raise exception 'Bu ürün için zaten bir iade talebi var.';
    end if;

    insert into public.iade (
        siparis_id, urun_id, iade_nedeni, iade_tarihi, iade_durumu, iade_tutari
    )
    values (
        p_siparis_id, p_urun_id, v_neden, now(), 'Talep edildi', round(v_adet * v_birim_fiyat, 2)
    )
    returning iade_id into v_iade_id;

    return v_iade_id;
end;
$$;

-- İade talebini onaylar: durum 'Onaylandı' olur, satırın tamamı stoğa geri eklenir,
-- stok_hareket ve siparis_hareket'e 'İade' hareketi yazılır. Hepsi tek işlemde.
create or replace function public.campusstock_approve_return(
    p_iade_id bigint,
    p_yonetici_id uuid
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_iade record;
    v_siparis_durum text;
    v_kirtasiye_id bigint;
    v_adet bigint;
    v_once bigint;
    v_sonra bigint;
    v_hareket_id bigint;
begin
    select iade_id, siparis_id, urun_id, iade_durumu
      into v_iade
      from public.iade
     where iade_id = p_iade_id
       for update;
    if not found then
        raise exception 'İade talebi bulunamadı.';
    end if;
    if v_iade.iade_durumu <> 'Talep edildi' then
        raise exception 'Bu iade talebi zaten "%" durumunda.', v_iade.iade_durumu;
    end if;

    select siparis_durum, kirtasiye_id
      into v_siparis_durum, v_kirtasiye_id
      from public.siparis
     where siparis_id = v_iade.siparis_id
       for update;
    if not found then
        raise exception 'İadenin siparişi bulunamadı.';
    end if;
    if v_siparis_durum <> 'Teslim edildi' then
        raise exception 'Yalnızca teslim edilmiş siparişin iadesi onaylanabilir.';
    end if;

    perform public.campusstock_assert_kadmin_store(p_yonetici_id, v_kirtasiye_id);

    select adet
      into v_adet
      from public.siparis_detay
     where siparis_id = v_iade.siparis_id
       and urun_id = v_iade.urun_id;
    if not found or v_adet is null or v_adet <= 0 then
        raise exception 'İade edilecek sipariş satırı bulunamadı.';
    end if;

    select mevcut_miktar
      into v_once
      from public.stok
     where urun_id = v_iade.urun_id
       and kirtasiye_id = v_kirtasiye_id
       for update;
    if not found then
        raise exception 'Ürün için kırtasiye stok kaydı bulunamadı.';
    end if;

    v_hareket_id := public.campusstock_record_order_stock_movement(
        v_iade.urun_id,
        v_kirtasiye_id,
        v_adet,
        'İade',
        'İade talebi #' || p_iade_id || ' (sipariş #' || v_iade.siparis_id || ')',
        v_iade.siparis_id
    );

    select mevcut_miktar
      into v_sonra
      from public.stok
     where urun_id = v_iade.urun_id
       and kirtasiye_id = v_kirtasiye_id;
    if v_sonra is distinct from v_once + v_adet then
        raise exception 'Stok iade miktarı kadar artmadı (önce=%, sonra=%, adet=%).',
            v_once, v_sonra, v_adet;
    end if;

    update public.iade
       set iade_durumu = 'Onaylandı'
     where iade_id = p_iade_id;

    return v_hareket_id;
end;
$$;

-- Yetki: fonksiyonlar kimin işlem yaptığını parametre olarak aldığı için yalnızca sunucu
-- (service_role) çağırabilir. 003'teki RPC'ler 003/004/006'da zaten kısıtlanmıştı;
-- burada aynı kısıt tekrar uygulanır (tekrar çalıştırılabilir, zararsız).
revoke execute on function public.campusstock_assert_kadmin_store(uuid, bigint)
    from public, anon, authenticated;
revoke execute on function public.campusstock_update_order_status(bigint, text, uuid)
    from public, anon, authenticated;
revoke execute on function public.campusstock_create_return_request(uuid, bigint, bigint, text)
    from public, anon, authenticated;
revoke execute on function public.campusstock_approve_return(bigint, uuid)
    from public, anon, authenticated;
revoke execute on function public.campusstock_record_order_stock_movement(bigint, bigint, bigint, text, text, bigint)
    from public, anon, authenticated;
revoke execute on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    from public, anon, authenticated;
revoke execute on function public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)
    from public, anon, authenticated;

grant execute on function public.campusstock_assert_kadmin_store(uuid, bigint)
    to service_role;
grant execute on function public.campusstock_update_order_status(bigint, text, uuid)
    to service_role;
grant execute on function public.campusstock_create_return_request(uuid, bigint, bigint, text)
    to service_role;
grant execute on function public.campusstock_approve_return(bigint, uuid)
    to service_role;
grant execute on function public.campusstock_record_order_stock_movement(bigint, bigint, bigint, text, text, bigint)
    to service_role;
grant execute on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    to service_role;
grant execute on function public.campusstock_create_student_order(uuid, bigint, jsonb, text, numeric)
    to service_role;

commit;
