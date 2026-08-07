# 15 — Frontend com Laravel

Três caminhos oficiais no Laravel 13: **Inertia** (React 19, Vue 3, Svelte), **Livewire 4** e Blade puro com Vite. Starter kits com Fortify auth:

```shell
laravel new app --react      # Inertia 3 + React 19 + TS + Tailwind 4 + shadcn/ui
laravel new app --vue        # Inertia 3 + Vue 3 + TS + Tailwind + shadcn-vue
laravel new app --livewire   # Livewire 4 + Tailwind + Flux UI
```

## Vite — Build Tool

Laravel usa Vite por padrão desde a v10. Config em `vite.config.js`:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,  // HMR + recarrega Blade/Inertia ao editar
        }),
    ],
});
```

Blade directive:

```blade
@vite(['resources/css/app.css', 'resources/js/app.js'])
@viteReactRefresh  {{-- HMR extra pro React --}}
```

Dev (Vite + Artisan serve + Queue worker):

```shell
composer run dev
```

Em produção: `npm run build` → manifest em `public/build/` → `@vite` resolve hashes automaticamente.

## Inertia.js

Inertia conecta backend Laravel a frontend React/Vue/Svelte sem API. Você escreve controllers que retornam `Inertia::render()` e o frontend recebe props como se fosse um SPA, mas com routing server-side.

### Controller

```php
use Inertia\Inertia;

class PostController extends Controller
{
    public function index()
    {
        return Inertia::render('Posts/Index', [
            'posts' => PostResource::collection(Post::with('user')->latest()->paginate(20)),
            'filters' => request()->only(['search', 'category']),
        ]);
    }

    public function show(Post $post)
    {
        return Inertia::render('Posts/Show', [
            'post' => new PostResource($post->load(['user', 'comments.user'])),
        ]);
    }

    // Deferred props — carrega depois da página (skeleton loading)
    public function dashboard()
    {
        return Inertia::render('Dashboard', [
            'stats' => Inertia::defer(fn () => $this->fetchStats()),
            'recent_posts' => Inertia::defer(fn () => Post::latest()->take(5)->get()),
        ]);
    }
}
```

### Vue 3 Page Component

```vue
<script setup lang="ts">
import { Head, Link, useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps<{
    posts: PaginatedCollection<Post>;
    filters: { search?: string; category?: string };
}>();

const form = useForm({
    title: '',
    body: '',
});

function submit() {
    form.post('/posts', {
        onSuccess: () => form.reset(),
    });
}

// Keep scroll position on back navigation
// Handled by Inertia automatically
</script>

<template>
    <AppLayout>
        <Head title="Posts" />

        <form @submit.prevent="submit">
            <input v-model="form.title" type="text" placeholder="Title" />
            <p v-if="form.errors.title" class="text-red-500">{{ form.errors.title }}</p>

            <textarea v-model="form.body" placeholder="Content"></textarea>
            <p v-if="form.errors.body" class="text-red-500">{{ form.errors.body }}</p>

            <button type="submit" :disabled="form.processing">Create Post</button>
        </form>

        <div v-for="post in posts.data" :key="post.id">
            <Link :href="`/posts/${post.id}`" preserve-scroll>
                {{ post.title }}
            </Link>
        </div>
    </AppLayout>
</template>
```

### React 19 Page Component

```tsx
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';

export default function PostsIndex({ posts, filters }: PageProps<{ posts: PaginatedCollection<Post> }>) {
    const { data, setData, post, processing, errors, reset } = useForm({
        title: '',
        body: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        post('/posts', { onSuccess: () => reset() });
    }

    return (
        <AppLayout>
            <Head title="Posts" />

            <form onSubmit={handleSubmit}>
                <input value={data.title} onChange={e => setData('title', e.target.value)} />
                {errors.title && <p className="text-red-500">{errors.title}</p>}

                <textarea value={data.body} onChange={e => setData('body', e.target.value)} />
                {errors.body && <p className="text-red-500">{errors.body}</p>}

                <button type="submit" disabled={processing}>Create Post</button>
            </form>

            {posts.data.map(post => (
                <Link key={post.id} href={`/posts/${post.id}`} preserveScroll>
                    {post.title}
                </Link>
            ))}
        </AppLayout>
    );
}
```

### Rotas Inertia

```php
// routes/web.php — rotas normais, sem API
Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/create', [PostController::class, 'create'])->name('posts.create');
Route::post('/posts', [PostController::class, 'store'])->name('posts.store');
```

Nada de `/api`. Todas são rotas web, respondem com `Inertia::render()`. Middleware `web` (sessão, CSRF) funciona normal. Navegação entre páginas é feita por XHR (SPA behavior), mas cai em rota server-side se acessar direto.

### Shared Data (acessível em qualquer página)

```php
// app/Http/Middleware/HandleInertiaRequests.php
public function share(Request $request): array
{
    return array_merge(parent::share($request), [
        'auth.user' => fn () => $request->user()?->only('id', 'name', 'email'),
        'flash' => [
            'success' => fn () => $request->session()->get('success'),
        ],
        'navigation' => fn () => NavigationService::get(),
    ]);
}
```

No frontend: `usePage().props.auth.user`, `usePage().props.flash.success`.

### Form Helpers (Inertia)

```js
// Vue
const form = useForm({ name: '', email: '' });
form.post('/users');
form.put(`/users/${id}`);
form.patch(`/users/${id}`);
form.delete(`/users/${id}`);
form.reset();
form.clearErrors();
form.setData('name', 'new value');
form.processing;   // bool durante submit
form.wasSuccessful; // bool após submit bem sucedido
form.recentlySuccessful; // bool nos 2s após success

// React
const { data, setData, post, put, delete: destroy, processing, errors } = useForm({ ... });
```

### Deferred Props (Inertia 3)

Carrega dados pesados depois da página renderizar — skeleton/loading:

```php
return Inertia::render('Dashboard', [
    'users' => Inertia::defer(fn () => User::all()),
    'analytics' => Inertia::defer(fn () => $this->fetchAnalytics(), 'dashboard-analytics'),
]);
```

```vue
<script setup>
import { loadDeferredProps } from '@inertiajs/vue3';
// No teste: loadDeferredProps(app)
</script>
<template>
    <Skeleton v-if="!$props.users" />
    <UserList v-else :users="$props.users" />
</template>
```

### Prefetching (Inertia 3)

```blade
<Link href="/posts/1" prefetch>Post #1</Link>
```

Carrega a página como background quando o link entra no viewport ou hover. Cache configurável.

### SSR (opcional)

```shell
npm run build:ssr
```

Pra SEO e first paint mais rápido com Inertia. O Laravel serve o HTML pré-renderizado.

## Livewire 4

Componentes Blade com reatividade full-stack. Zero JavaScript. Ações do usuário → AJAX → servidor processa → re-renderiza o componente.

```shell
php artisan make:livewire CreatePost
# app/Livewire/CreatePost.php + resources/views/livewire/create-post.blade.php
```

```php
// app/Livewire/CreatePost.php
namespace App\Livewire;

use Livewire\Component;
use App\Models\Post;

class CreatePost extends Component
{
    public string $title = '';
    public string $body = '';

    public function rules(): array
    {
        return [
            'title' => ['required', 'min:3', 'max:255'],
            'body'  => ['required', 'min:10'],
        ];
    }

    public function save()
    {
        $this->validate();

        Post::create([
            'title' => $this->only('title')['title'],
            'body'  => $this->only('body')['body'],
            'user_id' => auth()->id(),
        ]);

        $this->reset(['title', 'body']);
        $this->dispatch('post-created');
    }

    public function render()
    {
        return view('livewire.create-post');
    }
}
```

```blade
{{-- resources/views/livewire/create-post.blade.php --}}
<div>
    <form wire:submit="save">
        <input type="text" wire:model="title" placeholder="Title">
        @error('title') <p class="text-red-500">{{ $message }}</p> @enderror

        <textarea wire:model="body" placeholder="Content"></textarea>
        @error('body') <p class="text-red-500">{{ $message }}</p> @enderror

        <button type="submit" wire:loading.attr="disabled">
            <span wire:loading.remove>Create Post</span>
            <span wire:loading>Saving...</span>
        </button>
    </form>
</div>
```

Uso em página Blade:

```blade
@extends('layouts.app')
@section('content')
    <livewire:create-post />
    <livewire:post-list lazy />  {{-- lazy: carrega só quando visível no viewport --}}
@endsection
```

### Principais diretivas Livewire

```blade
wire:model="prop"         {{-- two-way binding --}}
wire:model.live="prop"     {{-- atualiza a cada keystroke --}}
wire:model.blur="prop"     {{-- atualiza no blur --}}
wire:model.debounce.300ms="prop"
wire:submit="method"       {{-- submit de formulário --}}
wire:click="method"
wire:keydown.enter="method"
wire:poll.5s              {{-- recarrega componente a cada 5s --}}
wire:loading              {{-- mostra enquanto request está em andamento --}}
wire:loading.remove       {{-- esconde enquanto carrega --}}
wire:offline              {{-- mostra quando offline --}}
wire:confirm="Are you sure?"
```

### Eventos

```php
// Disparar evento
$this->dispatch('post-created');
$this->dispatch('notify', type: 'success', message: 'Post saved!');
$this->dispatch('post-updated', postId: $this->post->id);

// Ouvir evento
#[On('post-created')]
public function refreshList() { ... }

#[On('notify')]
public function showNotification(string $type, string $message) { ... }
```

### Actions / Propriedades computadas

```php
// Propriedade computada — cache automático, recalcula quando deps mudam
#[Computed]
public function totalPrice(): float
{
    return $this->quantity * $this->unitPrice;
}

// Model binding pra rota
class ShowPost extends Component
{
    public Post $post;

    public function mount(Post $post): void
    {
        $this->post = $post;
    }
}
```

## Escolhendo a Stack

| Cenário | Sugestão |
|---------|----------|
| SPAs ricas, time JS forte | Inertia + React ou Vue |
| Backend-first, time que prefere PHP | Livewire 4 |
| Landing pages, emails, PDFs | Blade puro |
| SEO crítico em SPA | Inertia com SSR |
| Realtime collab, dashboards com WebSocket | Livewire + Laravel Reverb |

## Alternativas e Pacotes

- **Filament**: admin panel full-stack baseado em Livewire, CRUD automático com tabelas, filtros, actions
- **TallStack UI**: componentes Blade + Livewire prontos (modal, dropdown, table, etc.)
- **Laravel Breeze**: views de auth leves (Blade, Vue ou React)
- **Laravel Jetstream**: Breeze + teams, 2FA, API tokens, session management

## Vite Config Avançado

```js
// vite.config.js
export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            ssr: 'resources/js/ssr.js',  // Inertia SSR
            refresh: true,
        }),
        react(),                           // @vitejs/plugin-react
        // ou vue()                         // @vitejs/plugin-vue
    ],
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
    ssr: {
        noExternal: ['@inertiajs/server'],  // SSR: não externaliza
    },
});
```

## Resumo

- Inertia = backend routing + frontend SPA sem API REST; `Inertia::render('Page', props)` no controller
- `useForm()` em Vue/React escapa errors automaticamente da sessão
- Deferred props (Inertia 3) pra dados pesados com skeleton loading
- Livewire 4 = reatividade em PHP; `wire:model`, `wire:submit`, `#[On]`, `#[Computed]`
- Ambos usam Vite com `@vite()` directive
- CSRF, sessão e auth funcionam normal — o backend é PHP puro
- `composer run dev` sobe Vite + Artisan + Queue worker juntos
- SSR opcional no Inertia pra SEO com `npm run build:ssr`
