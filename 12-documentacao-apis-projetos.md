# 12 — Documentação de APIs & Projetos

## Documentação de API com Scramble

Scramble gera OpenAPI 3.1 automaticamente lendo seu código — routes, validation rules, type hints, API Resources. Zero annotations manuais.

### Instalação

```shell
composer require dedoc/scramble
```

Pronto. Auto-discovery registra o service provider. Duas rotas expostas:

- `GET /docs/api` — Swagger UI interativa
- `GET /docs/api.json` — OpenAPI spec em JSON

Restrito ao ambiente `local` por padrão. Pra liberar em staging:

```php
// AppServiceProvider::boot()
Gate::define('viewApiDocs', fn () => true);
```

### O que o Scramble lê automaticamente

- **Rotas** de `routes/api.php` — prefixo `api` por padrão
- **Validation rules** dos FormRequests — gera schema do request body
- **Type hints** dos parâmetros — path/query params
- **API Resources** — estrutura da response
- **Route Model Binding** — documenta `{model}` como path param

### Customização

Publicar config:

```shell
php artisan vendor:publish --provider="Dedoc\Scramble\ScrambleServiceProvider" --tag="scramble-config"
```

```php
// config/scramble.php
return [
    'api_path' => 'api/v1',                // prefixo das rotas documentadas
    'api_domain' => null,                   // null = domínio atual
    'info' => [
        'title'       => 'Blog API',
        'description' => 'API do blog — gerencie posts, comentários e usuários.',
        'version'     => '1.0.0',
    ],
    'servers' => [
        'local' => 'http://localhost:8000',
        'staging' => 'https://staging-api.example.com',
    ],
];
```

### PHPDoc pra enriquecer

Scramble funciona sem nenhuma annotation, mas PHPDoc melhora os títulos e descrições:

```php
/**
 * List all published posts.
 *
 * Returns a paginated list of posts. Only published posts are included.
 * Supports filtering by category and sorting by title or date.
 */
public function index()
{
    return PostResource::collection(Post::published()->paginate());
}

/**
 * Create a new post.
 *
 * Creates a new post for the authenticated user.
 * The slug is auto-generated from the title if not provided.
 */
public function store(StorePostRequest $request)
{
    $post = $request->user()->posts()->create($request->safe()->all());
    return PostResource::make($post);
}

/**
 * Update an existing post.
 *
 * Only the post owner can update it. The slug will be regenerated
 * if the title changes unless explicitly provided.
 */
public function update(UpdatePostRequest $request, Post $post)
{
    $this->authorize('update', $post);
    $post->update($request->safe()->all());
    return PostResource::make($post->fresh());
}
```

A primeira linha do PHPDoc vira `summary`; o texto seguinte vira `description`. `@param` e `@return` refinam os tipos inferidos.

### Excluir rotas

```php
use Dedoc\Scramble\Attributes\ExcludeRouteFromDocs;

class PostController extends Controller
{
    #[ExcludeRouteFromDocs]
    public function internalWebhook(Request $request) { ... }
}
```

### Rotas Customizadas

```php
// AppServiceProvider::boot()
Scramble::configure()
    ->routes(fn (RouteCollector $routes) => $routes->except('api/internal/*'))
    ->expose(ui: '/docs/api', document: '/docs/openapi.json');
```

### Exportar OpenAPI Spec

```shell
php artisan scramble:export
# Gera openapi.json — útil pra CI, client generators, Postman import
```

## Documentação de Projeto com MkDocs

MkDocs gera site estático de documentação a partir de Markdown. Melhor que README monolítico.

### Setup

```shell
pip install mkdocs mkdocs-material
mkdocs new docs
cd docs && mkdocs serve  # http://localhost:8000
```

### Estrutura

```
docs/
├── mkdocs.yml
├── index.md               # Home
├── getting-started.md
├── architecture/
│   ├── overview.md
│   ├── database.md
│   └── adrs/              # Architecture Decision Records
│       ├── 001-use-eloquent.md
│       └── 002-sanctum-for-auth.md
├── api/
│   └── openapi.json       # Scramble export
└── deployment.md
```

### mkdocs.yml

```yaml
site_name: Blog Platform Docs
theme:
  name: material
  features:
    - navigation.tabs
    - navigation.sections
    - content.code.copy
nav:
  - Home: index.md
  - Getting Started: getting-started.md
  - Architecture:
      - Overview: architecture/overview.md
      - Database Schema: architecture/database.md
      - ADRs: architecture/adrs/
  - API: /docs/api.json
  - Deployment: deployment.md
```

### Deploy

```shell
mkdocs build        # gera site/ estático
mkdocs gh-deploy    # publica no GitHub Pages
```

## ADRs — Architecture Decision Records

Documenta decisões de arquitetura com contexto e trade-offs. Um arquivo Markdown por decisão:

```markdown
# ADR 001: Usar Eloquent em vez de Raw SQL

**Status:** accepted
**Date:** 2026-08-01

## Context

Precisávamos de ORM pra modelar domínio de blog com relações complexas.

## Decision

Usar Eloquent nativo do Laravel.

## Consequences

- **Positivo:** Zero dependências extras, integração total com migrations, factories, policies
- **Negativo:** Acoplamento ao ActiveRecord, difícil testar queries isoladas do banco
- **Risco:** N+1 queries se o time não usar eager loading
```

Formato simplificado, sem cerimônia. O valor tá no contexto da decisão e nos trade-offs documentados.

## PHPDoc no Código

Laravel não tem types estritos por padrão, mas você pode (e deve) usar type hints do PHP:

```php
// Bom — union type + generics PHPDoc
/**
 * @param  array<string, mixed>  $attributes
 * @return \Illuminate\Database\Eloquent\Collection<int, Post>
 */
public function findPublished(array $attributes): Collection
{
    return Post::where($attributes)->whereNotNull('published_at')->get();
}
```

PHPStan/Larastan validam essas docblocks em CI:

```shell
composer require --dev larastan/larastan
```

```neon
# phpstan.neon
includes:
    - vendor/larastan/larastan/extension.neon
parameters:
    level: 8
    paths:
        - app/
        - database/
```

```shell
./vendor/bin/phpstan analyse
```

## README Essencial

TODO projeto precisa de README conciso com:

1. Nome e descrição (1 frase)
2. Requisitos (PHP 8.5, Composer, Node, DB)
3. Setup rápido (`composer install`, `cp .env.example .env`, `php artisan key:generate`, `php artisan migrate --seed`, `composer run dev`)
4. Comandos (`php artisan test`, `php artisan pint`, `php artisan stan`)
5. Links pra docs, API docs, board

Nada de muralha de texto. Quem abre o README quer rodar o projeto em 2 minutos.

## Resumo

- Scramble gera OpenAPI automático — lê código, não annotations
- PHPDoc enriquece, mas não é obrigatório — primeira linha = summary, resto = description
- Exporte `openapi.json` pra CI, client generators, Postman
- MkDocs + Material pra documentação de projeto — Markdown simples, site bonito
- ADRs documentam decisões de arquitetura com contexto real
- PHPStan/Larastan pra validar types e docblocks em CI
- README enxuto: o que é, como roda, comandos úteis
