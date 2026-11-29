begin;

do $$
begin
    if exists (select 1 from public.stok where mevcut_miktar < 0) then
        raise exception 'Negatif stok kayıtları var; CHECK eklemeden önce düzeltilmelidir.';
    end if;
    if exists (select 1 from public.stok where fiyat < 0) then
        raise exception 'Negatif stok fiyatları var; CHECK eklemeden önce düzeltilmelidir.';
    end if;
    if exists (select 1 from public.sepet_urun where adet <= 0) then
        raise exception 'Sıfır veya negatif sepet ürün miktarları var; CHECK eklemeden önce düzeltilmelidir.';
    end if;
    if exists (
        select 1
          from public.siparis_detay
         where adet <= 0 or birim_fiyat < 0
    ) then
        raise exception 'Geçersiz sipariş kalemleri var; CHECK eklemeden önce düzeltilmelidir.';
    end if;
    if exists (select 1 from public.odeme where odeme_tutar < 0) then
        raise exception 'Negatif ödeme tutarları var; CHECK eklemeden önce düzeltilmelidir.';
    end if;
end;
$$;

do $$
begin
    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.stok'::regclass
           and conname = 'stok_mevcut_miktar_nonnegative_check'
    ) then
        alter table public.stok
            add constraint stok_mevcut_miktar_nonnegative_check
            check (mevcut_miktar >= 0);
    end if;

    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.stok'::regclass
           and conname = 'stok_fiyat_nonnegative_check'
    ) then
        alter table public.stok
            add constraint stok_fiyat_nonnegative_check
            check (fiyat >= 0);
    end if;

    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.sepet_urun'::regclass
           and conname = 'sepet_urun_adet_positive_check'
    ) then
        alter table public.sepet_urun
            add constraint sepet_urun_adet_positive_check
            check (adet > 0);
    end if;

    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.siparis_detay'::regclass
           and conname = 'siparis_detay_adet_positive_check'
    ) then
        alter table public.siparis_detay
            add constraint siparis_detay_adet_positive_check
            check (adet > 0);
    end if;

    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.siparis_detay'::regclass
           and conname = 'siparis_detay_birim_fiyat_nonnegative_check'
    ) then
        alter table public.siparis_detay
            add constraint siparis_detay_birim_fiyat_nonnegative_check
            check (birim_fiyat >= 0);
    end if;

    if not exists (
        select 1 from pg_constraint
         where conrelid = 'public.odeme'::regclass
           and conname = 'odeme_odeme_tutar_nonnegative_check'
    ) then
        alter table public.odeme
            add constraint odeme_odeme_tutar_nonnegative_check
            check (odeme_tutar >= 0);
    end if;
end;
$$;

commit;
