# Fatia 2 — Catálogo de leitura (backend)

Sobrepõe estes ficheiros ao projecto (mesma estrutura de pastas).

## 1. Rotas
Em `routes/api.php`, dentro do grupo `Route::prefix('v1')->middleware('throttle:api')->group(function () { ... })`
(junto às rotas de autenticação), acrescenta:

```php
Route::get('categories', [CategoryController::class, 'index']);
Route::get('products', [ProductController::class, 'index']);
Route::get('products/{slug}', [ProductController::class, 'show']);
Route::get('products/{slug}/related', [ProductController::class, 'related']);
```
e os imports no topo do ficheiro:
```php
use App\Modules\Catalog\Http\Controllers\CategoryController;
use App\Modules\Catalog\Http\Controllers\ProductController;
```

## 2. .env
`APP_URL=http://localhost:8000` (os URLs das imagens saem desta variável) e `php artisan storage:link` (já feito na Fase 0).

## 3. Correr
```
php artisan migrate
php artisan db:seed --class=CatalogSeeder
./vendor/bin/pint
./vendor/bin/phpstan analyse --memory-limit=1G
./vendor/bin/pest
```
O seeder é idempotente (podes correr de novo) e copia as 6 imagens para `storage/app/public/products`.

## 4. Contrato (prefixo /api/v1; resposta de recurso em { "data": ... })
| Método | Rota | Notas |
|---|---|---|
| GET | /categories | `[{ slug, name, position }]`, só activas |
| GET | /products | filtros abaixo; resposta paginada `{ data, links, meta }` |
| GET | /products/{slug} | detalhe com `variants` e `images` |
| GET | /products/{slug}/related?limit=4 | mesma categoria, sem o próprio |

**Filtros de /products:** `q` (nome, categoria ou loja), `category` (nome ou slug: `Acessórios` ou `acessorios`),
`price_min`/`price_max` (**unidades menores**, ex. 2850000 = 28 500 Kz), `on_sale=1`, `rating_min=4.7`, `featured=1`,
`sort` = `featured` (omissão) | `newest` | `popular` | `rating` | `price_asc` | `price_desc`, `per_page` (1–48, omissão 12), `page`.

**Produto:** `id` (ULID), `slug`, `name`, `description`, `brand`, `condition`, `category {slug,name}`, `store {id,slug,name}`,
`price {amount,currency}`, `old_price {amount,currency}|null`, `rating`, `reviews`, `sold`, `stock`, `featured`,
`image` (URL), `images [{url,alt}]`, e (só no detalhe) `variants [{id,sku,attributes,price,old_price,stock}]`.
Dinheiro: inteiros em unidades menores (AOA com 2 casas): 28 500 Kz = `2850000`.

## 5. Regras
Só aparecem produtos `active`, com `published_at` no passado e de lojas `active`.
Os campos `price_amount`, `compare_at_amount` e `stock_total` do produto são desnormalizados das variantes:
chama sempre `RecalculateProductSummary` quando variantes ou stock mudarem (o seeder e, mais tarde, a área do vendedor fazem-no).
