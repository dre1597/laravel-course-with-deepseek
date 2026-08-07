# Exercícios — Segurança

### Fácil

**E10.1 — Rate limiting**
Configure rate limiter de 3 tentativas/min em `POST /login`. Teste com 4 requests, quarta retorna 429.

**E10.2 — XSS safe display**
View exibe `$post->body` escapado com `{{ }}` e raw com `{!! !!}`. Injete `<script>alert('xss')</script>` no body e observe a diferença.

### Médio

**E10.3 — SQL Injection prevention**
Endpoint de busca por título. Mostre versão VULNERÁVEL (concatenação) e SEGURA (binding). Explique por que `DB::raw("... {$input}")` é perigoso mesmo com prepared statements.

**E10.4 — Upload seguro**
`POST /api/upload` aceita apenas imagens (jpeg,png,webp) ≤ 2MB. Valide MIME real. Armazene em `storage/app/private` com UUID. Recuse extensão dupla (`foto.php.jpg`).

### Difícil

**E10.5 — Security Audit**
Audite sua aplicação procurando: `$request->all()` em create/update, upload sem verificação MIME real, `APP_DEBUG=true`, senhas em log, rotas sem rate limiting, headers de segurança faltando. Documente cada vulnerabilidade e a correção.
