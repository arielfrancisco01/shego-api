# "Usar a minha localização actual" — preenchimento automático da morada (backend)

Sobrepõe estes ficheiros ao projecto. **Substitui `config/shego.php`** (acrescenta o bloco `geocoding`; o `frontend_url`
passa a ter por omissão a porta 8080).

## 1. Rota
Em `routes/api.php`, dentro do grupo `auth:sanctum` do `v1`:
```php
Route::get('geo/reverse', [ReverseGeocodeController::class, 'show'])->middleware('throttle:20,1');
```
e o import: `use App\Modules\Geo\Http\Controllers\ReverseGeocodeController;`

## 2. .env
```
GEOCODER_USER_AGENT="Shego/1.0 (o-teu-email@dominio.ao)"
```
O serviço público do OpenStreetMap (Nominatim) **exige** um User-Agent que identifique a aplicação com um contacto real e
limita o uso a cerca de 1 pedido por segundo. Serve para o início; com muito tráfego, troca por um serviço próprio ou pago
(`GEOCODER_URL`, desde que devolva o mesmo formato) — o resto do código não muda.

## 3. Como funciona
`GET /api/v1/geo/reverse?lat=..&lng=..` (autenticado, 20/min) → `{ data: { province: {slug,name}|null, municipality, neighbourhood, street } }`.
Campos que o serviço não identifica vêm a `null` e o utilizador preenche-os à mão. Resultados em cache durante 1 dia (precisão ~11 m).
Se o serviço externo falhar, responde 503 e o utilizador escreve a morada.

## 4. Limites a conhecer
- A cobertura de ruas e bairros do OpenStreetMap em Angola é **irregular**: a província costuma vir certa; município, bairro e rua nem sempre.
- Num computador (sem GPS) o navegador usa Wi-Fi/IP e a localização pode estar a quilómetros do sítio real.
- O mapeamento dos campos foi escrito a partir do formato documentado do serviço, **sem o testar com respostas reais de Angola**.
  Se um campo vier mal preenchido, envia-me a resposta bruta (a aba Network do navegador mostra a do `/geo/reverse`;
  para ver a original, `php artisan tinker` → `Http::get('https://nominatim.openstreetmap.org/reverse', ['format'=>'jsonv2','lat'=>-8.83,'lon'=>13.23,'addressdetails'=>1])->json()`) e ajusto.
