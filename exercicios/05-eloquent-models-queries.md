# Exercícios — Eloquent Models & Queries

### Fácil

**E05.1 — Model com atributos**
Crie `Product` com `#[Table]`, `#[Fillable]`, `#[Hidden]`. Adicione `casts()`: `price` (decimal:2), `is_active` (boolean), `metadata` (array).

**E05.2 — Scope local**
Adicione `#[Scope] published` no `Post` que filtra `published_at <= now()`. Teste com `Post::published()->count()`.

**E05.3 — Accessor**
Adicione accessor `excerpt` que retorna primeiros 200 caracteres com `Str::limit()`. Exponha via `#[Appends]`.

### Médio

**E05.4 — Custom Cast**
Crie `MoneyCast` que armazena centavos (int) e expõe float (÷100). Aplique em `Product::$price`. Teste: `$product->price` é float, banco é int.

**E05.5 — Global Scope**
Crie `ActiveScope` filtrando `is_active = true`. Aplique com `#[ScopedBy]` em `Product`. Teste com `withoutGlobalScope()` pra pegar inativos.

### Difícil

**E05.6 — Query Performance**
Liste 10.000 posts. Implemente `cursor()` ou `lazy()`. Meça tempo e memória vs `get()`. Use Telescope/Debugbar.
