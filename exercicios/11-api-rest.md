# Exercícios — API REST

### Fácil

**E11.1 — API Resource simples**
`ProductResource` retorna `id`, `name`, `price` (formatado 2 casas), `created_at` (ISO8601). Oculte `updated_at`.

**E11.2 — Resource Collection paginada**
`GET /api/products` retorna `ProductResource::collection(Product::paginate(15))`. Verifique `links` e `meta` na response.

### Médio

**E11.3 — JSON:API Resource (Laravel 13)**
Converta `ProductResource` pra `JsonApiResource` (`--json-api`). Defina `attributes` e `relationships` (category). Teste com `?include=category` e `?fields[products]=name,price`.

**E11.4 — API Versioning**
Duas versões: `v1/products` (básico) e `v2/products` (+discount, meta currency). Prefixos de rota, controllers por namespace.

### Difícil

**E11.5 — API completa com filtros**
`GET /api/posts` com: filtro por `status`, `category_id`; sort por `created_at`/`title`; paginação cursor-based; response JSON:API. Teste cada combinação.
