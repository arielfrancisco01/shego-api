# Fatia 4 — Moradas, checkout, encomendas e entregas por terceiros (backend)

Sobrepõe estes ficheiros ao projecto (mesma estrutura de pastas). **Substitui** `app/Modules/Stores/Models/Store.php`
(novos campos de recolha) e `app/Modules/Identity/Enums/UserRole.php` (novo papel `courier`).

## 1. Rotas
Em `routes/api.php`, dentro do grupo `v1`:

```php
Route::get('geo/provinces', [ProvinceController::class, 'index']);

Route::middleware('auth:sanctum')->group(function () {
    // Moradas
    Route::get('me/addresses', [AddressController::class, 'index']);
    Route::post('me/addresses', [AddressController::class, 'store']);
    Route::put('me/addresses/{id}', [AddressController::class, 'update']);
    Route::put('me/addresses/{id}/default', [AddressController::class, 'setDefault']);
    Route::delete('me/addresses/{id}', [AddressController::class, 'destroy']);

    // Checkout e encomendas do cliente
    Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1');
    Route::get('me/orders', [OrderController::class, 'index']);
    Route::get('me/orders/{number}', [OrderController::class, 'show']);
    Route::post('me/orders/{number}/cancel', [OrderController::class, 'cancel']);

    // Entregador (papel "courier")
    Route::get('courier/deliveries', [CourierDeliveryController::class, 'index']);
    Route::get('courier/deliveries/{number}', [CourierDeliveryController::class, 'show']);
    Route::post('courier/deliveries/{number}/claim', [CourierDeliveryController::class, 'claim']);
    Route::post('courier/deliveries/{number}/pickups/{sellerOrder}', [CourierDeliveryController::class, 'pickup']);
    Route::post('courier/deliveries/{number}/confirm', [CourierDeliveryController::class, 'confirm']);
});
```
Imports:
```php
use App\Modules\Geo\Http\Controllers\ProvinceController;
use App\Modules\Identity\Http\Controllers\AddressController;
use App\Modules\Orders\Http\Controllers\CheckoutController;
use App\Modules\Orders\Http\Controllers\OrderController;
use App\Modules\Shipping\Http\Controllers\CourierDeliveryController;
```
(se já tens as rotas de `/me` dentro de outro grupo `auth:sanctum`, podes juntá-las; o importante é não duplicar caminhos).

## 2. Correr
```
php artisan migrate
php artisan db:seed --class=ProvinceSeeder
./vendor/bin/pint
./vendor/bin/phpstan analyse --memory-limit=1G
./vendor/bin/pest
```
**Províncias:** a lista do `ProvinceSeeder` (21) é a da reorganização de 2024 e **tem de ser confirmada** com a fonte oficial.
O município é texto livre por agora.

## 3. Para testar à mão (desenvolvimento)
Criar um entregador e dar morada de recolha às lojas (`php artisan tinker`):
```php
$u = App\Models\User::where('email', 'entregador@exemplo.com')->first();   // cria-o primeiro em /register
$u->forceFill(['role' => 'courier'])->save();

App\Modules\Stores\Models\Store::where('slug', 'passo-certo')->update([
    'phone' => '+244 923 000 000', 'pickup_address' => 'Rua X, bairro Y', 'pickup_reference' => 'Perto de Z',
]);
```
Com `MAIL_MAILER=log`, o e-mail com o código de entrega aparece em `storage/logs/laravel.log`.

## 4. Contrato
| Método | Rota | Notas |
|---|---|---|
| GET | /geo/provinces | `[{ slug, name }]` (público) |
| GET/POST | /me/addresses | lista (preferida primeiro) / cria; 1.ª morada fica preferida |
| PUT/DELETE | /me/addresses/{id} | actualiza / apaga (a preferida passa para outra) |
| PUT | /me/addresses/{id}/default | define a preferida |
| POST | /checkout | **Header `Idempotency-Key`** (10–80 chars). Corpo: `payment_method` (`cash_on_delivery`/`bank_transfer`) e **ou** `address_id` **ou** `address {...}` (+ `save_address`). 201 cria, 200 se repetido |
| GET | /me/orders · /me/orders/{number} | encomendas do cliente; mostra `delivery.code` enquanto a entrega está em curso |
| POST | /me/orders/{number}/cancel | só antes de o entregador recolher; devolve o stock |
| GET | /courier/deliveries?scope=available\|mine | entregador; disponíveis não mostram dados pessoais do cliente |
| POST | /courier/deliveries/{number}/claim | primeiro a reclamar fica; 409 se já atribuída |
| POST | /courier/deliveries/{number}/pickups/{sellerOrderId} | recolha numa loja; à última passa a `in_transit` |
| POST | /courier/deliveries/{number}/confirm `{ code }` | 6 dígitos; 5 erros bloqueiam (429) |

## 5. Regras (as que são PROPOSTAS minhas estão marcadas)
- Comprar exige conta com **e-mail verificado** (403 caso contrário).
- Preços, totais e stock vêm sempre do servidor. O stock **desce na hora da encomenda** e volta se for cancelada.
- Uma encomenda por compra, com uma sub-encomenda por loja. A morada fica **copiada** na encomenda (mudar/apagar a morada não a altera).
- Entrega por terceiros: o entregador vê as lojas a recolher; o cliente recebe um **código de entrega de 6 dígitos (a "assinatura")**
  por e-mail e na página da encomenda; o entregador digita-o ao entregar.
- **PROPOSTA:** em pagamento na entrega, o pagamento passa a `paid` quando o código é confirmado (o entregador recebeu o dinheiro).
  `bank_transfer` fica `pending` até alguém o confirmar (backoffice, fase futura).
- **PROPOSTA:** o custo da entrega é combinado com o entregador: `shipping` = 0 por agora.
- **PROPOSTA:** as lojas ainda não aceitam encomendas na app (área do vendedor, fase futura): o entregador recolhe directamente.
- Comissões: `commission_*` ficam nulos até serem definidas as regras (D8).
