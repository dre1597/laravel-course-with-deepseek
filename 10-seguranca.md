# 10 — Segurança

## CSRF — PreventRequestForgery (Laravel 13)

Renomeado de `VerifyCsrfToken` para `PreventRequestForgery`. Duas camadas de proteção:

1. **Origin verification**: verifica header `Sec-Fetch-Site` (navegadores modernos). Mesma origin → passa direto.
2. **Token validation**: fallback pra navegadores antigos ou conexões não-HTTPS.

Em formulários Blade, sempre use `@csrf`:

```blade
<form method="POST" action="/posts">
    @csrf
</form>
```

### Configuração em bootstrap/app.php

```php
// Apenas origin verification (sem fallback de token)
$middleware->preventRequestForgery(originOnly: true);

// Permitir same-site além de same-origin (subdomínios)
$middleware->preventRequestForgery(allowSameSite: true);
```

### Exceções

Webhooks do Stripe, Paddle, etc. — rotas que vêm de fora:

```php
$middleware->preventRequestForgery(except: ['stripe/webhook']);
```

Melhor ainda: coloque webhooks em `routes/api.php` (fora do grupo `web`, sem CSRF middleware).

### AJAX / SPA

```html
<meta name="csrf-token" content="{{ csrf_token() }}">
```

```js
// Axios pega automaticamente do cookie XSRF-TOKEN
// Ou manualmente:
axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
```

## CORS

Config em `config/cors.php`. Laravel 13 integra CORS no kernel, sem pacote separado.

```php
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [env('FRONTEND_URL', 'http://localhost:3000')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With'],
    'exposed_headers' => [],
    'max_age' => 86400,
    'supports_credentials' => true,
];
```

NUNCA use `'allowed_origins' => ['*']` com `supports_credentials => true`. Ou é incompatível (navegador rejeita) ou indica configuração errada.

## Encryption

Laravel 13 default: **AES-256-GCM** (antes AES-256-CBC). GCM é cifra autenticada — verifica confidencialidade E integridade.

```php
// Encrypt
$encrypted = encrypt($data);
$encrypted = Crypt::encryptString('secret');

// Decrypt
$decrypted = decrypt($encrypted);
$decrypted = Crypt::decryptString($encrypted);
```

### Rotacionar APP_KEY

```shell
php artisan key:generate  # Gera nova APP_KEY
php artisan encryption:rotate --old-key=<old_key>  # Recrypt com chave nova
```

Guarde a chave antiga como `APP_PREVIOUS_KEYS` no `.env` pra transição gradual:

```
APP_PREVIOUS_KEYS="old_key_1,old_key_2"
```

## Mass Assignment Protection

Por padrão, TODOS os atributos do Eloquent são guarded. Defina quais são fillable:

```php
#[Fillable(['title', 'body', 'published_at'])]
class Post extends Model { ... }

// Ou desproteger tudo (cuidado!)
#[Unguarded]
```

NUNCA passe `$request->all()` pra `create()` ou `update()`. Use `$request->validated()` ou `$request->safe()->all()`.

## XSS Prevention

Blade escapa por padrão com `{{ }}`. Use `{!! !!}` só quando você TEM certeza que o conteúdo é seguro (HTML sanitizado por você).

```blade
{{ $user->name }}        {{-- seguro --}}
{!! $post->body !!}       {{-- perigoso se $post->body veio do usuário --}}
```

Pra conteúdo HTML de usuários, sanitize antes de armazenar ou exibir:

```php
use Illuminate\Support\Str;

$clean = strip_tags($input, '<p><a><strong><em><ul><ol><li>'); // whitelist
```

Ou use libs como HTMLPurifier. Não confie em `strip_tags` básico pra proteção real — atributos (onclick, onerror etc.) passam.

## SQL Injection

Eloquent e Query Builder usam PDO prepared statements — seguros por padrão. O perigo tá nas raw queries:

```php
// PERIGOSO
DB::select("SELECT * FROM users WHERE email = '{$email}'");

// SEGURO
DB::select('SELECT * FROM users WHERE email = ?', [$email]);
DB::table('users')->where('email', $email)->get();
User::where('email', $email)->first();
```

Sempre use bindings com queries raw:

```php
DB::select('SELECT * FROM users WHERE role = :role AND active = :active', [
    'role' => $role,
    'active' => true,
]);

User::whereRaw('YEAR(created_at) = ?', [2026])->get();
```

NUNCA concatene input de usuário em queries SQL. Ponto.

## Password Hashing

Padrão: bcrypt (cost 12 no Laravel 13 — aumentado de 10). Configurável em `config/hashing.php`.

```php
// Auto-hash via cast no Model (recomendado)
protected function casts(): array
{
    return ['password' => 'hashed'];
}

// Manual
Hash::make($password);
Hash::check($plain, $hashed);
Hash::needsRehash($hashed); // true se o cost mudou (re-hash automático no login)
```

Argon2id disponível se preferir — altere `config/hashing.php`.

## Rate Limiting

Protege contra brute force e abuso de API:

```php
// routes/web.php ou api.php
Route::middleware('throttle:login')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
});

// Custom rate limiter em AppServiceProvider::boot()
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->input('email') . '|' . $request->ip()));

RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
```

## Security Headers (Laravel 13)

Middleware `SecurityHeaders` incluso por padrão:

```
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Referrer-Policy: strict-origin-when-cross-origin
```

Customizar:

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->configure('security-headers', [
        'x-frame-options' => 'DENY',
        'referrer-policy' => 'no-referrer',
    ]);
});
```

Adicione manualmente headers que o framework não põe:

```php
// AppServiceProvider::boot() ou middleware próprio
response()->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
response()->headers->set('Content-Security-Policy', "default-src 'self'");
response()->headers->set('Permissions-Policy', 'camera=(), microphone=()');
```

## File Upload Security

```php
// Sempre valide antes de armazenar
$request->validate([
    'avatar' => ['required', 'image', 'mimes:jpg,png,webp', 'max:2048', 'dimensions:min_width=100'],
]);

// Verifique MIME real (não confie na extensão)
$mime = $request->file('avatar')->getMimeType();

// Armazene fora de public/
Storage::disk('local')->putFileAs('avatars', $request->file('avatar'), $id . '.webp');

// NUNCA use o nome original do arquivo sem sanitização
$filename = Str::uuid() . '.' . $request->file('avatar')->guessExtension();
```

## Environment & Secrets

```php
// NUNCA hardcode secrets no config/ — use .env
'api_key' => env('API_KEY'), // certo
'api_key' => 'sk_live_abc123', // errado

// Em produção, cacheie o config pra não ler .env a cada request:
php artisan config:cache
```

Proteja o `.env`:
- Nunca comitar (`.gitignore`)
- Restrinja acesso no servidor (chmod 600)
- `APP_DEBUG=false` SEMPRE em produção
- Rode as migrations de produção com `--force`

## HTTPS & Secure Cookies

```php
// .env produção
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

// Force HTTPS em produção
// app/Providers/AppServiceProvider.php
public function boot(): void
{
    if (app()->environment('production')) {
        URL::forceScheme('https');
    }
}
```

## Timing Attack Prevention

Use `hash_equals()` pra comparar strings sensíveis (Laravel faz isso internamente no `Hash::check()`):

```php
// hash_equals previne timing attacks
hash_equals($knownHash, $userProvidedHash);
```

## Cache Serialization Hardening (Laravel 13)

Cache agora tem `serializable_classes => false` por padrão — previne ataques de deserialização se `APP_KEY` vazar:

```php
// Se você realmente precisa serializar objetos no cache:
// config/cache.php
'serializable_classes' => [
    App\ValueObjects\Cart::class,
],
```

## Debug Mode

```php
// .env produção
APP_DEBUG=false

// Log de erros, NUNCA exiba stack traces pro usuário
```

Em dev, `APP_DEBUG=true` + Telescope ou Debugbar são ok.

## Trusted Proxies

Se sua app tá atrás de load balancer (nginx, Cloudflare, AWS ALB):

```php
// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->trustProxies(at: '*');
    // Ou específico: trustProxies(at: '192.168.1.0/24')
})
```

Sem isso, `$request->ip()` retorna o IP do proxy, não do cliente.

## Resumo

- `@csrf` em todo form; `PreventRequestForgery` com origin verification no Laravel 13
- CORS config explícito, nunca `*` com credentials
- AES-256-GCM como cipher padrão; rotacione APP_KEY com `encryption:rotate`
- Eloquent previne SQL injection — perigo tá em `DB::raw()` sem bindings
- `#[Fillable]` ou `#[Guarded]` — nunca `$request->all()` direto
- `{{ }}` escapa HTML; `{!! !!}` só com conteúdo sanitizado
- Rate limiting por IP + identificador pra brute force
- SecurityHeaders middleware padrão: `nosniff`, `SAMEORIGIN`, referrer
- Valide uploads por MIME real, armazene fora de `public/`, renomeie com UUID
- `APP_DEBUG=false` + `APP_ENV=production` + `config:cache` em produção
- `hash_equals()` pra comparações sensíveis
