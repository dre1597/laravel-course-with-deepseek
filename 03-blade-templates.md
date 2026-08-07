# 03 — Blade Templates

Blade é o engine de template do Laravel. Compila pra PHP puro (cache em `storage/framework/views/`), sem overhead em produção. Extensão `.blade.php`. A `@` identifica diretivas.

## Display e Escaping

```blade
{{ $var }}              {{-- htmlspecialchars — seguro por padrão --}}
{!! $html !!}            {{-- raw output — use com cuidado --}}
{{ $name ?: 'Default' }}
{{ $user?->profile?->bio }}
@{{ var }}               {{-- literal: renderiza "{{ var }}" --}}
```

Blade não escapa `@csrf`, `@method` e diretivas de form — eles geram HTML propositalmente.

## Diretivas de Controle

### Condicionais

```blade
@if ($age >= 18)
    Adult
@elseif ($age >= 13)
    Teen
@else
    Child
@endif

@unless ($user->active)
    Account inactive
@endunless

@isset($records)
    Has records
@endisset

@empty($records)
    No records
@endempty

@auth / @guest              {{-- wrapper pra auth()->check() --}}
@hasSection('sidebar')      {{-- seção foi definida? --}}
@env('local')               {{-- app()->environment() --}}
@production
```

### Switch (novo em versões recentes)

```blade
@switch($role)
    @case('admin')
        Admin panel
        @break
    @case('editor')
        Editor tools
        @break
    @default
        Basic view
@endswitch
```

### Loops

```blade
@for ($i = 0; $i < 10; $i++)
    {{ $i }}
@endfor

@foreach ($users as $user)
    {{ $user->name }}
@endforeach

@forelse ($users as $user)
    {{ $user->name }}
@empty
    No users found
@endforelse

@while (true)
@endwhile
```

### Variável de loop dentro de @foreach

```blade
@foreach ($users as $user)
    {{ $loop->index }}      {{-- 0-based --}}
    {{ $loop->iteration }}   {{-- 1-based --}}
    {{ $loop->remaining }}
    {{ $loop->count }}
    {{ $loop->first }}
    {{ $loop->last }}
    {{ $loop->even }}
    {{ $loop->odd }}
    {{ $loop->depth }}       {{-- nested loops --}}
    {{ $loop->parent }}
@endforeach
```

Continue/break:

```blade
@foreach ($users as $user)
    @continue($user->type === 'spam')
    @break($loop->index > 10)
    {{ $user->name }}
@endforeach
```

## Layouts e Herança

Template base (`resources/views/layouts/app.blade.php`):

```blade
<!DOCTYPE html>
<html>
<head>
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    @include('layouts.header')
    <main>@yield('content')</main>
    @include('layouts.footer')
    @stack('scripts')
</body>
</html>
```

View filha:

```blade
@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <h1>Dashboard</h1>
    <p>Welcome, {{ auth()->user()->name }}</p>
@show
```

`@section('title', 'Dashboard')` é a forma curta. `@parent` injeta o conteúdo da seção pai:

```blade
@section('sidebar')
    @parent
    <p>Extra sidebar content</p>
@endsection
```

### Includes e Stack

```blade
@include('shared.errors', ['errors' => $errors])
@includeIf('view.that.may.not.exist')
@includeWhen($show, 'conditional.view')
@includeFirst(['custom.header', 'default.header'])

@push('scripts')
    <script src="/js/chart.js"></script>
@endpush

@pushOnce('scripts')
    <script>console.log('only once')</script>
@endPushOnce

@prepend('styles')
    <link rel="preconnect" href="https://fonts.bunny.net">
@endprepend
```

## Componentes

### Anonymous (recomendado pra maioria dos casos)

Um arquivo Blade em `resources/views/components/` sem classe associada:

```blade
{{-- resources/views/components/alert.blade.php --}}
@props(['type' => 'info', 'dismissible' => false])

<div {{ $attributes->merge(['class' => "alert alert-{$type}"]) }}>
    {{ $slot }}
    @if ($dismissible)
        <button type="button" class="close">&times;</button>
    @endif
</div>
```

Uso:

```blade
<x-alert type="warning" dismissible class="mb-4">
    Your session expires soon.
</x-alert>
```

`$attributes->merge(['class' => 'base'])` combina classes — se você passar `class="mb-4"`, o resultado é `class="alert alert-warning mb-4"`. O merge funciona só com `class`.

Pra outros atributos, use `{{ $attributes }}` (sem merge) ou `$attributes->get('name')`.

Subpastas viram "dot notation":

```blade
{{-- resources/views/components/forms/input.blade.php --}}
<x-forms.input />

{{-- resources/views/components/navigation/menu.blade.php --}}
<x-navigation.menu />
```

### Props e atributos

```blade
@props([
    'type' => 'text',
    'name',
    'value' => '',
])

<input
    type="{{ $type }}"
    name="{{ $name }}"
    value="{{ old($name, $value) }}"
    {{ $attributes->class(['form-input', 'border-red-500' => $errors->has($name)]) }}
/>
```

`$attributes->class()` é um atalho pra `merge(['class' => ...])`:

```blade
{{ $attributes->class([
    'base-class',
    'active-class' => true,
    'error-class' => $hasError,
]) }}
```

Filtrar atributos:

```blade
{{ $attributes->except(['class', 'id']) }}
{{ $attributes->only(['class', 'style']) }}
```

### Slots nomeados

```blade
{{-- components/modal.blade.php --}}
<div class="modal">
    <div class="modal-header">{{ $title }}</div>
    <div class="modal-body">{{ $slot }}</div>
    <div class="modal-footer">{{ $footer }}</div>
</div>
```

```blade
<x-modal>
    <x-slot:title>Confirm Delete</x-slot:title>
    <x-slot:footer>
        <button>Cancel</button>
        <button>Delete</button>
    </x-slot:footer>

    Are you sure?
</x-modal>
```

Slots com escopo (passam dados do componente pro consumidor):

```blade
{{-- components/table.blade.php --}}
<table>
    @foreach ($rows as $row)
        <tr>{{ $rowContent($row) }}</tr>
    @endforeach
</table>
```

```blade
<x-table :rows="$users">
    <x-slot:rowContent>
        <td>{{ $row->id }}</td>
        <td>{{ $row->name }}</td>
    </x-slot:rowContent>
</x-table>
```

### Class-based Components

Quando precisar de lógica PHP além de formatação:

```shell
php artisan make:component Alert
# app/View/Components/Alert.php + resources/views/components/alert.blade.php
```

```php
namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\Contracts\View\View;

class Alert extends Component
{
    public string $type;
    public bool $dismissible;

    public function __construct(string $type = 'info', bool $dismissible = false)
    {
        $this->type = $type;
        $this->dismissible = $dismissible;
    }

    public function render(): View
    {
        return view('components.alert');
    }

    public function icon(): string
    {
        return match ($this->type) {
            'success' => 'check-circle',
            'warning' => 'exclamation-triangle',
            'error'   => 'x-circle',
            default   => 'info-circle',
        };
    }
}
```

No template, acessa `$type`, `$dismissible` e `$icon` (via método público).

### Dynamic Components

Quando o componente é decidido em runtime:

```blade
<x-dynamic-component :component="$componentName" :type="$type" />
```

### Componentes inline

```shell
php artisan make:component Alert --inline
```

Gera só a classe, com método `render()` retornando markup inline — útil pra componentes pequenos:

```php
public function render(): string
{
    return <<<'blade'
        <div {{ $attributes->merge(['class' => "alert alert-{$type}"]) }}>
            {{ $slot }}
        </div>
    blade;
}
```

### @aware — acesso a dados do pai

Componente filho acessa props do pai sem repetir:

```blade
{{-- components/form/label.blade.php --}}
@aware(['required' => false])

<label {{ $attributes }}>
    {{ $slot }}
    @if ($required) <span class="text-red-500">*</span> @endif
</label>
```

### Componentes em diretórios customizados

Registre no `boot()` de um service provider:

```php
Blade::anonymousComponentPath(resource_path('views/components/panel'), 'panel');
// uso: <x-panel::alert />
```

## Form Helpers

```blade
@csrf                      {{-- <input type="hidden" name="_token"> --}}
@method('PUT')              {{-- <input type="hidden" name="_method" value="PUT"> --}}
@method('DELETE')

<form method="POST" action="/posts">
    @csrf
    @method('PUT')
    <input type="text" name="title" value="{{ old('title', $post->title) }}">
    @error('title') <p class="text-red-500">{{ $message }}</p> @enderror
</form>
```

## @once — injeta conteúdo uma única vez

Useful pra CDN scripts em componentes repetidos:

```blade
@once
    @push('scripts')
        <script src="https://cdn.example.com/lib.js"></script>
    @endpush
@endonce
```

## Compilando Assets (Vite)

```blade
@vite(['resources/css/app.css', 'resources/js/app.js'])
@viteReactRefresh          {{-- HMR pro React --}}
```

Em produção, o Vite gera manifest com hashes nos nomes. `@vite` resolve automaticamente.

## Verificação de View

```php
view()->exists('dashboard');   // bool
View::first(['custom', 'default'], $data);
```

## Resumo

- `{{ }}` escapa, `{!! !!}` é raw
- Layouts: `@extends` + `@yield` + `@section`
- Stacks: `@push`/`@prepend` pra JS/CSS
- Componentes anônimos: 99% dos casos, `@props` + `$attributes->merge()`
- Class-based: quando precisa de lógica PHP no componente
- Slots nomeados: `{{ $title }}` + `<x-slot:title>`
- `@aware`: filho acessa props do pai
- `$attributes->class(['base' => true, 'cond' => $bool])` pra classes condicionais
