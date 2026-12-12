-- 017: Sepetten tek onayla çok kırtasiyeli sipariş.
--
-- Tablo yapısı değişmez. Sepet zaten kırtasiye × ürün satırlarını taşır (sepet_urun.kirtasiye_id);
-- her sipariş tek kırtasiyeye aittir (siparis.kirtasiye_id), ödeme ve kargo da siparişe 1:1 bağlıdır.
--
-- campusstock_create_student_orders: sepetteki her kırtasiye için 009/013'teki
-- campusstock_create_student_order fonksiyonunu sırayla çağırır. Fonksiyon tek işlemde çalıştığı için
-- siparişlerden biri hata verirse (fiyat değişti: CS_PRICE_CHANGED, yetersiz stok, geçersiz kalem)
-- daha önce yazılan siparişler, stok hareketleri, ödeme ve kargo kayıtları da geri alınır:
-- ya hepsi oluşur ya hiçbiri.
--
-- p_orders: [{"store_id": 1, "items": [{"product_id": 5, "quantity": 2}], "expected_subtotal": 37.50,
--             "shipping_fee": 49.90}, ...]
-- Teslimat türü, ödeme yöntemi ve demo kart bilgisi bütün siparişlerde aynıdır. Kargo ücreti kırtasiye
-- başına uygulamada hesaplanır; tek-sipariş fonksiyonu Gel-Al'da ücretin 0 olduğunu yine denetler.
--
-- Ek denetim: bütün kırtasiyeler öğrencinin üniversitesinde olmalıdır (uygulama da denetler).
-- Hata işaretleri: CS_STORE_OUTSIDE_UNIVERSITY, CS_DUPLICATE_STORE
-- Betik tekrar çalıştırılabilir.

begin;

create or replace function public.campusstock_create_student_orders(
    p_kullanici_id uuid,
    p_orders jsonb,
    p_delivery_type text,
    p_payment_method text,
    p_card_holder text default null,
    p_card_last4 text default null
)
returns bigint[]
language plpgsql
security definer
set search_path = ''
as $function$
declare
    v_order jsonb;
    v_kirtasiye_id bigint;
    v_universite_id bigint;
    v_kirtasiyeler bigint[] := '{}';
    v_siparisler bigint[] := '{}';
begin
    if p_kullanici_id is null then
        raise exception 'Sipariş için öğrenci kimliği gerekli.';
    end if;
    if p_orders is null or jsonb_typeof(p_orders) <> 'array' or jsonb_array_length(p_orders) = 0 then
        raise exception 'Siparişte en az bir kırtasiye bulunmalıdır.';
    end if;

    select universite_id
      into v_universite_id
      from public.kullanici
     where kullanici_id = p_kullanici_id;
    if v_universite_id is null then
        raise exception 'Öğrencinin üniversitesi tanımlı değil.';
    end if;

    for v_order in select value from jsonb_array_elements(p_orders)
    loop
        v_kirtasiye_id := (v_order->>'store_id')::bigint;
        if v_kirtasiye_id is null or v_kirtasiye_id <= 0 then
            raise exception 'Sipariş için kırtasiye kimliği gerekli.';
        end if;
        if v_kirtasiye_id = any(v_kirtasiyeler) then
            raise exception 'CS_DUPLICATE_STORE: kırtasiye birden fazla kez geçiyor (kirtasiye_id=%).', v_kirtasiye_id;
        end if;
        v_kirtasiyeler := v_kirtasiyeler || v_kirtasiye_id;

        if not exists (
            select 1
              from public.kirtasiye
             where kirtasiye_id = v_kirtasiye_id
               and universite_id = v_universite_id
        ) then
            raise exception 'CS_STORE_OUTSIDE_UNIVERSITY: kırtasiye öğrencinin üniversitesinde değil (kirtasiye_id=%).', v_kirtasiye_id;
        end if;

        v_siparisler := v_siparisler || public.campusstock_create_student_order(
            p_kullanici_id,
            v_kirtasiye_id,
            v_order->'items',
            (v_order->>'expected_subtotal')::numeric,
            p_delivery_type,
            (v_order->>'shipping_fee')::numeric,
            p_payment_method,
            true,
            p_card_holder,
            p_card_last4
        );
    end loop;

    return v_siparisler;
end;
$function$;

revoke all on function public.campusstock_create_student_orders(uuid, jsonb, text, text, text, text) from public, anon, authenticated;
grant execute on function public.campusstock_create_student_orders(uuid, jsonb, text, text, text, text) to service_role;

commit;
