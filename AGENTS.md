# AGENTS.md

Repositório de **conteúdo de curso** (markdown), não uma aplicação Laravel. Não existe `composer.json`, `package.json`, nem código executável — não há nada pra instalar, buildar, testar ou rodar (`composer`, `npm`, `php artisan` não se aplicam aqui).

## Convenções de conteúdo

- **Código e comentários de código em inglês; texto explicativo em português (PT-BR).**
- Curso focado em backend, nível sênior, alvo: **Laravel 13.24 / PHP 8.5** (Ago 2026). Mantenha snippets/APIs alinhados a essa versão.
- Filosofia TDD a partir do módulo 04; **Pest** é o test runner padrão; PSR-12 + convenções do Laravel.

## Estrutura

- `NN-slug.md` — módulos numerados (01 a 21), na raiz.
- `exercicios/*.md` — exercícios por módulo, com IDs no formato `E##.N` (ex.: `E04.3`), divididos em Fácil/Médio/Difícil.
- `projetos/0N-slug.md` — projetos numerados (01 a 08), formato `# Projeto 0N — Nome`.
- `README.md` — sumário (tabelas de módulos e projetos); `PLANEJAMENTO.md` — planejamento detalhado.

## Ao adicionar/renomear conteúdo

Atualize também as tabelas em `README.md` e `PLANEJAMENTO.md` para manter o sumário sincronizado. Módulos, exercícios e projetos são numerados sequencialmente — siga o padrão de numeração existente.

## Observações

- Faz parte de uma coleção de cursos sob `../studies/` (irmãos: `php-course`, `symfony-course`, etc.). O README referencia `../php-course/README.md`.
- `.idea/` é config do PhpStorm e não está versionada (não há `.gitignore` na raiz).
