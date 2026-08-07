# Curso de Laravel 13

**Versão:** Laravel 13.24 (Ago 2026) | **PHP:** 8.5 | **Nível:** Sênior

Curso independente de Laravel, focado em backend com pitada de frontend. Pressupõe que você já fez o [curso de PHP](../php-course/README.md) ou tem domínio equivalente da linguagem.

Código em inglês, explicações em português. Snippets inline. TDD desde o módulo 04.

## Módulos

| # | Módulo |
|---|--------|
| 01 | [Introdução, Setup & Estrutura](./01-introducao-setup-estrutura.md) |
| 02 | [Routing & Controllers](./02-routing-controllers.md) |
| 03 | [Blade Templates](./03-blade-templates.md) |
| 04 | [Testing Fundamentals](./04-testing-fundamentals.md) |
| 05 | [Eloquent ORM — Models & Queries](./05-eloquent-models-queries.md) |
| 06 | [Eloquent ORM — Relationships & Factories](./06-eloquent-relationships-factories.md) |
| 07 | [Migrations & Schema Builder](./07-migrations-schema-builder.md) |
| 08 | [Validação & Form Requests](./08-validacao-form-requests.md) |
| 09 | [Autenticação & Autorização](./09-autenticacao-autorizacao.md) |
| 10 | [Segurança](./10-seguranca.md) |
| 11 | [API REST](./11-api-rest.md) |
| 12 | [Documentação de APIs & Projetos](./12-documentacao-apis-projetos.md) |
| 13 | [Middleware & HTTP Pipeline](./13-middleware-http-pipeline.md) |
| 14 | [File Storage & Uploads](./14-file-storage-uploads.md) |
| 15 | [Frontend com Laravel](./15-frontend-laravel.md) |
| 16 | [Queues & Mensageria](./16-queues-mensageria.md) |
| 17 | [Mail & Notifications](./17-mail-notifications.md) |
| 18 | [Cache & Redis](./18-cache-redis.md) |
| 19 | [Service Container, Providers & Facades](./19-service-container-providers-facades.md) |
| 20 | [Microserviços](./20-microservicos.md) |
| 21 | [Observabilidade & Deploy](./21-observabilidade-deploy.md) |

## Projetos

| # | Projeto | Conceitos |
|---|---------|-----------|
| 01 | Blog Engine | rotas, CRUD, Blade, migrations, seeders, TDD |
| 02 | Task API + Frontend Inertia | API REST, Sanctum, Inertia+Vue, testes |
| 03 | URL Shortener | redirects, cache, rate limit, analytics |
| 04 | E-commerce MVP | auth, carrinho, pedidos, relationships |
| 05 | File Upload Dashboard | upload, storage, queue, jobs, eventos |
| 06 | Real-time Chat | broadcasting, Reverb, events |
| 07 | Notification Microservice | queue, API Gateway, HTTP entre serviços |
| 08 | Observabilidade Stack | Telescope, Pulse, OpenTelemetry, Docker |

## Requisitos

- PHP 8.5+
- Composer 2.8+
- Node.js 22+ (pro frontend)
- Docker + Docker Compose (pros projetos finais)
- SQLite (dev) / PostgreSQL 17+ ou MySQL 8.4+ (prod)

## Convenções

- Código e comentários de código em inglês
- Texto explicativo em português
- PSR-12 + Laravel conventions
- TDD sempre que aplicável
- Pest como test runner padrão
