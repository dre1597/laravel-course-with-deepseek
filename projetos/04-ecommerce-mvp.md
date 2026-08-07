# Projeto 04 — E-commerce MVP

**Conceitos aplicados:** Auth, carrinho, pedidos, relationships complexas, policies, cache

## Objetivo

Construir um MVP de e-commerce: catálogo de produtos, carrinho, checkout, pedidos. Autenticação obrigatória pra comprar.

## Funcionalidades

- Catálogo de produtos com categorias e busca
- Carrinho de compras (sessão pra visitantes, DB pra logados)
- Checkout (endereço + resumo do pedido)
- Lista de pedidos do usuário
- Admin: gerenciar produtos e ver pedidos

## Schema

```
users: id, name, email, password, is_admin, created_at, updated_at
categories: id, name, slug
products: id, category_id (FK), name, slug, description, price (decimal), stock (int), image (nullable), is_active, created_at, updated_at
carts: id, user_id (nullable FK), session_id (nullable), created_at, updated_at
cart_items: id, cart_id (FK), product_id (FK), quantity, created_at, updated_at
orders: id, user_id (FK), total (decimal), status (pending/paid/shipped/delivered/cancelled), address_line1, address_city, address_zip, created_at, updated_at
order_items: id, order_id (FK), product_id (FK), product_name (snapshot), price (snapshot), quantity, created_at
```

## Rotas

```
GET  /                          → ProductController@index   (catálogo)
GET  /products/{slug}           → ProductController@show
GET  /search?q=...              → ProductController@search
POST /cart/add                  → CartController@add
GET  /cart                      → CartController@show
PATCH /cart/items/{item}        → CartController@update
DELETE /cart/items/{item}       → CartController@remove
GET  /checkout                  → OrderController@create
POST /orders                    → OrderController@store
GET  /orders                    → OrderController@index
GET  /orders/{order}            → OrderController@show

// Admin
GET  /admin/products            → Admin\ProductController@index
POST /admin/products            → Admin\ProductController@store
PUT  /admin/products/{product}  → Admin\ProductController@update
DELETE /admin/products/{product} → Admin\ProductController@destroy
GET  /admin/orders              → Admin\OrderController@index
PATCH /admin/orders/{order}/status → Admin\OrderController@updateStatus
```

## Passo a passo

### Passo 1 — Models + Migrations + Factories

```shell
php artisan make:model Product -mf
php artisan make:model Cart -m
php artisan make:model CartItem -m
php artisan make:model Order -m
php artisan make:model OrderItem -m
```

Defina relações:
- `Product` → `Category` (belongsTo), `CartItem` (hasMany)
- `Cart` → `CartItem` (hasMany), `User` (belongsTo nullable)
- `Order` → `User` (belongsTo), `OrderItem` (hasMany)
- `OrderItem` → `Product` (belongsTo), `Order` (belongsTo)

`OrderItem` armazena snapshot de `product_name` e `price` (valor no momento da compra, não FK live).

### Passo 2 — Catálogo (TDD)

Teste: `GET /` lista produtos ativos. Implemente `ProductController@index` com `Product::where('is_active', true)->with('category')->paginate(20)`.

Cacheie com `Cache::remember('products:page:'.$page, 600, fn () => ...)`. Invalide quando produto é atualizado.

Teste busca: `GET /search?q=termo` → filtra por nome com `LIKE '%termo%'`.

### Passo 3 — Carrinho

**Carrinho como Service:** extraia lógica do controller pra `App\Services\CartService`.

```php
class CartService
{
    public function getCart(): Cart
    {
        if (auth()->check()) {
            return Cart::firstOrCreate(['user_id' => auth()->id()]);
        }
        return Cart::firstOrCreate(['session_id' => session()->getId()]);
    }

    public function add(Product $product, int $quantity = 1): CartItem
    {
        $cart = $this->getCart();
        $item = $cart->items()->where('product_id', $product->id)->first();

        if ($item) {
            $item->increment('quantity', $quantity);
        } else {
            $item = $cart->items()->create(['product_id' => $product->id, 'quantity' => $quantity]);
        }

        return $item;
    }

    public function mergeOnLogin(): void { /* transfere carrinho de sessão pra user */ }
}
```

Teste: adiciona produto, verifica `CartItem` criado. Adiciona mesmo produto de novo, verifica quantity incrementado.

**Merge no login:** listener em `Login` event → `CartService::mergeOnLogin()`.

### Passo 4 — Checkout + Pedido

Teste: carrinho com itens → `POST /orders` com endereço → `assertDatabaseHas('orders', [...])` + `assertDatabaseHas('order_items', [...]count: 3)`.

Regras de negócio:
- Verificar `stock` antes de criar pedido (não pode comprar mais que o estoque)
- Decrementar `stock` após pedido criado
- Transação: `DB::transaction()` envolve tudo
- Limpar carrinho após pedido

```php
DB::transaction(function () use ($user, $address) {
    $cart = app(CartService::class)->getCart();

    if ($cart->items->isEmpty()) throw new \Exception('Cart is empty');

    $order = Order::create([...]);

    foreach ($cart->items as $item) {
        $product = $item->product->lockForUpdate()->find($item->product_id);

        if ($product->stock < $item->quantity) {
            throw new \Exception("Insufficient stock for {$product->name}");
        }

        $product->decrement('stock', $item->quantity);

        $order->items()->create([
            'product_id'   => $product->id,
            'product_name' => $product->name,
            'price'        => $product->price,
            'quantity'     => $item->quantity,
        ]);
    }

    $order->update(['total' => $order->items->sum(fn ($i) => $i->price * $i->quantity)]);

    $cart->items()->delete();
});
```

### Passo 5 — Policies + Admin

**OrderPolicy:** `view` (owner), `updateStatus` (admin)

**ProductPolicy:** `create/update/delete` (admin), `viewAny/view` (todos)

Admin middleware + gate: `#[Middleware('auth', 'can:admin')]` no `Admin\ProductController`.

### Passo 6 — Cache do catálogo

Cacheie `GET /` (página inicial com produtos) por 10min. Invalide quando:
- Produto é criado/atualizado/deletado (model events)
- Estoque muda (listener no `OrderCreated`)

### Passo 7 — Testes de integração

- Carrinho adiciona/remove/atualiza
- Checkout cria pedido e itens
- Checkout falha se estoque insuficiente
- Admin pode criar/editar/deletar produtos
- Usuário comum não pode acessar `/admin`
- Carrinho mergeia ao fazer login
- Cache invalida quando produto muda

## Critérios de aceite

- [ ] Estoque validado no checkout com lock pessimista
- [ ] Carrinho persiste entre requests (sessão ou user)
- [ ] Carrinho mergeia no login
- [ ] OrderItem tem snapshot de nome e preço
- [ ] Admin protegido por gate
- [ ] Cache do catálogo invalidação seletiva
- [ ] Transação garante atomicidade do checkout
- [ ] Testes: 15+ cenários cobrindo fluxos principais
