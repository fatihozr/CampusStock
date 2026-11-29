# CampusStock Fonksiyon UML Diyagramlari

Bu dokuman, projedeki aktif PHP siniflarini ve kritik is fonksiyonlarini sunumda
kullanilabilecek Mermaid UML diyagramlariyla ozeti.

## 1. Genel Sinif Diyagrami

```mermaid
classDiagram
    direction LR

    class StockController {
        +__construct()
        +index()
        +create()
        +store()
        +detail()
        +update()
        +delete()
        +stockIn()
        +stockOut()
        +ajaxCheckCode()
        +movements()
    }

    class Product {
        +getAll(filters)
        +find(id)
        +findByBarcode(barcode)
        +findByCode(code)
        +getCriticalStock(limit)
        +getCriticalStockCount()
        +create(data)
        +update(id, data)
        +delete(id, softDelete)
        +adjustStock(productId, quantityChange, type, refType, refId, notes, userId)
        +decreaseStock(productId, quantity, refType, refId)
        +increaseStock(productId, quantity, refType, refId)
        +generateCode()
        +count(filters)
    }

    class StockMovement {
        +getRecent(limit)
        +getAll(filters)
        +getPendingMovements()
        +record(data)
    }

    class Category {
        +getAll()
        +find(id)
        +store(data)
        +create(data)
    }

    class Brand {
        +getAll()
        +find(id)
        +create(data)
    }

    class PosController {
        +__construct()
        +index()
    }

    class PosService {
        +__construct()
        +calculateCart(rawItems, customerId, customDiscountRate)
        +checkout(data, userId)
        +processReturn(saleId, saleItemId, returnQuantity, reason, userId)
    }

    class Sale {
        +getAll(filters)
        +find(id)
        +getDailySummary(date)
        +create(saleData, items)
        +updateOrderStatus(id, orderStatus, cargoCompany, cargoTracking)
    }

    class SaleController {
        +__construct()
        +index()
        +detail()
        +handleReturn()
    }

    class Customer {
        +getAll(filters)
        +find(id)
        +create(data)
        +adjustBalance(id, amount)
    }

    class OrderController {
        +__construct()
        +index()
        +store()
        +show(id)
        +verifyPickup()
        +updateStatus(id)
    }

    class OrderService {
        +__construct()
        +createOrder(studentId, data)
        +verifyPickup(code)
        +deliverOrder(orderId, paymentMethod)
        +cancelOrder(orderId)
    }

    class Order {
        +__construct()
        +createOrder(orderData, items)
        +findById(id)
        +findByOrderNo(orderNo)
        +findByPickupCode(code)
        +getOrderItems(orderId)
        +getAll(filters)
        +updateStatus(id, status, paymentStatus)
    }

    class StoreFrontController {
        +index()
        +placeOrder()
        +myOrders()
        +stationeryOrders()
        +approveOrder(id)
    }

    class AuthController {
        +__construct()
        +login()
        +handleLogin()
        +logout()
    }

    class Auth {
        +init()
        +check()
        +user()
        +login(user, remember)
        +logout()
        +requireAuth()
        +requireLogin()
        +requireGuest()
        +hasPermission(module)
        +isAdmin()
        +isManager()
        +hasRole(roles)
        +requirePermission(module)
        +requireAdmin()
        +requireStationeryAdmin()
        +homeForCurrentUser()
    }

    class User {
        +findByUsernameOrEmail(identifier)
        +verifyPassword(password, hash)
        +getAllUsers()
        +find(id)
        +storeUser(data)
        +updateUser(id, data)
        +deleteUser(id)
        +updateLastLogin(userId)
    }

    class UserController {
        +__construct()
        +index()
        +storeUser()
        +updateUser()
        +deleteUser()
    }

    class Role {
        +getAll()
        +find(id)
        +findBySlug(slug)
        +getAvailableModules()
    }

    class MockDataService {
        +init()
        +reset()
        +all(table)
        +saveAll(table, rows)
        +find(table, id)
        +nextId(table)
    }

    class Router {
        +get(path, handler)
        +post(path, handler)
        +put(path, handler)
        +delete(path, handler)
        +options(path, handler)
        +any(path, handler)
        +getRoutes()
        +dispatch()
    }

    class DashboardController {
        +index()
        +globalSearch()
    }

    class StoreController {
        +index()
        +storeUniversity()
        +storeBranch()
    }

    class ReportController {
        +index()
        +export()
        +pdf()
    }

    class CustomerController {
        +__construct()
        +index()
        +store()
        +handlePayment()
    }

    class CategoryController {
        +__construct()
        +index()
        +store()
    }

    class BrandController {
        +__construct()
        +index()
        +store()
    }

    class ReturnWebController {
        +__construct()
        +index()
        +updateStatus()
    }

    class ApiProductController {
        +__construct()
        +index()
        +show(id)
        +barcode(barcode)
        +store()
        +update(id)
        +destroy(id)
        +adjustStock()
    }

    class ApiOrderController {
        +__construct()
        +index()
        +store()
        +show(id)
        +verifyPickup()
        +updateStatus(id)
    }

    class ApiPosController {
        +__construct()
        +calculate()
        +checkout()
        +sales()
        +saleDetail(id)
        +returnItem(id)
    }

    class ApiAuthController {
        +__construct()
        +login()
        +register()
        +me()
        +logout()
    }

    class ApiBaseController {
        +json(data, statusCode)
        +success(data, message, statusCode)
        +error(message, statusCode, errors)
        +getJsonBody()
        +getParamInt(val, key)
        +getBearerToken()
        +getAuthUser()
        +requireAuthUser()
    }

    StockController --> Product : kullanir
    StockController --> Category : kullanir
    StockController --> Brand : kullanir
    StockController --> StockMovement : kullanir

    Product --> StockMovement : stok harejeti kaydeder
    Product --> MockDataService : veri okur/yazar
    StockMovement --> MockDataService : veri okur/yazar

    PosController --> PosService
    PosService --> Product
    PosService --> Sale
    PosService --> Customer
    PosService --> MockDataService

    SaleController --> PosService
    SaleController --> Sale
    Sale --> MockDataService

    StoreFrontController --> OrderService
    StoreFrontController --> Order
    StoreFrontController --> Product
    StoreFrontController --> Auth

    OrderController --> OrderService
    OrderService --> Order
    OrderService --> Product
    OrderService --> StockMovement

    AuthController --> Auth
    AuthController --> User
    Auth --> User
    Auth --> Role
    User --> MockDataService

    ApiProductController --|> ApiBaseController
    ApiOrderController --|> ApiBaseController
    ApiPosController --|> ApiBaseController
    ApiAuthController --|> ApiBaseController

    ApiProductController --> Product
    ApiOrderController --> OrderService
    ApiPosController --> PosService
    ApiAuthController --> User
```

## 2. Stok Giris Diyagrami

```mermaid
sequenceDiagram
    actor Yonetici
    participant UI as Urun/Stock Ekrani
    participant SC as StockController
    participant P as Product
    participant SM as StockMovement
    participant DB as MockDataService

    Yonetici->>UI: Urun sec, miktar gir, not yaz
    UI->>SC: POST /products/stock-in
    SC->>SC: Auth::requireAuth()
    SC->>SC: Miktari dogrula (miktar > 0)
    SC->>P: adjustStock(productId, +miktar, purchase, manual, not, userId)
    P->>P: onceki stok kaydi
    P->>P: yeni stok = onceki stok + giris
    P->>DB: urunu ve guncel stok bilgisini kaydet
    P->>SM: record(productId, purchase, miktar, prevStock, nextStock, notes)
    SM->>DB: stock_movements satirini ekle
    P-->>SC: true
    SC-->>UI: basarili flash mesajı
    UI-->>Yonetici: Stok girisi onaylandi
```

## 3. Stok Cikis Diyagrami

```mermaid
sequenceDiagram
    actor Yonetici
    participant UI as Urun/Stock Ekrani
    participant SC as StockController
    participant P as Product
    participant SM as StockMovement
    participant DB as MockDataService

    Yonetici->>UI: Urun sec, cikis miktari gir
    UI->>SC: POST /products/stock-out
    SC->>SC: Auth::requireAuth()
    SC->>SC: Miktari dogrula
    SC->>P: adjustStock(productId, -miktar, sale, manual)
    P->>P: yeni stok = onceki stok - cikis
    alt Yeni stok 0'dan kucuk
        P-->>SC: Yetersiz stok hatasi
        SC-->>UI: hata flash mesaji
    else Yeni stok yeterli
        P->>DB: stok bilgisini guncelle
        P->>SM: record(..., sale, -miktar ...)
        SM->>DB: stok hareketini kaydet
        P-->>SC: true
        SC-->>UI: basarili flash mesaji
    end
```

## 4. POS Satış ve Stok Azaltma

```mermaid
sequenceDiagram
    actor Kasiyer
    participant POS as POS Ekrani
    participant API as ApiPosController
    participant PS as PosService
    participant P as Product
    participant C as Customer
    participant S as Sale
    participant SM as StockMovement

    Kasiyer->>POS: Barkod/urun ve odeme bilgisi gir
    POS->>API: POST /api/v1/pos/checkout
    API->>PS: checkout(data, userId)
    PS->>PS: calculateCart(items, customerId, discount)
    PS->>C: Müşteri indirim bilgisi
    PS->>P: Urun, fiyat, KDV ve stok bilgisi
    PS->>PS: ara toplam, KDV, iskontoyu hesapla
    loop Her sepetteki urun
        PS->>P: adjustStock(productId, -quantity, sale)
        P->>SM: record(sale reference)
    end
    PS->>S: create(saleData, saleItems)
    opt Acik hesap
        PS->>C: adjustBalance(customerId, grandTotal)
    end
    PS-->>API: fis ve toplam bilgi
    API-->>POS: basarili satis sonucu
    POS-->>Kasiyer: fis numarasi ve para ustu
```

## 5. Satis Iadesi ve Stok Iadesi

```mermaid
sequenceDiagram
    actor Yetkili
    participant UI as Satis Detay Ekrani
    participant API as ApiPosController
    participant PS as PosService
    participant S as Sale
    participant P as Product
    participant SM as StockMovement

    Yetkili->>UI: Iade urunu ve miktari gir
    UI->>API: POST /api/v1/pos/sales/{id}/return
    API->>PS: processReturn(saleId, saleItemId, quantity, reason, userId)
    PS->>S: find(saleId)
    PS->>PS: iade edilebilir miktari kontrol et
    alt Geçersiz iadede miktar
        PS-->>API: iade miktar hatası
    else Geçerli iadede
        PS->>S: iade miktarını ve satış durumunu güncelle
        PS->>P: adjustStock(productId, +quantity, sale_return)
        P->>SM: record(return reference)
        PS-->>API: return_no ve refund_amount
    end
    API-->>UI: iade onay sonucu
```

## 6. Ogrenci Siparis ve Kirtasiye Onay Akisi

```mermaid
sequenceDiagram
    actor Ogrenci
    participant Shop as Kampüs Mağazası
    participant SFC as StoreFrontController
    participant OS as OrderService
    participant O as Order
    participant P as Product
    actor KirtasiyeAdmin as Kırtasiye Admini

    Ogrenci->>Shop: Urun ve miktar sec
    Shop->>SFC: POST /store/order
    SFC->>SFC: oturum ve CSRF kontrolu
    SFC->>OS: createOrder(studentId, data)
    OS->>P: urun ve fiyat bilgisi
    OS->>O: createOrder(orderData, items)
    loop Siparis kalemleri
        OS->>P: decreaseStock(productId, quantity)
    end
    O-->>OS: received siparisi ve pickup_code
    OS-->>SFC: siparis detayi
    SFC-->>Ogrenci: Siparişiniz alındı ve Gel-Al kodu

    KirtasiyeAdmin->>SFC: POST /stationery-orders/{id}/approve
    SFC->>SFC: requireStationeryAdmin
    SFC->>O: updateStatus(orderId, approved)
    O-->>SFC: durum guncellendi
    SFC-->>KirtasiyeAdmin: Siparis onaylandı
    SFC-->>Ogrenci: Siparisim ekraninda Onaylandı
```

## 7. Rol ve Panel Yonlendirme

```mermaid
sequenceDiagram
    actor Kullanici
    participant Login as Giris Ekrani
    participant AC as AuthController
    participant Auth as Auth
    participant U as User
    participant Role as Role

    Kullanici->>Login: Kullanici adi/e-posta ve sifre
    Login->>AC: POST /login
    AC->>U: findByUsernameOrEmail()
    AC->>U: verifyPassword()
    AC->>U: updateLastLogin()
    AC->>Auth: login(user)
    Auth->>Role: findBySlug(role_slug)
    Auth->>Auth: oturumdaki user verisini olustur
    Auth->>Auth: homeForCurrentUser()

    alt Genel Admin
        Auth-->>Login: /admin
    else Kirtasiye Yoneticisi
        Auth-->>Login: /stationery-admin
    else Uye/Ogrenci
        Auth-->>Login: /store
    end
```

## 8. Tanimli Durum Degisimleri

```mermaid
stateDiagram-v2
    [*] --> Received: Sipariş oluşturuldu
    Received --> Approved: Kırtasiye yöneticisi onaylar
    Approved --> Preparing: Hazırlık başlar
    Preparing --> Ready: Sipariş hazır
    Ready --> Delivered: Gel-Al teslimi
    Received --> Cancelled: Sipariş iptal
    Approved --> Cancelled: Sipariş iptal
    Preparing --> Cancelled: Sipariş iptal
    Delivered --> [*]
    Cancelled --> [*]
```

## 9. Aktif Teknik Katmanlar

```mermaid
flowchart TB
    V[Views / HTML, Bootstrap, JavaScript] --> C[Controllers]
    C --> S[Services]
    S --> M[Models]
    M --> D[MockDataService / Oturum Deposu]
    C --> A[Auth / CSRF / Role Kontrolu]
    API[REST API Controllers] --> S
    API --> M
```
