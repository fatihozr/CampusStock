-- 012: Sipariş durumu değişince kargo kaydının durumu da aynı işlemde güncellenir.
--
-- Sorun: campusstock_update_order_status (007) yalnızca siparis.siparis_durum'u değiştiriyordu;
-- kargolu sipariş "Kargoya verildi" olunca kargo.kargo_durumu boş kalıyordu.
--
-- Eşleme (kargo_durumu_check: Hazırlanıyor, Kargoya verildi, Dağıtımda, Teslim edildi, Teslim edilemedi):
--   Kargoya verildi -> Kargoya verildi
--   Teslim edildi   -> Teslim edildi
--   İptal edildi    -> Teslim edilemedi  (kısıtta "İptal edildi" yok; şema değiştirilmez, en yakın değer)
-- Gel-Al siparişinin kargo kaydı yoktur; kargo adımı atlanır. Gel-Al siparişi "Kargoya verildi"
-- yapılamaz (uygulamadaki OrderStatusService kuralı artık veritabanında da var).
--
-- Fonksiyonun imzası, yetki kontrolü, geçiş kuralları ve iptalde stok iadesi 007 ile aynıdır.
-- Mevcut kayıtlara (ör. #14) dokunulmaz; yalnızca bundan sonraki durum değişiklikleri yansır.
begin;

-- Güvenlik: kısıt beklenen değerlere izin vermiyorsa betik hiçbir şey değiştirmeden durur.
do $$
declare
    v_tanim text;
begin
    select pg_get_constraintdef(oid)
      into v_tanim
      from pg_constraint
     where conrelid = 'public.kargo'::regclass
       and conname = 'kargo_durumu_check';
    if v_tanim is null
       or v_tanim not like '%''Kargoya verildi''%'
       or v_tanim not like '%''Teslim edildi''%'
       or v_tanim not like '%''Teslim edilemedi''%' then
        raise exception 'kargo_durumu_check beklenen değerleri (Kargoya verildi, Teslim edildi, Teslim edilemedi) içermiyor; 012 uygulanmadı.';
    end if;
    if not exists (
        select 1
          from pg_proc p
          join pg_namespace n on n.oid = p.pronamespace
         where n.nspname = 'public'
           and p.oid::regprocedure::text = 'campusstock_update_order_status(bigint,text,uuid)'
    ) then
        raise exception 'campusstock_update_order_status(bigint, text, uuid) yok (007 uygulanmamış); 012 uygulanmadı.';
    end if;
end;
$$;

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

    return v_durum;
end;
$function$;

revoke all on function public.campusstock_update_order_status(bigint, text, uuid) from public, anon, authenticated;
grant execute on function public.campusstock_update_order_status(bigint, text, uuid) to service_role;

commit;
