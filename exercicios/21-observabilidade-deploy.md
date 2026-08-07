# Exercícios — Observabilidade & Deploy

### Fácil

**E21.1 — Telescope local**
Instale e configure Telescope. Explore Requests, Queries, Jobs, Logs.

**E21.2 — Pulse setup**
Instale Pulse. Configure `viewPulse` gate. Verifique cards padrão.

### Médio

**E21.3 — JSON logging**
Logging JSON pra stdout. Correlation ID via `Log::shareContext()` em middleware. Verifique logs com `correlation_id`.

**E21.4 — Health check**
`GET /health`: status DB (`DB::connection()->getPdo()`), Redis (`Cache::store('redis')->get('health')`), queue size.

### Difícil

**E21.5 — Observabilidade stack**
Docker Compose: app + OTel Collector + Tempo + Loki + Prometheus + Grafana. OpenTelemetry auto-instrumentation. Dashboard: p95 latency, error rate, request rate, queue depth. Alerta: p95 > 500ms por 5min. Comprove com carga (`siege`/`ab`).
