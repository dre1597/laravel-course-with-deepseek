# Exercícios — Queues

### Fácil

**E16.1 — Primeiro Job**
`GenerateInvoice`: recebe `orderId`, busca order, gera PDF (dompdf ou mock). Dispatch após criar order.

**E16.2 — Job com delay**
`SendOrderConfirmation` com 5min de delay após criação do pedido. Verifique no Horizon/Telescope.

### Médio

**E16.3 — Job com middleware**
`FetchExternalData` com `RateLimited` (10/min) e `WithoutOverlapping` (por source ID). Faz `Http::get()` pra API externa.

**E16.4 — Batches**
100 imagens em batch: cada job otimiza uma. `then()` notifica ao final. `catch()` loga falhas. `allowFailures()`.

### Difícil

**E16.5 — Job Pipeline**
Pipeline encadeado: `FetchOrders` → `ProcessOrder` (chain: ValidateStock → ChargePayment → UpdateInventory) → `NotifyCustomer` (paralelo com `UpdateAnalytics`). Batches com chains internas. Horizon + retry com backoff.
