# 05 — Eloquent ORM: Models & Queries

Eloquent implementa ActiveRecord. Cada tabela = um Model. As convenções evitam configuração — o model `Flight` assume tabela `flights`, PK `id`, timestamps `created_at`/`updated_at`.

## Gerando Models

```shell
php artisan make:model Post
php artisan make:model Post -m     # + migration
php artisan make:model Post -mf    # + migration + factory
php artisan make:model Post -a     # tudo: model, factory, seeder, controller, form request, migration, policy
```

## PHP Attributes — Laravel 13 (recomendado)

O Laravel 13 trouxe 36 novos atributos PHP. Prefira atributos sobre propriedades de classe. O maior ganho é no `#[Table]`, que substitui 6 propriedades:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Table('flights', key: 'flight_id', keyType: 'string', incrementing: false, timestamps: true, dateFormat: 'Y-m-d H:i:s')]
#[Fillable(['name', 'airline'])]
#[Hidden(['secret_field'])]
#[ScopedBy(ActiveScope::class)]
class Flight extends Model
{
    #[Scope]
    public function popular(Builder $query): void
    {
        $query->where('views', '>', 1000);
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn () => "{$this->name} ({$this->airline})",
        );
    }
}
```

| Atributo | Substitui propriedade |
|----------|----------------------|
| `#[Table('flights')]` | `$table` |
| `#[Table(key: 'flight_id')]` | `$primaryKey` |
| `#[Table(keyType: 'string')]` | `$keyType` |
| `#[Table(incrementing: false)]` | `$incrementing` |
| `#[Table(timestamps: false)]` | `$timestamps` |
| `#[Table(dateFormat: 'U')]` | `$dateFormat` |
| `#[Fillable(['name', 'email'])]` | `$fillable` |
| `#[Guarded(['id'])]` | `$guarded` |
| `#[Hidden(['password'])]` | `$hidden` |
| `#[Visible(['name'])]` | `$visible` |
| `#[Appends(['full_name'])]` | `$appends` |
| `#[Connection('mysql')]` | `$connection` |
| `#[Touches(['post'])]` | `$touches` |
| `#[Unguarded]` | `Model::unguard()` global |
| `#[ScopedBy(ActiveScope::class)]` | Registra global scope |

## Mass Assignment

Por padrão, todos os atributos são guarded. Você define quais podem ser preenchidos em massa:

```php
// Forma tradicional (ainda funciona)
protected $fillable = ['title', 'body', 'published_at'];

// Atributo (Laravel 13)
#[Fillable(['title', 'body', 'published_at'])]

// Ou desproteger tudo (use com cuidado)
#[Unguarded]
```

`create()`, `fill()`, `update()` respeitam fillable/guarded. `forceFill()` ignora.

```php
$post = Post::create([
    'title' => 'Hello',
    'body'  => 'World',
]);

$post->update(['title' => 'Updated']);

// Previne mass assignment malicioso:
$post->fill($request->all())->save(); // só preenche campos em $fillable
```

## Casts

Transformam atributos entre o banco e o model:

```php
protected function casts(): array
{
    return [
        'is_admin'           => 'boolean',
        'price'              => 'decimal:2',
        'metadata'           => 'array',
        'tags'               => 'collection',
        'last_login_at'      => 'datetime',
        'birth_date'         => 'date',
        'password'           => 'hashed',
        'ssn'                => 'encrypted',
        'preferences'        => 'encrypted:array',
    ];
}
```

Tipos de cast suportados: `string`, `integer`, `float`, `real`, `double`, `decimal:<digits>`, `boolean`, `object`, `array`, `collection`, `date`, `datetime`, `immutable_date`, `immutable_datetime`, `timestamp`, `encrypted`, `encrypted:array`, `encrypted:collection`, `encrypted:object`, `hashed`.

### Query-time casting

```php
$users = User::select([
    'users.*',
    'last_posted_at' => Post::selectRaw('MAX(created_at)')->whereColumn('user_id', 'users.id')
])->withCasts(['last_posted_at' => 'datetime'])->get();
```

### Custom Casts

```shell
php artisan make:cast MoneyCast
```

```php
// app/Casts/MoneyCast.php
namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

class MoneyCast implements CastsAttributes
{
    public function get($model, string $key, $value, array $attributes): float
    {
        return $value !== null ? (int) $value / 100 : 0.0;
    }

    public function set($model, string $key, $value, array $attributes): int
    {
        return (int) ($value * 100);
    }
}
```

```php
// No model
protected function casts(): array
{
    return [
        'price' => MoneyCast::class,
        'tax'   => MoneyCast::class,
    ];
}
```

### Parâmetros no cast

```php
protected function casts(): array
{
    return [
        'amount' => MoneyCast::class.':USD',
    ];
}

// No cast, receba o parâmetro no constructor:
public function __construct(private string $currency = 'BRL') { }
```

### Value Object Cast

```php
// app/ValueObjects/Address.php
namespace App\ValueObjects;

readonly class Address
{
    public function __construct(
        public string $street,
        public string $city,
        public string $country,
    ) {}
}
```

```php
// app/Casts/AddressCast.php
use App\ValueObjects\Address;

class AddressCast implements CastsAttributes
{
    public function get($model, $key, $value, $attributes): ?Address
    {
        if ($value === null) return null;
        $data = json_decode($value, true);
        return new Address($data['street'], $data['city'], $data['country']);
    }

    public function set($model, $key, $value, $attributes): string
    {
        return json_encode([
            'street'  => $value->street,
            'city'    => $value->city,
            'country' => $value->country,
        ]);
    }
}
```

## Accessors & Mutators

Forma moderna com `Illuminate\Database\Eloquent\Casts\Attribute`:

```php
use Illuminate\Database\Eloquent\Casts\Attribute;

protected function fullName(): Attribute
{
    return Attribute::make(
        get: fn (mixed $value, array $attributes) => "{$attributes['first_name']} {$attributes['last_name']}",
    );
}

protected function firstName(): Attribute
{
    return Attribute::make(
        get: fn (string $value) => ucfirst($value),
        set: fn (string $value) => strtolower($value),
    );
}
```

Usar como propriedade:

```php
$user->first_name = 'JOHN';   // setter: 'john'
echo $user->full_name;         // getter: 'John Doe'
```

Accessor que acessa outros atributos:

```php
protected function isPremium(): Attribute
{
    return Attribute::get(fn () => $this->subscription?->tier === 'premium');
}
```

Atributo cacheado:

```php
Attribute::make(get: fn () => expensive($this->id))->shouldCache();
```

## Appends — atributos virtuais na serialização

```php
#[Appends(['full_name', 'is_premium'])]
class User extends Model { ... }
```

`toArray()` e `toJson()` incluem esses atributos automaticamente.

## Scopes

### Local Scopes

```php
class Post extends Model
{
    #[Scope]
    public function published(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    #[Scope]
    public function popular(Builder $query, int $minViews = 100): void
    {
        $query->where('views', '>=', $minViews);
    }

    #[Scope]
    public function byCategory(Builder $query, Category|string $category): void
    {
        $query->when(
            $category instanceof Category,
            fn ($q) => $q->where('category_id', $category->id),
            fn ($q) => $q->whereHas('category', fn ($q) => $q->where('slug', $category)),
        );
    }
}
```

`#[Scope]` attribute marca explicitamente — sem ele, qualquer método público viraria scope.

Uso:

```php
Post::published()->popular(500)->get();
Post::byCategory('tech')->latest()->take(10)->get();
```

### Global Scopes

Afetam TODAS as queries do model:

```php
// app/Scopes/ActiveScope.php
namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class ActiveScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where('active', true);
    }
}
```

```php
// No model — opção 1: atributo
#[ScopedBy(ActiveScope::class)]
class User extends Model { }

// Ou múltiplos scopes:
#[ScopedBy([ActiveScope::class, TenantScope::class])]
```

Sem global scope:

```php
User::withoutGlobalScope(ActiveScope::class)->get();
User::withoutGlobalScopes()->get();
```

Scope anônimo (closure) no `booted()`:

```php
protected static function booted(): void
{
    static::addGlobalScope('active', fn (Builder $builder) => $builder->where('active', true));
}
```

## Pending Attributes

Atributos que só persistem quando chamado `save()` — útil pra manipular antes de persistir:

```php
$post = Post::find(1);
$post->fill(['title' => 'Draft']);
$post->setPendingAttribute('published_at', now()->addDay());
// published_at ainda não foi salvo
$post->published_at; // null — pending não vira valor concreto até save()
$post->save();
```

## Prunable

Remove registros antigos automaticamente:

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Builder;

class AuditLog extends Model
{
    use Prunable;

    public function prunable(): Builder
    {
        return static::where('created_at', '<=', now()->subMonths(6));
    }

    protected function pruning(): void
    {
        // Limpa arquivos antes de deletar
        Storage::disk('s3')->delete("audit/{$this->id}.log");
    }
}
```

Rode no scheduler:

```php
// routes/console.php ou App\Console\Kernel
$schedule->command('model:prune --model=App\\Models\\AuditLog')->daily();
// Ou todos os models prunable:
$schedule->command('model:prune')->daily();
```

## Retreiving

```php
Post::all();
Post::find(1);
Post::find([1, 2, 3]);
Post::findOrFail(1);
Post::findOr(1, fn () => abort(404));

Post::firstWhere('slug', 'hello-world');
Post::where('status', 'published')->first();
Post::firstOrCreate(['slug' => 'hello'], ['title' => 'Hello']);
Post::firstOrNew(['email' => 'user@example.com']); // não persiste até save()
Post::updateOrCreate(['slug' => 'hello'], ['title' => 'Updated']);

// Coleções
Post::whereIn('category_id', [1, 2])->get();
Post::whereNotIn('id', $excluded)->get();
Post::whereBetween('price', [10, 50])->get();
Post::whereColumn('updated_at', '>', 'created_at')->get();

// Sub-selects aninhados
Post::where('user_id', fn ($q) => $q->select('id')->from('users')->where('role', 'admin'))->get();
```

### Quando usar get() vs cursor() vs lazy()

```php
Post::all();      // carrega tudo na memória (Collection)
Post::cursor();   // LazyCollection, 1 registro por vez — bom pra iterar milhares
Post::lazy();     // chunk automático, 1k por query (padrão)
Post::lazyById(); // chunk pela PK, evita skip de registros entre chunks
Post::chunk(100, fn ($posts) => /* processa 100 por vez */);
```

## Aggregate & Utility

```php
Post::count();
Post::max('views');
Post::min('price');
Post::avg('price');
Post::sum('views');

User::where('role', 'admin')->exists();   // bool
User::where('email', 'x@y.com')->doesntExist(); // bool
```

## Select & Raw

```php
Post::select('id', 'title', 'published_at')->get();
Post::selectRaw('COUNT(*) as count, category_id')->groupBy('category_id')->get();
Post::whereRaw('YEAR(published_at) = ?', [2026])->get();
Post::orderByRaw('FIELD(status, "active", "pending", "inactive")')->get();
```

## Ordering, Limiting, Pagination

```php
Post::latest()->take(10)->get();          // orderBy('created_at', 'desc')
Post::oldest()->first();                  // orderBy('created_at', 'asc')
Post::inRandomOrder()->first();

// Paginação
Post::paginate(20);
Post::simplePaginate(20);                 // só prev/next, sem total
Post::cursorPaginate(20);                 // cursor-based pra APIs infinitas
Post::paginate(20, ['*'], 'page', 2);     // página específica
```

## Pluck, Chunk, Fresh/Refresh

```php
Post::pluck('title', 'id');     // [1 => 'Title', 2 => 'Another']
Post::pluck('title')->toJson();

$post->fresh();        // recarrega do banco
$post->refresh();      // recarrega + reseta relações carregadas
```

## Replicating

```php
$newPost = $post->replicate();
$newPost->title = 'Copy of ' . $post->title;
$newPost->save();

// Excluir atributos da réplica:
$newPost = $post->replicate(['views', 'published_at']);
```

## Debugging Queries

```php
Post::where('status', 'published')->toSql();          // query SQL bruta
Post::where('status', 'published')->toRawSql();       // com bindings preenchidos
Post::where('status', 'published')->dd();             // dump + die
Post::where('status', 'published')->ddRawSql();

// Ouvir todas as queries:
DB::listen(fn ($query) => logger($query->sql, ['bindings' => $query->bindings, 'time' => $query->time]));

// Telescope / Debugbar pra debugging visual em dev
```

## Bulk Operations

```php
// Upsert — insert ou update baseado em unique key
Post::upsert([
    ['slug' => 'a', 'title' => 'A', 'views' => 100],
    ['slug' => 'b', 'title' => 'B', 'views' => 50],
], uniqueBy: ['slug'], update: ['title', 'views']);

// Bulk update (NÃO dispara eventos do model)
Post::where('status', 'draft')->update(['status' => 'archived']);

// Bulk delete (NÃO dispara eventos)
Post::where('created_at', '<', now()->subYear())->delete();

// Destroy (dispara eventos individualmente)
Post::destroy([1, 2, 3]);
Post::destroy(1, 2, 3);
```

## Resumo

- Prefira `#[Table]`, `#[Fillable]`, `#[Hidden]` etc. sobre propriedades
- `casts()` com tipos built-in cobre 90% dos casos; custom casts pro resto
- Accessors com `Attribute::make(get: ..., set: ...)` em vez das antigas `getXAttribute` / `setXAttribute`
- `#[Scope]` em métodos públicos pra explicit mark
- `#[ScopedBy]` pra global scopes
- `Prunable` pra limpar registros velhos com scheduler
- `cursor()` / `lazy()` pra datasets grandes no lugar de `get()`
- Bulk operations (`update`, `delete`) não disparam eventos — use `destroy()` ou itere pra triggers
