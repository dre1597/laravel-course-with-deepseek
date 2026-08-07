# Exercícios — Testing Fundamentals

### Fácil

**E04.1 — Primeiro teste HTTP**
Teste Pest: `GET /` → `assertOk()` + `assertSee('Laravel')`.

**E04.2 — Teste de API JSON**
Endpoint `GET /api/status` → `{status: 'ok', timestamp: now()}`. Teste: `assertJsonPath('status', 'ok')` + `assertJsonStructure(['status', 'timestamp'])`.

**E04.3 — Teste de autenticação**
Endpoint `GET /api/user` protegido por `auth:sanctum`. Dois testes: sem token (401) e com token (200 com dados do user).

### Médio

**E04.4 — Dataset de validação**
Endpoint `POST /api/posts` requer `title` (min:3) e `body` (min:10). 4 testes via dataset: sem title, title curto, sem body, body curto. Todos `assertUnprocessable()` + `assertJsonValidationErrors()`.

**E04.5 — Teste com Factory**
Crie `PostFactory`. Teste: cria 3 posts, acessa `GET /posts`, `assertJsonCount(3, 'data')`.

### Difícil

**E04.6 — Arch tests**
`tests/Arch/AppTest.php`: proibir `dd()`, `dump()`, `ray()` em `App`. Models devem estender `Model`. Controllers não podem importar models diretamente.

**E04.7 — TDD: CRUD de Tags**
TDD completo: teste lista vazia → implemente. Teste criação → implemente. Teste validação (nome duplicado) → implemente. Teste deleção → implemente.
