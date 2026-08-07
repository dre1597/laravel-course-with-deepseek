# Exercícios — Validação & Form Requests

### Fácil

**E08.1 — Validação no controller**
`POST /api/products`: `name` (required|string|max:255), `price` (required|numeric|min:0), `stock` (required|integer|min:0). Retorne `$request->safe()`.

**E08.2 — Custom messages**
Mensagens customizadas pra validação acima. Use segundo parâmetro de `$request->validate()`.

### Médio

**E08.3 — Form Request com autorização**
`StoreOrderRequest`: valida `items` (array|min:1), `items.*.product_id` (exists:products,id), `items.*.quantity` (integer|min:1), `email` (email|required). Autoriza apenas verified email. `prepareForValidation()` calcula `total`.

**E08.4 — Rule Object**
Custom rule `ValidDomain` (regex `[a-z0-9][a-z0-9\-]{1,61}[a-z0-9]\.[a-z]{2,}`). Use em `site` no `StoreProductRequest`.

### Difícil

**E08.5 — Validação condicional complexa**
`UpdateOrderRequest`: status `shipped` → requer `tracking_code` + `carrier`. Status `cancelled` → requer `cancellation_reason`, proíbe `tracking_code`. Status `delivered` → requer `delivered_at` (datetime, before:now). Use `Rule::requiredIf()`, `Rule::prohibitedIf()`, closures.
