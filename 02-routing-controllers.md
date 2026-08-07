# 02 — Routing & Controllers

## Route Files

Três arquivos padrão em `routes/`:

- **`web.php`** — middleware `web` (sessão, CSRF, cookies, encrypt)
- **`api.php`** — middleware `api` (stateless, throttle), prefixo `/api` automático
- **`console.php`** — comandos Artisan closure-based

O carregamento é definido em `bootstrap/app.php`. O `api.php` só existe depois de rodar `php artisan install:api` (instala Sanctum + cria o arquivo).

## HTTP Methods Básicos

```php
Route::get('/users', [UserController::class, 'index']);
Route::post('/users', [UserController::class, 'store']);
Route::put('/users/{user}', [UserController::class, 'update']);
Route::patch('/users/{user}', [UserController::class, 'update']);
Route::delete('/users/{user}', [UserController::class, 'destroy']);
```

Atalhos para rotas comuns:

```php
Route::redirect('/here', '/there', 301);
Route::permanentRedirect('/old', '/new');
Route::view('/welcome', 'welcome', ['name' => 'Taylor']);
```

Match e any:

```php
Route::match(['get', 'post'], '/form', FormController::class);
Route::any('/webhook', WebhookController::class);
```

## Route Parameters

```php
Route::get('/users/{id}', fn (string $id) => "User {$id}");

// Parâmetro opcional — o ? é literal, default deve ser fornecido
Route::get('/posts/{post}/comments/{comment?}', fn (string $post, string $comment = null) => "…");
```

Constraint com regex ou helpers:

```php
Route::get('/users/{id}', fn (string $id) => "...")->where('id', '[0-9]+');
Route::get('/users/{id}/{name}', fn (...) => "...")->whereNumber('id')->whereAlpha('name');
```

Constraints globais no boot do `AppServiceProvider`:

```php
Route::pattern('id', '[0-9]+');
```

## Route Model Binding

Binding implícito — Laravel resolve o model pelo type-hint:

```php
Route::get('/users/{user}', fn (User $user) => $user->email);
// /users/1 → resolve User::find(1), 404 se não existir
```

Binding por coluna diferente do ID:

```php
Route::get('/posts/{post:slug}', fn (Post $post) => $post->title);
```

Enum binding (PHP 8.1+):

```php
use App\Enums\Category;

Route::get('/categories/{category}', fn (Category $category) => $category->value);
```

Binding explícito — registre no `AppServiceProvider` quando a lógica de resolução é customizada:

```php
// AppServiceProvider::boot()
Route::model('user', User::class);

Route::bind('user', fn (string $value) => User::where('username', $value)->firstOrFail());
```

Se o modelo usa soft deletes e você quer incluir trashed:

```php
Route::bind('user', fn (string $value) => User::withTrashed()->findOrFail($value));
```

## Named Routes

```php
Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
```

Uso em views/controllers:

```php
$url = route('profile');
$redirect = redirect()->route('profile');
```

Use nomes significativos pra não acoplar as views à estrutura de URLs.

## Route Groups

Compartilham atributos entre múltiplas rotas:

```php
Route::prefix('admin')
    ->middleware(['auth', 'verified'])
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', fn () => view('admin.dashboard'))->name('dashboard');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    });
// URL: /admin/dashboard, nome: admin.dashboard
```

Controller compartilhado no grupo (Laravel 13):

```php
Route::controller(OrderController::class)->group(function () {
    Route::get('/orders/{id}', 'show');
    Route::post('/orders', 'store');
});
```

## Route Metadata (Laravel 13)

Atribuir dados arbitrários a rotas, serializável com `route:cache`:

```php
Route::get('/users', [UserController::class, 'index'])
    ->metadata(['head' => ['title' => 'Users']]);

// Em middleware ou controller:
$request->route()->getMetadata('head.title'); // 'Users'
```

Metadata em grupos — merge recursivo:

```php
Route::metadata(['head' => ['robots' => 'noindex']])
    ->group(function () {
        Route::get('/users', [UserController::class, 'index'])
            ->metadata(['head' => ['title' => 'Users']]);
    });
// getMetadata('head') => ['robots' => 'noindex', 'title' => 'Users']
```

## Fallback Routes

Captura qualquer rota não encontrada. Sempre registre por último:

```php
Route::fallback(fn () => response()->json(['message' => 'Not Found'], 404));
```

## Rate Limiting

```php
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/api/data', ApiController::class);
});
// 60 tentativas por minuto
```

Rate limiters customizados são registrados no `AppServiceProvider::boot()`.

## Controllers

Gerar:

```shell
php artisan make:controller UserController
php artisan make:controller UserController --resource   # 7 métodos CRUD
php artisan make:controller UserController --api        # 5 métodos (sem create/edit)
php artisan make:controller PhotoController --api --model=Photo --requests
# --model preenche type-hints, --requests gera FormRequests
```

Controller básico:

```php
namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index()
    {
        return Post::latest()->paginate(20);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|max:255',
            'body'  => 'required',
        ]);

        $post = $request->user()->posts()->create($validated);
        return $post;
    }
}
```

Single Action (invocable):

```php
// app/Http/Controllers/ShowDashboard.php
class ShowDashboard extends Controller
{
    public function __invoke(): View
    {
        return view('dashboard');
    }
}

// routes/web.php
Route::get('/dashboard', ShowDashboard::class);
```

## Controller Middleware — Attributes (Laravel 13)

```php
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Routing\Controllers\Authorize;

class PostController extends Controller implements HasMiddleware
{
    #[Middleware('auth')]
    #[Authorize('view', 'post')]
    public function show(Post $post): Post
    {
        return $post;
    }

    #[Middleware('auth:sanctum')]
    public function destroy(Post $post): void
    {
        $post->delete();
    }
}
```

`#[Authorize]` equivale a `$this->authorize('view', $post)` — o model é resolvido automaticamente via binding.

Para excluir middleware:

```php
use Illuminate\Routing\Controllers\WithoutMiddleware;

#[WithoutMiddleware(['auth', 'verified'])]
class PublicController extends Controller
{
    public function index() { }
}
```

Só funciona pra route middleware, não afeta global middleware.

## Resource Controllers

Uma linha = 7 rotas CRUD:

```php
use App\Http\Controllers\PhotoController;

Route::resource('photos', PhotoController::class);
```

| Verbo | URI | Ação | Nome |
|-------|-----|------|------|
| GET | /photos | index | photos.index |
| GET | /photos/create | create | photos.create |
| POST | /photos | store | photos.store |
| GET | /photos/{photo} | show | photos.show |
| GET | /photos/{photo}/edit | edit | photos.edit |
| PUT/PATCH | /photos/{photo} | update | photos.update |
| DELETE | /photos/{photo} | destroy | photos.destroy |

### API Resource

5 rotas, sem create/edit (form HTML não tem em API):

```php
Route::apiResource('photos', PhotoController::class);
```

Múltiplos resources de uma vez:

```php
Route::apiResources([
    'photos'    => PhotoController::class,
    'comments'  => CommentController::class,
]);
```

### Filtrar ações

```php
Route::resource('photos', PhotoController::class)->only(['index', 'show']);
Route::resource('photos', PhotoController::class)->except(['destroy']);
```

### Nested Resources

```php
Route::resource('posts.comments', CommentController::class);
// /posts/{post}/comments/{comment}
```

Com scoping (garantir que o comment pertence ao post):

```php
Route::resource('posts.comments', CommentController::class)->scoped();
Route::resource('posts.comments', CommentController::class)->scoped([
    'comment' => 'slug',
]);
```

### Middleware em Resources (Laravel 13)

```php
Route::apiResource('posts', PostController::class)
    ->middlewareFor(['store', 'update', 'destroy'], 'auth:sanctum');
```

`index` e `show` ficam públicos, mutações exigem token.

### Nomes de rota sem conflito

Quando você tem resource web + apiResource com mesmo nome:

```php
// routes/api.php
Route::apiResource('posts', Api\PostController::class)->names([
    'index'   => 'api.posts.index',
    'store'   => 'api.posts.store',
    'show'    => 'api.posts.show',
    'update'  => 'api.posts.update',
    'destroy' => 'api.posts.destroy',
]);
```

Sem isso, `posts.index` da API sobrescreveria o da web.

### Singleton Resource

Recurso que só existe uma instância (ex: perfil do usuário logado):

```php
Route::singleton('profile', ProfileController::class);
// GET /profile (show), GET /profile/edit (edit), PUT /profile (update)
```

## Listar Rotas

```shell
php artisan route:list
php artisan route:list --path=api     # Filtra por prefixo
php artisan route:list --name=posts   # Filtra por nome
php artisan route:list --except-vendor # Sem rotas de pacotes
php artisan route:list --json         # Output JSON
```

## Fallback de métodos HTTP

Quando um método não tem handler para determinada rota/subdomínio:

```php
Route::match(['get', 'post'], '/form', ...);

// App\Exceptions\Handler — capturar MethodNotAllowed
// Laravel já retorna 405 por padrão, customizar no ExceptionHandler
```
