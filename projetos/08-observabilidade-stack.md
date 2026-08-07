# Projeto 08 — Observabilidade Stack

**Conceitos aplicados:** Telescope, Pulse, OpenTelemetry, Docker Compose, logs, métricas, alertas

## Objetivo

Instrumentar um app Laravel com stack completa de observabilidade auto-hospedada. Métricas, traces e logs unificados em Grafana.

## Stack Docker

```
┌─────────────────┐
│  Laravel App     │──→ OTel Collector ──→ Tempo (traces)
│  (port 8000)     │──→ stdout JSON ────→ Loki (logs)
│                  │──→ /metrics ───────→ Prometheus (metrics)
└─────────────────┘
                                           │
                                       Grafana (dashboards + alertas)
```

## Serviços Docker

```yaml
# docker-compose.yml
services:
  app:
    build: .
    ports: ['8000:8000']
    environment:
      APP_ENV: production
      OTEL_PHP_AUTOLOAD_ENABLED: "true"
      OTEL_SERVICE_NAME: laravel-app
      OTEL_EXPORTER_OTLP_ENDPOINT: http://otel-collector:4318
      OTEL_TRACES_SAMPLER: parentbased_traceidratio
      OTEL_TRACES_SAMPLER_ARG: "0.1"
    depends_on: [redis]

  redis:
    image: redis:7-alpine
    ports: ['6379:6379']

  otel-collector:
    image: otel/opentelemetry-collector-contrib:latest
    command: ['--config=/etc/otel/config.yaml']
    volumes: ['./otel-config.yaml:/etc/otel/config.yaml']
    ports: ['4317:4317', '4318:4318']
    depends_on: [tempo, loki, prometheus]

  tempo:
    image: grafana/tempo:latest
    command: ['-config.file=/etc/tempo.yaml']
    volumes: ['./tempo-config.yaml:/etc/tempo.yaml']
    ports: ['3200:3200']

  loki:
    image: grafana/loki:latest
    ports: ['3100:3100']

  prometheus:
    image: prom/prometheus:latest
    volumes: ['./prometheus.yml:/etc/prometheus/prometheus.yml']
    ports: ['9090:9090']

  grafana:
    image: grafana/grafana:latest
    environment:
      GF_AUTH_ANONYMOUS_ENABLED: "true"
    ports: ['3000:3000']
    depends_on: [tempo, loki, prometheus]
```

## Passo a passo

### Passo 1 — Setup OTel

```shell
pecl install opentelemetry
composer require open-telemetry/sdk open-telemetry/exporter-otlp open-telemetry/opentelemetry-auto-laravel
```

Config `.env`:

```env
OTEL_PHP_AUTOLOAD_ENABLED=true
OTEL_SERVICE_NAME=laravel-app
OTEL_EXPORTER_OTLP_ENDPOINT=http://otel-collector:4318
OTEL_TRACES_SAMPLER=parentbased_traceidratio
OTEL_TRACES_SAMPLER_ARG=0.1
```

Auto-instrumentação captura: HTTP requests, Eloquent queries, cache ops, HttpClient calls, queue jobs.

### Passo 2 — Span manual (endpoint crítico)

Adicione span manual no endpoint de checkout:

```php
public function store(CheckoutRequest $request): JsonResponse
{
    $tracer = Globals::tracerProvider()->getTracer('checkout');

    return $tracer->spanBuilder('checkout.process')
        ->setAttribute('user.id', auth()->id())
        ->setAttribute('cart.items', $request->items_count)
        ->startSpan()
        ->wrap(function () use ($request) {
            // ... lógica de checkout ...
            return response()->json($order, 201);
        });
}
```

### Passo 3 — Trace ID nos logs

```php
// Middleware — injeta trace_id no log context
class TraceIdMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $span = Span::getCurrent();
        $traceId = $span->getContext()->getTraceId();

        Log::shareContext([
            'trace_id'       => $traceId,
            'correlation_id' => $request->header('X-Correlation-ID', (string) Str::uuid()),
        ]);

        return $next($request);
    }
}
```

### Passo 4 — JSON Logging pra stdout

```php
// config/logging.php
'json' => [
    'driver' => 'monolog',
    'level' => env('LOG_LEVEL', 'info'),
    'handler' => StreamHandler::class,
    'formatter' => JsonFormatter::class,
    'with' => ['stream' => 'php://stdout'],
],
```

```env
LOG_CHANNEL=json
LOG_LEVEL=debug
```

Docker pega stdout e o OTel Collector encaminha pro Loki.

### Passo 5 — Métricas com Prometheus

Implemente endpoint `/metrics` no app Laravel:

```shell
composer require promphp/prometheus_client_php
```

```php
// routes/web.php
Route::get('/metrics', function () {
    $registry = app(CollectorRegistry::class);

    $counter = $registry->getOrRegisterCounter(
        'app', 'http_requests_total', 'Total requests', ['method', 'status']
    );
    $histogram = $registry->getOrRegisterHistogram(
        'app', 'http_request_duration_ms', 'Request duration', ['method']
    );

    $renderer = new RenderTextFormat();
    return new Response($renderer->render($registry->getMetricFamilySamples()), 200, [
        'Content-Type' => RenderTextFormat::MIME_TYPE,
    ]);
});
```

Prometheus scrape config:

```yaml
# prometheus.yml
scrape_configs:
  - job_name: laravel
    static_configs:
      - targets: ['app:8000']
    metrics_path: /metrics
```

### Passo 6 — Grafana Dashboard

Crie dashboard com 4 painéis:

1. **HTTP Request Rate** — `rate(http_requests_total[5m])`
2. **p95 Latency** — `histogram_quantile(0.95, rate(http_request_duration_ms_bucket[5m]))`
3. **Error Rate** — `rate(http_requests_total{status=~"5.."}[5m]) / rate(http_requests_total[5m])`
4. **Queue Depth** — métrica custom de `Queue::size()`

### Passo 7 — Alerta

Grafana alert rule: p95 latency > 500ms por 5 minutos → webhook pra Slack:

```yaml
# alert rule em Grafana
alert: HighLatency
expr: histogram_quantile(0.95, rate(http_request_duration_ms_bucket[5m])) > 500
for: 5m
labels:
  severity: warning
annotations:
  summary: "p95 latency above 500ms"
```

### Passo 8 — Pulse + Telescope

Adicione Pulse (métricas agregadas persistentes) e Telescope (debug dev):

```shell
composer require laravel/pulse laravel/telescope
```

Pulse: cards de slow queries, slow jobs, cache hit rate, exceptions.
Telescope: debugging individual requests (só local).

### Passo 9 — Gerar carga

```shell
# Teste de carga pra ver métricas no Grafana
ab -n 1000 -c 10 http://localhost:8000/api/products
siege -c 20 -t 30s http://localhost:8000/api/products
```

Verifique:
- Latência no Grafana (painel p95)
- Traces no Tempo (span do checkout)
- Logs no Loki (com trace_id)
- Métricas Prometheus (`/metrics`)

## Critérios de aceite

- [ ] Docker Compose sobe todos os serviços
- [ ] Traces aparecem no Tempo (via Grafana Explore)
- [ ] Logs com trace_id visíveis no Loki
- [ ] Métricas Prometheus com scrape a cada 15s
- [ ] Grafana dashboard com os 4 painéis
- [ ] Alerta de latência configurado
- [ ] Pulse dashboard acessível (com gate)
- [ ] Span manual no checkout visível no trace
- [ ] Trace ID nos logs permite correlacionar log ↔ trace
- [ ] Carga sintética gera dados visíveis em todos os painéis
