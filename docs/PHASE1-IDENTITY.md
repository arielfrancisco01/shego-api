# Fase 1 — passo 1: Identidade e autenticação

Sobrepõe estes ficheiros ao projecto (mesma estrutura de pastas). Substitui `app/Models/User.php`.

## 1. Edições manuais
**bootstrap/providers.php** — acrescenta:
```php
App\Providers\ShegoServiceProvider::class,
```
**bootstrap/app.php** — dentro de `->withMiddleware(...)`, junto ao `prepend` que já tens:
```php
$middleware->statefulApi();
```

## 2. .env (local)
```
FRONTEND_URL=http://localhost:5173
CORS_ALLOWED_ORIGINS=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost:5173,localhost:3000,localhost:8080,127.0.0.1:5173
SESSION_DOMAIN=null
SESSION_SAME_SITE=lax
MAIL_MAILER=log
```
Ajusta a porta ao `npm run dev` do teu frontend (a que aparece no browser).

**Produção (api.kikis.ao):**
```
FRONTEND_URL=https://kikis.ao
CORS_ALLOWED_ORIGINS=https://kikis.ao
SANCTUM_STATEFUL_DOMAINS=kikis.ao,www.kikis.ao
SESSION_DOMAIN=.kikis.ao
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

## 3. Correr
```
php artisan migrate
./vendor/bin/pint
./vendor/bin/phpstan analyse --memory-limit=1G
./vendor/bin/pest
```

## 4. Endpoints (prefixo /api/v1; respostas de recurso vêm em { "data": ... })
| Método | Rota | Acesso |
|---|---|---|
| POST | /auth/register | público (10/hora por IP) |
| POST | /auth/login | público (5/min por e-mail+IP) |
| POST | /auth/logout | autenticado |
| POST | /auth/forgot-password · /auth/reset-password | público |
| GET | /auth/email/verify/{id}/{hash} | link assinado → redirecciona para `FRONTEND_URL/email-verification?status=verified\|invalid` |
| POST | /auth/email/verification-notification | autenticado |
| GET · PATCH | /me | autenticado (PATCH: `name`, `phone`) |
| PUT | /me/password | autenticado (`current_password`, `password`, `password_confirmation`) |

## 5. Contrato com o frontend (SPA, cookie)
1. `GET {API}/sanctum/csrf-cookie` com `credentials: 'include'`.
2. Ler o cookie `XSRF-TOKEN` e enviá-lo no header `X-XSRF-TOKEN` em todos os POST/PATCH/PUT/DELETE.
3. `POST /api/v1/auth/login` com `{ email, password }` e `credentials: 'include'`.
4. O frontend precisa de páginas `/reset-password` (lê `token` e `email` da query) e `/email-verification` (lê `status`).
Pedidos de origens fora de `SANCTUM_STATEFUL_DOMAINS` recebem 403 no login (propositado).

## 6. Notas
- `role` e `status` nunca são atribuíveis em massa. Para criar um admin: `php artisan tinker` → `User::where('email','...')->first()->forceFill(['role'=>'admin'])->save()`.
- A verificação de e-mail ainda não é exigida em nenhuma rota; passa a sê-lo no checkout (Fase 2), a confirmar.
- Contas apagadas (soft delete) continuam a ocupar o e-mail: decisão a rever.
