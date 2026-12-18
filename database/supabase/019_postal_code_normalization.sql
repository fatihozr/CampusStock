-- 019: Posta kodu bağımlılığının ayrılması (3NF).
--
-- Sorun: kullanici tablosunda anahtar olmayan sütunlar arasında geçişli bağımlılık vardı:
--     kullanici_id -> zipcode -> (il, ilce)
-- Posta kodu il ve ilçeyi belirlediği için aynı posta kodunu yazan her öğrenci satırı il ve ilçeyi
-- yeniden yazıyordu (güncelleme ve tutarsızlık anomalisi). Bu betik bağımlılığı ayrı tabloya alır:
--
--     posta_kodu (zipcode PK, il, ilce)
--     kullanici (..., mahalle, sokak, zipcode FK -> posta_kodu)
--
-- Yapılanlar:
--   1. campusstock_fold_tr: il/ilçe karşılaştırması için büyük-küçük harf ve Türkçe karakter farkını siler.
--   2. posta_kodu tablosu (RLS açık, anon/authenticated erişemez).
--   3. Mevcut kullanici verisi ön kontrolden geçer; sorun varsa HİÇBİR ŞEY değişmez ve hata
--      neyin düzeltileceğini söyler:
--        - posta kodu olmadan il/ilçe yazılmış satır,
--        - il veya ilçesi boş posta kodu,
--        - 5 haneli olmayan posta kodu,
--        - aynı posta kodu için farklı il/ilçe yazılmış satırlar.
--   4. Veri posta_kodu'na taşınır, kullanici.zipcode yabancı anahtar olur, kullanici.il ve kullanici.ilce kaldırılır.
--   5. campusstock_ensure_posta_kodu: kayıtta posta kodunu ekler; kayıtlı il/ilçeyle çelişirse
--      "posta_kodu_uyusmuyor" hatası verir (uygulama bunu 422'ye çevirir). Aynı anda iki kayıt güvenlidir.
--
-- ÇALIŞTIRMADAN ÖNCE: Supabase yedeği alın. Bu betik sütun kaldırır; geri dönüş yedektendir.
-- Betik tekrar çalıştırılabilir: sütunlar zaten kaldırıldıysa taşıma adımı atlanır.

begin;

-- 1. Karşılaştırma yardımcısı: "İstanbul", "istanbul" ve "ISTANBUL" aynı sayılır.
create or replace function public.campusstock_fold_tr(p_text text)
returns text
language sql
immutable
set search_path = ''
as $$
    select lower(translate(btrim(p_text), 'İIıÇçĞğÖöŞşÜü', 'iiiccggoossuu'));
$$;

-- 2. Posta kodu tablosu
create table if not exists public.posta_kodu (
    zipcode text primary key,
    il      text not null,
    ilce    text not null,
    constraint posta_kodu_zipcode_check check (zipcode ~ '^[0-9]{5}$'),
    constraint posta_kodu_il_check check (btrim(il) <> ''),
    constraint posta_kodu_ilce_check check (btrim(ilce) <> '')
);

alter table public.posta_kodu enable row level security;
revoke all on public.posta_kodu from public, anon, authenticated;

-- 3-4. Taşıma yalnızca kullanici.il hâlâ varsa yapılır.
do $$
declare
    v_tip text;
    v_sayi bigint;
    v_ornek text;
begin
    if not exists (
        select 1 from information_schema.columns
         where table_schema = 'public' and table_name = 'kullanici' and column_name = 'il'
    ) then
        return;
    end if;

    select data_type into v_tip
      from information_schema.columns
     where table_schema = 'public' and table_name = 'kullanici' and column_name = 'zipcode';
    if v_tip is null or v_tip not in ('text', 'character varying', 'character') then
        raise exception 'kullanici.zipcode metin türünde olmalı (bulunan: %). Posta kodu baştaki sıfırı (01234) korumalıdır; 019 uygulanmadı.', coalesce(v_tip, 'sütun yok');
    end if;

    -- Posta kodu olmadan il/ilçe yazılmış satırlar taşınamaz.
    select count(*), string_agg(kullanici_id::text, ', ') into v_sayi, v_ornek
      from (
          select kullanici_id from public.kullanici
           where btrim(coalesce(zipcode, '')) = ''
             and (btrim(coalesce(il, '')) <> '' or btrim(coalesce(ilce, '')) <> '')
           limit 10
      ) s;
    if v_sayi > 0 then
        raise exception 'Posta kodu boş ama il/ilçe dolu satırlar var (en çok 10 kimlik: %). Posta kodunu tamamlayın ya da il/ilçeyi boşaltın; 019 uygulanmadı.', v_ornek;
    end if;

    -- İl veya ilçesi boş posta kodu.
    select count(*), string_agg(kullanici_id::text, ', ') into v_sayi, v_ornek
      from (
          select kullanici_id from public.kullanici
           where btrim(coalesce(zipcode, '')) <> ''
             and (btrim(coalesce(il, '')) = '' or btrim(coalesce(ilce, '')) = '')
           limit 10
      ) s;
    if v_sayi > 0 then
        raise exception 'Posta kodu dolu ama il veya ilçesi boş satırlar var (en çok 10 kimlik: %). Eksik alanı tamamlayın; 019 uygulanmadı.', v_ornek;
    end if;

    -- 5 haneli olmayan posta kodu.
    select count(*), string_agg(kullanici_id::text || '=' || zipcode, ', ') into v_sayi, v_ornek
      from (
          select kullanici_id, zipcode from public.kullanici
           where btrim(coalesce(zipcode, '')) <> '' and btrim(zipcode) !~ '^[0-9]{5}$'
           limit 10
      ) s;
    if v_sayi > 0 then
        raise exception 'Posta kodu 5 haneli olmayan satırlar var (en çok 10: %). Düzeltin; 019 uygulanmadı.', v_ornek;
    end if;

    -- Aynı posta kodu için birden fazla il/ilçe yazılmış mı.
    select count(*), string_agg(zipcode, ', ') into v_sayi, v_ornek
      from (
          select btrim(zipcode) as zipcode
            from public.kullanici
           where btrim(coalesce(zipcode, '')) <> ''
           group by btrim(zipcode)
          having count(distinct (public.campusstock_fold_tr(il), public.campusstock_fold_tr(ilce))) > 1
           limit 10
      ) s;
    if v_sayi > 0 then
        raise exception 'Aynı posta kodu için farklı il/ilçe yazılmış (en çok 10 posta kodu: %). Bu kayıtları tek biçime getirin; 019 uygulanmadı.', v_ornek;
    end if;

    -- Veriyi taşı (her posta kodu için en eski kayıttaki yazım korunur).
    insert into public.posta_kodu (zipcode, il, ilce)
    select distinct on (btrim(zipcode)) btrim(zipcode), btrim(il), btrim(ilce)
      from public.kullanici
     where btrim(coalesce(zipcode, '')) <> ''
     order by btrim(zipcode), kullanici_id
    on conflict (zipcode) do nothing;

    update public.kullanici set zipcode = btrim(zipcode) where zipcode is not null and zipcode <> btrim(zipcode);
    update public.kullanici set zipcode = null where zipcode is not null and btrim(zipcode) = '';

    if not exists (select 1 from pg_constraint where conname = 'kullanici_zipcode_fkey' and conrelid = 'public.kullanici'::regclass) then
        alter table public.kullanici
            add constraint kullanici_zipcode_fkey foreign key (zipcode) references public.posta_kodu (zipcode);
    end if;

    -- Bağımlı görünüm veya kısıt varsa DROP hata verir ve tüm betik geri alınır.
    alter table public.kullanici drop column il;
    alter table public.kullanici drop column ilce;
end;
$$;

-- 5. Kayıt anında posta kodunu ekler veya kayıtlı il/ilçeyle eşleştirir.
create or replace function public.campusstock_ensure_posta_kodu(
    p_zipcode text,
    p_il text,
    p_ilce text
)
returns void
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_kayit public.posta_kodu%rowtype;
begin
    if p_zipcode is null or btrim(p_zipcode) !~ '^[0-9]{5}$' then
        raise exception 'posta_kodu_gecersiz: zipcode=%', p_zipcode;
    end if;
    if btrim(coalesce(p_il, '')) = '' or btrim(coalesce(p_ilce, '')) = '' then
        raise exception 'posta_kodu_gecersiz: il veya ilçe boş (zipcode=%)', p_zipcode;
    end if;

    -- Aynı anda iki kayıt gelirse ikincisi ekleme yapmaz, mevcut satırla karşılaştırılır.
    insert into public.posta_kodu (zipcode, il, ilce)
    values (btrim(p_zipcode), btrim(p_il), btrim(p_ilce))
    on conflict (zipcode) do nothing;

    select * into v_kayit from public.posta_kodu where zipcode = btrim(p_zipcode);
    if public.campusstock_fold_tr(v_kayit.il) <> public.campusstock_fold_tr(p_il)
       or public.campusstock_fold_tr(v_kayit.ilce) <> public.campusstock_fold_tr(p_ilce) then
        raise exception 'posta_kodu_uyusmuyor: zipcode=%', p_zipcode;
    end if;
end;
$$;

revoke all on function public.campusstock_ensure_posta_kodu(text, text, text) from public, anon, authenticated;
grant execute on function public.campusstock_ensure_posta_kodu(text, text, text) to service_role;
revoke all on function public.campusstock_fold_tr(text) from public, anon, authenticated;
grant execute on function public.campusstock_fold_tr(text) to service_role;

commit;

-- PostgREST'in yeni tablo ve ilişkiyi (kullanici -> posta_kodu) görmesi için şema önbelleğini yeniler.
notify pgrst, 'reload schema';

-- Kontrol 1: kullanici'da il/ilce sütunu kalmamalı (0 satır).
select column_name from information_schema.columns
 where table_schema = 'public' and table_name = 'kullanici' and column_name in ('il', 'ilce');

-- Kontrol 2: posta kodu olan her kullanıcının posta_kodu satırı var (0 satır).
select k.kullanici_id, k.zipcode from public.kullanici k
 left join public.posta_kodu p on p.zipcode = k.zipcode
 where k.zipcode is not null and p.zipcode is null;
