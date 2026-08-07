# 09 — Autenticação & Autorização

## Autenticação

### Starter Kits (setup rápido)

```shell
laravel new app --starter=breeze    # Blade + Alpine
laravel new app --starter=jetstream # Livewire ou Inertia + Vue
```

Ou instalar depois: `composer require laravel/breeze --dev && php artisan breeze:install`. Ambos geram controllers, views, testes e migrações de auth. Se você já passou dessa fase em projetos reais, pule a explicação de views de login.

### Autenticação Manual (sem starter kit)

```php
// AuthController.php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, remember: $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'Invalid credentials.',
            ]);
        }

        $request->session()->regenerate();
        return redirect()->intended('/dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}
```

`Auth::attempt()` verifica credenciais e inicia sessão. `session()->regenerate()` previne session fixation. `intended()` redireciona pra onde o usuário tava tentando ir.

### Verificando autenticação

```php
// Qualquer lugar
auth()->check();            // bool
auth()->user();             // User|null
auth()->id();               // int|null

// Controller
$request->user();

// Blade
@auth / @guest
{{ auth()->user()->name }}

// Rotas
Route::middleware('auth')->group(function () { ... });

// Atributo no controller (Laravel 13)
#[Middleware('auth')]
class DashboardController extends Controller { ... }
```

### Hashing de Senhas

```php
// Automático no cast do model:
protected function casts(): array
{
    return ['password' => 'hashed'];
}

// Manual:
$user->password = Hash::make($request->password);
Hash::check($plain, $hashed);
```

### Email Verification

```php
// Model User: implementa MustVerifyEmail
class User extends Authenticatable implements MustVerifyEmail { ... }

// Rotas protegidas
Route::middleware(['auth', 'verified'])->group(function () { ... });

// Enviar verificação manualmente
$request->user()->sendEmailVerificationNotification();

// Marcar como verificado em teste
$user->markEmailAsVerified();
```

### Password Confirmation

Exige re-confirmação de senha pra ações sensíveis:

```php
Route::get('/settings/security', fn () => view('settings.security'))
    ->middleware(['auth', 'password.confirm']);
```

Mantém confirmação por tempo configurável (`config/auth.php` → `password_timeout`).

## Sanctum — API Tokens

Instalação:

```shell
php artisan install:api
```

Adiciona `HasApiTokens` ao User, cria `routes/api.php`, tabela `personal_access_tokens`.

### User Model

```php
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
}
```

### Login API — issue token

```php
public function login(Request $request): JsonResponse
{
    $request->validate([
        'email'    => 'required|email',
        'password' => 'required',
    ]);

    if (! Auth::attempt($request->only('email', 'password'))) {
        return response()->json(['message' => 'Invalid credentials'], 401);
    }

    $token = $request->user()->createToken('app-token', ['posts:read', 'posts:write']);

    return response()->json([
        'token' => $token->plainTextToken, // SÓ aparece aqui — depois é hash
    ]);
}
```

### Logout API — revoke token

```php
public function logout(Request $request): JsonResponse
{
    $request->user()->currentAccessToken()->delete();
    return response()->json(['message' => 'Logged out']);
}

// Revogar todos os tokens
$request->user()->tokens()->delete();
```

### Token Abilities

```php
// Criar token com abilities
$user->createToken('mobile', ['posts:read', 'posts:write']);
$user->createToken('reader', ['posts:read']);

// Verificar abilities
$request->user()->tokenCan('posts:write');
$request->user()->tokenCant('posts:delete');

// Middleware de ability
Route::middleware(['auth:sanctum', 'ability:posts:write'])->group(function () {
    Route::post('/posts', [Api\PostController::class, 'store']);
});
```

### Rotas Protegidas

```php
// routes/api.php
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::apiResource('posts', PostController::class);
});
```

### Sanctum + SPA (cookie-based)

Sanctum também autentica SPAs via cookie de sessão (stateful). Se a request vem com cookie de sessão válido, usa auth normal. Se vem com `Authorization: Bearer`, usa token. Documentação oficial cobre CORS e configuração de domínio pro SPA.

## Autorização — Gates

Gates são closures que decidem se um usuário pode fazer algo. Defina no `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('view-admin-dashboard', fn (User $user) => $user->role === 'admin');

Gate::define('edit-settings', fn (User $user) => $user->hasPermission('settings:write'));

// Com modelo
Gate::define('delete-post', fn (User $user, Post $post) => $user->id === $post->user_id);
```

Uso:

```php
// Controller
Gate::authorize('view-admin-dashboard');
Gate::allows('edit-settings');     // bool
Gate::denies('edit-settings');     // bool

// User model
$user->can('delete-post', $post);

// Blade
@can('view-admin-dashboard')
    <a href="/admin">Admin</a>
@endcan

// Middleware em rota
Route::get('/admin', fn () => ...)->middleware('can:view-admin-dashboard');
```

Gates são bons pra ações que não pertencem a um modelo específico (dashboard admin, features via feature flag, etc.).

## Autorização — Policies

Policies organizam autorização por modelo. Gerar:

```shell
php artisan make:policy PostPolicy --model=Post
```

```php
// app/Policies/PostPolicy.php
namespace App\Policies;

use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Post $post): bool
    {
        return $post->is_published || $user->id === $post->user_id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    // Admin bypass
    public function before(User $user, string $ability): ?bool
    {
        if ($user->role === 'admin') {
            return true;
        }
        return null; // Continua pra policy normal
    }
}
```

Auto-discovery: `PostPolicy` em `app/Policies/` é automaticamente vinculado a `Post`. Convenção de nome: `<Model>Policy`.

### Usando Policies

```php
// Controller — explícito
$this->authorize('update', $post);

// Controller — atributo (Laravel 13)
#[Authorize('update', 'post')]
public function update(UpdatePostRequest $request, Post $post) { ... }

// User model
$user->can('update', $post);
$user->cannot('delete', $post);

// Blade
@can('update', $post)
    <a href="{{ route('posts.edit', $post) }}">Edit</a>
@endcan

// Middleware
Route::put('/posts/{post}', fn (...) => ...)->middleware('can:update,post');

// Sem modelo
$user->can('create', Post::class);
```

### Atributos no Controller (Laravel 13)

```php
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Routing\Controllers\Authorize;
use Illuminate\Routing\Controllers\HasMiddleware;

#[Middleware('auth')]
class PostController extends Controller implements HasMiddleware
{
    public function index() { ... }
    public function show(Post $post) { ... }

    #[Authorize('update', 'post')]
    public function edit(Post $post) { ... }

    #[Authorize('update', 'post')]
    public function update(UpdatePostRequest $request, Post $post) { ... }

    #[Authorize('delete', 'post')]
    public function destroy(Post $post) { ... }
}
```

`#[Authorize('update', 'post')]`: primeiro arg = método da policy, segundo = nome do parâmetro da rota com o model. O `'post'` é o nome que o `Route::resource('posts', ...)` dá ao parâmetro (singular do resource).

### Policy Auto-Discovery Custom

```php
// AppServiceProvider::boot()
Gate::guessPolicyNamesUsing(function (string $modelClass) {
    return 'App\\Policies\\' . class_basename($modelClass) . 'Policy';
});
```

### Model Attribute (Laravel 13)

```php
use Illuminate\Auth\Access\Attributes\UsePolicy;

#[UsePolicy(PostPolicy::class)]
class Post extends Model { ... }
```

## Testes de Auth/Authorização

```php
// Autenticação
it('rejects unauthenticated access')
    ->post('/posts', ['title' => 'X', 'body' => 'Y'])
    ->assertRedirect('/login');

// API: 401
it('returns 401 for unauthenticated API')
    ->postJson('/api/posts', ['title' => 'X', 'body' => 'Y'])
    ->assertUnauthorized();

// Autorização (403)
it('rejects update of another user post', function () {
    actingAs(User::factory()->create());           // User A
    $post = Post::factory()->create();             // User B (dono pelo factory)

    $this->put("/posts/{$post->id}", ['title' => 'Hacked', 'body' => '...'])
         ->assertForbidden();
});

// Happy path
it('allows owner to update own post', function () {
    $user = User::factory()->create();
    actingAs($user);
    $post = Post::factory()->for($user)->create();

    $this->put("/posts/{$post->id}", ['title' => 'Updated', 'body' => 'New'])
         ->assertRedirect();
});

// Sanctum API tests
it('rejects invalid token', function () {
    $this->withToken('invalid-token')
         ->getJson('/api/posts')
         ->assertUnauthorized();
});

it('allows valid token', function () {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $this->withToken($token)
         ->getJson('/api/posts')
         ->assertOk();
});

// actingAs com guard sanctum
actingAs($user, 'sanctum')
    ->getJson('/api/posts')
    ->assertOk();
```

## Resumo

- Use Sanctum como padrão pra API tokens — é mais simples que Passport
- `Auth::attempt()` + `session()->regenerate()` pra login web
- `createToken('name', ['ability'])` pra API tokens; `plainTextToken` só aparece uma vez
- Gates pra ações não associadas a modelo (dashboard admin, feature flags)
- Policies pra autorização por modelo — auto-discovery por convenção de nome
- `#[Middleware('auth')]` e `#[Authorize('action', 'param')]` nos controllers (Laravel 13)
- `before()` na policy pra admin bypass
- `actingAs($user, 'sanctum')` nos testes de API
- Sempre teste: não autenticado (401/redirect), autorização negada (403), happy path
