# Exercícios — Middleware

### Fácil

**E13.1 — Middleware custom**
`LogRequestDuration`: loga método, path e duração (ms). Registre como global.

**E13.2 — Atributo no controller**
`#[Middleware('auth')]` no controller. Verifique que todas as rotas ficam protegidas.

### Médio

**E13.3 — Middleware com parâmetros**
`RequireRole` recebe nome da role (`'role:admin,editor'`). Use `#[Middleware('role:admin')]` na classe e sobrescreva com `#[Middleware('role:editor')]` em método específico.

**E13.4 — Pipeline debug**
Log em cada etapa do pipeline. Desenhe o fluxo: Global → Route Middleware → Controller → Response → Route (reverso) → Global (reverso).

### Difícil

**E13.5 — Feature flag middleware**
Middleware `FeatureFlag`: lê nome da flag, checa cache (60s TTL). Cache miss → busca banco e recacheia. Teste: cria flag, acessa endpoint, desabilita flag, verifica 404.
