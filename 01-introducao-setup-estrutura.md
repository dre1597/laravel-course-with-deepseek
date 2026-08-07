# 01 — Introdução, Setup & Estrutura

## O que é Laravel

Framework MVC para PHP baseado no Symfony. Convention over configuration. Ciclo de release anual — a versão 13 saiu em março de 2026. Principais novidades: Laravel AI SDK, JSON:API Resources nativo, 50+ PHP attributes, vector search com pgvector, Cache::touch(), Queue routing, route metadata.

## Requisitos

- PHP 8.5+
- Composer 2.8+
- Node 22+ ou Bun (pra assets frontend)
- SQLite (padrão dev) — MySQL 8.4+ ou PostgreSQL 17+ em produção
- Extensões: `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql`, `mbstring`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `sodium`

## Instalação

```shell
composer global require laravel/installer
laravel new example-app
```

O installer pergunta: test framework (Pest/PHPUnit), database (SQLite/MySQL/Postgres), starter kit (none/Breeze/Jetstream).

Ou via Composer direto:

```shell
composer create-project laravel/laravel:^13.0 example-app
```

Pra rodar:

```shell
cd example-app
npm install && npm run build
composer run dev
```

`composer run dev` sobe servidor (`localhost:8000`), Vite e queue worker. Alternativa manual: `php artisan serve`.

## Estrutura de Pastas

```
example-app/
├── app/
│   ├── Http/Controllers/    # Controllers, middleware, form requests
│   ├── Models/              # Eloquent models
│   └── Providers/           # Service providers (AppServiceProvider já vem)
├── bootstrap/
│   ├── app.php              # Bootstrap do framework
│   └── cache/               # Route/services cache
├── config/                  # Arquivos de configuração
├── database/
│   ├── factories/           # Model factories
│   ├── migrations/          # Migrations
│   └── seeders/             # Database seeders
├── public/
│   └── index.php            # Entry point — toda request passa aqui
├── resources/
│   ├── css/                 # CSS fonte (compilado pelo Vite)
│   ├── js/                  # JS fonte
│   └── views/               # Blade templates
├── routes/
│   ├── web.php              # Rotas web (sessão, CSRF, cookies)
│   ├── api.php              # Rotas API (stateless, prefixo /api)
│   └── console.php          # Comandos Artisan closure-based
├── storage/
│   ├── app/                 # Arquivos gerados pela aplicação
│   ├── framework/           # Cache, sessões, views compiladas
│   └── logs/                # Logs
├── tests/                   # Testes Pest ou PHPUnit
├── vendor/                  # Dependências
├── .env                     # Variáveis de ambiente
├── composer.json
└── vite.config.js
```

Diretórios sob demanda — só aparecem quando você gera classes com `make:`: `Console`, `Events`, `Exceptions`, `Jobs`, `Listeners`, `Mail`, `Notifications`, `Policies`, `Rules`.

## Artisan — CLI

```shell
php artisan list                  # Todos os comandos
php artisan make:controller Name  # Gera controller
php artisan make:model Name       # Gera model
php artisan make:migration Name   # Gera migration
php artisan migrate               # Roda migrations pendentes
php artisan tinker                # REPL interativo
php artisan route:list            # Lista rotas registradas
php artisan config:cache          # Cacheia config (produção)
php artisan route:cache           # Cacheia rotas (produção)
php artisan optimize              # Cacheia tudo
```

## Configuração & Ambiente

Configs em `config/*.php`. Valores vêm de `env()` calls que leem o `.env`:

```php
// config/app.php
'debug' => env('APP_DEBUG', false),
'name' => env('APP_NAME', 'Laravel'),
```

Nunca comite `.env` — use `.env.example` como template. Em produção, sempre rode `php artisan config:cache`. Isso mergeia todas as configs num único arquivo, eliminando I/O por request.

## Ciclo de uma Request

1. `public/index.php` → Composer autoload → bootstrap
2. Request entra no HTTP Kernel
3. Pipeline de middleware global
4. Router resolve a rota
5. Middleware da rota executa
6. Controller processa → Response
7. Response volta pela pipeline
8. Response enviada ao cliente

## Hello World

```php
// routes/web.php
Route::get('/', fn () => view('welcome'));

Route::get('/hello', fn () => 'Hello, World!');
```

Acesse `http://localhost:8000/hello`.

Primeira rota customizada com resposta JSON:

```php
Route::get('/status', fn () => response()->json([
    'app' => config('app.name'),
    'env' => app()->environment(),
]));
```

Tinker pra testar rapidinho:

```shell
php artisan tinker
> config('app.name')
> app()->environment()
> collect([1, 2, 3])->map(fn ($n) => $n * 2)
```
