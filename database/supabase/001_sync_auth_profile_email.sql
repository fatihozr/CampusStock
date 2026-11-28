-- Keep profile email copies synchronized only after Supabase Auth changes the confirmed email.
create or replace function public.campusstock_sync_auth_email_to_profiles()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
begin
    update public.kullanici
       set email = new.email
     where kullanici_id = new.id;

    update public.yonetici
       set email = new.email
     where yonetici_id = new.id;

    return new;
end;
$$;

drop trigger if exists campusstock_sync_auth_email_to_profiles on auth.users;

create trigger campusstock_sync_auth_email_to_profiles
after update of email on auth.users
for each row
when (old.email is distinct from new.email)
execute function public.campusstock_sync_auth_email_to_profiles();

revoke all on function public.campusstock_sync_auth_email_to_profiles() from public, anon, authenticated;
