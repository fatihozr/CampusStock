-- 015: Ürün kataloğu yönetimi ve ürün görselleri.
--
-- Tablo yapısı değişmez. Eklenenler:
-- 1. campusstock_add_product_to_store: katalogdaki bir ürünü kırtasiyede fiyatıyla satışa açar;
--    açılış stoğu varsa aynı işlemde "Giriş" hareketi (stok_hareket + admin_hareket) yazar.
-- 2. campusstock_create_product: ürünü (urun) oluşturur; kırtasiye verilirse 1'i aynı işlemde çalıştırır.
-- 3. campusstock_delete_product: hiç hareketi, sipariş kalemi ve sepet satırı olmayan ürünü stok
--    satırlarıyla birlikte siler. Geçmişi olan ürün silinmez.
-- 4. urun-gorselleri deposu (Supabase Storage): herkes okuyabilir, yalnızca sunucu (service_role) yazar.
--
-- Hata mesajlarındaki küçük harfli işaretler (urun_bulunamadi, urun_kullanimda, urun_magazada_var,
-- kirtasiye_yetkisi_yok) uygulamanın hatayı tanıması içindir; kullanıcıya PHP'deki metin gösterilir.
-- Betik tekrar çalıştırılabilir.

begin;

create or replace function public.campusstock_add_product_to_store(
    p_urun_id bigint,
    p_kirtasiye_id bigint,
    p_fiyat numeric,
    p_miktar integer,
    p_yonetici_id uuid
)
returns void
language plpgsql
security definer
set search_path = ''
as $$
begin
    if p_yonetici_id is null then
        raise exception 'kirtasiye_yetkisi_yok: yönetici kimliği gerekli.';
    end if;
    perform 1 from public.kadmin
     where yonetici_id = p_yonetici_id and kirtasiye_id = p_kirtasiye_id;
    if not found then
        raise exception 'kirtasiye_yetkisi_yok: kırtasiye bu yöneticiye atanmamış.';
    end if;
    if p_fiyat is null or p_fiyat < 0 then
        raise exception 'Fiyat sıfır veya pozitif olmalıdır.';
    end if;
    if p_miktar is null or p_miktar < 0 then
        raise exception 'Açılış stoğu sıfır veya pozitif olmalıdır.';
    end if;

    perform 1 from public.urun where urun_id = p_urun_id;
    if not found then
        raise exception 'urun_bulunamadi: urun_id=%', p_urun_id;
    end if;

    perform 1 from public.stok where urun_id = p_urun_id and kirtasiye_id = p_kirtasiye_id;
    if found then
        raise exception 'urun_magazada_var: urun_id=%, kirtasiye_id=%', p_urun_id, p_kirtasiye_id;
    end if;

    -- Miktar gönderilmez: yeni stok satırı 0 ile başlar (stok_baslangic_sifir), miktar yalnızca hareketle değişir (011).
    insert into public.stok (urun_id, kirtasiye_id, fiyat)
    values (p_urun_id, p_kirtasiye_id, p_fiyat);

    if p_miktar > 0 then
        perform public.campusstock_record_admin_stock_movement(
            p_urun_id, p_kirtasiye_id, p_miktar, 'Giriş', 'Açılış stoğu', p_yonetici_id
        );
    end if;
end;
$$;

create or replace function public.campusstock_create_product(
    p_ad text,
    p_aciklama text,
    p_gorsel_url text,
    p_kategori_id bigint,
    p_kirtasiye_id bigint,
    p_fiyat numeric,
    p_miktar integer,
    p_yonetici_id uuid
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_urun_id bigint;
begin
    if coalesce(btrim(p_ad), '') = '' then
        raise exception 'Ürün adı boş olamaz.';
    end if;

    insert into public.urun (urun_adi, aciklama, gorsel_url, kategori_id)
    values (btrim(p_ad), nullif(btrim(coalesce(p_aciklama, '')), ''), nullif(btrim(coalesce(p_gorsel_url, '')), ''), p_kategori_id)
    returning urun_id into v_urun_id;

    if p_kirtasiye_id is not null then
        perform public.campusstock_add_product_to_store(v_urun_id, p_kirtasiye_id, p_fiyat, p_miktar, p_yonetici_id);
    end if;

    return v_urun_id;
end;
$$;

create or replace function public.campusstock_delete_product(p_urun_id bigint)
returns void
language plpgsql
security definer
set search_path = ''
as $$
begin
    perform 1 from public.urun where urun_id = p_urun_id for update;
    if not found then
        raise exception 'urun_bulunamadi: urun_id=%', p_urun_id;
    end if;

    if exists (select 1 from public.stok_hareket where urun_id = p_urun_id)
       or exists (select 1 from public.siparis_detay where urun_id = p_urun_id)
       or exists (select 1 from public.sepet_urun where urun_id = p_urun_id) then
        raise exception 'urun_kullanimda: urun_id=%', p_urun_id;
    end if;

    delete from public.stok where urun_id = p_urun_id;
    delete from public.urun where urun_id = p_urun_id;
end;
$$;

revoke all on function public.campusstock_add_product_to_store(bigint, bigint, numeric, integer, uuid) from public, anon, authenticated;
revoke all on function public.campusstock_create_product(text, text, text, bigint, bigint, numeric, integer, uuid) from public, anon, authenticated;
revoke all on function public.campusstock_delete_product(bigint) from public, anon, authenticated;
grant execute on function public.campusstock_add_product_to_store(bigint, bigint, numeric, integer, uuid) to service_role;
grant execute on function public.campusstock_create_product(text, text, text, bigint, bigint, numeric, integer, uuid) to service_role;
grant execute on function public.campusstock_delete_product(bigint) to service_role;

-- Ürün görselleri: en fazla 2 MB, yalnızca JPEG, PNG ve WebP. Yükleme ve silme sunucudan yapılır.
insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values ('urun-gorselleri', 'urun-gorselleri', true, 2097152, array['image/jpeg', 'image/png', 'image/webp'])
on conflict (id) do update
    set public = excluded.public,
        file_size_limit = excluded.file_size_limit,
        allowed_mime_types = excluded.allowed_mime_types;

commit;
