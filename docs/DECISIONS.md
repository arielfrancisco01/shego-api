# Decisões do Shego (registo)

| # | Decisão | Estado |
|---|---|---|
| D1 | API nova, do zero, Laravel 13, módulos; sem repositórios genéricos | Aceite (ignorar a API antiga) |
| D2 | MySQL/MariaDB do cPanel | Pendente: versão do cPanel |
| D3 | Autenticação por cookie Sanctum entre `kikis.ao` e `api.kikis.ao` | **Validada** |
| D4 | Comprar exige conta; catálogo (início, listagem, detalhe) é público | **Decidida**: sem checkout de convidado, sem `guest_*` nem tokens de carrinho de convidado |
| D9 | Dinheiro em inteiros + moeda | Assumida |
| D13 | `public_id` ULID nos recursos expostos | Assumida (já usada em `users`) |
| D18 | Só Angola/pt-AO, com `country_code`/`currency` desde já | Assumida |

Consequências de D4: o carrinho do visitante vive no frontend (`localStorage`, como hoje); ao fazer login,
o frontend envia-o para `POST /cart/merge`. O servidor só guarda carrinhos de utilizadores autenticados.
