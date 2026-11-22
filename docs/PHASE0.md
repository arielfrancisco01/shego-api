# Shego API — Fase 0 (Fundações) — versão cPanel

Pressupostos (recomendações; muda aqui se discordares):
Laravel 13 · PHP 8.3 (o máximo do teu cPanel; é o mínimo do Laravel 13) · MySQL/MariaDB do cPanel ·
sem Redis, sem S3, sem Docker · cache/filas/sessões em `database` · imagens em disco local ·
monólito modular · dinheiro em inteiros + moeda · `AOA`.
Em aberto: D3 (auth SPA) e D4 (compra como convidado) — bloqueiam a Fase 1.

## Desenvolvimento (no teu computador)
1. `bash setup.sh shego-api` (precisa de PHP >= 8.3, Composer e uma base MySQL/MariaDB local; XAMPP/Laragon servem).
2. **bootstrap/app.php** — acrescenta (junto aos blocos existentes):

```php
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Problem;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->prepend(AssignRequestId::class);
})
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->render(function (Throwable $e, Request $request) {
        if ($request->is('api/*') || $request->expectsJson()) {
            return Problem::fromThrowable($e, $request);
        }
    });
})
```

3. **.env** local:
```
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=db_shego
DB_USERNAME=root
DB_PASSWORD=
CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
FILESYSTEM_DISK=public
MAIL_MAILER=log
```
4. `php artisan migrate && php artisan storage:link && ./vendor/bin/pest && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`

## Produção no cPanel (api.kikis.ao) — checklist
1. **Subdomínio** `api.kikis.ao` (Domínios). Define o *Document Root* para `<pasta-da-app>/public` (a app fica **fora** de `public_html`).
2. **PHP 8.3** para esse subdomínio (MultiPHP Manager). Activa as extensões: `mbstring, pdo_mysql, bcmath, intl, fileinfo, openssl, tokenizer, xml, ctype, curl, zip` e `gd` (ou `imagick`).
3. **Base de dados** (MySQL Database Wizard): cria BD + utilizador. Confirma a versão no phpMyAdmin e diz-me qual é.
4. **.env de produção** (criado à mão no servidor, nunca no Git):
```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.kikis.ao
DB_* (os dados do cPanel)
CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
FILESYSTEM_DISK=public
MAIL_MAILER=smtp   # SMTP de uma conta de e-mail do cPanel
LOG_LEVEL=warning
```
5. **Cron Jobs** (ajusta o caminho do PHP: costuma ser `/opt/cpanel/ea-php83/root/usr/bin/php`):
```
* * * * * cd /home/USER/shego-api && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/USER/shego-api && /opt/cpanel/ea-php83/root/usr/bin/php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```
6. Primeiro deploy por SSH: `php artisan key:generate --force && php artisan migrate --force && php artisan storage:link && php artisan config:cache`.
7. **Deploy automático** (`.github/workflows/deploy.yml`, manual): cria estes *secrets* no GitHub — `DEPLOY_HOST`, `DEPLOY_PORT`, `DEPLOY_USER`, `DEPLOY_KEY` (chave SSH privada), `DEPLOY_PATH`, `PHP_BIN`.
8. HTTPS: activa o AutoSSL do cPanel para `api.kikis.ao`.

## Convenções (valem a partir de agora)
- Controller fino: `FormRequest` → uma **Action** → `Resource`.
- Proibido `$request->all()` e `$guarded = []`.
- Dinheiro só com `App\Shared\Money\Money`. Nunca `float`.
- Erros da API em `application/problem+json`; cada resposta tem `X-Request-Id`.
- Módulos em `app/Modules/<Nome>` com `Actions/ Http/ Models/ Policies/ Enums/`.

## Limites a ter presentes em cPanel
Filas sem worker permanente (cron de 1 em 1 minuto: latência até ~1 min nos e-mails/imagens); sem Redis (cache e filas na BD ficam mais lentas com muito tráfego); limites de memória/tempo para imagens. Se isto apertar, o passo seguinte é um VPS pequeno, sem mudar o código.

## Critério de conclusão da Fase 0
CI verde (Pint, Larastan, Pest, `composer audit`), `GET https://api.kikis.ao/up` a 200, docs OpenAPI em `/docs/api`, filas e scheduler a correr por cron.
