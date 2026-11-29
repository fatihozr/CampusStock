begin;

do $$
declare
    v_constraint_definition text;
    v_check_expression text;
begin
    select pg_get_constraintdef(oid)
      into v_constraint_definition
      from pg_constraint
     where conrelid = 'public.admin_hareket'::regclass
       and conname = 'admin_hareket_tipi_check';

    if v_constraint_definition is null
       or left(v_constraint_definition, 7) <> 'CHECK ('
       or right(v_constraint_definition, 1) <> ')' then
        raise exception 'admin_hareket_tipi_check kısıtı okunamadı.';
    end if;

    v_check_expression := substr(
        v_constraint_definition,
        8,
        length(v_constraint_definition) - 8
    );

    execute 'alter table public.admin_hareket drop constraint admin_hareket_tipi_check';
    execute format(
        'alter table public.admin_hareket add constraint admin_hareket_tipi_check check ((%s) or hareket_tipi in (%L, %L, %L, %L, %L, %L))',
        v_check_expression,
        'Satış',
        'Giriş',
        'Çıkış',
        'İade',
        'İptal',
        'Düzeltme'
    );
end;
$$;

create or replace function public.campusstock_record_admin_stock_movement(
    p_urun_id bigint,
    p_kirtasiye_id bigint,
    p_miktar bigint,
    p_hareket_tipi text,
    p_aciklama text,
    p_yonetici_id uuid
)
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare
    v_mevcut_miktar bigint;
    v_hareket_id bigint;
begin
    if p_urun_id is null or p_urun_id <= 0 or p_kirtasiye_id is null or p_kirtasiye_id <= 0 then
        raise exception 'Ürün ve kırtasiye kimliği geçerli olmalıdır.';
    end if;
    if p_miktar is null or p_miktar = 0 then
        raise exception 'Stok hareketi miktarı sıfır olamaz.';
    end if;
    if p_yonetici_id is null then
        raise exception 'Yönetici stok hareketi için yönetici kimliği gerekli.';
    end if;

    select mevcut_miktar
      into v_mevcut_miktar
      from public.stok
     where urun_id = p_urun_id
       and kirtasiye_id = p_kirtasiye_id
     for update;
    if not found then
        raise exception 'Ürün için kırtasiye stok kaydı bulunamadı (urun_id=%).', p_urun_id;
    end if;
    if v_mevcut_miktar + p_miktar < 0 then
        raise exception 'Yetersiz stok (urun_id=%, mevcut=%, degisim=%).',
            p_urun_id, v_mevcut_miktar, p_miktar;
    end if;

    insert into public.stok_hareket (
        urun_id, kirtasiye_id, tarih, miktar, hareket_tipi, aciklama
    )
    values (
        p_urun_id, p_kirtasiye_id, now(), p_miktar, p_hareket_tipi, p_aciklama
    )
    returning hareket_id into v_hareket_id;

    insert into public.admin_hareket (
        urun_id, kirtasiye_id, hareket_id, hareket_tipi, yonetici_id
    )
    values (
        p_urun_id, p_kirtasiye_id, v_hareket_id, p_hareket_tipi, p_yonetici_id
    );

    return v_hareket_id;
end;
$$;

revoke all on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    from public, anon, authenticated;
grant execute on function public.campusstock_record_admin_stock_movement(bigint, bigint, bigint, text, text, uuid)
    to service_role;

commit;
