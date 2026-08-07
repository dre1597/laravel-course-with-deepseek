# Exercícios — Relationships & Factories

### Fácil

**E06.1 — One to Many**
`Category` e `Post` com `hasMany`/`belongsTo`. Adicione FK `category_id` via migration. Crie category + 3 posts vinculados, acesse `$category->posts`.

**E06.2 — Factory com estado**
Adicione `published()` e `draft()` na `PostFactory`. Crie 5 published e 2 drafts.

### Médio

**E06.3 — Many to Many com pivot**
`Post` ↔ `Tag` com `belongsToMany`. Coluna `order` na pivot via migration. Método que retorna tags ordenadas por `pivot.order`. Use `withPivot('order')` e `as('tag_info')`.

**E06.4 — Polymorphic comments**
`Comment` polimórfico que pertence a `Post` OU `Video`. `$post->comments` e `$video->comments` via `morphMany`. Factories com relações.

### Difícil

**E06.5 — N+1 Detector**
Query que carrega posts com author e tags. Prove via Telescope/Debugbar: 3 queries (eager) vs N+1 (lazy). Teste que `$post->relationLoaded('author')` é true.
