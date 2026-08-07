# Projeto 07 — Notification Microservice

**Conceitos aplicados:** Queue, API Gateway, HTTP entre serviços, correlation ID, retry

## Objetivo

Construir dois serviços Laravel que se comunicam: um **Main Service** (app principal) e um **Notification Service** (envia emails/SMS/Slack). O Main Service despacha notificações via HTTP ou Redis pub/sub. Implementação isolada — não compartilham banco.

## Arquitetura

```
┌──────────────┐       HTTP/JSON        ┌────────────────────┐
│ Main Service │ ──────────────────────→ │ Notification Service│
│   (port 8000)│                         │    (port 8001)      │
└──────┬───────┘                         └─────────┬──────────┘
       │                                           │
       │  POST /api/notify                          │  Email (Mailpit)
       │  {channel, recipient, template, data}      │  SMS (log)
       │                                           │  Slack (webhook)
       │                                           │
       ▼                                           ▼
┌──────────────┐                         ┌────────────────────┐
│   MySQL      │                         │   SQLite            │
│  (main_db)   │                         │  (notifications_db)  │
└──────────────┘                         └────────────────────┘
```

## Funcionalidades

**Main Service:**
- Endpoint webhook simulado que dispara notificação (ex: `POST /users` → welcome email)
- `NotificationClient` service que chama Notification Service via HTTP
- Fila pra retry quando Notification Service está offline
- Health check que verifica dependência

**Notification Service:**
- `POST /api/notify` — recebe payload e enfileira
- Suporte a canais: email (Mailpit), slack (webhook), sms (log)
- Template rendering (Blade/Markdown)
- Status tracking: `notifications` table com status (pending/sent/failed)
- Rate limiting por API key

## Schema (Notification Service)

```
notifications: id, channel (email/slack/sms), recipient, template, data (json), status (pending/sent/failed), error (nullable), sent_at (nullable), created_at, updated_at
```

## Passo a passo

### Passo 1 — Criar os dois projetos

```shell
laravel new main-service
cd main-service && php artisan install:api
cd ..

laravel new notification-service
cd notification-service && php artisan install:api
```

### Passo 2 — Notification Service: endpoint

```php
// routes/api.php — Notification Service
Route::post('/notify', [NotificationController::class, 'send']);
```

```php
class NotificationController extends Controller
{
    public function send(StoreNotificationRequest $request): JsonResponse
    {
        $notification = Notification::create($request->validated());

        DispatchNotification::dispatch($notification);

        return response()->json(['id' => $notification->id, 'status' => 'pending'], 202);
    }
}
```

Validação:

```php
class StoreNotificationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'channel'   => ['required', Rule::in(['email', 'slack', 'sms'])],
            'recipient' => ['required', 'string'],
            'template'  => ['required', 'string'],
            'data'      => ['required', 'array'],
        ];
    }
}
```

### Passo 3 — Notification Service: Dispatch Job

```php
class DispatchNotification implements ShouldQueue
{
    public function __construct(public Notification $notification) {}

    public function handle(): void
    {
        $result = match ($this->notification->channel) {
            'email' => $this->sendEmail(),
            'slack' => $this->sendSlack(),
            'sms'   => $this->sendSms(),
        };

        $this->notification->update([
            'status' => $result ? 'sent' : 'failed',
            'sent_at' => $result ? now() : null,
        ]);
    }

    private function sendEmail(): bool
    {
        Mail::to($this->notification->recipient)
            ->send(new TemplatedNotification(
                $this->notification->template,
                $this->notification->data
            ));
        return true;
    }
}
```

### Passo 4 — Main Service: NotificationClient

```php
// app/Services/NotificationClient.php
class NotificationClient
{
    public function __construct(private string $baseUrl, private string $apiKey) {}

    public function notify(string $channel, string $recipient, string $template, array $data): array
    {
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'X-Correlation-ID' => (string) Str::uuid(),
            'Accept' => 'application/json',
        ])
        ->timeout(5)
        ->retry(3, 200)
        ->post("{$this->baseUrl}/api/notify", [
            'channel'   => $channel,
            'recipient' => $recipient,
            'template'  => $template,
            'data'      => $data,
        ]);

        if ($response->failed()) {
            throw new NotificationFailedException($response->body());
        }

        return $response->json();
    }
}
```

Registre no `AppServiceProvider`:

```php
$this->app->singleton(NotificationClient::class, fn () => new NotificationClient(
    config('services.notification.url'),
    config('services.notification.api_key'),
));
```

### Passo 5 — Job com Retry (Main Service)

Se Notification Service falhar, reenfileire com backoff:

```php
class SendNotification implements ShouldQueue
{
    #[Tries(5)]
    #[Backoff([10, 30, 60, 120, 300])]

    public function __construct(
        public string $channel,
        public string $recipient,
        public string $template,
        public array $data,
    ) {}

    public function handle(NotificationClient $client): void
    {
        $client->notify(...);
    }

    public function failed(Throwable $e): void
    {
        Log::error('Notification permanently failed', [
            'channel'   => $this->channel,
            'recipient' => $this->recipient,
            'error'     => $e->getMessage(),
        ]);
    }
}
```

### Passo 6 — Health Check (Main Service)

```php
Route::get('/health', function (NotificationClient $client) {
    $checks = [
        'database' => DB::connection()->getPdo() ? 'ok' : 'fail',
        'notification_service' => 'fail',
    ];

    try {
        $client->ping();  // precisa implementar GET /api/health no Notification Service
        $checks['notification_service'] = 'ok';
    } catch (\Throwable) {}

    $status = in_array('fail', $checks) ? 503 : 200;
    return response()->json(['status' => $status === 200 ? 'ok' : 'degraded', 'checks' => $checks], $status);
});
```

### Passo 7 — Testes

```php
// Main Service — mocka Notification Service
it('dispatches notification when user registers', function () {
    Http::fake([
        'notification-service/*' => Http::response(['id' => 1, 'status' => 'pending'], 202),
    ]);

    $this->postJson('/api/users', ['name' => 'Test', 'email' => 'test@test.com'])
         ->assertCreated();

    Http::assertSent(fn ($req) =>
        $req->url() === 'http://notification-service/api/notify'
        && $req['channel'] === 'email'
        && $req['template'] === 'welcome'
    );
});

// Notification Service — testa endpoint real
it('accepts notification and returns 202', function () {
    Queue::fake();

    $this->withToken(config('services.api_key'))
         ->postJson('/api/notify', [
             'channel' => 'email',
             'recipient' => 'test@test.com',
             'template' => 'welcome',
             'data' => ['name' => 'Test'],
         ])
         ->assertAccepted();

    Queue::assertPushed(DispatchNotification::class);
});
```

## Critérios de aceite

- [ ] Dois projetos Laravel independentes rodando em portas diferentes
- [ ] Notification Service usa banco próprio (SQLite)
- [ ] Main Service → Notification Service via HTTP com retry + backoff
- [ ] Correlation ID propagado entre serviços
- [ ] Notification Service rate limited por API key
- [ ] Health check no Main Service detecta quando Notification Service caiu
- [ ] Jobs com `failed()` handler logam falhas permanentes
- [ ] Testes isolam cada serviço com `Http::fake()` e `Queue::fake()`
- [ ] Notification Service suporta canais: email (Mailpit), slack (webhook mock), sms (log)
