# Exercícios — Service Container & Providers

### Fácil

**E19.1 — Interface binding**
Interface `PaymentGateway` + implementações `StripeGateway`/`PayPalGateway`. Binding no `AppServiceProvider`. Injete via DI.

**E19.2 — Contextual binding**
`ReportController` → `Filesystem` (S3). `ImageController` → `Filesystem` (local). Use `when()->needs()->give()`.

### Médio

**E19.3 — Service Provider**
`PaymentServiceProvider` com `register()` (singletons) e `boot()` (macros/listeners). Deferred com `$defer = true` e `provides()`.

**E19.4 — Real-time facade**
Transforme `AnalyticsService` em real-time facade com prefixo `Facades\`. Use como `AnalyticsService::track('page_view')`.

### Difícil

**E19.5 — Extend + decoration**
`LoggingPaymentGateway` decora `PaymentGateway` via `$this->app->extend()`. Log de chamadas + métricas de duração. Teste com fake sem tocar no binding original.
