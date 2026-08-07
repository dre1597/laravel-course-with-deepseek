# Exercícios — Documentação

### Fácil

**E12.1 — Scramble setup**
Instale Scramble. Verifique `/docs/api`. Adicione PHPDoc no controller pra melhorar títulos.

**E12.2 — Export OpenAPI**
Export spec com `scramble:export`. Importe no Postman e valide rotas.

### Médio

**E12.3 — MkDocs**
MkDocs + Material: páginas Home, Getting Started, Architecture (database schema), Deployment. Inclua OpenAPI exportada.

**E12.4 — ADR**
2 ADRs com decisões reais. Formato: Context, Decision, Consequences.

### Difícil

**E12.5 — Pipeline de documentação**
GitHub Actions: roda testes → exporta OpenAPI → faz diff com versão anterior → falha se breaking change sem bump de versão.
