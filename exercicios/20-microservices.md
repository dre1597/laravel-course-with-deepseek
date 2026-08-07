# Exercícios — Microserviços

### Fácil

**E20.1 — HTTP Client**
`Http::get()` pra buscar dados de API externa (JSONPlaceholder). Parseie e retorne JSON.

**E20.2 — HTTP Fake**
Teste mocka API externa com `Http::fake()`. Verifique processamento correto da resposta mockada.

### Médio

**E20.3 — Service communication**
Dois controllers simulando microserviços: `OrderController@store` notifica via `Http::post('http://notification-service/notify')`. `NotificationController@notify` processa e dispara email. Teste com `Http::fake()`.

**E20.4 — Retry + Circuit Breaker**
HTTP com retry (3 tentativas, backoff 100ms/500ms/1s) e circuit breaker (5 falhas consecutivas → pausa 30s). Combine `Http::retry()` + cache.

### Difícil

**E20.5 — API Gateway**
Gateway que roteia pra serviços internos por path. Correlation ID em todas as requests. Rate limiting por API key. Cacheia GET por 60s. Health check agregado (`/health`).
