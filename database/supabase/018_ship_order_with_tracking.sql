-- 018: Kargolu sipariş, kargo firması ve takip numarasıyla kargoya verilir.
--
-- Tablo yapısı değişmez: kargo tablosunda kargo_firmasi, takip_no ve tahmini_teslim kolonları zaten var,
-- ama şimdiye kadar hiç doldurulmuyordu.
--
-- 1. campusstock_ship_order (yeni): kargo bilgisini yazar ve siparişi "Kargoya verildi" yapar; ikisi tek
--    işlemdir (ya ikisi ya hiçbiri). Kurallar:
--      - sipariş "Hazırlanıyor"da ve kargolu olmalı (kargo kaydı var),
--      - KAdmin yalnızca kendi kırtasiyesinin siparişini kargolar (campusstock_assert_kadmin_store),
--      - firma 1-50 karakter, takip no 5-30 karakter (harf, rakam, tire),
--      - tahmini teslim boş olabilir; doluysa bugünden (İstanbul) önce ve 60 günden sonra olamaz.
--    Firma listesi uygulamadadır (App\Enums\ShippingCarrier); veritabanı yalnızca boş olmamasını denetler.
-- 2. campusstock_update_order_status (013'ün yerine): "Kargoya verildi" ancak kargo firması ve takip
--    numarası yazılmışsa yapılabilir; kargolu sipariş "Kargoya verildi" olmadan "Teslim edildi" yapılamaz
--    (önceden Hazırlanıyor → Teslim edildi kargo bilgisi hiç girilmeden yapılabiliyordu). Böylece durum
--    fonksiyonu doğrudan çağrılsa da bilgisiz kargo olmaz. Geri kalan her şey 013 ile aynıdır.
--
-- Mevcut kayıtlara dokunulmaz. Betik tekrar çalıştırılabilir.
begin;

-- Güvenlik: beklenen fonksiyon ve kısıtlar yoksa betik hiçbir şey değiştirmeden durur.
do $$
begin
    if not exists (select 1 from pg_proc p join pg_namespace n on n.oid = p.pronamespace
                    where n.nspname = 'public'
                      and p.oid::regprocedure::text = 'campusstock_update_order_status(bigint,text,uuid)') then
        raise exception '013 uygulanmamış (campusstock_update_order_status yok); 018 uygulanmadı.';
    end if;
    if not exists (select 1 from information_schema.columns
                    where table_schema = 'public' and table_name = 'kargo'
                      and column_name in ('kargo_firmasi', 'takip_no', 'tahmini_teslim')
                    having count(*) = 3) then
        raise exception 'kargo tablosunda kargo_firmasi, takip_no veya tahmini_teslim kolonu yok; 018 uygulanmadı.';
    end if;
end;
$$;

-- 2. Sipariş durumu: 013 ile aynı, yalnızca "Kargoya verildi" için kargo bilgisi şartı eklendi.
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
    -- 018: kargo firması ve takip numarası olmadan kargoya verilmez (campusstock_ship_order yazar).
    if p_yeni_durum = 'Kargoya verildi' and not exists (
        select 1 from public.kargo
         where siparis_id = p_siparis_id
           and nullif(btrim(kargo_firmasi), '') is not null
           and nullif(btrim(takip_no), '') is not null
    ) then
        raise exception 'Kargo firması ve takip numarası girilmeden sipariş kargoya verilemez.';
    end if;
    -- 018: kargolu sipariş kargoya verilmeden teslim edilmez.
    if p_yeni_durum = 'Teslim edildi' and v_kargolu and v_durum <> 'Kargoya verildi' then
        raise exception 'Kargolu sipariş önce kargoya verilir, sonra teslim edilir.';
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

-- 1. Kargo bilgisiyle kargoya verme.
create or replace function public.campusstock_ship_order(
    p_siparis_id bigint,
    p_kargo_firmasi text,
    p_takip_no text,
    p_tahmini_teslim date,
    p_yonetici_id uuid
)
returns text
language plpgsql
security definer
set search_path to ''
as $function$
declare
    v_durum text;
    v_kirtasiye_id bigint;
    v_firma text := btrim(coalesce(p_kargo_firmasi, ''));
    v_takip text := upper(btrim(coalesce(p_takip_no, '')));
    v_bugun date := (now() at time zone 'Europe/Istanbul')::date;
begin
    if p_siparis_id is null or p_siparis_id <= 0 then
        raise exception 'Geçerli bir sipariş kimliği gerekli.';
    end if;
    if char_length(v_firma) not between 1 and 50 then
        raise exception 'Kargo firması 1-50 karakter olmalıdır.';
    end if;
    if v_takip !~ '^[A-Z0-9-]{5,30}$' then
        raise exception 'Takip numarası 5-30 karakter olmalı; yalnızca harf, rakam ve tire içerebilir.';
    end if;
    if p_tahmini_teslim is not null and (p_tahmini_teslim < v_bugun or p_tahmini_teslim > v_bugun + 60) then
        raise exception 'Tahmini teslim tarihi bugünden önce veya 60 günden sonra olamaz.';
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

    if v_durum <> 'Hazırlanıyor' then
        raise exception 'Sipariş durumu "%" iken "Kargoya verildi" yapılamaz.', v_durum;
    end if;

    update public.kargo
       set kargo_firmasi = v_firma,
           takip_no = v_takip,
           tahmini_teslim = p_tahmini_teslim
     where siparis_id = p_siparis_id;
    if not found then
        raise exception 'Gel-Al siparişi kargoya verilemez.';
    end if;

    -- Durum, kargo durumu ve kurallar tek yerde: 013/018 durum fonksiyonu (aynı işlem).
    return public.campusstock_update_order_status(p_siparis_id, 'Kargoya verildi', p_yonetici_id);
end;
$function$;

revoke all on function public.campusstock_ship_order(bigint, text, text, date, uuid) from public, anon, authenticated;
grant execute on function public.campusstock_ship_order(bigint, text, text, date, uuid) to service_role;

commit;
