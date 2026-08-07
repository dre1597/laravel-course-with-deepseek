# Exercícios — Autenticação & Autorização

### Fácil

**E09.1 — Login com Sanctum**
`POST /api/login` recebe `email` + `password`, retorna token. Teste com e sem credenciais válidas.

**E09.2 — Gates básicos**
Gate `view-reports` permite apenas `admin` ou `manager`. Proteja `GET /reports`. Teste ambos os casos.

### Médio

**E09.3 — Policy completa**
`PostPolicy`: `viewAny` (todos), `view` (published OU owner), `create` (authenticated), `update` (owner), `delete` (owner ou admin), `restore` (admin). Aplique via `#[Authorize]` attribute (Laravel 13).

**E09.4 — Token abilities**
Login Sanctum emite tokens com abilities (`posts:read`, `posts:write`). Middleware verifica `tokenCan('posts:write')` nas rotas de mutação.

### Difícil

**E09.5 — Multi-tenant com Policy**
`Post` pertence a `Team` via `team_id`. `TeamPolicy` + `PostPolicy` verificam se usuário pertence ao team. Use `Model::addGlobalScope()` pra filtrar por team automaticamente.
