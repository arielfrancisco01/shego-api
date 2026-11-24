# Fatia 3 — Sacola e favoritos no servidor (backend)

Sobrepõe estes ficheiros ao projecto (mesma estrutura de pastas). Substitui `ListProducts.php` e
`ListProductsRequest.php` (acrescentam o filtro `slugs`).

## 1. Rotas
Em `routes/api.php`, dentro do grupo `v1`, acrescenta:

```php
Route::middleware('auth:sanctum')->group(function () {
    Route::get('cart', [CartController::class, 'show']);
    Route::put('cart/items', [CartController::class, 'setItem']);
    Route::delete('cart', [CartController::class, 'clear']);
    Route::post('cart/merge', [CartController::class, 'merge']);

    Route::get('me/favorites', [FavoriteController::class, 'index']);
    Route::post('me/favorites/merge', [FavoriteController::class, 'merge']);
    Route::put('me/favorites/{slug}', [FavoriteController::class, 'store']);
    Route::delete('me/favorites/{slug}', [FavoriteController::class, 'destroy']);
});
```
e os imports:
```php
use App\Modules\Cart\Http\Controllers\CartController;
use App\Modules\Catalog\Http\Controllers\FavoriteController;
```

## 2. Correr
```
php artisan migrate
./vendor/bin/pint
./vendor/bin/phpstan analyse --memory-limit=1G
./vendor/bin/pest
```

## 3. Contrato (todas as rotas exigem sessão)
| Método | Rota | Corpo | Resposta |
|---|---|---|---|
| GET | /cart | — | `{ data: { items, item_count, subtotal } }` |
| PUT | /cart/items | `{ product: slug, variant_id?: ulid, quantity: 0..10 }` | sacola; **define** a quantidade (0 remove) |
| DELETE | /cart | — | sacola vazia |
| POST | /cart/merge | `{ items: [{ product, quantity 1..10 }] }` | sacola; soma, limita ao stock, ignora linhas inválidas |
| GET | /me/favorites | — | produtos (como em /products), mais recentes primeiro |
| PUT | /me/favorites/{slug} | — | 204, idempotente; 404 se o produto não estiver visível |
| DELETE | /me/favorites/{slug} | — | 204, idempotente |
| POST | /me/favorites/merge | `{ slugs: [...] }` | lista de favoritos |
| GET | /products?slugs=a,b,c | — | só esses produtos (máx. 48); usado para mostrar linhas da sacola e favoritos |

**Linha da sacola:** `{ product (slug), variant_id, quantity, available, unit_price, line_total }`. Os preços são sempre
os actuais do servidor; o cliente nunca os envia. Erros de stock: 422 com `errors.quantity`.

## 4. Regras
- Máximo de 10 unidades por linha. Quantidade acima do stock disponível (`stock_on_hand − stock_reserved`) é recusada.
- Sem `variant_id`, usa a primeira variante activa com stock (o catálogo actual tem uma por produto).
- Linhas cujo produto deixou de estar visível desaparecem da resposta (não bloqueiam a sacola).
- Visitantes não têm sacola no servidor (D4): guardam-na no navegador e fundem-na ao iniciar sessão.
