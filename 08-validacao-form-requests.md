# 08 — Validação & Form Requests

## Validação no Controller

```php
public function store(Request $request): RedirectResponse
{
    $validated = $request->validate([
        'title' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'unique:users'],
        'body'  => ['required'],
        'tags'  => ['nullable', 'array'],
        'tags.*' => ['string', 'max:50'],
    ]);

    Post::create($validated);
    return redirect()->route('posts.index');
}
```

Se falhar, redireciona de volta com `$errors` na sessão e input antigo (`old()`). Se for API (`Accept: application/json` ou rota em `api.php`), retorna 422 JSON.

### Regras como string vs array

```php
// String (pipe-delimited) — ok pra regras simples
'email' => 'required|email|unique:users',

// Array — obrigatório pra regras com objetos/closures
'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
```

Prefira array — consistente e lida com qualquer regra sem mudar sintaxe.

### Validated + safe

```php
$validated = $request->validated();   // Apenas campos com regras
$validated = $request->safe()->all(); // igual mas semanticamente claro
$validated = $request->safe()->only(['title', 'body']);
$validated = $request->safe()->except(['tags']);
```

### Bail rule — para na primeira falha por campo

```php
'title' => ['bail', 'required', 'string', 'min:3', 'max:255'],
```

### Stop on first failure (qualquer campo)

```php
$request->validate([...], stopOnFirstFailure: true);
```

## Available Validation Rules

### Presença / Ausência

```php
'name' => 'required'
'email' => 'required_if:type,premium'
'discount' => 'required_unless:type,free'
'phone' => 'required_with:address,city'
'phone' => 'required_with_all:address,city,state'
'phone' => 'required_without:email'
'phone' => 'required_without_all:email,username'
'bio' => 'nullable'
'deleted_at' => 'present'          // deve existir no input, mas pode ser null
'missing' => 'prohibited'          // não pode existir no input
'missing' => 'prohibited_if:type,free'
'missing' => 'prohibits:email'     // se este campo está presente, email não pode estar
```

### Tipo / Formato

```php
'name' => 'string'
'age' => 'integer'
'price' => 'numeric'
'price' => 'decimal:0,2'           // 0 a 2 casas decimais
'active' => 'boolean'
'id' => 'ulid'
'id' => 'uuid'
'data' => 'array'
'data' => 'json'
'file' => 'file'
'avatar' => 'image'
'email' => 'email:rfc,dns,spoof'
'url' => 'url:http,https'
'date' => 'date'
'start_date' => 'date_format:Y-m-d'
'birthday' => 'date_equals:2000-01-01'
'username' => 'alpha_dash'
'username' => 'alpha_num'
'password' => 'current_password:web'  // verifica contra hash do user autenticado
```

### Tamanho / Range

```php
'title' => 'min:3'
'title' => 'max:255'
'age' => 'between:18,120'             // inclusive
'tags' => 'size:5'                    // string:5 chars, array:5 itens
'title' => 'string|min:3|max:255'     // forçar tipo+range
'title' => 'max:255'                  // string ou number — use string|max pra ser explícito
```

### Unicidade

```php
'email' => 'unique:users'
'email' => 'unique:users,email_address'       // coluna customizada
'email' => 'unique:users,email_address,1'     // ignora ID 1 (proprio registro)

// Via Rule object — mais flexível
'email' => Rule::unique('users')->ignore($user->id),
'email' => Rule::unique('users')->ignore($user->email, 'email'),
'email' => Rule::unique('users')->where(fn ($q) => $q->where('tenant_id', tenant()->id)),
'email' => Rule::unique('users')->whereNull('deleted_at'),

// Exists — verifica que valor existe em outra tabela
'category_id' => 'exists:categories,id'
'category_id' => Rule::exists('categories')->where('active', true),
```

### Confirmação e Comparação

```php
'password' => 'confirmed'            // espera password_confirmation no input
'end_date' => 'after:start_date'
'start_date' => 'before:end_date'
'published_at' => 'after_or_equal:today'
'deleted_at' => 'before:tomorrow'
'amount' => 'gte:0'                  // greater than or equal
'tax' => 'lte:100'
'volume' => 'gt:0'                    // strictly greater
'depth' => 'lt:200'
'email' => 'same:confirm_email'       // ===
'name' => 'different:username'        // !==
'state' => 'in:SP,RJ,MG'             // whitelist
'type' => 'not_in:spam,trash'        // blacklist
```

### Regex & String

```php
'username' => 'regex:/^[a-zA-Z0-9_]+$/'
'username' => 'not_regex:/admin/i'
'phone' => 'starts_with:+55'
'url' => 'ends_with:.com,.org'
```

### Senhas

```php
// password rule object
'password' => ['required', Password::min(8)->letters()->mixedCase()->numbers()->symbols()->uncompromised()],

Password::min(12)                    // mínimo
Password::letters()                  // pelo menos 1 letra
Password::mixedCase()                // maiúscula + minúscula
Password::numbers()                  // pelo menos 1 número
Password::symbols()                  // pelo menos 1 símbolo
Password::uncompromised()            // checa haveibeenpwned.com
Password::defaults()                 // usa defaults de config/validation.php
```

### Arquivos (detalhes no módulo 14)

```php
'avatar' => 'image|max:2048'                  // imagem, max 2MB
'avatar' => 'mimes:jpg,png,webp|max:5120'
'document' => 'mimetypes:application/pdf'
'avatar' => 'dimensions:min_width=100,min_height=100,max_width=4000'
```

### Arrays

```php
'tags' => 'array'
'tags.*' => 'string|distinct'              // distinct: sem valores duplicados
'metadata' => 'array:key,value'             // chaves como string separada por vírgula
'prices' => 'array|min:1|max:10'
'prices.*' => 'numeric|min:0'

// Validação de campo array com keys específicas
'users.*.id' => 'required|integer|exists:users,id'
'users.*.roles' => 'array'
'users.*.roles.*' => 'exists:roles,id'
```

### Outras

```php
'terms' => 'accepted'                 // yes, on, 1, true
'email' => 'declined'                 // no, off, 0, false (ex: 'declined_if:marketing,true')
'g-recaptcha-response' => 'captcha'
'enum_field' => Rule::enum(Status::class),
'mac_address' => 'mac_address',
'ip_address' => 'ip',
'ipv6' => 'ipv6',
```

## Custom Error Messages

```php
$request->validate([
    'title' => 'required|max:255',
], [
    'title.required' => 'O título é obrigatório.',
    'title.max'      => 'O título não pode ter mais que :max caracteres.',
]);

// Placeholders disponíveis: :attribute, :value, :min, :max, :size, :other, :date
```

### Atributos customizados

```php
$request->validate([...], [...], [
    'email' => 'endereço de email',
    'password_confirmation' => 'confirmação de senha',
]);
```

## Form Requests

Gerar:

```shell
php artisan make:request StorePostRequest
php artisan make:request StorePostRequest --model=Post
```

Classe:

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Ou $this->user()->can('create', Post::class);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255', Rule::unique('posts')],
            'slug'  => ['required', 'string', 'max:255', Rule::unique('posts')],
            'body'  => ['required', 'string'],
            'tags'  => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Post precisa de título.',
            'slug.unique'    => 'Esse slug já foi usado.',
        ];
    }

    public function attributes(): array
    {
        return [
            'body' => 'conteúdo do post',
        ];
    }
}
```

Uso no controller — a validação roda antes do método:

```php
public function store(StorePostRequest $request): RedirectResponse
{
    Post::create($request->validated());
    return redirect()->route('posts.index');
}
```

Se `authorize()` retornar `false`, retorna 403 (ou redireciona em rotas web).

### Atributos no Form Request (Laravel 13)

```php
use Illuminate\Validation\Attributes\RedirectTo;
use Illuminate\Validation\Attributes\StopOnFirstFailure;

#[RedirectTo('/posts/create')]
#[StopOnFirstFailure]
class StorePostRequest extends FormRequest
{
    // ...
}
```

### Preparar dados antes da validação

```php
protected function prepareForValidation(): void
{
    $this->merge([
        'slug' => Str::slug($this->title),
    ]);
}
```

### Dados após validação passada

```php
protected function passedValidation(): void
{
    $this->replace([
        ...$this->validated(),
        'slug' => Str::slug($this->title) . '-' . Str::random(6),
    ]);
}
```

### Validação condicional por método HTTP

```php
public function rules(): array
{
    return [
        'title' => ['required', 'max:255'],
        'slug'  => ['required', 'max:255', Rule::unique('posts')->ignore($this->post)],
        'body'  => [$this->isMethod('POST') ? 'required' : 'nullable', 'string'],
    ];
}
```

## Custom Validation Rules

```shell
php artisan make:rule IsValidDomain
```

```php
// app/Rules/IsValidDomain.php
namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IsValidDomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9\-]{1,61}[a-zA-Z0-9]\.[a-zA-Z]{2,}$/', $value)) {
            $fail("The {$attribute} is not a valid domain.");
        }
    }
}
```

Uso:

```php
'domain' => ['required', 'string', new IsValidDomain],
```

### Rule com parâmetros

```php
class MinWords implements ValidationRule
{
    public function __construct(private int $min = 5) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (str_word_count($value) < $this->min) {
            $fail("The {$attribute} must contain at least {$this->min} words.");
        }
    }
}

// Uso:
'body' => ['required', new MinWords(10)],
```

### Rule com acesso a outros dados

```php
class NotInPeriod implements DataAwareRule
{
    protected array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;
        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value > ($this->data['end_date'] ?? null)) {
            $fail("The {$attribute} must be before end_date.");
        }
    }
}
```

## Closure Rules

Pra regras pontuais, sem classe dedicada:

```php
'username' => [
    'required',
    'string',
    'max:30',
    fn (string $attribute, mixed $value, Closure $fail) => match (true) {
        preg_match('/^admin/i', $value) => $fail('Username cannot start with "admin".'),
        ! preg_match('/^[a-z][a-z0-9_]+$/i', $value) => $fail('Invalid username format.'),
        default => null,
    },
],
```

## Validator Manual

Quando precisa validar fora de request HTTP:

```php
use Illuminate\Support\Facades\Validator;

$validator = Validator::make($data, [
    'email' => 'required|email',
    'score' => 'required|integer|min:0|max:100',
]);

if ($validator->fails()) {
    $errors = $validator->errors();
    // $errors->all(), $errors->first('email'), $errors->get('email')
}

// Validar e obter dados validados
$validated = $validator->validated();

// Adicionar erro após validação
$validator->after(function ($validator) {
    if ($this->somethingElseIsInvalid()) {
        $validator->errors()->add('field', 'Something is wrong.');
    }
});
```

## Precognitive Validation

Envia validação em tempo real antes do submit:

```php
// Controller
class RegistrationController extends Controller
{
    public function store(RegistrationRequest $request): JsonResponse
    {
        $this->ensureIsPrecognitive($request);

        $user = User::create($request->validated());
        return response()->json($user, 201);
    }
}
```

```js
// Frontend (Inertia)
import { useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
});

form.validate('email'); // valida campo por campo no blur
```

## Resumo

- Validação básica no controller com `$request->validate()`; pra lógica complexa, Form Request
- `$request->safe()` só expõe campos validados — não `$request->all()`
- `#[StopOnFirstFailure]` e `#[RedirectTo]` em Form Requests (Laravel 13)
- `Rule::unique()->ignore($id)` pra updates; `Rule::exists()` com `where` adicional
- `prepareForValidation()` pra manipular input antes da validação
- Custom rules com `make:rule` + `ValidationRule` interface; DataAwareRule pra acessar outros campos
- `Password::defaults()` configurado em `config/validation.php` pra consistência em toda a app
- Precognitive validation pra UX em tempo real com Inertia
