# 16 — Queues & Mensageria

Filas no Laravel usam Redis, Beanstalkd, SQS ou database. Jobs assíncronos processados por workers em background.

## Configuração

```env
QUEUE_CONNECTION=redis
```

```php
// config/queue.php
'redis' => [
    'driver'      => 'redis',
    'connection'  => 'default',
    'queue'       => env('REDIS_QUEUE', 'default'),
    'retry_after' => 90,
    'block_for'   => null,
    'after_commit' => false,  // true: só enfileira depois do commit da transação DB
],
```

`retry_after` deve ser maior que o maior `timeout` de job. Se um job ultrapassa `retry_after`, o Redis o reentrega — job processado duas vezes.

`after_commit => true`: evita que um job rode antes do registro no banco ser confirmado.

## Criando Jobs

```shell
php artisan make:job ProcessPayment
php artisan make:job GenerateReport --sync  // roda sincrono pra debug
```

## Jobs com Atributos (Laravel 13)

```php
<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Connection;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

#[Connection('redis')]
#[Queue('payments')]
#[Tries(3)]
#[Timeout(120)]
#[Backoff([10, 30, 60])]
#[MaxExceptions(5)]
#[FailOnTimeout]
#[DeleteWhenMissingModels]
class ProcessPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public int $orderId,
        public int $amount,
    ) {}

    public function handle(PaymentService $payment): void
    {
        $payment->charge($this->orderId, $this->amount);
        Log::info("Payment processed for order {$this->orderId}");
    }

    public function failed(Throwable $e): void
    {
        Log::error("Payment job failed for order {$this->orderId}", [
            'error' => $e->getMessage(),
        ]);
    }
}
```

| Atributo | Equivalente (propriedade) | Descrição |
|----------|--------------------------|-----------|
| `#[Tries(3)]` | `$tries = 3` | Tentativas máximas |
| `#[Timeout(120)]` | `$timeout = 120` | Timeout em segundos |
| `#[Backoff([10, 30, 60])]` | `backoff()` method | Delay entre retries |
| `#[Queue('payments')]` | `$queue = 'payments'` | Nome da fila |
| `#[Connection('redis')]` | `$connection = 'redis'` | Conexão de queue |
| `#[MaxExceptions(5)]` | `$maxExceptions = 5` | Max exceções antes de falhar |
| `#[FailOnTimeout]` | `$failOnTimeout = true` | Marca como failed no timeout |
| `#[DeleteWhenMissingModels]` | `$deleteWhenMissingModels = true` | Se o model sumiu, deleta o job |
| `#[UniqueFor(60)]` | `ShouldBeUnique` | Job único por 60s |

### Forma tradicional (ainda funciona)

```php
class ProcessPayment implements ShouldQueue
{
    public int $tries = 3;
    public int $timeout = 120;
    public bool $failOnTimeout = true;

    public function backoff(): array
    {
        return [10, 30, 60]; // 10s, 30s, 60s — depois disso, valor fixo
    }
}
```

## Dispatching

```php
use App\Jobs\ProcessPayment;

// Imediato
ProcessPayment::dispatch($order->id, $order->amount);

// Com delay
ProcessPayment::dispatch($order->id, $order->amount)->delay(now()->addMinutes(5));

// Em fila específica
ProcessPayment::dispatch($order->id, $order->amount)->onQueue('high');

// Em conexão específica
ProcessPayment::dispatch($order->id, $order->amount)->onConnection('sqs');

// Após commit da transação
DB::transaction(function () use ($order) {
    $order->update(['status' => 'paid']);
    ProcessPayment::dispatch($order->id, $order->amount);
});
```

### Queue Routing (Laravel 13)

Centraliza roteamento de fila por classe:

```php
// AppServiceProvider::boot()
use Illuminate\Support\Facades\Queue;

Queue::route([
    ProcessPayment::class  => ['connection' => 'redis', 'queue' => 'payments'],
    GenerateReport::class  => ['connection' => 'redis', 'queue' => 'reports'],
    SendEmail::class       => ['connection' => 'sync'],
]);
```

## Job Middleware

Middleware que roda antes do `handle()`. Empacotado no job:

```php
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\Middleware\ThrottlesExceptions;

class ProcessPayment implements ShouldQueue
{
    public function middleware(): array
    {
        return [
            new RateLimited('payments', attempts: 5, decaySeconds: 60),
            // 5 tentativas por minuto, depois espera

            new WithoutOverlapping($this->orderId),
            // Não processa 2 jobs do mesmo orderId simultaneamente

            (new ThrottlesExceptions(5, 10))->by($this->orderId),
            // 5 falhas em 10min → delay de 10min antes de retry
        ];
    }
}
```

## Executando Workers

```shell
# Worker básico
php artisan queue:work

# Worker com fila específica
php artisan queue:work --queue=high,default,low

# Worker com tries e timeout
php artisan queue:work --tries=3 --timeout=120 --sleep=3

# Horizon (dashboard + scaling automático)
php artisan horizon
```

### Supervisor Config (produção)

```ini
[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /home/forge/app/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=forge
numprocs=8
redirect_stderr=true
stdout_logfile=/home/forge/.forge/worker.log
```

`numprocs=8` = 8 workers em paralelo. `--max-time=3600` = reinicia worker a cada hora (previne memory leak).

### Deploy

```shell
# Reinicia workers após deploy (graceful)
php artisan queue:restart
```

## Job Batching

Agrupa jobs num batch, com callback de conclusão:

```php
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Batch as BatchFacade;
use Throwable;

$batch = BatchFacade::dispatch([
    new OptimizeImage($image1),
    new OptimizeImage($image2),
    new OptimizeImage($image3),
])->then(function (Batch $batch) {
    // Todas as imagens otimizadas
})->catch(function (Batch $batch, Throwable $e) {
    // Primeira falha reportada
})->finally(function (Batch $batch) {
    // Sempre executa (sucesso ou falha)
})->allowFailures()        // Continua mesmo com jobs falhando
  ->name('Image Optimization')
  ->onQueue('images')
  ->dispatch();

// Inspecionar depois
$batch = BatchFacade::find($batch->id);
$batch->totalJobs;
$batch->pendingJobs;
$batch->failedJobs;
$batch->processedJobs();
$batch->progress();           // 0-100
$batch->finished();
$batch->canceled();
```

### Chains + Batches

```php
BatchFacade::dispatch([
    [
        new ReleasePayment($order),
        new ShipOrder($order),       // chain: só roda ship se releasePayment ok
    ],
    new NotifyCustomer($order),
])->dispatch();
```

Chain dentro do batch: jobs sequenciais dentro do grupo paralelo.

## Failed Jobs

Jobs que falham (excedem tries) vão pra tabela `failed_jobs`:

```shell
php artisan queue:failed-table
php artisan migrate
```

```shell
php artisan queue:failed          # Lista
php artisan queue:retry all       # Reenfileira todos
php artisan queue:retry 5         # Reenfileira ID 5
php artisan queue:forget 5        # Remove do failed
php artisan queue:flush           # Limpa tudo
```

### Tratamento no job

```php
public function failed(Throwable $e): void
{
    // Notifica admin, reverte transação, etc.
    $this->order->markAsFailed($e->getMessage());
}

// Retry dinâmico baseado em tempo
public function retryUntil(): DateTime
{
    return now()->addHours(2);
}
```

## Scheduling (sem cron, via Laravel)

```php
// routes/console.php (ou App\Console\Kernel)
use Illuminate\Support\Facades\Schedule;

Schedule::command('report:generate')->dailyAt('03:00');
Schedule::job(new CleanupUploads)->hourly();
Schedule::call(fn () => DB::table('sessions')->where('last_activity', '<', now()->subDay()->timestamp)->delete())->daily();

// Restrições
Schedule::command('backup:run')->weekly()->mondays()->at('02:00')->environments('production');
Schedule::command('emails:send')->weekdays()->between('8:00', '17:00')->everyMinute();
Schedule::command('cache:prune')->hourly()->when(fn () => Cache::get('prune_enabled', false));
Schedule::command('sync:external')->everyThirtyMinutes()->skip(fn () => app()->environment('local'));

// Evitar overlap
Schedule::command('report:generate')->daily()->withoutOverlapping();

// Rodar em apenas um servidor (com cache lock)
Schedule::command('export:daily')->daily()->onOneServer();
```

Cron job único no servidor:

```
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

## Testes de Queue

```php
// Fake — não executa jobs
Queue::fake();
Bus::fake();

// Dispatch
ProcessPayment::dispatch($order->id);

// Assert
Queue::assertPushed(ProcessPayment::class);
Queue::assertPushed(ProcessPayment::class, fn ($job) => $job->orderId === $order->id);
Queue::assertPushedOn('payments', ProcessPayment::class);
Queue::assertCount(1);
Queue::assertNothingPushed();

// Rodar job fakeado (não executa handle)
Bus::assertDispatched(ProcessPayment::class);

// Rodar job real em teste
Queue::assertPushed(ProcessPayment::class, function ($job) {
    $job->handle(app(PaymentService::class));
    return true;
});
```

## Resumo

- Jobs implementam `ShouldQueue` + trait `Dispatchable`
- Atributos PHP (Laravel 13): `#[Tries]`, `#[Timeout]`, `#[Backoff]`, `#[Queue]`, etc.
- `Queue::route()` pra roteamento centralizado de filas
- Job middleware: `RateLimited`, `WithoutOverlapping`, `ThrottlesExceptions`
- Worker: `php artisan queue:work` dev; Supervisor em produção
- `queue:restart` no deploy pra graceful shutdown
- Batches com `then`/`catch`/`finally`/`allowFailures` pra multi-job workflows
- `failed()` no job pra cleanup em falha final
- `retry_after` > `timeout` do job, sempre
- `after_commit => true` pra evitar jobs antes de transação confirmada
- Testes: `Queue::fake()` + `assertPushed`
