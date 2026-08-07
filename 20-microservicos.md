# 20 — Microserviços

Laravel não força nem assume microserviços, mas tem ferramentas pra comunicação entre serviços que tornam viável.

## HTTP Client

Cliente HTTP built-in com sintaxe fluente, testável, com fake:

```php
use Illuminate\Support\Facades\Http;

// GET
$response = Http::get('https://api.example.com/users');

// POST com JSON
$response = Http::post('https://api.example.com/orders', [
    'product_id' => $product->id,
    'quantity'   => 2,
]);

// Headers
$response = Http::withHeaders([
    'Authorization' => 'Bearer ' . $token,
    'X-Request-ID'  => (string) Str::uuid(),
])->acceptJson()->post('https://api.example.com/webhook', $payload);

// Tratamento da response
$response->status();           // 200, 201, 422...
$response->successful();       // 2xx
$response->failed();           // 4xx/5xx
$response->clientError();      // 4xx
$response->serverError();      // 5xx
$response->json();             // array decodificado
$response->json('data.id');
$response->body();             // string bruta
$response->object();           // stdClass
$response->collect();          // Collection
$response->header('Content-Type');
```

### Error Handling + Retry

```php
$response = Http::retry(3, 100)                        // 3 tentativas, 100ms delay
    ->timeout(5)                                        // timeout por request
    ->connectTimeout(2)                                 // timeout de conexão
    ->throw()                                           // lança exceção se 4xx/5xx
    ->post('https://api.example.com/orders', $data);

// Retry condicional
Http::retry(3, 100, fn ($exception) => $exception instanceof ConnectionException)
    ->get('https://unstable.api.com/data');

// Sem throw — tratar manualmente
$response = Http::post('https://api.example.com/orders', $data);

return match (true) {
    $response->successful() => $response->json(),
    $response->status() === 422 => throw new ValidationException($response->json('errors')),
    $response->status() === 429 => $this->handleRateLimited($response),
    default => throw new \RuntimeException("API error: {$response->status()}"),
};
```

### Timeouts e Pooling

```php
// Requests concorrentes (pool)
$responses = Http::pool(fn ($pool) => [
    $pool->get('https://api.example.com/users'),
    $pool->get('https://api.example.com/orders'),
    $pool->get('https://api.example.com/products'),
]);

$users = $responses[0]->json();
$orders = $responses[1]->json();
$products = $responses[2]->json();
```

### HTTP Macros

```php
// AppServiceProvider::boot()
Http::macro('github', fn () => Http::withHeaders([
    'Authorization' => 'Bearer ' . config('services.github.token'),
    'Accept' => 'application/vnd.github+json',
])->baseUrl('https://api.github.com'));

// Uso:
$repos = Http::github()->get('/user/repos');
```

### Testes com Http::fake()

```php
Http::fake([
    'api.github.com/*' => Http::response(['name' => 'laravel'], 200),
    'api.stripe.com/*' => Http::response(['status' => 'paid'], 200),
    'api.unstable.com/*' => Http::sequence()
        ->push(['status' => 'pending'], 202)
        ->push(['status' => 'processed'], 200),
    '*' => Http::response(['error' => 'not found'], 404),
]);

// Assert
Http::assertSent(fn ($request) =>
    $request->url() === 'https://api.github.com/repos/laravel/framework'
    && $request['name'] === 'laravel'
);

Http::assertSentCount(3);
Http::assertNotSent(fn ($request) => str_contains($request->url(), 'admin'));
Http::assertNothingSent();
```

## Circuit Breaker (Symfony HttpClient)

Laravel tem bridging pro Symfony HttpClient com circuit breaker nativo:

```php
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\CurlHttpClient;
use Symfony\Component\HttpClient\Retry\GenericRetryStrategy;

$client = HttpClient::create([
    'max_retries' => 3,
    'timeout' => 5,
]);

$response = $client->request('GET', 'https://api.example.com/data');
```

Pra circuit breaker mais avançado, use `laravel-cloud/circuit-breaker` ou implemente com cache + atomic locks.

## Service Authentication

### Machine-to-Machine (mTLS ou API Key interna)

```php
// Service A → Service B
Http::withHeaders([
    'Authorization' => 'Bearer ' . config('services.internal.api_key'),
    'X-Service' => 'order-service',
])->post('https://notification.internal/notify', $data);
```

### Token Service (OAuth2 Client Credentials)

```php
// Cache token de service
$token = Cache::remember('service:access_token', now()->addMinutes(55), function () {
    return Http::asForm()->post('https://auth.internal/oauth/token', [
        'grant_type'    => 'client_credentials',
        'client_id'     => config('services.auth.client_id'),
        'client_secret' => config('services.auth.client_secret'),
        'scope'         => 'orders:read notifications:send',
    ])->json('access_token');
});

Http::withToken($token)->post('https://notification.internal/notify', $data);
```

## Message Broker (Redis / RabbitMQ)

Serviços se comunicam via filas em vez de HTTP direto:

```
Order Service —[publish]→ Redis Queue → [consume]— Notification Service
```

```php
// Order Service: publica evento
$order = Order::create([...]);
Redis::publish('order.created', json_encode([
    'id'           => $order->id,
    'user_email'   => $order->user->email,
    'total'        => $order->total,
    'timestamp'    => now()->toISOString(),
]));

// Notification Service: subscriber
// app/Console/Commands/SubscribeToOrders.php
class SubscribeToOrders extends Command
{
    protected $signature = 'subscribe:orders';

    public function handle(): void
    {
        Redis::subscribe(['order.created'], function (string $message) {
            $data = json_decode($message, true);
            Mail::to($data['user_email'])->queue(new OrderConfirmation($data));
        });
    }
}
```

Pra RabbitMQ: use `vladimir-yuldashev/laravel-queue-rabbitmq` como queue driver.

## API Gateway Pattern

Gateway centraliza auth, rate limiting e roteamento:

```php
// Gateway (outro Laravel app ou Kong/Traefik)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::any('/orders/{any}', fn (string $any) =>
        Http::withToken(request()->bearerToken())
            ->baseUrl(config('services.orders.url'))
            ->send(request()->method(), "/{$any}", request()->all())
            ->toPsrResponse()           // converte em Response HTTP
    )->where('any', '.*');

    Route::any('/notifications/{any}', fn (string $any) =>
        Http::withToken(request()->bearerToken())
            ->baseUrl(config('services.notifications.url'))
            ->send(request()->method(), "/{$any}", request()->all())
            ->toPsrResponse()
    )->where('any', '.*');
});
```

## Health Checks

Cada serviço expõe endpoint de health:

```php
// routes/web.php — já built-in no Laravel
// GET /up → 200 (sem DB, sem cache, leve)
```

Custom health:

```php
// Adicionar em bootstrap/app.php em services especializados:
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'checks' => [
            'database' => DB::connection()->getPdo() ? 'ok' : 'fail',
            'redis'    => Cache::store('redis')->get('health:check') !== null ? 'ok' : 'fail',
            'queue'    => Queue::size() < 100 ? 'ok' : 'degraded',
        ],
    ]);
});
```

## Job Scheduling em Microserviços

Serviço de scheduler centralizado dispara jobs via HTTP ou message broker:

```php
// Scheduler Service: routes/console.php
Schedule::call(function () {
    Http::post('https://order-service.internal/generate-monthly-report');
    Http::post('https://notification-service.internal/send-digest');
})->dailyAt('03:00');
```

## Logging e Tracing entre Serviços

```php
// Propagar correlation ID
Http::withHeaders([
    'X-Correlation-ID' => request()->header('X-Correlation-ID', (string) Str::uuid()),
    'X-Service'        => 'gateway',
])->post('https://order-service.internal/orders', $data);
```

Cada serviço loga o correlation ID pra tracing distribuído:

```php
// AppServiceProvider::boot()
Log::shareContext([
    'correlation_id' => request()->header('X-Correlation-ID'),
    'service'        => config('app.name'),
]);
```

## Resumo

- `Http::` é o padrão pra comunicação HTTP entre serviços — simples, testável, fake embutido
- `Http::pool()` faz requests concorrentes
- `Http::fake()` mocka tudo nos testes, `Http::assertSent()` verifica chamadas
- Message broker (Redis pub/sub, RabbitMQ) desacopla serviços e previne cascading failures
- Gateway centraliza auth + rate limit; cada serviço mantém seu domínio
- `X-Correlation-ID` propaga tracing entre serviços
- Token service com client_credentials + cache evita auth a cada request
- Health checks: `/up` built-in ou custom `/health` com DB/Redis/Queue checks
