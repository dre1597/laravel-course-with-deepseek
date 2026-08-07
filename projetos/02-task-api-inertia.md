# Projeto 02 — Task API + Frontend Inertia

**Conceitos aplicados:** API REST, Sanctum, Inertia+Vue, testes HTTP, API Resources

## Objetivo

Construir um gerenciador de tarefas com API REST autenticada e frontend Inertia (Vue 3). O backend serve os mesmos dados pra API e pro frontend SPA.

## Funcionalidades

**API (Sanctum tokens):**
- `GET /api/tasks` — lista tarefas do usuário autenticado
- `POST /api/tasks` — cria tarefa
- `GET /api/tasks/{task}` — detalhe
- `PUT /api/tasks/{task}` — atualiza
- `DELETE /api/tasks/{task}` — deleta
- `POST /api/login` — obtém token
- `POST /api/register` — registra usuário
- `GET /api/user` — dados do usuário logado

**Web (Inertia + Vue):**
- Login / Registro / Logout
- Dashboard com lista de tarefas
- Criar / editar / deletar tarefa (modal ou página dedicada)
- Filtrar por status (pendente, em progresso, concluída)

## Schema

```
users: id, name, email, password, created_at, updated_at
tasks: id, user_id (FK), title, description, status (enum: pending/in_progress/done), due_date (nullable), created_at, updated_at
```

## Passo a passo

### Passo 1 — Setup

```shell
laravel new task-manager --vue   # Inertia + Vue 3 + auth
cd task-manager
php artisan install:api           # Sanctum + routes/api.php
php artisan make:model Task -m
```

### Passo 2 — API Resource + Controller

```shell
php artisan make:controller Api/TaskController --api --model=Task
php artisan make:resource TaskResource
```

Defina `TaskResource` com `id`, `title`, `description`, `status`, `due_date`, `created_at`.

### Passo 3 — Testes API (TDD)

Escreva testes:

```php
// Cadastro e login
test('user can register and get token')
    ->postJson('/api/register', ['name' => 'Test', 'email' => 'test@test.com', 'password' => 'password', 'password_confirmation' => 'password'])
    ->assertCreated()
    ->assertJsonStructure(['token']);

// CRUD com autenticação
test('lists user tasks', function () {
    $user = User::factory()->create();
    Task::factory()->count(3)->for($user)->create();

    actingAs($user, 'sanctum')
        ->getJson('/api/tasks')
        ->assertOk()
        ->assertJsonCount(3, 'data');
});

test('cannot list another user tasks', function () { /* ... */ });
test('creates a task', function () { /* ... */ });
test('validates required fields', function () { /* ... */ });
test('updates task status', function () { /* ... */ });
test('deletes own task', function () { /* ... */ });
test('cannot delete another user task', function () { /* assertForbidden() */ });
```

### Passo 4 — Implementar API

Implemente o controller com `$this->authorize()` ou Policy. Use `$request->user()->tasks()` pra garantir escopo do usuário.

### Passo 5 — Frontend Inertia

Crie página Vue em `resources/js/Pages/Tasks/Index.vue`:

```vue
<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({ tasks: Object, filters: Object });

const form = useForm({ title: '', description: '', status: 'pending' });

function createTask() {
    form.post(route('tasks.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>
```

### Passo 6 — Web Controller

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [TaskController::class, 'index'])->name('dashboard');
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::put('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
});
```

`TaskController@index` usa `Inertia::render('Tasks/Index', ['tasks' => TaskResource::collection(...), 'filters' => ...])`.

### Passo 7 — Filtros

Adicione filtro por status na query string: `/dashboard?status=pending`. Use `when()` no query builder.

Implemente navegação entre filtros (links/botoes "All", "Pending", "In Progress", "Done") com `router.get()` preservando scroll.

### Passo 8 — Deferred props (Inertia 3)

Converta a listagem de tarefas pra usar `Inertia::defer()` com skeleton loading. Enquanto dados carregam, mostre placeholder.

## Critérios de aceite

- [ ] API retorna apenas tarefas do usuário autenticado
- [ ] Testes cobrem: CRUD feliz, 401 sem token, 403 em tarefa de outro user, 422 em validação
- [ ] Frontend mostra skeleton enquanto carrega (deferred props)
- [ ] Filtro por status persiste na URL
- [ ] `preserveScroll` nos forms e links
- [ ] CSRF funciona entre Inertia e backend (automático)
- [ ] Login/Register usa o auth scaffold do starter kit
