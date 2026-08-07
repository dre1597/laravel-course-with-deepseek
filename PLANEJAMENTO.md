# Laravel 13 — Planejamento do Curso

**Versão:** Laravel 13.24 (Ago 2026) | **PHP:** 8.5 | **Nível:** Sênior

## Estrutura

- 21 módulos (`01-modulo.md` ... `21-modulo.md`)
- 1 README com sumário
- 1 arquivo de exercícios (`exercicios/exercicios.md`)
- 8 projetos (`projetos/01-projeto.md` ... `projetos/08-projeto.md`)
- Código em inglês, explicações em português
- Labs (trechos de código) embutidos nos markdowns
- TDD como filosofia — testing no módulo 04

---

## Módulos

| # | Módulo |
|---|--------|
| 01 | Introdução, Setup & Estrutura (Composer, `laravel new`, Artisan, pastas, env) |
| 02 | Routing & Controllers (restful, apiResource, grupos, fallback, rate limit) |
| 03 | Blade Templates (layouts, componentes anônimos, slots, props, diretivas) |
| 04 | Testing Fundamentals (Pest, HTTP tests, DB, mocks, TDD) |
| 05 | Eloquent ORM — Models & Queries (casts, scopes, accessors/mutators, prunable) |
| 06 | Eloquent ORM — Relationships & Factories (1:1, 1:N, N:N, polymorphic, seeders) |
| 07 | Migrations & Schema Builder |
| 08 | Validação & Form Requests (custom rules, `stopOnFirstFailure`, dados seguros) |
| 09 | Autenticação & Autorização (Sanctum, Gates, Policies, password confirmation) |
| 10 | Segurança (CSRF, XSS, mass assignment, rate limit, CORS, encryption, headers) |
| 11 | API REST (API Resources, versioning, rate limit) |
| 12 | Documentação de APIs & Projetos (Scramble/OpenAPI, PHPDoc, MkDocs, ADRs) |
| 13 | Middleware & HTTP Pipeline |
| 14 | File Storage & Uploads |
| 15 | Frontend com Laravel (Inertia + React + Vue, Livewire 3, Vite) |
| 16 | Queues & Mensageria (Jobs, Workers, Redis, batches, failed jobs, scheduler) |
| 17 | Mail & Notifications |
| 18 | Cache & Redis |
| 19 | Service Container, Providers & Facades (binding, contextual, real-time facades) |
| 20 | Microserviços (HTTP Client, service communication, API Gateway, message broker) |
| 21 | Observabilidade & Deploy (Telescope, Pulse, logging, OpenTelemetry/Prometheus/Grafana em Docker, Octane, CI/CD) |

---

## Projetos

| # | Projeto | Conceitos |
|---|---------|-----------|
| 01 | **Blog Engine** | rotas, CRUD, Blade, migrations, seeders, TDD |
| 02 | **Task API + Frontend com Inertia** | API REST, Sanctum, Inertia+Vue, testes HTTP |
| 03 | **URL Shortener** | redirects, cache, rate limit, analytics simples |
| 04 | **E-commerce MVP** | auth, carrinho, pedidos, relationships complexas |
| 05 | **File Upload Dashboard** | upload, storage, queue, jobs, eventos |
| 06 | **Real-time Chat** | broadcasting, websockets (Reverb), events |
| 07 | **Notification Microservice** | queue, API Gateway, comunicação HTTP entre serviços |
| 08 | **Observabilidade Stack** | Telescope, Pulse, OpenTelemetry, Docker Compose full |
