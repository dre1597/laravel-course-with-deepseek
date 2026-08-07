# Exercícios — Migrations & Schema Builder

### Fácil

**E07.1 — Migration completa**
Crie `create_orders_table`: id, user_id (FK), total (decimal 10,2), status (string default 'pending'), timestamps, softDeletes. Rode e verifique.

**E07.2 — Alter table**
Migration que adiciona `shipped_at` (nullable timestamp) e índice em `status` na tabela `orders`.

### Médio

**E07.3 — Migration com dados**
Adicione coluna `slug` (string, unique) em `posts`. Popule slugs existentes com `Str::slug($post->title)` via `DB::table('posts')->get()`.

**E07.4 — Índice composto**
Índice `(user_id, status, created_at)` em `orders`. Justifique a ordem das colunas.

### Difícil

**E07.5 — Schema squashing**
Gere 10 migrations de teste. Execute `schema:dump --prune`. Verifique schema dump + só as novas migrations. Explique quando usar em produção.
