# Exercícios — Blade Templates

### Fácil

**E03.1 — Layout base**
Crie `layouts/app.blade.php` com HTML5, slot `title`, `@yield('content')`, `@stack('scripts')`. View `home` estende e preenche blocos.

**E03.2 — Componente Alert**
Crie componente anônimo `components/alert.blade.php` com `@props(['type' => 'info'])`. Classe condicional por type (`alert-info`, `alert-success`, `alert-error`). Use com types diferentes.

**E03.3 — Loop com @forelse**
Liste posts com `@forelse`. `@empty` exibe "No posts yet". Use `$loop->first`/`$loop->last` com badge visual.

### Médio

**E03.4 — Form component reutilizável**
Crie `components/form/input.blade.php` com `<label>` + `<input>` com `$attributes->merge(['class' => 'form-input'])`. Exiba `@error` abaixo quando houver. Use em formulário de criação.

**E03.5 — Table component com slots**
Crie `components/table.blade.php` com `$headers` (array) e `$rows` (collection). Slots nomeados `$header` e `$row` — `$row` recebe cada item individualmente.

### Difícil

**E03.6 — Card stack com @aware**
3 componentes: `card` (wrapper), `card.header`, `card.body`. `card.header` usa `@aware(['collapsible' => false])` pra mostrar toggle de collapse se o pai tiver `collapsible: true`.
