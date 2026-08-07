# Exercícios — Cache & Redis

### Fácil

**E18.1 — Cache remember**
Cacheie `Post::with('author')->latest()->take(10)->get()` por 5min com `Cache::remember()`.

**E18.2 — Cache forget no save**
Model events (`saved`, `deleted`) limpam `posts:latest` sempre que post é salvo/deletado.

### Médio

**E18.3 — Cache::touch (Laravel 13)**
Cache `cart:{user_id}` com TTL de 30min. Use `Cache::touch()` pra estender TTL a cada interação.

**E18.4 — Atomic lock**
Atomic lock evita que dois workers processem mesmo pedido. `Cache::lock('order:'.$id, 30)->block(5)`.

### Difícil

**E18.5 — Cache multi-camada**
API de produtos: array (request) → Redis (10min) → query (fallback). Métricas de hit rate por nível. Invalidação seletiva por tag.
