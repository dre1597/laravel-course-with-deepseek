# Projeto 06 — Real-time Chat

**Conceitos aplicados:** Broadcasting, WebSockets (Reverb), events, presence channels

## Objetivo

Chat em tempo real com salas, mensagens e typing indicators usando Laravel Reverb (WebSocket server nativo).

## Funcionalidades

- Autenticação (login/registro)
- Lista de salas de chat
- Criar sala (pública ou privada)
- Enviar mensagens em tempo real
- Indicador "digitando..."
- Usuários online na sala (presence channel)
- Histórico de mensagens (persistido, scroll infinito)
- Notificações quando mencionado (@username)

## Schema

```
users: id, name, email, password, ...
rooms: id, name, is_private, created_by (FK), created_at
room_user: room_id, user_id (pivot)
messages: id, room_id (FK), user_id (FK), body, created_at, updated_at
```

## Rotas

```
GET  /chat                        → ChatController@index (lista salas)
POST /rooms                       → RoomController@store
GET  /rooms/{room}                → RoomController@show  (chat interface)
GET  /api/rooms/{room}/messages   → MessageController@index (API, paginado)
POST /api/rooms/{room}/messages   → MessageController@store (API)
POST /api/rooms/{room}/typing     → broadcast typing event
```

## Setup Reverb

```shell
php artisan install:broadcasting
php artisan reverb:install
```

```env
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=app-id
REVERB_APP_KEY=app-key
REVERB_APP_SECRET=app-secret
```

```shell
php artisan reverb:start
```

Frontend:

```shell
npm install laravel-echo pusher-js
```

```js
// resources/js/echo.js
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: import.meta.env.VITE_REVERB_PORT || 8080,
    forceTLS: false,
    enabledTransports: ['ws'],
});
```

## Passo a passo

### Passo 1 — Models + API de mensagens

Teste: `POST /api/rooms/{room}/messages` com `body` → 201, retorna mensagem com user.

Implemente `MessageController@store`:

```php
public function store(Room $room, Request $request): MessageResource
{
    $message = $room->messages()->create([
        'user_id' => $request->user()->id,
        'body'    => $request->validate(['body' => 'required|string|max:1000'])['body'],
    ]);

    broadcast(new MessageSent($message))->toOthers();

    return new MessageResource($message);
}
```

### Passo 2 — Event + Broadcasting

```shell
php artisan make:event MessageSent
```

```php
class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastOn(): Channel
    {
        return new Channel('room.' . $this->message->room_id);
    }

    public function broadcastWith(): array
    {
        return [
            'id'      => $this->message->id,
            'body'    => $this->message->body,
            'user'    => ['id' => $this->message->user->id, 'name' => $this->message->user->name],
            'sent_at' => $this->message->created_at->diffForHumans(),
        ];
    }
}
```

### Passo 3 — Frontend (Inertia + Vue)

```vue
<script setup>
import { ref, onMounted, nextTick } from 'vue';
import axios from 'axios';

const props = defineProps({ room: Object, messages: Object });
const body = ref('');
const messages = ref(props.messages.data);

function send() {
    axios.post(`/api/rooms/${props.room.id}/messages`, { body: body.value })
        .then(res => {
            messages.value.push(res.data.data);
            body.value = '';
            scrollToBottom();
        });
}

onMounted(() => {
    Echo.channel(`room.${props.room.id}`)
        .listen('MessageSent', (e) => {
            messages.value.push(e);
            scrollToBottom();
        })
        .listenForWhisper('typing', (e) => {
            typing.value = e.name;
            setTimeout(() => typing.value = null, 2000);
        });
});

function onKeydown() {
    Echo.channel(`room.${props.room.id}`).whisper('typing', {
        name: props.auth.user.name
    });
}
</script>
```

### Passo 4 — Typing Indicator

Use `whisper()` (client events via Reverb). Não passa pelo servidor — o cliente envia direto pros outros clientes no channel.

### Passo 5 — Presence Channel (usuários online)

```php
// routes/channels.php
Broadcast::channel('room.{roomId}', function (User $user, int $roomId) {
    return $user->rooms->contains($roomId);
});
```

```js
Echo.join(`room.presence.${roomId}`)
    .here((users) => { online.value = users; })
    .joining((user) => { online.value.push(user); })
    .leaving((user) => { online.value = online.value.filter(u => u.id !== user.id); });
```

### Passo 6 — Scroll infinito no histórico

Endpoint `GET /api/rooms/{room}/messages?before_id=123` retorna mensagens anteriores ao ID informado. No frontend, detecta scroll no topo e carrega mais.

### Passo 7 — @mentions

Regex `@(\w+)` no body da mensagem. Se o username existe na sala, notifica:

```php
preg_match_all('/@(\w+)/', $message->body, $matches);
$mentionedUsers = User::whereIn('name', $matches[1])
    ->whereHas('rooms', fn ($q) => $q->where('room_id', $room->id))
    ->get();

Notification::send($mentionedUsers, new YouWereMentioned($message));
```

## Critérios de aceite

- [ ] Mensagens aparecem em tempo real sem refresh
- [ ] Typing indicator funciona entre usuários diferentes
- [ ] Presence channel mostra usuários online
- [ ] Histórico carrega com scroll infinito
- [ ] @mention envia notificação database
- [ ] Salas privadas: só membros podem entrar
- [ ] Reverb roda como processo separado
- [ ] Testes: `Event::fake()` pra testar broadcast dispatch
