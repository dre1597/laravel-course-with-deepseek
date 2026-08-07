# 06 — Eloquent: Relationships & Factories

## Relationships

### One to One

```php
// User.php
public function profile(): HasOne
{
    return $this->hasOne(Profile::class);
}

public function phone(): HasOne
{
    return $this->hasOne(Phone::class, 'user_id');
}

// Profile.php
public function user(): BelongsTo
{
    return $this->belongsTo(User::class);
}
```

Uso:

```php
$user->profile;                  // Profile|null — acesso como propriedade
$user->profile()->create([...]); // Cria registro vinculado
$user->profile()->save($profile);

// Verificar existência sem carregar
$user->profile()->exists();     // bool
$user->profile()->doesntExist(); // bool
```

### One to Many

```php
// Post.php
public function comments(): HasMany
{
    return $this->hasMany(Comment::class);
}

// Comment.php
public function post(): BelongsTo
{
    return $this->belongsTo(Post::class);
}
```

Uso:

```php
$post->comments;                          // Collection
$post->comments()->where('approved', true)->get();
$post->comments()->create(['body' => 'Great!']);
$post->comments()->saveMany([
    new Comment(['body' => 'First']),
    new Comment(['body' => 'Second']),
]);

// Relação inversa
$comment->post;                           // Post
$comment->post()->associate($post)->save();
$comment->post()->dissociate()->save();

// Has One of Many — pega o último/primeiro da relação
public function latestComment(): HasOne
{
    return $this->hasOne(Comment::class)->latestOfMany();
}

public function oldestComment(): HasOne
{
    return $this->hasOne(Comment::class)->oldestOfMany();
}

public function bestComment(): HasOne
{
    return $this->hasOne(Comment::class)->ofMany('likes', 'max');
}
```

### Many to Many

```php
// User.php
public function roles(): BelongsToMany
{
    return $this->belongsToMany(Role::class)
                ->withPivot('assigned_at', 'assigned_by')
                ->withTimestamps()
                ->as('assignment');   // alias pro pivot — $user->roles[0]->assignment->assigned_at
}

// Role.php
public function users(): BelongsToMany
{
    return $this->belongsToMany(User::class);
}
```

Uso:

```php
$user->roles()->attach($roleId, ['assigned_at' => now()]);
$user->roles()->attach([1 => ['assigned_at' => now()], 2 => ['assigned_at' => now()]]);
$user->roles()->sync([1, 2, 3]);
$user->roles()->syncWithoutDetaching([4, 5]);
$user->roles()->detach($roleId);
$user->roles()->toggle([1, 2]);

// Pivot
$user->roles->first()->pivot->assigned_at;
$user->roles()->updateExistingPivot($roleId, ['assigned_at' => now()]);
```

Tabela pivot por convenção: nomes no singular em ordem alfabética — `role_user`.

#### Custom Pivot Model

```php
// app/Models/Pivots/RoleUser.php
namespace App\Models\Pivots;

use Illuminate\Database\Eloquent\Relations\Pivot;

class RoleUser extends Pivot
{
    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'permissions' => 'array',
        ];
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
```

```php
// User.php
public function roles(): BelongsToMany
{
    return $this->belongsToMany(Role::class)
                ->using(RoleUser::class)
                ->withPivot('assigned_by');
}
```

### Has One Through

Acessa relação distante via intermediário. Ex: `Mechanic` → `Car` → `Owner`:

```php
// Mechanic.php
public function carOwner(): HasOneThrough
{
    return $this->hasOneThrough(Owner::class, Car::class);
    // Parâmetros: finalModel, intermediateModel,
    // intermediateModel.fk_on_finalModel, finalModel.localKey,
    // intermediateModel.fk_on_mechanic, mechanic.localKey
}
```

### Has Many Through

```php
// Project.php
public function deployments(): HasManyThrough
{
    return $this->hasManyThrough(Deployment::class, Environment::class);
    // project → environments → deployments
}
```

### Polymorphic One to One

Um model pode pertencer a múltiplos tipos. Ex: `Image` que pertence a `User` OU `Post`:

```php
// Image.php
public function imageable(): MorphTo
{
    return $this->morphTo();
}

// User.php
public function image(): MorphOne
{
    return $this->morphOne(Image::class, 'imageable');
}

// Post.php
public function image(): MorphOne
{
    return $this->morphOne(Image::class, 'imageable');
}
```

Tabela `images`: `id`, `url`, `imageable_id`, `imageable_type`.

### Polymorphic One to Many

```php
// Comment.php
public function commentable(): MorphTo
{
    return $this->morphTo();
}

// Post.php
public function comments(): MorphMany
{
    return $this->morphMany(Comment::class, 'commentable');
}

// Video.php
public function comments(): MorphMany
{
    return $this->morphMany(Comment::class, 'commentable');
}
```

Uso: `$post->comments`, `$video->comments` — mesma tabela `comments`, types diferentes.

### Polymorphic Many to Many

```php
// Post.php
public function tags(): MorphToMany
{
    return $this->morphToMany(Tag::class, 'taggable');
}

// Video.php
public function tags(): MorphToMany
{
    return $this->morphToMany(Tag::class, 'taggable');
}

// Tag.php
public function posts(): MorphToMany
{
    return $this->morphedByMany(Post::class, 'taggable');
}

public function videos(): MorphToMany
{
    return $this->morphedByMany(Video::class, 'taggable');
}
```

Tabela pivot `taggables`: `tag_id`, `taggable_id`, `taggable_type`, `timestamps`.

### Custom Polymorphic Types

Por padrão, `imageable_type` armazena `App\Models\Post`. Use `MorphMap` pra nomes curtos:

```php
// AppServiceProvider::boot()
Relation::enforceMorphMap([
    'post'  => 'App\Models\Post',
    'video' => 'App\Models\Video',
    'user'  => 'App\Models\User',
]);
```

Agora `imageable_type` = `'post'` em vez de `'App\Models\Post'`.

## Eager Loading

Previne N+1:

```php
// N+1 — 1 query pros posts + N queries pros comments
$posts = Post::all();
foreach ($posts as $post) { $post->comments; }

// Eager — 2 queries
$posts = Post::with('comments')->get();
$posts = Post::with(['comments', 'author', 'categories'])->get();

// Nested
$posts = Post::with('comments.user')->get();
$posts = Post::with(['comments' => fn ($q) => $q->where('approved', true)])->get();

// Eager de relação distante
$posts = Post::with('comments.author.profile')->get();

// Lazy eager (carrega depois que os models já existem)
$posts = Post::all();
if ($showComments) {
    $posts->load('comments');
    $posts->load(['comments' => fn ($q) => $q->latest()]);
}

// Always eager (no model)
class Post extends Model
{
    protected $with = ['author'];
}

// Remover always eager pra uma query específica
Post::without('author')->get();
// Remover todos
Post::without($post->with)->get();
```

### Verificar se relação foi carregada

```php
$post->relationLoaded('comments');   // bool
```

### Counting sem carregar

```php
$posts = Post::withCount('comments')->get();
$posts->first()->comments_count;  // int

Post::withCount(['comments', 'comments as approved_count' => fn ($q) => $q->where('approved', true)])->get();

// Lazy
$post->loadCount('comments');
```

## Querying Relations

```php
// Posts que têm pelo menos um comentário
Post::has('comments')->get();
Post::has('comments', '>=', 3)->get();
Post::has('comments.author', '>=', 2)->get();

// Com condição no relacionamento
Post::whereHas('comments', fn ($q) => $q->where('body', 'like', '%spam%'))->get();
Post::whereDoesntHave('comments')->get();

// Posts com author chamado Taylor
Post::whereRelation('author', 'name', 'Taylor')->get();
```

### Filtrar o modelo pai baseado em agregação

```php
Post::having('comments_count', '>', 5)->get();
```

## Touch (atualizar timestamps do pai)

```php
// Comment.php — quando um comentário é criado/atualizado,
// atualiza updated_at do post pai
protected $touches = ['post'];

// Via atributo (Laravel 13):
#[Touches(['post'])]
```

## Factories

### Definição básica

```php
// database/factories/PostFactory.php
namespace Database\Factories;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'user_id'      => User::factory(),
            'title'        => fake()->sentence(),
            'body'         => fake()->paragraphs(3, true),
            'published_at' => fake()->optional()->dateTimeBetween('-1 year'),
        ];
    }
}
```

### States

```php
public function published(): static
{
    return $this->state(fn (array $attributes) => [
        'published_at' => now()->subDay(),
        'status'       => 'published',
    ]);
}

public function draft(): static
{
    return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
}

public function ofUser(User $user): static
{
    return $this->state(fn () => ['user_id' => $user->id]);
}

public function popular(): static
{
    return $this->state(fn () => ['views' => fake()->numberBetween(1000, 100000)]);
}
```

Uso:

```php
Post::factory()->published()->count(5)->create();
Post::factory()->draft()->ofUser($user)->create();

// Sobrescrever atributos inline
Post::factory()->create(['title' => 'Custom']);
Post::factory()->published()->create(['author_id' => $author->id]);
```

### Callbacks (After Making / After Creating)

```php
class PostFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (Post $post) {
            // Antes de salvar
        })->afterCreating(function (Post $post) {
            $post->tags()->attach(Tag::factory()->count(3)->create());
        });
    }
}
```

Se quiser pular callbacks:

```php
Post::factory()->createQuietly();
```

### Sequences

Alterna valores entre registros:

```php
Post::factory()
    ->count(4)
    ->sequence(
        ['status' => 'draft'],
        ['status' => 'published'],
        ['status' => 'archived'],
        ['status' => 'published'],
    )
    ->create();

// Com closure — acesso ao índice
Post::factory()
    ->count(4)
    ->sequence(fn ($sequence) => ['title' => "Post #{$sequence->index}"])
    ->create();
```

### Relationships em Factories

```php
// Post com 3 comentários
Post::factory()
    ->has(Comment::factory()->count(3))
    ->create();

// Post com 3 comentários usando relação nomeada
Post::factory()
    ->hasComments(3)
    ->create();

// Belongs to
Comment::factory()
    ->for(Post::factory()->published())
    ->create();

// Magic methods:
Comment::factory()->forPost()->create();
Post::factory()->forUser(['name' => 'Taylor'])->create();

// Many to Many
User::factory()
    ->has(Role::factory()->count(3))
    ->create();

// Many to Many com pivot data
User::factory()
    ->hasAttached(
        Role::factory()->count(3),
        ['assigned_at' => now()],
    )
    ->create();

// Polymorphic
Post::factory()
    ->has(Comment::factory()->count(3), 'comments')  // morphMany
    ->create();

Comment::factory()
    ->for(Post::factory(), 'commentable')  // morphTo
    ->create();
```

### Recycling

Reusa o mesmo model pra múltiplas factories — evita duplicação:

```php
$user = User::factory()->create();

Post::factory()
    ->count(10)
    ->recycle($user)
    ->create();

// Recycle vários models de uma vez
$users = User::factory()->count(3)->create();
Post::factory()
    ->count(9)
    ->recycle($users)  // rotaciona entre os 3 users
    ->create();
```

### Relações dentro da definição da factory

```php
public function definition(): array
{
    return [
        'user_id' => User::factory(),
        // ...
    ];
}
```

Assim `Post::factory()->create()` já cria um `User` automaticamente. Pra evitar:

```php
Post::factory()->for($existingUser)->create();
```

Ou desabilitar expansão:

```php
// Globalmente
Factory::dontExpandRelationshipsByDefault();

// Por factory
Post::factory()->withoutParents()->create();
```

### Factory + Faker

```php
use function Pest\Laravel\actingAs;

fake()->sentence();          // "Sint rerum est nihil."
fake()->paragraph();         // Parágrafo aleatório
fake()->paragraphs(3, true); // 3 parágrafos como string
fake()->text(200);           // Texto com ~200 chars
fake()->name();
fake()->email();
fake()->unique()->safeEmail();     // Único por factory run
fake()->boolean();
fake()->numberBetween(1, 100);
fake()->randomElement(['a', 'b', 'c']);
fake()->dateTimeBetween('-1 year');
fake()->optional($weight = 0.7)->dateTime(); // 70% chance de ter valor, 30% null
fake()->uuid();
fake()->url();
fake()->slug();
fake()->imageUrl();
fake()->word();
fake()->words(3, true);
```

### Factory + Testes

```php
// Teste rápido — cria model sem persistir
$post = Post::factory()->make();

// Persiste 1
$post = Post::factory()->create();

// Persiste 3
$posts = Post::factory()->count(3)->create();

// Usa state
Post::factory()->published()->create();
Post::factory()->unverified()->create(['email' => 'test@example.com']);
```

## Relações com Constraints e Ordenação

```php
// Ordenar relação sempre que acessada
public function comments(): HasMany
{
    return $this->hasMany(Comment::class)->latest();
}

// Filtrar relação por tipo
public function approvedComments(): HasMany
{
    return $this->hasMany(Comment::class)->where('approved', true);
}

// Relação com colunas extras no select
public function user(): BelongsTo
{
    return $this->belongsTo(User::class)->select('id', 'name', 'email');
}
```

## Resumo

- `hasOne` / `belongsTo` / `hasMany` / `belongsToMany` cobre 95% dos casos
- Polymorphic: `morphOne`, `morphMany`, `morphTo`, `morphToMany`, `morphedByMany`
- Eager loading (`with()`) é obrigatório — sem ele é N+1 garantido
- `withCount()` conta sem carregar os modelos
- Factories: `state()` pra variações, `has()`/`for()` pra relações, `recycle()` pra reuso
- `->hasComments(3)` magic method pra criar relações inline
- `sequence()` pra alternar valores entre registros
- Polymorphic factories funcionam igual has many/belongs to normais
