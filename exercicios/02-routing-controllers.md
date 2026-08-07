# Exercícios — Routing & Controllers

### Fácil

**E02.1 — Rotas Básicas**
Crie em `routes/web.php`: `GET /` → view `welcome`, `GET /status` → JSON `{app, env}`, `GET /contact` → view `contact`, `POST /subscribe` → `'Subscribed!'`.

**E02.2 — Route Groups**
Agrupe `/admin/*` com prefix `admin`, middleware `auth`, name prefix `admin.`: `GET /admin/dashboard` → view `admin.dashboard`, `GET /admin/users` → `UserController@index`.

**E02.3 — Resource Controller**
Gere `PhotoController` com `--resource`. Registre `Route::resource('photos', PhotoController::class)`. Liste rotas com `route:list`.

### Médio

**E02.4 — API Resource com middleware seletivo**
Crie `Api\TaskController` com `--api --model=Task`. Registre `apiResource('tasks', ...)` com `middlewareFor(['store', 'update', 'destroy'], 'auth:sanctum')`. `index` e `show` públicos.

**E02.5 — Route Model Binding por slug**
Crie `GET /posts/{post:slug}` que mostra post pelo slug. Teste com slug inexistente → 404.

### Difícil

**E02.6 — Route Metadata + Middleware**
Use `->metadata()` (Laravel 13) pra marcar rotas com feature flag. Middleware lê `$request->route()->getMetadata('feature_flag')`, retorna 404 se flag desabilitada. Aplique em 3 rotas: 2 com flag, 1 sem.
