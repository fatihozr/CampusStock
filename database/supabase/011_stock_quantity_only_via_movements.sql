-- 011: stok.mevcut_miktar yalnızca stok_hareket üzerinden değişir.
--
-- Sorun: stok satırı Supabase Table Editor'dan (veya herhangi bir doğrudan UPDATE ile) düzenlenince
-- miktar değişiyor ama stok_hareket'e kayıt düşmüyordu; hareket geçmişi ile stok uyuşmuyordu.
--
-- Bu betikten sonra:
-- 1. stok_hareket'e eklenen her kayıt, mevcut stok_hareket_uygula trigger'ı ile miktarı değiştirir.
--    Fonksiyon yalnızca o güncelleme süresince işlem içi bir işaret açar ve hemen kapatır.
-- 2. stok üzerindeki yeni BEFORE UPDATE trigger'ı, bu işaret yokken mevcut_miktar'ın (ve satırın
--    urun_id/kirtasiye_id anahtarının) değişmesini hata mesajıyla reddeder. Table Editor, SQL Editor,
--    REST/servis anahtarı ve RPC'ler dahil herkes için geçerlidir. Fiyat değişikliği serbesttir.
-- 3. Yeni stok satırı (INSERT) her zaman 0 ile başlar: mevcut stok_baslangic_sifir trigger'ı korunur.
-- 4. Hareket eklenirken stok satırı yoksa artık sessizce geçilmez; hareket hata ile reddedilir
--    (önceden hareket yazılıyor ama hiçbir miktar değişmiyordu).
--
-- Mevcut veriye dokunulmaz: eski uyuşmazlıklar olduğu gibi kalır (docs/temizlik-plani.md).
begin;

-- Güvenlik: beklenen trigger'lar yoksa betik hiçbir şey değiştirmeden durur.
do $$
begin
    if not exists (
        select 1 from pg_trigger
         where tgrelid = 'public.stok_hareket'::regclass and tgname = 'stok_hareket_uygula_trg' and not tgisinternal
    ) then
        raise exception 'stok_hareket_uygula_trg bulunamadı; 011 uygulanmadı.';
    end if;
    if not exists (
        select 1 from pg_trigger
         where tgrelid = 'public.stok'::regclass and tgname = 'stok_baslangic_sifir_trg' and not tgisinternal
    ) then
        raise exception 'stok_baslangic_sifir_trg (INSERT''te miktarı 0 yapan trigger) bulunamadı; 011 uygulanmadı.';
    end if;
end;
$$;

-- Hareketten stoğa: aynı güncelleme, yalnızca işaretle sarılır; stok satırı yoksa hata.
create or replace function public.stok_hareket_uygula()
returns trigger
language plpgsql
security definer
set search_path to ''
as $function$
begin
  perform set_config('campusstock.stok_hareketten', 'on', true);
  update public.stok
     set mevcut_miktar = mevcut_miktar + new.miktar
   where urun_id = new.urun_id and kirtasiye_id = new.kirtasiye_id;
  if not found then
    perform set_config('campusstock.stok_hareketten', '', true);
    raise exception 'Stok kaydı yok (urun_id=%, kirtasiye_id=%); hareket uygulanamadı. Önce ürünü bu kırtasiyeye fiyatıyla ekleyin.',
      new.urun_id, new.kirtasiye_id;
  end if;
  perform set_config('campusstock.stok_hareketten', '', true);
  return null;
end
$function$;

-- Doğrudan miktar değişikliğini reddeden koruma.
create or replace function public.stok_miktar_yalniz_hareketle()
returns trigger
language plpgsql
set search_path to ''
as $function$
begin
  if (new.mevcut_miktar is distinct from old.mevcut_miktar
      or new.urun_id is distinct from old.urun_id
      or new.kirtasiye_id is distinct from old.kirtasiye_id)
     and coalesce(current_setting('campusstock.stok_hareketten', true), '') <> 'on' then
    raise exception 'Stok miktarı doğrudan değiştirilemez (urun_id=%, kirtasiye_id=%). Stok girişi/çıkışı için stok_hareket kaydı ekleyin (panelde Stok Girişi / Stok Çıkışı).',
      old.urun_id, old.kirtasiye_id
      using errcode = 'check_violation';
  end if;
  return new;
end
$function$;

drop trigger if exists stok_miktar_yalniz_hareketle_trg on public.stok;
create trigger stok_miktar_yalniz_hareketle_trg
    before update on public.stok
    for each row execute function public.stok_miktar_yalniz_hareketle();

revoke all on function public.stok_miktar_yalniz_hareketle() from public, anon, authenticated;

commit;
