-- CampusStock: public şemasını dışarıdan erişime kapatır.
--
-- Uygulama Supabase'e yalnızca sunucudan, SUPABASE_SERVICE_KEY ile bağlanır. service_role RLS'i
-- atlar; bu yüzden politika yazılmaz. anon ve authenticated rolleri hiçbir tabloyu, görünümü
-- ve diziyi okuyamaz ve yazamaz. Tablo yapısı ve veri değişmez; betik tekrar çalıştırılabilir.
--
-- Sonradan eklenen bir tabloda RLS kendiliğinden açılmaz: o tablonun betiği
-- "alter table ... enable row level security" satırını da içermelidir.
-- Sonradan eklenen fonksiyonlarda "revoke all on function ... from public, anon, authenticated"
-- satırı yine gerekir (PostgreSQL yeni fonksiyona PUBLIC çalıştırma yetkisi verir).

begin;

-- 1. public şemasındaki bütün tablolarda RLS
do $$
declare
    v_tablo record;
begin
    for v_tablo in
        select c.oid::regclass as ad
        from pg_class c
        where c.relnamespace = 'public'::regnamespace
          and c.relkind in ('r', 'p')
    loop
        execute format('alter table %s enable row level security', v_tablo.ad);
    end loop;
end;
$$;

-- 2. Mevcut yetkiler. "tables" görünümleri de kapsar (sepet_toplam, siparis_toplam,
--    urun_toplam_stok); görünümler sahibinin yetkisiyle okuduğu için RLS tek başına yetmez.
revoke all on all tables in schema public from anon, authenticated;
revoke all on all sequences in schema public from anon, authenticated;

-- 3. SQL Editor'da (postgres rolüyle) sonradan oluşturulacak nesneler
alter default privileges for role postgres in schema public revoke all on tables from anon, authenticated;
alter default privileges for role postgres in schema public revoke all on sequences from anon, authenticated;
alter default privileges for role postgres in schema public revoke execute on functions from anon, authenticated;

commit;

-- Kontrol: bu sorgu hiç satır döndürmemeli.
select c.relname as acik_kalan,
       c.relkind as tur,
       c.relrowsecurity as rls,
       has_table_privilege('anon', c.oid, 'select, insert, update, delete') as anon_erisir,
       has_table_privilege('authenticated', c.oid, 'select, insert, update, delete') as authenticated_erisir
from pg_class c
where c.relnamespace = 'public'::regnamespace
  and c.relkind in ('r', 'p', 'v', 'm')
  and (
      (c.relkind in ('r', 'p') and not c.relrowsecurity)
      or has_table_privilege('anon', c.oid, 'select, insert, update, delete')
      or has_table_privilege('authenticated', c.oid, 'select, insert, update, delete')
  )
order by 1;
