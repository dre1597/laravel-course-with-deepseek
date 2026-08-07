# Projeto 03 — URL Shortener

**Conceitos aplicados:** Redirects, cache, rate limit, analytics simples, API

## Objetivo

Construir um encurtador de URLs estilo bit.ly. Foco em cache, redirecionamento rápido e contador de cliques.

## Funcionalidades

- Encurtar URL (gera código curto único, ex: `aB3xQ`)
- Redirecionar código curto → URL original (301)
- Contabilizar cliques
- Estatísticas básicas: total de cliques por link, últimos 30 dias
- API + interface web simples (Blade, sem SPA)

## Schema

```
urls: id, user_id (nullable FK), original_url, short_code (unique, index), title (nullable), clicks (default 0), created_at, updated_at
url_visits: id, url_id (FK), ip_address, user_agent, referer, visited_at
```

## Rotas

```
GET  /                        → form de encurtamento
POST /shorten                 → cria link encurtado → mostra resultado
GET  /{shortCode}             → redireciona pra URL original
GET  /{shortCode}/stats       → estatísticas do link
GET  /api/shorten              → API (POST) cria link
```

## Passo a passo

### Passo 1 — Setup + Model

```shell
php artisan make:model Url -m
php artisan make:model UrlVisit -m
```

Defina migrations com índice em `short_code` e `clicks`.

### Passo 2 — Encurtamento (TDD)

```php
it('creates a short URL')
    ->post('/shorten', ['url' => 'https://laravel.com/docs'])
    ->assertOk()
    ->assertJsonPath('short_url', fn ($v) => str_contains($v, url('/').'/'));

it('generates unique short codes')
    ->defer(fn () => Url::factory()->create(['short_code' => 'abc123']))
    ->post('/shorten', ['url' => 'https://example.com'])
    ->assertOk();

it('validates URL format')
    ->post('/shorten', ['url' => 'not-a-url'])
    ->assertUnprocessable();

it('returns existing short URL for duplicate')
    ->defer(fn () => Url::factory()->create(['original_url' => 'https://example.com', 'short_code' => 'abc']))
    ->post('/shorten', ['url' => 'https://example.com'])
    ->assertJsonPath('short_code', 'abc');
```

Gere `short_code` com 6 caracteres aleatórios (`Str::random(6)`) com retry em colisão.

### Passo 3 — Redirecionamento

```php
it('redirects short code to original URL')
    ->defer(fn () => Url::factory()->create(['short_code' => 'abc123', 'original_url' => 'https://laravel.com']))
    ->get('/abc123')
    ->assertRedirect('https://laravel.com');

it('returns 404 for unknown code')
    ->get('/nonexistent')
    ->assertNotFound();
```

### Passo 4 — Contabilizar cliques

Incremente `clicks` e registre `UrlVisit` no redirect.

**Importante:** não faça isso sincronamente no redirect — enfileire um job `TrackVisit`:

```php
#[Connection('redis')]
#[Queue('analytics')]
class TrackVisit implements ShouldQueue
{
    public function __construct(
        public int $urlId,
        public string $ip,
        public ?string $userAgent,
        public ?string $referer,
    ) {}

    public function handle(): void
    {
        Url::where('id', $this->urlId)->increment('clicks');
        UrlVisit::create([...]);
    }
}
```

### Passo 5 — Cache no redirect

Cacheie o mapeamento `short_code → original_url`:

```php
public function redirect(string $shortCode): RedirectResponse
{
    $url = Cache::remember("url:{$shortCode}", now()->addHours(24), fn () =>
        Url::where('short_code', $shortCode)->firstOrFail()
    );

    TrackVisit::dispatch($url->id, request()->ip(), request()->userAgent(), request()->header('Referer'));

    return redirect()->away($url->original_url, 301);
}
```

Quando a URL for deletada, limpe o cache.

### Passo 6 — Estatísticas

```php
it('shows click count')
    ->defer(fn () => Url::factory()->create(['short_code' => 'abc', 'clicks' => 42]))
    ->get('/abc/stats')
    ->assertOk()
    ->assertSee('42');
```

Mostre: URL original, criada em, total de cliques, gráfico simples (dias vs cliques nos últimos 30 dias).

### Passo 7 — Rate limiting

Limite criação de URLs: 10 por minuto por IP (visitantes) ou 60 por minuto (autenticado).

### Passo 8 — API

Repita a funcionalidade de encurtamento como API (`POST /api/shorten` com `Accept: application/json`). Use o mesmo `ShortenRequest`, retorne `JsonResource`.

## Critérios de aceite

- [ ] Redirecionamento cacheado com TTL 24h
- [ ] Jobs de analytics em fila separada (`analytics` queue)
- [ ] Códigos curtos são case-sensitive, 6 chars, alfanuméricos
- [ ] URL duplicada retorna código existente
- [ ] Rate limit: 10/min anônimo, 60/min autenticado
- [ ] Stats mostra dados corretos dos últimos 30 dias
- [ ] Testes cobrem: criação, redirect, 404, duplicate, validação, cache hit
