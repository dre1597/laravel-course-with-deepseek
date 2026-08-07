# 11 — API REST

## Estrutura Base

```php
// routes/api.php — todas as rotas prefixadas com /api automaticamente
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::apiResource('posts', PostController::class);
});
```

Rotas em `api.php` são stateless — sem sessão, sem CSRF. Middleware throttle + api por padrão.

## API Versioning

```php
// routes/api.php
Route::prefix('v1')->group(function () {
    Route::apiResource('posts', Api\V1\PostController::class);
});

Route::prefix('v2')->group(function () {
    Route::apiResource('posts', Api\V2\PostController::class);
    Route::apiResource('tags', Api\V2\TagController::class);
});
```

Ou pastas dedicadas: `routes/api/v1.php`, `routes/api/v2.php` — registre em `bootstrap/app.php`:

```php
->withRouting(
    api: __DIR__.'/../routes/api.php',
    apiPrefix: 'api/v1',
    then: function () {
        Route::prefix('api/v2')
            ->middleware('api')
            ->group(base_path('routes/api/v2.php'));
    },
)
```

## API Resources (formato simples)

Gerar:

```shell
php artisan make:resource PostResource
php artisan make:resource PostCollection --collection
```

```php
// app/Http/Resources/PostResource.php
namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'         => $this->id,
            'title'      => $this->title,
            'slug'       => $this->slug,
            'body'       => $this->excerpt(),
            'author'     => new UserResource($this->whenLoaded('user')),
            'tags'       => TagResource::collection($this->whenLoaded('tags')),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }

    private function excerpt(int $length = 200): string
    {
        return Str::limit($this->body, $length);
    }
}
```

Uso:

```php
// Item único
return new PostResource($post);
return PostResource::make($post);

// Coleção
return PostResource::collection($posts);

// Paginação (adiciona links + meta)
return PostResource::collection(Post::paginate(20));
```

Response paginada:

```json
{
    "data": [...],
    "links": { "first": "...", "last": "...", "prev": "...", "next": "..." },
    "meta": { "current_page": 1, "from": 1, "last_page": 5, "per_page": 20, "total": 93 }
}
```

### Condicionais no Resource

```php
// Só inclui se relação foi carregada
'author' => new UserResource($this->whenLoaded('user')),

// Baseado em condição
'admin_notes' => $this->when($request->user()?->isAdmin(), $this->admin_notes),

// Merge condicional
$this->mergeWhen($request->user()?->isPremium(), [
    'analytics' => new AnalyticsResource($this->analytics),
]),

// Sempre presente se loaded, null se não
'author' => new UserResource($this->whenLoaded('user')),
$this->whenHas('published_at'),
```

## JSON:API Resources (Laravel 13 — spec-compliant)

Recurso nativo que segue a [JSON:API spec](https://jsonapi.org/). Headers automáticos, relationships, sparse fieldsets, includes.

```shell
php artisan make:resource PostResource --json-api
```

```php
namespace App\Http\Resources;

use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class PostResource extends JsonApiResource
{
    public function toAttributes($request): array
    {
        return [
            'title'        => $this->title,
            'slug'         => $this->slug,
            'body'         => $this->body,
            'is_published' => fn () => $this->published_at !== null,  // lazy
            'created_at'   => $this->created_at->toISOString(),
            'updated_at'   => $this->updated_at->toISOString(),
        ];
    }

    public function toRelationships($request): array
    {
        return [
            'author'   => fn () => UserResource::make($this->user),
            'comments' => fn () => CommentResource::collection($this->comments),
            'tags'     => fn () => TagResource::collection($this->tags),
        ];
    }
}
```

Uso no controller:

```php
return PostResource::make($post);
return PostResource::collection(Post::with('user')->paginate(20));

// Atalho no model
return $post->toResource(PostResource::class);
return Post::paginate(20)->toResourceCollection(PostResource::class);
```

Response formato JSON:API:

```json
{
    "data": {
        "type": "posts",
        "id": "1",
        "attributes": {
            "title": "Hello World",
            "slug": "hello-world",
            "body": "Full content...",
            "is_published": true,
            "created_at": "2026-08-01T12:00:00.000000Z",
            "updated_at": "2026-08-01T12:00:00.000000Z"
        },
        "relationships": { ... },
        "links": { "self": "/api/v1/posts/1" }
    },
    "included": [...]
}
```

`Content-Type: application/vnd.api+json` é setado automaticamente.

### Sparse Fieldsets

Cliente solicita apenas campos específicos:

```
GET /api/posts?fields[posts]=title,slug,created_at
GET /api/posts?fields[posts]=title&fields[users]=name
```

O framework filtra automaticamente — você não precisa implementar nada.

### Includes (relacionamentos)

```
GET /api/posts/1?include=author,comments
GET /api/posts?include=author.tags
```

Relationships só são serializadas se solicitadas pelo cliente.

### Limite de profundidade

```php
// AppServiceProvider::boot()
JsonApiResource::maxRelationshipDepth(3);
```

### Links & Meta

```php
public function toLinks($request): array
{
    return [
        'self' => route('api.posts.show', $this),
        'related' => url('/posts/' . $this->slug),
    ];
}

public function toMeta($request): array
{
    return [
        'word_count' => str_word_count($this->body),
    ];
}
```

## Controller API Pattern

```php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePostRequest;
use App\Http\Requests\UpdatePostRequest;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class PostController extends Controller
{
    use AuthorizesRequests;

    public function index(): PostResourceCollection
    {
        $posts = Post::with('user')->latest()->paginate(20);
        return PostResource::collection($posts);
    }

    public function store(StorePostRequest $request): PostResource
    {
        $post = $request->user()->posts()->create($request->safe()->all());
        return PostResource::make($post->load('user'));
    }

    public function show(Post $post): PostResource
    {
        return PostResource::make($post->load(['user', 'tags']));
    }

    public function update(UpdatePostRequest $request, Post $post): PostResource
    {
        $this->authorize('update', $post);
        $post->update($request->safe()->all());
        return PostResource::make($post->fresh('user'));
    }

    public function destroy(Post $post): JsonResponse
    {
        $this->authorize('delete', $post);
        $post->delete();
        return response()->noContent(); // 204
    }
}
```

## Error Handling

Formato consistente pra erros:

```php
// app/Exceptions/Handler.php
use Illuminate\Auth\AuthenticationException;
use Illuminate\Validation\ValidationException;

public function register(): void
{
    $this->renderable(function (AuthenticationException $e, $request) {
        return response()->json([
            'error' => [
                'code'    => 'UNAUTHENTICATED',
                'message' => 'Authentication required.',
            ],
        ], 401);
    });

    $this->renderable(function (ValidationException $e, $request) {
        return response()->json([
            'error' => [
                'code'    => 'VALIDATION_FAILED',
                'message' => 'The given data was invalid.',
                'errors'  => $e->errors(),
            ],
        ], 422);
    });

    $this->renderable(function (Throwable $e, $request) {
        if (! $request->is('api/*')) return null;

        $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;

        return response()->json([
            'error' => [
                'code'    => $status === 404 ? 'NOT_FOUND' : 'SERVER_ERROR',
                'message' => $status === 404 ? 'Resource not found.' : 'Internal server error.',
                'trace_id' => $request->header('X-Request-ID'),
            ],
        ], $status);
    });
}
```

Para APIs, o Laravel 13 já retorna JSON automaticamente pra requisições com `Accept: application/json` (apiResource no `routes/api.php` já seta isso). Você customiza os handlers acima pra padronizar o formato.

Pra erros de model binding (model não encontrado):

```php
// AppServiceProvider::boot()
MissingValue::preventAccess(); // estoura erro em vez de retornar null
```

## Rate Limiting Avançado

```php
// AppServiceProvider::boot()
RateLimiter::for('api', function (Request $request) {
    return Limit::perMinute(60)->by(
        $request->user()?->id ?: $request->ip()
    );
});

RateLimiter::for('expensive-report', function (Request $request) {
    return Limit::perMinute(5)->by($request->user()?->id);
});

RateLimiter::for('login', function (Request $request) {
    return Limit::perMinute(5)
        ->by($request->input('email') . '|' . $request->ip())
        ->response(fn () => response()->json([
            'error' => ['code' => 'RATE_LIMITED', 'message' => 'Too many attempts. Try again later.'],
        ], 429));
});
```

Headers de rate limit na response: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `Retry-After`.

## Paginação em APIs

```php
// Page-based (clássica)
Post::query()->paginate(20);
// Response: { data: [...], links: {...}, meta: { current_page, last_page, per_page, total } }

// Cursor-based (melhor pra APIs infinitas — performático)
Post::query()->cursorPaginate('id', 20);
// Response: { data: [...], links: { next: "...?cursor=..." }, meta: { per_page, next_cursor, has_more } }

// Simple (só prev/next, sem total — mais rápido sem COUNT)
Post::query()->simplePaginate(20);
```

## Query String Filters (com Spatie Laravel Query Builder)

Pra APIs mais complexas, use `spatie/laravel-query-builder`:

```shell
composer require spatie/laravel-query-builder
```

```php
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\AllowedFilter;

class PostController extends Controller
{
    public function index()
    {
        $posts = QueryBuilder::for(Post::class)
            ->allowedFilters([
                AllowedFilter::exact('status'),
                AllowedFilter::partial('title'),
                AllowedFilter::scope('published'),
            ])
            ->allowedSorts(['title', 'created_at'])
            ->allowedIncludes(['user', 'tags'])
            ->defaultSort('-created_at')
            ->paginate(20);

        return PostResource::collection($posts);
    }
}
```

Uso do cliente:

```
GET /api/posts?filter[status]=published&filter[title]=laravel&sort=-title&include=user
```

Spatie Query Builder + JSON:API Resources do Laravel 13 formam um stack completo: Spatie cuida da query parsing, Laravel cuida da serialização.

## Resumo

- `routes/api.php` agrupa rotas stateless com prefixo `/api`
- Versione com prefixo: `api/v1`, `api/v2`
- API Resources formam uma camada de serialização entre models e JSON
- JSON:API Resources (Laravel 13) pra APIs spec-compliant com fieldsets, includes e headers automáticos
- Controller API: FormRequest → autorização → operação → Resource
- Erro consistente: `{ error: { code, message, errors?, trace_id? } }`
- Rate limiting por user ID ou IP + resposta customizada
- Cursor pagination pra dados sem fim; Spatie Query Builder pra filtros complexos
- `$this->authorize()` explícito no controller API (atributo `#[Authorize]` funciona melhor no web)
