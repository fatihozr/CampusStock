begin;

alter table public.siparis
    alter column kullanici_id drop not null;

alter table public.siparis
    drop constraint if exists siparis_kullanici_id_fkey;

alter table public.siparis
    add constraint siparis_kullanici_id_fkey
    foreign key (kullanici_id)
    references public.kullanici (kullanici_id)
    on delete set null;

create or replace function public.campusstock_delete_user_profile_after_auth_delete()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
begin
    delete from public.kullanici
     where kullanici_id = old.id;

    return old;
end;
$$;

drop trigger if exists campusstock_delete_user_profile_after_auth_delete on auth.users;

create trigger campusstock_delete_user_profile_after_auth_delete
after delete on auth.users
for each row
execute function public.campusstock_delete_user_profile_after_auth_delete();

revoke all on function public.campusstock_delete_user_profile_after_auth_delete()
    from public, anon, authenticated;

delete from public.kullanici as profile
 where not exists (
    select 1
      from auth.users as auth_user
     where auth_user.id = profile.kullanici_id
 );

commit;
