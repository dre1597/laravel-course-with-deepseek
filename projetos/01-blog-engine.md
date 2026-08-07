# Projeto 01 — Blog Engine

**Conceitos aplicados:** Rotas, CRUD, Blade, migrations, seeders, TDD

## Objetivo

Construir um blog básico com posts, categorias e comentários. Sem autenticação (visitantes podem ler tudo). O foco é solidificar o CRUD, Blade e o workflow TDD dos módulos 01-04.

## Funcionalidades

- Listar posts publicados (página inicial)
- Filtrar posts por categoria
- Ver post individual com comentários
- Criar post (admin)
- Editar post (admin)
- Excluir post (admin)
- Comentar em post (visitante)

## Schema

```
categories: id, name, slug (unique), created_at, updated_at
posts: id, title, slug (unique), body, category_id (FK), created_at, updated_at
comments: id, post_id (FK), author_name, body, created_at, updated_at
```

## Rotas

```
GET  /               → PostController@index   (home)
GET  /posts/{slug}   → PostController@show    (post + comments)
GET  /posts/create   → PostController@create  (form)
POST /posts          → PostController@store   (save)
GET  /posts/{slug}/edit → PostController@edit
PUT  /posts/{slug}   → PostController@update
DELETE /posts/{slug} → PostController@destroy
POST /posts/{slug}/comments → CommentController@store
GET  /category/{slug} → CategoryController@show
```

## Passo a passo (TDD)

### Passo 1 — Setup

```shell
laravel new blog
cd blog
php artisan make:model Category -m
php artisan make:model Post -m
php artisan make:model Comment -m
```

Defina migrations e rode.

### Passo 2 — Listar posts vazios (teste vermelho)

Escreva teste: `GET /` → `assertOk()` + `assertSee('No posts yet')`.

Implemente controller + view que exibe "No posts yet" quando não há posts. Teste verde.

### Passo 3 — Criar post (teste vermelho)

Teste: `POST /posts` com title + body + category_id → `assertRedirect()` + `assertDatabaseHas()`.

Implemente `PostController@store` com validação e redirect. Crie `StorePostRequest`. Teste verde.

### Passo 4 — Validação (teste vermelho)

Teste: `POST /posts` sem title → `assertSessionHasErrors(['title'])`.

Adicione regras no `StorePostRequest`. Teste verde.

### Passo 5 — Exibir post criado na listagem

Teste: cria post, acessa `/`, `assertSee(post.title)`.

Ajuste a view principal pra iterar posts. Teste verde.

### Passo 6 — Show post

Teste: cria post, acessa `/posts/{slug}`, `assertSee(post.body)`.

Implemente `PostController@show`. Crie view de detalhe. Teste verde.

### Passo 7 — Filtrar por categoria

Crie `CategoryFactory` + `PostFactory` com relação. Teste: cria categoria + posts, acessa `/category/{slug}`, verifica que só posts daquela categoria aparecem.

### Passo 8 — Comentários

Teste: acessa post, submete comentário, `assertSee(comment.body)`.

Implemente `CommentController@store` + validação (`author_name` required, `body` required|min:3).

### Passo 9 — Edit e Delete

Teste: editar post (muda title) → `assertDatabaseHas()` com novo título.
Teste: deletar post → `assertDatabaseMissing()` + comentários deletados em cascade.

Implemente update e destroy.

### Passo 10 — Seeders + Paginação

Crie seeders que geram 5 categorias, 30 posts com datas variadas, 50 comentários aleatórios.

Adicione paginação na listagem (10 por página). Teste: cria 15 posts, acessa página 1 e 2.

## Layout (Blade)

Use `layouts/app.blade.php` com Bootstrap 5 ou Tailwind (CDN, sem Vite/Node). Mantenha simples — o foco é backend.

## Critérios de aceite

- [ ] Todas as rotas funcionam (verificar com `route:list`)
- [ ] Testes passam: `./vendor/bin/pest`
- [ ] Formulário de criação mostra erros de validação inline
- [ ] Slugs são gerados automaticamente a partir do título (via `Str::slug()`)
- [ ] Comentários são ordenados do mais recente pro mais antigo
- [ ] Seeds populam banco com dados realistas (`fake()->sentence()`, `fake()->paragraph()`)
- [ ] `Model::preventLazyLoading()` ativado em desenvolvimento (previne N+1)
