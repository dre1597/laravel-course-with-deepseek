# 04 — Testing Fundamentals

Laravel 13 vem com Pest 4 (PHPUnit 12 sob o capô). Escolha na instalação via `laravel new`. O curso assume Pest.

## Setup

```shell
# Se escolheu PHPUnit no laravel new, migre:
composer remove phpunit/phpunit --dev
composer require pestphp/pest pestphp/pest-plugin-laravel --dev --with-all-dependencies
php artisan pest:install
```

### tests/Pest.php — config global

```php
<?php

declare(strict_types=1);

uses(Tests\TestCase::class)->in('Feature', 'Unit');

uses()->beforeEach(function () {
    $this->withoutVite(); // sem Vite nos testes
})->in('Feature');

uses(RefreshDatabase::class)->in('Feature');
```

`RefreshDatabase` embrulha cada teste em transação e dá rollback. Sempre limpo. Toda feature test usa, então bota no `Pest.php` e nunca mais declara individualmente.

### Helper de autenticação

```php
// tests/Pest.php
function authenticatedUser(): \App\Models\User
{
    return \App\Models\User::factory()->create();
}
```

Uso nos testes: `actingAs(authenticatedUser())` — uma linha, sempre.

## Estrutura de Pastas

```
tests/
├── Pest.php                  # Config global
├── Feature/
│   ├── Api/
│   │   └── PostTest.php
│   └── Web/
│       └── DashboardTest.php
├── Unit/
│   ├── Services/
│   │   └── InvoiceCalculatorTest.php
│   └── Support/
└── Arch/
    └── AppTest.php
```

Feature tests espelham a estrutura de controllers. Unit tests espelham `app/`.

## Feature Tests (HTTP)

O maior valor por linha de código. Um teste HTTP exercita rota, middleware, validação, authorization, controller e banco — tudo junto.

### Exemplo completo: API de posts

```php
<?php

declare(strict_types=1);

use App\Models\Post;
use App\Models\User;
use function Pest\Laravel\{actingAs, getJson, postJson, putJson, deleteJson};

it('lists published posts')
    ->get('/api/posts')
    ->assertOk()
    ->assertJsonCount(0);

it('creates a post as authenticated user')
    ->defer(fn () => Post::factory()->create())
    ->actingAs(authenticatedUser())
    ->post('/api/posts', [
        'title' => 'My Post',
        'body'  => 'Content goes here',
    ])
    ->assertCreated()
    ->assertJsonPath('data.title', 'My Post');

it('rejects unauthenticated store request')
    ->post('/api/posts', ['title' => 'X', 'body' => 'Y'])
    ->assertUnauthorized();

it('rejects post with invalid data', function (array $data, array $errors) {
    actingAs(authenticatedUser())
        ->post('/api/posts', $data)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($errors);
})->with([
    'missing title' => [['body' => 'Ok'], ['title']],
    'missing body'  => [['title' => 'Ok'], ['body']],
    'short title'   => [['title' => 'AB', 'body' => 'Ok'], ['title']],
]);

it('shows a post')
    ->defer(fn () => Post::factory()->create(['title' => 'Hello World']))
    ->get('/api/posts/1')
    ->assertOk()
    ->assertJsonPath('data.title', 'Hello World');

it('updates own post')
    ->actingAs($user = authenticatedUser())
    ->defer(fn () => Post::factory()->for($user)->create())
    ->put('/api/posts/1', ['title' => 'Updated', 'body' => 'New content'])
    ->assertOk()
    ->assertJsonPath('data.title', 'Updated');

it('cannot update another user post')
    ->actingAs(authenticatedUser())                   // user A
    ->defer(fn () => Post::factory()->create())        // post do user B (factory gera owner)
    ->put('/api/posts/1', ['title' => 'Hacked', 'body' => '...'])
    ->assertForbidden();

it('deletes own post')
    ->actingAs($user = authenticatedUser())
    ->defer(fn () => Post::factory()->for($user)->create())
    ->delete('/api/posts/1')
    ->assertNoContent();

it('verifies persistence after create')
    ->actingAs(authenticatedUser())
    ->post('/api/posts', ['title' => 'Persisted', 'body' => 'Content'])
    ->assertCreated();

expect(Post::count())->toBe(1); // Assert HTTP não prova persistência
```

### Assertions mais usadas

```php
$response->assertOk();                    // 200
$response->assertCreated();               // 201
$response->assertNoContent();             // 204
$response->assertRedirect();              // 302
$response->assertUnauthorized();          // 401
$response->assertForbidden();             // 403
$response->assertNotFound();              // 404
$response->assertUnprocessable();         // 422
$response->assertStatus(418);             // qualquer código

// JSON
$response->assertJson(['key' => 'value']);                 // fragmento
$response->assertExactJson(['key' => 'value']);            // exato
$response->assertJsonPath('data.title', 'Expected');
$response->assertJsonPath('data.items.0.id', 1);
$response->assertJsonCount(3);                             // count na raiz
$response->assertJsonCount(3, 'data.items');
$response->assertJsonStructure([
    'data' => [
        '*' => ['id', 'title', 'body', 'created_at']
    ]
]);
$response->assertJsonValidationErrors(['title', 'body']);
$response->assertJsonMissing(['error']);
$response->assertJsonMissingPath('data.password');

// Outros
$response->assertHeader('Content-Type', 'application/json');
$response->assertSessionHas('key');
$response->assertSessionHasErrors(['email']);
$response->assertSee('Hello');            // HTML
$response->assertDontSee('Error');
$response->assertViewIs('posts.index');
$response->assertViewHas('posts');
```

### Fluent JSON

```php
$response->assertJson(fn (AssertableJson $json) =>
    $json->has('data', 3)
         ->has('data.0', fn ($json) =>
             $json->where('id', 1)
                  ->where('title', 'First')
                  ->missing('password')
                  ->etc()
         )
);
```

### Testando autenticação/autorização

```php
// Autenticado
actingAs(User::factory()->create())
    ->get('/dashboard')
    ->assertOk();

// Guest
$this->get('/dashboard')->assertRedirect('/login');

// Policy/Gate
actingAs($editor)
    ->delete('/posts/1')
    ->assertForbidden();

actingAs($admin)
    ->delete('/posts/1')
    ->assertNoContent();
```

### Testando views

```php
$this->get('/posts/create')
     ->assertOk()
     ->assertViewIs('posts.create')
     ->assertSee('New Post');

$this->get('/posts')
     ->assertViewHas('posts', fn ($posts) => $posts->count() === 3);
```

### Exceptions

```php
// Verificar que exceção foi reportada (log, Sentry, etc.)
Exceptions::fake();

$this->post('/api/broken')->assertInternalServerError();

Exceptions::assertReported(RuntimeException::class);
Exceptions::assertNotReported(ValidationException::class);

// Desabilitar exception handling pra ver a exception real estourar
$this->withoutExceptionHandling();
$this->withoutDeprecationHandling();

// Assert throws em closure
$this->assertThrows(fn () => $service->process(null), InvalidArgumentException::class);
```

### Customizando requests

```php
$this->withHeaders(['X-API-Key' => 'abc'])->get('/api/data');
$this->withCookie('preferences', json_encode(['theme' => 'dark']))->get('/');
$this->withSession(['cart_id' => 'uuid'])->get('/checkout');
```

## Datasets

Multiplica um teste por múltiplos dados de entrada:

```php
it('validates required fields', function (string $field) {
    actingAs(authenticatedUser())
        ->post('/api/posts', [$field => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);
})->with(['title', 'body']);

// Dataset nomeado (melhor output em falhas)
it('rejects invalid email formats', function (string $email) {
    actingAs(authenticatedUser())
        ->post('/api/register', ['email' => $email, 'password' => 'secret', 'name' => 'Test'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
})->with([
    'no at'      => ['notanemail'],
    'no domain'  => ['user@'],
    'no tld'     => ['user@domain'],
    'empty'      => [''],
]);
```

## beforeEach — Setup Compartilhado

```php
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->team = Team::factory()->for($this->user)->create();
});

it('lists team members')
    ->actingAs($this->user)
    ->get("/teams/{$this->team->id}/members")
    ->assertOk();
```

## Fakes — Isolando o Mundo Externo

```php
// Eventos
Event::fake();
$controller->store($request);
Event::assertDispatched(OrderShipped::class);
Event::assertDispatched(OrderShipped::class, fn ($event) => $event->order->id === $order->id);
Event::assertNotDispatched(OrderFailed::class);

// Mail
Mail::fake();
// ... dispatch mail ...
Mail::assertSent(WelcomeMail::class);
Mail::assertSent(WelcomeMail::class, fn ($mail) => $mail->hasTo($user->email));
Mail::assertNotSent(SpamMail::class);

// Notifications
Notification::fake();
Notification::assertSentTo($user, WelcomeNotification::class);

// Queue
Queue::fake();
Queue::assertPushed(ProcessPayment::class);
Queue::assertPushed(ProcessPayment::class, fn ($job) => $job->orderId === $order->id);
Queue::assertNothingPushed();

// HTTP Client
Http::fake([
    'api.github.com/*' => Http::response(['name' => 'Taylor'], 200),
    'api.fail.com/*' => Http::response(['error' => 'down'], 500),
]);
Http::fake(); // bloqueia TODAS as requisições — útil pra testar que nada vaza
Http::assertSent(fn ($request) => $request->url() === 'https://api.github.com/repos/laravel/framework');

// Storage
Storage::fake('s3');
$controller->upload($file);
Storage::disk('s3')->assertExists('avatars/photo.jpg');
Storage::disk('local')->assertMissing('temp.dat');
```

## Database Assertions

```php
$this->assertDatabaseHas('users', ['email' => 'test@example.com']);
$this->assertDatabaseMissing('users', ['email' => 'deleted@example.com']);
$this->assertDatabaseCount('posts', 5);
$this->assertModelExists($post);
$this->assertModelMissing($deleted);

// Soft deletes
$this->assertSoftDeleted($post);
```

## Unit Tests

Pra lógica pura que não depende de HTTP/request lifecycle:

```php
it('calculates invoice total with tax', function () {
    $items = collect([
        ['price' => 100, 'quantity' => 2],   // 200
        ['price' => 50, 'quantity' => 1],     // 50
    ]);

    $total = (new InvoiceCalculator())->calculate($items, taxRate: 0.10);

    expect($total)->toBe(275.0);  // 250 + 25
});

it('fails on negative quantity', function () {
    $this->assertThrows(
        fn () => (new InvoiceCalculator())->calculate(collect([
            ['price' => 100, 'quantity' => -1],
        ])),
        \InvalidArgumentException::class,
    );
});
```

Expect API:

```php
expect($value)->toBe($expected);                    // ===
expect($value)->toEqual($expected);                 // ==
expect($value)->toBeTrue();
expect($value)->toBeFalse();
expect($value)->toBeNull();
expect($value)->toBeString();
expect($value)->toBeInt();
expect($value)->toBeArray();
expect($value)->toHaveCount(3);
expect($value)->toContain('item');
expect($value)->toHaveKey('name');
expect($array)->each->toBeInstanceOf(User::class);
expect(fn () => risky())->toThrow(InvalidArgumentException::class);
```

## Arch Tests — Code Review Automatizado

Crie `tests/Arch/AppTest.php`:

```php
<?php

declare(strict_types=1);

arch('no debug in production code')
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'var_dump', 'die', 'ray']);

arch('strict types everywhere')
    ->expect('App')
    ->toUseStrictTypes();

arch('models extend Eloquent')
    ->expect('App\Models')
    ->toBeClasses()
    ->toExtend('Illuminate\Database\Eloquent\Model');

arch('jobs implement ShouldQueue')
    ->expect('App\Jobs')
    ->toImplement('Illuminate\Contracts\Queue\ShouldQueue');

arch('controllers do not touch models directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('App\Models');

arch('services do not depend on HTTP layer')
    ->expect('App\Services')
    ->not->toUse([
        'Illuminate\Http\Request',
        'App\Http\Controllers',
        'App\Http\Requests',
    ]);
```

### Presets nativos

```php
arch()->preset()->php();
arch()->preset()->security();
arch()->preset()->laravel();

// Excluir namespaces específicos
arch()->preset()->security()->ignoring('App\Legacy');
```

## Parallel Testing

```shell
./vendor/bin/pest --parallel
./vendor/bin/pest --parallel --shard=1/4  # CI: divide em 4 máquinas
```

`RefreshDatabase` já lida com consistência no parallel. Se gerencia estado manualmente, revise antes de habilitar.

## TDD Workflow no Laravel

1. Escreva o teste primeiro (vai falhar — vermelho)
2. Crie a rota mínima pra passar
3. Adicione validação, teste falha, corrija
4. Adicione autorização, teste falha, corrija
5. Refatore com segurança (verde)

Exemplo: feature "usuário pode ver seus próprios posts"

```php
// PASSO 1: Teste falhando
it('lists only authenticated user posts')
    ->actingAs($user = authenticatedUser())
    ->defer(function () use ($user) {
        Post::factory()->for($user)->count(2)->create();            // posts do user
        Post::factory()->create(['title' => 'Not mine']);           // post de outro
    })
    ->get('/api/my-posts')
    ->assertOk()
    ->assertJsonCount(2, 'data')
    ->assertJsonPath('data.0.title', $user->posts()->first()->title);
```

Implemente, veja o teste passar, refatore se precisar.

## O que NÃO testar

Métodos privados, relacionamentos Eloquent, features do framework (middleware registration, config loading), getters/setters sem lógica. Se o teste não previne um bug real, é só custo de manutenção.

## Rodando testes

```shell
./vendor/bin/pest                          # Tudo
./vendor/bin/pest --filter="creates a post"  # Um teste específico
./vendor/bin/pest --compact                # Output enxuto
./vendor/bin/pest --parallel               # Paralelo
./vendor/bin/pest tests/Feature/Api        # Pasta específica
./vendor/bin/pest tests/Arch               # Só arch tests
```

## Resumo do que importa

- Feature tests HTTP > unit tests: uma request exercita a stack inteira
- `RefreshDatabase` no `Pest.php` pra nunca mais se preocupar com estado
- Named assertions (`assertCreated()`, `assertForbidden()`) sobre magic numbers
- Datasets pra validação: um teste, N cenários
- Fakes (`Event::fake()`, `Queue::fake()`, `Http::fake()`) isolam o mundo externo
- Arch tests = code review automático que roda no CI
- Cada endpoint pede pelo menos 3 testes: happy path, 403/401, 422
- TDD: teste vermelho → faz passar → refatora
