# 18 — Cache & Redis

## Configuração

```env
CACHE_DRIVER=redis           # redis, file, memcached, dynamodb, database, array, null
```

```php
// config/cache.php
'stores' => [
    'redis' => [
        'driver' => 'redis',
        'connection' => 'cache',   // conexão em config/database.php
    ],

    'file' => [
        'driver' => 'file',
        'path' => storage_path('framework/cache/data'),
    ],

    'dynamodb' => [
        'driver' => 'dynamodb',
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION'),
        'table' => env('DYNAMODB_CACHE_TABLE', 'cache'),
        'endpoint' => env('DYNAMODB_ENDPOINT'),
    ],
],
```

`array` = em memória, não persiste. `null` = todo `get()` retorna null. Ambos úteis pra testes.

## Operações Básicas

```php
use Illuminate\Support\Facades\Cache;

// Put — armazena por tempo
Cache::put('key', 'value', now()->addMinutes(10));
Cache::put('key', 'value', 600);                  // segundos
Cache::put('key', 'value');                        // forever

// Get — recupera
$value = Cache::get('key');
$value = Cache::get('key', 'default');

// Get + store em uma chamada (remember)
$posts = Cache::remember('posts:latest', now()->addMinutes(5), fn () =>
    Post::with('user')->latest()->take(20)->get()
);

// Remember forever
$config = Cache::rememberForever('app:config', fn () => Config::all());

// Has / Missing
Cache::has('key');
Cache::missing('key');

// Increment / Decrement (valores numéricos)
Cache::increment('page:views');
Cache::increment('page:views', 10);
Cache::decrement('stock:count', 1);

// Touch — estende TTL sem ler/reescrever (Laravel 13)
Cache::touch('key', now()->addMinutes(30));
Cache::touch('key', 1800); // segundos

// Delete
Cache::forget('key');
Cache::flush();           // limpa TUDO

// Múltiplas operações
Cache::putMany([
    'user:1' => $user1,
    'user:2' => $user2,
], now()->addMinutes(10));

$users = Cache::getMany(['user:1', 'user:2']);
```

`Cache::touch()` é novo no Laravel 13. Antes, pra estender TTL você tinha que ler o valor e rearmazenar: `Cache::put('key', Cache::get('key'), 600)`.

## Tags (Redis e Memcached)

Agrupam itens pra flush seletivo:

```php
Cache::tags(['posts', 'published'])->put('posts:latest', $posts, now()->addMinutes(5));
Cache::tags(['posts', 'popular'])->put('posts:popular', $popular, now()->addHours(1));

// Flush por tag
Cache::tags('posts')->flush();                      // Limpa tudo com tag 'posts'
Cache::tags(['published'])->flush();                // Mais específico

// Get com tags
$latest = Cache::tags(['posts', 'published'])->get('posts:latest');
```

Funciona com Redis e Memcached. Não funciona com file/database/dynamodb.

## Cache Helper Global

```php
$value = cache('key');
cache(['key' => 'value'], now()->addMinutes(10));
cache()->remember('posts', 300, fn () => Post::all());
```

## Padrões de Cache

### Computação cara

```php
$stats = Cache::flexible('stats:dashboard', [now()->addMinutes(5), now()->addMinutes(15)], fn () =>
    DashboardService::computeStats()
);
```

Laravel retorna o valor imediatamente (cache fresco por 5min) e recalcula em background (stale por até 15min). Só Redis.

### "Cache aside" manual

```php
$user = Cache::get("user:{$id}");

if (! $user) {
    $user = User::findOrFail($id);
    Cache::put("user:{$id}", $user, now()->addMinutes(30));
}

return $user;
```

### Model caching automático

```php
class Post extends Model
{
    protected static function booted(): void
    {
        static::saved(fn (Post $post) => Cache::forget("post:{$post->id}"));
        static::deleted(fn (Post $post) => Cache::forget("post:{$post->id}"));
    }
}
```

Ou use libs como `calebporzio/sushi`, `genealabs/laravel-model-caching`.

## Atomic Locks

Locks distribuídos pra evitar race conditions. Só Redis, Memcached, DynamoDB, Database.

```php
use Illuminate\Support\Facades\Cache;

// Bloqueante — espera até obter o lock (max 10 segundos)
$lock = Cache::lock('export:monthly', 30); // lock por 30s

if ($lock->get()) {
    try {
        ExportService::generateMonthlyReport();
    } finally {
        $lock->release();
    }
}

// Bloqueante com callback
Cache::lock('export:monthly', 30)->get(function () {
    ExportService::generateMonthlyReport();
});

// Bloqueante com timeout
$lock = Cache::lock('export:monthly', 30)->block(10); // espera até 10s pelo lock
if ($lock) {
    // faz o trabalho
    $lock->release();
}

// Refrescar lock (tarefa longa)
$lock->refresh();
```

### Concurrency Limiting

```php
use Illuminate\Support\Facades\Concurrency;

// Limita a 10 execuções simultâneas
Concurrency::limit('generate-report', max: 10, fn () =>
    ReportGenerator::generate()
);
```

### Sem Redis? Use Database

```php
// config/cache.php — funciona com atomic locks via tabela
'stores' => [
    'database' => [
        'driver' => 'database',
        'table' => 'cache_locks',
    ],
],
```

```shell
php artisan cache:table          # cache normal
php artisan cache:locks-table    # cache_locks (pra atomic locks)
```

## Cache em Rotas

```php
Route::get('/posts', fn () => Post::all())->middleware('cache.headers:public;max_age=3600;etag');
```

Seta headers `Cache-Control` e `ETag` na response. Navegador + proxies respeitam.

## Redis Direto

Acesso direto ao Redis via facade:

```php
use Illuminate\Support\Facades\Redis;

Redis::set('key', 'value');
$value = Redis::get('key');
Redis::expire('key', 600);

Redis::hset('user:1', 'name', 'Taylor');
Redis::hget('user:1', 'name');
Redis::hgetall('user:1');

Redis::lpush('queue:pending', $job);
Redis::rpop('queue:pending');

Redis::sadd('tags:post:1', 'laravel', 'php');
Redis::smembers('tags:post:1');

Redis::zadd('leaderboard', 100, 'Player1');
Redis::zrevrange('leaderboard', 0, 9, 'WITHSCORES');

Redis::pipeline(function ($pipe) {
    $pipe->set('a', 1);
    $pipe->set('b', 2);
    $pipe->incr('counter');
});

// Pub/Sub
Redis::publish('channel', json_encode(['event' => 'user.created']));
Redis::subscribe(['channel'], fn ($message) => handle($message));
```

## Cache Serialization Hardening (Laravel 13)

Cache agora tem proteção contra ataques de deserialização:

```php
// config/cache.php
'serializable_classes' => false,  // padrão — não aceita objetos

// Se precisar serializar objetos:
'serializable_classes' => [
    \App\ValueObjects\Cart::class,
],
```

## Testes

```php
Cache::shouldReceive('get')
    ->with('key')
    ->andReturn('mocked');

// Ou use fake
Cache::spy();
```

## Resumo

- `Cache::remember('key', $ttl, fn)` é o padrão mais comum — get or compute
- `Cache::touch('key', $ttl)` (Laravel 13) estende TTL sem re-store
- Tags agrupam itens pra flush seletivo (Redis/Memcached)
- Atomic locks previnem race conditions em distributed systems
- `Cache::lock('name', $seconds)->get(fn)` com callback é o mais seguro
- Redis direto quando precisa de estruturas de dados (hash, list, set, sorted set)
- `serializable_classes => false` (Laravel 13) por segurança
- Em produção, sempre use Redis — file cache é útil só em dev single-server
