# 17 — Mail & Notifications

## Mail

### Mailables

```shell
php artisan make:mail WelcomeMail
php artisan make:mail OrderInvoice --markdown=emails.invoice
```

```php
// app/Mail/WelcomeMail.php
namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WelcomeMail extends Mailable
{
    use Queueable;

    public function __construct(
        public string $userName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Welcome aboard, {$this->userName}!",
            from: 'noreply@example.com',
            replyTo: 'support@example.com',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.welcome',
            with: ['dashboardUrl' => url('/dashboard')],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
```

Template:

```blade
{{-- resources/views/emails/welcome.blade.php --}}
<h1>Welcome, {{ $userName }}!</h1>
<p>Start exploring your <a href="{{ $dashboardUrl }}">dashboard</a>.</p>
```

Envio:

```php
use Illuminate\Support\Facades\Mail;

// Síncrono
Mail::to($user)->send(new WelcomeMail($user->name));

// Queue (automático se o Mailable implementa ShouldQueue)
Mail::to($user)->queue(new WelcomeMail($user->name));

// Queue + delay
Mail::to($user)->later(now()->addMinutes(10), new WelcomeMail($user->name));

// Múltiplos recipients
Mail::to($user)->cc($manager)->bcc($admin)->send(new OrderInvoice($order));
```

### Markdown Mailables

```shell
php artisan make:mail OrderShipped --markdown=mail.orders.shipped
```

```blade
{{-- resources/views/mail/orders/shipped.blade.php --}}
@component('mail::message')
# Order Shipped

Your order **#{{ $order->number }}** has been shipped.

@component('mail::table')
| Item       | Qty | Price  |
|:-----------|:----|-------:|
| {{ $item }} | 1   | $10.00 |
@endcomponent

@component('mail::button', ['url' => $trackingUrl])
Track Your Order
@endcomponent

Thanks,<br>
{{ config('app.name') }}
@endcomponent
```

### Atributos no Mailable (Laravel 13)

```php
use Illuminate\Mail\Attributes\Connection;
use Illuminate\Mail\Attributes\Queue;
use Illuminate\Mail\Attributes\Tries;
use Illuminate\Mail\Attributes\Timeout;

#[Connection('redis')]
#[Queue('mail')]
#[Tries(3)]
#[Timeout(60)]
class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable;
    // ...
}
```

### Mail Config

```env
MAIL_MAILER=smtp              # smtp, ses, mailgun, postmark, resend, mailersend
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=user@example.com
MAIL_PASSWORD=secret
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@example.com
MAIL_FROM_NAME="${APP_NAME}"
```

Dev local: Mailpit (incluso no Laravel Sail, ou standalone com Docker):

```shell
docker run -d -p 1025:1025 -p 8025:8025 axllent/mailpit
```

Config: `MAIL_HOST=localhost`, `MAIL_PORT=1025`. UI em `http://localhost:8025`.

### Envio Condicional

```php
Mail::to($users)->send(new Newsletter($post));
// Só envia se o usuário tem email e não deu unsubscribe
```

## Notifications

Canal de comunicação flexível: email, database, Slack, SMS, push. Um evento → múltiplos canais.

```shell
php artisan make:notification PostPublished
```

```php
// app/Notifications/PostPublished.php
namespace App\Notifications;

use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PostPublished extends Notification
{
    use Queueable;

    public function __construct(
        public Post $post,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("New post: {$this->post->title}")
            ->greeting("Hi {$notifiable->name}!")
            ->line("A new post was published on the blog.")
            ->action('Read Post', url("/posts/{$this->post->slug}"))
            ->line('Thanks for subscribing!');
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'post_id'   => $this->post->id,
            'title'     => $this->post->title,
            'author'    => $this->post->user->name,
        ];
    }
}
```

### Configuração no Model

```php
// User.php
class User extends Authenticatable
{
    use Notifiable;

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }

    // Notificações lidas no banco
    public function notifications(): MorphMany
    {
        return $this->morphMany(DatabaseNotification::class, 'notifiable')->latest();
    }

    public function unreadNotifications(): MorphMany
    {
        return $this->notifications()->whereNull('read_at');
    }
}
```

### Envio

```php
use App\Notifications\PostPublished;

// Usuário único
$user->notify(new PostPublished($post));

// Múltiplos usuários (via Notification facade)
Notification::send($subscribers, new PostPublished($post));

// Delay
$user->notify((new PostPublished($post))->delay(now()->addMinutes(5)));

// Sempre em queue (implementa ShouldQueue na notification)
```

### Database Notifications

```shell
php artisan notifications:table
php artisan migrate
```

Ler/marcar:

```php
auth()->user()->unreadNotifications->count();
auth()->user()->unreadNotifications->markAsRead();
auth()->user()->notifications()->delete();
```

Blade:

```blade
<a href="/notifications">
    Notifications
    @if (auth()->user()->unreadNotifications->count() > 0)
        <span class="badge">{{ auth()->user()->unreadNotifications->count() }}</span>
    @endif
</a>
```

### Atributos na Notification (Laravel 13)

```php
use Illuminate\Notifications\Attributes\Queue;
use Illuminate\Notifications\Attributes\Tries;
use Illuminate\Notifications\Attributes\Backoff;

#[Queue('notifications')]
#[Tries(3)]
#[Backoff([10, 30, 60])]
class PostPublished extends Notification implements ShouldQueue
{
    // ...
}
```

### Canais customizados

```php
// app/Notifications/Channels/SlackChannel.php
class SlackChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $message = $notification->toSlack($notifiable);

        Http::withToken(config('services.slack.bot_token'))
            ->post('https://slack.com/api/chat.postMessage', [
                'channel' => $notifiable->routeNotificationForSlack(),
                'text'    => $message,
            ]);
    }
}
```

```php
// Model
public function routeNotificationForSlack(): string
{
    return '#alerts';
}

// Notification
public function via(object $notifiable): array
{
    return [SlackChannel::class];
}

public function toSlack(object $notifiable): string
{
    return "{$this->post->title} was published!";
}
```

### On-Demand Notifications

Sem usuário persistido — manda notificação pra qualquer email/telefone:

```php
use Illuminate\Notifications\AnonymousNotifiable;

Notification::route('mail', 'john@example.com')
    ->route('slack', '#general')
    ->notify(new PostPublished($post));
```

## Eventos & Listeners + Notifications

Padrão comum: model event dispara, listener envia notificação:

```php
// Event
class PostCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public Post $post) {}
}

// Listener
class SendPostNotification implements ShouldQueue
{
    public function handle(PostCreated $event): void
    {
        $event->post->author->followers->each(
            fn ($follower) => $follower->notify(new PostPublished($event->post))
        );
    }
}
```

Auto-discovery via `EventServiceProvider` ou `#[ListensTo]` attribute.

## Testes

```php
// Mail
Mail::fake();

Mail::to($user)->send(new WelcomeMail($user->name));

Mail::assertSent(WelcomeMail::class);
Mail::assertSent(WelcomeMail::class, fn ($mail) => $mail->hasTo($user->email));
Mail::assertSentCount(1);
Mail::assertNotSent(SpamMail::class);

// Notification
Notification::fake();

$user->notify(new PostPublished($post));

Notification::assertSentTo($user, PostPublished::class);
Notification::assertSentTo($user, PostPublished::class, fn ($n) =>
    $n->post->id === $post->id
);
Notification::assertCount(1);
Notification::assertNothingSent();
```

## Resumo

- Mailables: `Envelope` (subject/from) + `Content` (view/data) + `Attachments`
- Markdown mailables com componentes: `@component('mail::message')`, `table`, `button`, `panel`
- `Mail::to()->queue()` enfileira; implemente `ShouldQueue` no Mailable
- Atributos no Mailable/Notification (Laravel 13): `#[Queue]`, `#[Tries]`, `#[Timeout]`
- Notifications: multi-canal (`mail`, `database`, Slack, SMS, push)
- `$notifiable->notify($notification)` vs `Notification::send([$users], $n)`
- Database notifications com mark-as-read e badge no frontend
- On-demand: `Notification::route('mail', 'x@y.com')->notify(...)`
- Dev: Mailpit captura tudo, UI em `localhost:8025`
- Teste: `Mail::fake()` + `assertSent()`, `Notification::fake()` + `assertSentTo()`
