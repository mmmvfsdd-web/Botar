-- Botar Supabase JSON document storage.
create table if not exists public.botar_json_store (
 store_key text primary key,
 version bigint not null default 1 check(version>0),
 data jsonb not null default '{}'::jsonb,
 updated_at timestamptz not null default now()
);
alter table public.botar_json_store enable row level security;
revoke all on public.botar_json_store from anon,authenticated;
grant all on public.botar_json_store to service_role;
create or replace function public.botar_json_get(p_key text) returns jsonb
language sql security definer set search_path=public as $$
 select jsonb_build_object('version',version,'data',data) from public.botar_json_store where store_key=p_key;
$$;
create or replace function public.botar_json_cas(p_key text,p_expected_version bigint,p_data jsonb) returns boolean
language plpgsql security definer set search_path=public as $$
declare changed integer;
begin
 if p_key is null or length(p_key)<1 or length(p_key)>120 or jsonb_typeof(p_data)<>'object' then raise exception 'invalid Botar JSON document'; end if;
 if p_expected_version=0 then
  insert into public.botar_json_store(store_key,version,data,updated_at) values(p_key,1,p_data,now()) on conflict(store_key) do nothing;
  get diagnostics changed=row_count; return changed=1;
 end if;
 update public.botar_json_store set data=p_data,version=version+1,updated_at=now() where store_key=p_key and version=p_expected_version;
 get diagnostics changed=row_count; return changed=1;
end; $$;
revoke all on function public.botar_json_get(text) from public,anon,authenticated;
revoke all on function public.botar_json_cas(text,bigint,jsonb) from public,anon,authenticated;
grant execute on function public.botar_json_get(text) to service_role;
grant execute on function public.botar_json_cas(text,bigint,jsonb) to service_role;
