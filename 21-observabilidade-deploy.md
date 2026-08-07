# 21 — Observabilidade & Deploy

Três pilares: **metrics** (Pulse), **traces** (OpenTelemetry), **logs** (Monolog/JSON). Telescope é pra dev local. Pulse + OpenTelemetry pra produção.

## Telescope (dev local)

Debugging por request. Não use em produção com tráfego real.

```shell
composer require laravel/telescope --dev
php artisan telescope:install
php artisan migrate
```

Dashboard em `/telescope`. Captura: requests, queries, jobs, mail, notifications, cache, logs, exceptions, scheduled tasks, dumps.

Em produção? Só com gate de autorização + `telescope:prune` diário. Honestamente, use Pulse.

## Pulse (produção — métricas agregadas)

Dashboard auto-hospedado gratuito com métricas agregadas. CPU, memória, slow queries, slow jobs, exceptions, cache hit rate.

```shell
composer require laravel/pulse
php artisan pulse:install
php artisan migrate
```

```php
// AppServiceProvider::boot()
Gate::define('viewPulse', fn (User $user) => $user->isAdmin());
```

Dashboard em `/pulse`.

### Cards padrão

- Servers: CPU, memória, storage (requer `pulse:check` no scheduler)
- Application Usage: requests/min, jobs/min, queries/min
- Exceptions agrupadas
- Slow Requests / Queries / Jobs (threshold configurável, default 1000ms)
- Slow Outgoing Requests (Http facade)
- Cache hit/miss ratio
- Queues: pending, processed, failed

### Tuning pra escala

```env
PULSE_INGEST_DRIVER=redis  # Redis em vez de DB sync pra tráfego alto
```

```shell
php artisan pulse:work  # worker dedicado pra ingerir métricas
```

```php
// config/pulse.php
'recorders' => [
    'slow_requests' => ['threshold' => 2000],
    'slow_queries'  => ['threshold' => 500],
],
```

## Logging

Config em `config/logging.php`:

```php
'daily' => [
    'driver' => 'daily',
    'path' => storage_path('logs/laravel.log'),
    'level' => env('LOG_LEVEL', 'debug'),
    'days' => 14,
],

'json' => [
    'driver' => 'monolog',
    'level' => 'info',
    'handler' => Monolog\Handler\StreamHandler::class,
    'formatter' => Monolog\Formatter\JsonFormatter::class,
    'with' => ['stream' => 'php://stdout'],
],
```

JSON logging em produção (Loki, ELK, CloudWatch):

```env
LOG_CHANNEL=json
LOG_LEVEL=info
```

### Contexto compartilhado

```php
// Middleware
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class InjectCorrelationId
{
    public function handle(Request $request, Closure $next): Response
    {
        Log::shareContext([
            'correlation_id' => $request->header('X-Correlation-ID', (string) Str::uuid()),
            'user_id'        => $request->user()?->id,
            'ip'             => $request->ip(),
            'url'            => $request->fullUrl(),
        ]);

        return $next($request);
    }
}
```

Toda chamada de `Log::info(...)` herda correlation_id, user_id, etc. O contexto sobrevive a queue jobs (Laravel serializa/rehidrata automático).

### Logging estruturado

```php
Log::info('Order shipped', [
    'order_id'      => $order->id,
    'tracking_code' => $order->tracking_code,
    'duration_ms'   => $duration,
]);

Log::warning('Rate limit approached', [
    'user_id'      => $userId,
    'current_rate' => $rate,
    'limit'        => $limit,
]);
```

Nada de `Log::info("Order {$order->id} shipped")`. Metadata em array é parseável por máquina.

## OpenTelemetry — Tracing Distribuído

```shell
pecl install opentelemetry
composer require open-telemetry/sdk open-telemetry/exporter-otlp open-telemetry/opentelemetry-auto-laravel
```

Config em `.env`:

```env
OTEL_PHP_AUTOLOAD_ENABLED=true
OTEL_SERVICE_NAME=order-service
OTEL_EXPORTER_OTLP_ENDPOINT=http://localhost:4318
OTEL_TRACES_SAMPLER=parentbased_traceidratio
OTEL_TRACES_SAMPLER_ARG=0.1
```

Auto-instrumentação (zero código): requests HTTP, Eloquent queries, cache ops, HTTP client calls, queue jobs/dispatch.

### Span manual

```php
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Globals;

$tracer = Globals::tracerProvider()->getTracer('payment');

$span = $tracer->spanBuilder('charge.payment')
    ->setAttribute('order.id', $order->id)
    ->setAttribute('payment.amount', $amount)
    ->startSpan();

try {
    $result = $gateway->charge($amount);
    $span->setAttribute('payment.success', true);
    return $result;
} catch (\Throwable $e) {
    $span->recordException($e);
    $span->setStatus('error', $e->getMessage());
    throw $e;
} finally {
    $span->end();
}
```

### Trace ID nos logs

```php
$traceId = Span::getCurrent()->getContext()->getTraceId();
Log::shareContext(['trace_id' => $traceId]);
```

Busque no Loki, ache o trace correspondente no Tempo.

### Stack Docker Compose

```yaml
# docker-compose.observability.yml
services:
  otel-collector:
    image: otel/opentelemetry-collector-contrib:latest
    ports:
      - "4317:4317"
      - "4318:4318"

  tempo:
    image: grafana/tempo:latest
    ports:
      - "3200:3200"

  loki:
    image: grafana/loki:latest
    ports:
      - "3100:3100"

  prometheus:
    image: prom/prometheus:latest
    ports:
      - "9090:9090"

  grafana:
    image: grafana/grafana:latest
    ports:
      - "3000:3000"
    environment:
      GF_AUTH_ANONYMOUS_ENABLED: "true"
```

Stack completa self-hosted: logs (Loki), tracing (Tempo), métricas (Prometheus), visualização (Grafana).

## Alerting — Golden Signals

| Sinal | Métrica | Alerta |
|-------|---------|--------|
| Latency | p95 response time | > 500ms por 5min |
| Traffic | requests/sec | queda > 50% vs baseline |
| Errors | 5xx rate | > 1% por 5min |
| Saturation | CPU > 80%, queue depth > 1000 | > threshold por 10min |

Pulse cobre traffic e errors. Prometheus + Grafana cobre latency e saturation.

## Deploy

### Checklist pré-deploy

```shell
composer install --no-dev --optimize-autoloader
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan migrate --force
php artisan queue:restart
```

### CI/CD (GitHub Actions)

```yaml
name: Deploy
on:
  push:
    branches: [main]

jobs:
  test:
    runs-on: ubuntu-latest
    services:
      redis:
        image: redis:7
        ports: ['6379:6379']
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.5'
          extensions: redis, pdo_sqlite
      - run: composer install --no-interaction
      - run: cp .env.ci .env
      - run: php artisan key:generate
      - run: ./vendor/bin/pest --parallel
      - run: ./vendor/bin/pint --test
      - run: ./vendor/bin/phpstan analyse

  deploy:
    needs: test
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - name: Deploy via SSH
        uses: appleboy/ssh-action@v1
        with:
          host: ${{ secrets.SSH_HOST }}
          username: ${{ secrets.SSH_USER }}
          key: ${{ secrets.SSH_KEY }}
          script: |
            cd /home/forge/app
            git pull origin main
            composer install --no-dev --optimize-autoloader
            npm ci && npm run build
            php artisan config:cache
            php artisan route:cache
            php artisan view:cache
            php artisan migrate --force
            php artisan queue:restart
```

### Octane

App em memória, sem bootstrap por request:

```shell
composer require laravel/octane
php artisan octane:install --server=frankenphp
php artisan octane:start --port=8000 --workers=auto
```

Octane: serve assets, gerencia workers, graceful reload (`php artisan octane:reload`). Ideal pra high-throughput APIs.

Cuidados:
- State compartilhado entre requests — use `scoped()` em vez de `singleton()`
- Nunca `$_SERVER`, `$_GET`, `$_POST` — use `Request` sempre

### Dockerfile produção

```dockerfile
FROM serversideup/php:8.5-fpm-nginx-alpine

COPY --chown=www-data:www-data . /var/www/html

RUN composer install --no-dev --optimize-autoloader \
 && npm ci && npm run build \
 && php artisan config:cache \
 && php artisan route:cache \
 && php artisan view:cache \
 && php artisan storage:link
```

### Health Check (load balancer)

`GET /up` é built-in (Laravel 11+). Retorna 200 sem tocar DB. Custom se precisar:

```php
Route::get('/health', fn () => response()->json([
    'status'    => 'ok',
    'version'   => config('app.version'),
    'timestamp' => now()->toISOString(),
]));
```

## Segurança em Deploy

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=example.com
CORS_ALLOWED_ORIGINS=https://frontend.example.com
```

```shell
php artisan about
php artisan security:check  # se tiver laravel-security-checker
```

## Resumo

- Telescope = dev. Pulse = métricas produção (grátis, auto-hospedado)
- JSON logs + `Log::shareContext()` com correlation_id — rastreável entre serviços
- OpenTelemetry com 10% sampling — distributed tracing sem custo absurdo
- Docker stack: OTel Collector + Tempo + Loki + Prometheus + Grafana = observabilidade completa self-hosted
- Golden signals definem o que alertar — não alerte tudo, alerte o que afeta usuário
- CI/CD: test (pest + pint + phpstan) → deploy (cache + migrate + restart queue)
- Octane pra APIs de alta performance; cuidado com state compartilhado
