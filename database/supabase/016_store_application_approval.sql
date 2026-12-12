-- 016: Kırtasiye başvurusunun onayı.
--
-- Tablo yapısı değişmez. Başvurular şimdilik uygulamada geçici olarak tutulur (ayrı bir
-- başvuru tablosu daha sonra açılacak); bu betik yalnızca onay anındaki yazmayı ekler.
--
-- campusstock_approve_store_application: başvuran öğrenciyi kırtasiye yöneticisi yapar.
-- Tek işlemde:
--   1. kirtasiye satırı açılır (öğrencinin üniversitesinde),
--   2. öğrencinin adı, soyadı ve e-postasıyla yonetici satırı açılır (aynı Auth kimliği),
--   3. kadmin satırıyla yönetici yeni kırtasiyeye atanır.
-- Biri başarısız olursa hiçbiri yazılmaz. kullanici satırı silinmez: öğrencinin eski siparişleri
-- (siparis.kullanici_id) bozulmasın diye korunur; uygulama yönetici satırı olan hesabı yalnızca
-- KAdmin olarak gösterir.
--
-- Hata işaretleri (uygulama hatayı bunlardan tanır; kullanıcıya PHP'deki metin gösterilir):
--   ogrenci_bulunamadi, zaten_yonetici, vergi_no_kullanimda
-- Betik tekrar çalıştırılabilir.

begin;

create or replace function public.campusstock_approve_store_application(
    p_kullanici_id uuid,
    p_ad text,
    p_adres text,
    p_telefon text,
    p_vergi_no text,
    p_calisma_saatleri text
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_ogrenci public.kullanici%rowtype;
    v_kirtasiye_id bigint;
begin
    select * into v_ogrenci from public.kullanici where kullanici_id = p_kullanici_id for update;
    if not found then
        raise exception 'ogrenci_bulunamadi: kullanici_id=%', p_kullanici_id;
    end if;

    perform 1 from public.yonetici where yonetici_id = p_kullanici_id;
    if found then
        raise exception 'zaten_yonetici: kullanici_id=%', p_kullanici_id;
    end if;

    perform 1 from public.kirtasiye where vergi_no = p_vergi_no;
    if found then
        raise exception 'vergi_no_kullanimda: vergi_no=%', p_vergi_no;
    end if;

    insert into public.kirtasiye (ad, adres, telefon, vergi_no, calisma_saatleri, universite_id)
    values (p_ad, p_adres, p_telefon, p_vergi_no, p_calisma_saatleri, v_ogrenci.universite_id)
    returning kirtasiye_id into v_kirtasiye_id;

    insert into public.yonetici (yonetici_id, ad, soyad, email)
    values (v_ogrenci.kullanici_id, v_ogrenci.ad, v_ogrenci.soyad, v_ogrenci.email);

    insert into public.kadmin (yonetici_id, kirtasiye_id)
    values (v_ogrenci.kullanici_id, v_kirtasiye_id);

    return v_kirtasiye_id;
end;
$$;

revoke all on function public.campusstock_approve_store_application(uuid, text, text, text, text, text) from public, anon, authenticated;
grant execute on function public.campusstock_approve_store_application(uuid, text, text, text, text, text) to service_role;

commit;
