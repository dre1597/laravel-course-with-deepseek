# 19 — Service Container, Providers & Facades

## Service Container

DI/IoC container do Laravel. Resolve dependências automaticamente via reflection. Zero configuração pra 95% dos casos.

### Zero-Config Resolution

```php
class PaymentController extends Controller
{
    public function store(Request $request, PaymentService $payment, Logger $log)
    {
        // $payment e $log são resolvidos automaticamente
        $payment->charge($request->amount);
    }
}
```

O container lê o type-hint do construtor, resolve recursivamente. Se `PaymentService` depende de `GatewayInterface`, o container resolve também.

### Binding Manual

Em `AppServiceProvider::register()`:

```php
// Interface → implementação concreta
$this->app->bind(PaymentGateway::class, StripeGateway::class);

// Singleton (mesma instância pra toda request)
$this->app->singleton(PaymentGateway::class, StripeGateway::class);

// Singleton com resolução condicional
$this->app->singleton(PaymentGateway::class, function ($app) {
    return $app->environment('testing')
        ? new FakeGateway()
        : new StripeGateway(config('services.stripe.secret'));
});

// Bind de valor primitivo
$this->app->when(PaymentService::class)
          ->needs('$apiKey')
          ->give(config('services.stripe.key'));

// Bind contextual — implementações diferentes dependendo de quem pede
$this->app->when(FileUploadController::class)
          ->needs(Filesystem::class)
          ->give(fn () => Storage::disk('s3'));

$this->app->when(ImageProcessor::class)
          ->needs(Filesystem::class)
          ->give(fn () => Storage::disk('local'));

// Tagging — agrupa bindings
$this->app->tag([StripeGateway::class, PayPalGateway::class], 'payment_gateways');
$this->app->tag([SlackReporter::class, EmailReporter::class], 'reporters');
```

Obter tagged services:

```php
class PaymentAggregator
{
    public function __construct(#[Tagged('payment_gateways')] iterable $gateways)
    {
        foreach ($gateways as $gateway) { /* ... */ }
    }
}
```

### Scoped Bindings (Laravel 13 — nova sintaxe)

```php
$this->app->scoped(ScopedService::class);
// Mesma instância durante toda a request, mas resetada entre requests.
// Igual singleton, semanticamente mais claro.
```

### Method Injection

Além de constructor injection, funciona em métodos:

```php
Route::get('/pay', function (PaymentGateway $gateway) {
    return $gateway->charge(100);
});

// Com parâmetro de rota + DI
Route::get('/users/{user}', function (User $user, AuditLogger $logger) {
    $logger->log("User {$user->id} viewed");
});
```

### make() — Resolução manual

```php
$service = app(PaymentService::class);
$service = resolve(PaymentService::class);
$service = app()->make(PaymentService::class);
$service = app()->makeWith(PaymentService::class, ['amount' => 100]);
```

## Service Providers

Bootstrap da aplicação. Dois métodos:

- `register()`: bind services no container. **Não use facades aqui** — providers podem não estar registrados ainda.
- `boot()`: roda DEPOIS de todos os providers registrados. Pode usar facades, routes, eventos.

```php
// app/Providers/PaymentServiceProvider.php
namespace App\Providers;

use App\Services\PaymentGateway;
use App\Services\StripeGateway;
use Illuminate\Support\ServiceProvider;

class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function ($app) {
            return new StripeGateway(config('services.stripe.secret'));
        });
    }

    public function boot(): void
    {
        // Aqui facades e outros providers já estão disponíveis
        if (config('services.stripe.webhook_secret')) {
            Route::post('/stripe/webhook', StripeWebhookController::class);
        }
    }
}
```

Registrar em `bootstrap/providers.php` (Laravel 13):

```php
return [
    App\Providers\AppServiceProvider::class,
    App\Providers\PaymentServiceProvider::class,
    App\Providers\HorizonServiceProvider::class,
];
```

### Deferred Providers

Só carrega quando o binding é realmente usado:

```php
class PaymentServiceProvider extends ServiceProvider
{
    protected bool $defer = true;

    public function provides(): array
    {
        return [PaymentGateway::class];
    }
}
```

Economiza bootstrap. Use quando o provider só registra bindings (sem `boot()`).

## Facades

Atalho estático pra serviços no container. Ex: `Cache::get()`, `Route::get()`, `Config::get()`.

```php
// Cache facade
Cache::get('key');
// Equivalente a:
app('cache')->get('key');
```

O Laravel resolve a facade → extrai o nome do serviço → chama o método no resolved service.

### Real-Time Facades

Qualquer classe pode ser usada como facade sem criar classe facade:

```php
use Facades\App\Services\PaymentService;

$result = PaymentService::charge(100);
// Equivalente a: app(PaymentService::class)->charge(100)
```

Prefixe o namespace com `Facades\`. O Laravel gera a facade em runtime.

### Criando Facade customizada

```php
// app/Facades/Payment.php
namespace App\Facades;

use Illuminate\Support\Facades\Facade;

class Payment extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \App\Contracts\PaymentGateway::class;
    }
}
```

Registre o alias (opcional):

```php
// config/app.php → 'aliases'
'Payment' => App\Facades\Payment::class,
```

## Invocando o Container pela Aplicação

```php
app();                     // Application instance
app()->environment();      // 'local', 'production', 'testing'
app()->environment(['local', 'staging']);
app()->runningUnitTests();
app()->isProduction();
app()->runningInConsole();
app()->bound(PaymentGateway::class); // serviço registrado?
app()->resolved(PaymentGateway::class); // já foi resolvido?

app()->bootstrapPath();    // /home/dre/app/bootstrap
app()->configPath();       // /home/dre/app/config
app()->databasePath();     // /home/dre/app/database
app()->langPath();         // /home/dre/app/lang
app()->publicPath();       // /home/dre/app/public
app()->storagePath();      // /home/dre/app/storage
app()->resourcePath();     // /home/dre/app/resources
```

## Eventos do Container

```php
// AppServiceProvider::boot()
$this->app->resolving(PaymentGateway::class, function ($gateway, $app) {
    // Chamado sempre que PaymentGateway é resolvido
});

$this->app->afterResolving(PaymentGateway::class, function ($gateway, $app) {
    // Após TODOS os callbacks resolving (menos intrusivo)
});
```

## Extending Bindings

Decorar serviço resolvido sem override total:

```php
$this->app->extend(PaymentGateway::class, function ($gateway, $app) {
    return new LoggingPaymentGateway($gateway, $app->make(Logger::class));
});
```

`LoggingPaymentGateway` decora o gateway original, adiciona logging, mas preserva a implementação real.

## Rebind (singleton + refresh)

Quando um dependency muda durante a request (ex: tenant switch):

```php
$this->app->singleton(Connection::class);

// Rebind callback — roda quando o binding é atualizado
$this->app->rebinding(Connection::class, function ($app, $connection) {
    // Executa queries pendentes, reseta cache, etc.
});
```

## Resumo

- Container resolve dependências por reflection — zero config no caso comum
- `bind()` pra interface → concreto; `singleton()` pra instância única
- `scoped()` (Laravel 13) = singleton resetado entre requests
- Contextual binding: `when()->needs()->give()`
- `#[Tagged('name')]` pra injetar coleção de implementações
- Service Providers: `register()` pra bindings, `boot()` pra side effects
- Providers em `bootstrap/providers.php` — sem discovery automático desde Laravel 11
- `defer => true` + `provides()` carrega só quando necessário
- Facades = sintaxe estática sobre o container
- Real-time facades: prefixa `Facades\` em qualquer classe
- `extend()` decora bindings sem overrides
