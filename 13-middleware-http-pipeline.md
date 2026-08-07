# 13 — Middleware & HTTP Pipeline

## O Pipeline (modelo onion)

```
Request → [Middleware A → Middleware B → Middleware C → Controller → Middleware C → Middleware B → Middleware A] → Response
```

Cada middleware recebe `$request` e um `$next` closure. Decide se chama `$next($request)` (continua) ou retorna uma response (short-circuit). A response retorna pelo mesmo pipeline, em ordem reversa.

Implementação do Laravel: `array_reduce` que empilha closures de trás pra frente. O resultado é um único callable que executa tudo na ordem certa.

## Criando Middleware

```shell
php artisan make:middleware EnsureUserHasRole
```

```php
// app/Http/Middleware/EnsureUserHasRole.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string $role): void
    {
        if (! $request->user()?->hasRole($role)) {
            abort(403, "Requires {$role} role.");
        }

        $next($request);
    }
}
```

Parâmetros extras (`$role`) são passados na definição da rota: `->middleware('role:admin')`.

### Middleware com $next — padrão

```php
public function handle(Request $request, Closure $next): Response
{
    // PRE — antes do controller
    $response = $next($request);
    // POST — depois do controller
    $response->headers->set('X-Custom', 'value');
    return $response;
}
```

### Short-circuit (sem $next)

```php
public function handle(Request $request, Closure $next): Response
{
    if ($request->header('X-Block') === '1') {
        return response()->json(['error' => 'Blocked'], 403);
    }
    return $next($request);
}
```

### Terminable Middleware

Executa DEPOIS que a response já foi enviada ao cliente. Útil pra logging, analytics, cleanup:

```php
class LogRequestDuration
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $duration = (microtime(true) - LARAVEL_START) * 1000;
        Log::info("{$request->method()} {$request->path()} completed in {$duration}ms");
    }
}
```

Só funciona se o servidor usar FastCGI (PHP-FPM). Com Octane (swoole/frankenphp), o `terminate` não roda — use eventos ou listeners.

## Registrando Middleware

Tudo em `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware) {
    // Global — roda em toda request
    $middleware->append(ForceJsonResponse::class);
    $middleware->prepend(TrustProxies::class);

    // Grupo web (routes/web.php)
    $middleware->web(append: [TrackPageView::class]);

    // Grupo api (routes/api.php)
    $middleware->api(prepend: [ForceJsonResponse::class]);

    // Grupo customizado
    $middleware->appendToGroup('admin', [
        'auth',
        EnsureAdmin::class,
    ]);

    // Alias
    $middleware->alias([
        'role' => EnsureUserHasRole::class,
        'localize' => SetLocale::class,
    ]);

    // Ordem de prioridade (força ordenação específica)
    $middleware->priority([
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\Auth\Middleware\Authenticate::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ]);
});
```

### Grupos padrão

**web:** `EncryptCookies` → `AddQueuedCookiesToResponse` → `StartSession` → `ShareErrorsFromSession` → `PreventRequestForgery` → `SubstituteBindings`

**api:** `ThrottleRequests` → `SubstituteBindings`

### Atribuindo a Rotas

```php
// Rota única
Route::get('/admin', fn () => ...)->middleware(['auth', 'role:admin']);

// Grupo
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', fn () => ...);
    Route::get('/settings', fn () => ...);
});

// Resource
Route::apiResource('posts', PostController::class)
    ->middlewareFor(['store', 'update', 'destroy'], 'auth:sanctum');
```

### Excluir middleware em rota

```php
// Excluir global CSRF pra webhooks
Route::post('/stripe/webhook', fn () => ...)
     ->withoutMiddleware([PreventRequestForgery::class]);

// Excluir todo um grupo
Route::withoutMiddleware('web')->group(function () { ... });
```

Só remove route middleware, não global.

## Atributos no Controller (Laravel 13)

```php
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Routing\Controllers\WithoutMiddleware;
use Illuminate\Routing\Controllers\HasMiddleware;

#[Middleware('auth')]
class PostController extends Controller implements HasMiddleware
{
    #[Middleware('can:update,post')]
    public function update(Post $post) { ... }

    #[WithoutMiddleware(['auth'])]
    public function publicFeed() { ... }
}
```

`#[Middleware]` no nível da classe aplica a todos os métodos. `#[WithoutMiddleware]` remove — só route middleware, não global.

## Pipeline Interno (o que acontece de fato)

1. `public/index.php` → carrega autoload + bootstrap
2. 6 bootstrappers rodam em ordem: `.env` → `config/` → exception handler → Facades → `register()` providers → `boot()` providers
3. Kernel constrói a pipeline de middleware
4. **Global middleware** roda (ex: `TrustProxies`, `PreventRequestsDuringMaintenance`)
5. **Route middleware** roda: `SubstituteBindings` faz route matching + model binding
6. **Route-specific middleware** roda (auth, can, custom)
7. Controller executa
8. Response volta pelo pipeline (em ordem reversa)
9. Cada middleware pode inspecionar/modificar a response na volta

Por que routing acontece DENTRO do pipeline? Porque precisa de framework bootado: DB pra model binding, auth pra user, etc. Não dá pra resolver rota antes de ter tudo pronto.

## Middleware Params em Rotas

```php
Route::get('/posts/{post}', fn () => ...)->middleware('can:view,post');
// 'view' → método da policy, 'post' → nome do parâmetro de rota

Route::get('/admin', fn () => ...)->middleware('role:admin,editor');
// 'admin', 'editor' → passados como $role, $role2 no handle()
```

## Exceções no Middleware

Se um middleware lança exceção ANTES de chamar `$next`, ela não passa pelo pipeline — vai direto pro exception handler. Se lança DEPOIS (na volta), o handler pega normalmente.

Pra capturar exceções dentro do pipeline e retornar response controlada:

```php
public function handle(Request $request, Closure $next): Response
{
    try {
        return $next($request);
    } catch (ThrottleException $e) {
        return response()->json(['error' => 'Rate limit hit'], 429);
    }
}
```

## Resumo

- Middleware é onion: entra antes do controller, sai depois
- `handle($request, $next)` — chamar `$next($request)` ou short-circuit
- `terminate()` roda após response enviada (só PHP-FPM)
- Registro em `bootstrap/app.php`: global (`append`/`prepend`), grupos (`web`/`api`/custom), aliases
- Ordem importa: auth → authorize → validation → controller
- `#[Middleware]` nos controllers (Laravel 13) — mais declarativo que rotas
- `withoutMiddleware()` remove route middleware, não global
- Routing acontece dentro do pipeline — precisa do framework bootado
- `php artisan route:cache` reduz 5-15ms do matching em produção
