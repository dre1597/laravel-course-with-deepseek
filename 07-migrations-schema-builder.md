# 07 — Migrations & Schema Builder

Migrations são controle de versão pro banco. Geradas com Artisan, rodam em ordem de timestamp.

## Gerando e Rodando

```shell
php artisan make:migration create_posts_table
php artisan make:migration add_published_at_to_posts_table --table=posts
php artisan make:migration create_comments_table --create=comments

php artisan migrate                    # Roda pendentes
php artisan migrate:fresh              # Drop all + migrate (dev)
php artisan migrate:refresh            # Rollback + migrate
php artisan migrate:reset              # Rollback tudo
php artisan migrate:rollback           # Último batch
php artisan migrate:rollback --step=3  # Últimos 3 batches
php artisan migrate:status             # Status de cada migration
```

## Estrutura de uma Migration

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
```

## Column Types

```php
$table->id();                         // bigint auto-increment PK
$table->ulid();                       // ULID PK
$table->uuid();                       // UUID PK
$table->foreignId('user_id');        // bigint unsigned
$table->foreignUlid('user_id');
$table->foreignUuid('user_id');

// Strings
$table->string('name');               // VARCHAR(255)
$table->string('email')->unique();
$table->string('name', 100);          // VARCHAR(100)
$table->text('body');
$table->mediumText('description');
$table->longText('content');
$table->char('code', 10);

// Números
$table->integer('votes');
$table->unsignedInteger('count');
$table->unsignedBigInteger('views');
$table->bigInteger('total');
$table->float('amount', 8, 2);        // 8 dígitos, 2 decimais
$table->decimal('price', 10, 2);
$table->double('rate', 15, 8);
$table->boolean('is_active');
$table->tinyInteger('status');

// Data/Hora
$table->date('birth_date');
$table->dateTime('processed_at');
$table->dateTimeTz('processed_at');           // com timezone
$table->timestamp('published_at')->nullable();
$table->timestampTz('published_at')->nullable();
$table->timestamps();                         // created_at + updated_at
$table->timestampsTz();
$table->softDeletes();                        // deleted_at
$table->softDeletesTz();
$table->year('graduation_year');

// JSON
$table->json('metadata');
$table->jsonb('preferences');

// Outros
$table->enum('status', ['draft', 'published', 'archived']);
$table->set('flavors', ['strawberry', 'vanilla']);
$table->binary('data');
$table->geometry('coordinates');
$table->geography('location');
$table->uuid('identifier')->unique();
$table->ulid('identifier')->unique();
$table->vector('embedding', 1536);            // pgvector
```

## Column Modifiers

```php
$table->string('email')->unique();
$table->string('slug')->unique('posts_slug_unique');
$table->integer('votes')->default(0);
$table->string('name')->nullable();
$table->text('comment')->nullable($value = true);
$table->string('email')->after('name');       // posiciona coluna
$table->string('token')->first();             // primeira coluna
$table->integer('status')->unsigned();
$table->string('email')->index();
$table->string('hash')->charset('utf8mb4');
$table->string('hash')->collation('utf8mb4_unicode_ci');
$table->boolean('is_admin')->default(false);
$table->integer('quantity')->autoIncrement(); // só funciona em colunas de chave
$table->string('key')->comment('API key hash');
$table->timestamp('created_at')->useCurrent();
$table->timestamp('created_at')->useCurrentOnUpdate();

// Generated columns (MySQL 5.7+, PostgreSQL 12+)
$table->string('full_name')->virtualAs('CONCAT(first_name, " ", last_name)');
$table->integer('total')->storedAs('price * quantity');
```

## Indexes

```php
$table->primary('id');
$table->primary(['first', 'last']);             // Composite
$table->unique('email');
$table->unique('slug', 'posts_slug_unique');
$table->unique(['user_id', 'post_id']);
$table->index('status');
$table->index(['status', 'created_at']);         // Composite
$table->fullText('body');                        // MySQL/PostgreSQL fulltext
$table->fullText(['title', 'body']);

// Criar depois da definição de colunas:
$table->primary('id');
$table->foreignId('user_id');

// Nomear explicitamente
$table->index('status', 'posts_status_index');

// Com algoritmo específico (MySQL)
$table->fullText('body')->algorithm('ngram');

// Laravel 13: índices para pgvector
$table->vector('embedding', 1536);
$table->index('embedding')->algorithm('ivfflat', 'vector_l2_ops');
```

## Foreign Keys

```php
// Forma concisa (Laravel 13 recomendada)
$table->foreignId('user_id')->constrained()->cascadeOnDelete();
$table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
$table->foreignUuid('user_id')->constrained()->cascadeOnDelete();

// Explícita
$table->foreign('user_id')->references('id')->on('users');

// Ações na FK
$table->foreignId('user_id')->constrained()->cascadeOnDelete();     // ON DELETE CASCADE
$table->foreignId('user_id')->constrained()->cascadeOnUpdate();
$table->foreignId('user_id')->constrained()->nullOnDelete();         // SET NULL
$table->foreignId('user_id')->constrained()->restrictOnDelete();     // RESTRICT
$table->foreignId('user_id')->constrained()->noActionOnDelete();     // NO ACTION
$table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();

// Tabela customizada na FK
$table->foreignId('author_id')->constrained('users');

// Polymorphic FK
$table->morphs('commentable');                  // commentable_id + commentable_type + index
$table->nullableMorphs('commentable');          // nullable
$table->uuidMorphs('commentable_uuid');         // UUID variant
$table->nullableUuidMorphs('taggable_uuid');
```

## Modificando Tabelas

```php
// Adicionar coluna
Schema::table('posts', function (Blueprint $table) {
    $table->after('title', fn () => $table->text('excerpt')->nullable());
    $table->string('status')->default('draft');
});

// Modificar coluna (requer doctrine/dbal)
Schema::table('posts', function (Blueprint $table) {
    $table->string('title', 500)->change();
    $table->renameColumn('title', 'headline');
    $table->dropColumn('legacy_field');
    $table->dropColumn(['field_a', 'field_b']);
    $table->dropIndex('posts_status_index');
    $table->dropUnique('posts_slug_unique');
    $table->dropForeign(['user_id']);
    $table->dropFullText('posts_body_fulltext');
});

// Renomear tabela
Schema::rename('posts', 'articles');

// Somente se coluna/index existe
if (Schema::hasColumn('posts', 'views')) { }
if (Schema::hasTable('posts')) { }
if (Schema::hasIndex('posts', 'posts_status_index')) { }
```

## PostgreSQL-specific

```php
// Laravel 13: suporte a pgvector
$table->vector('embedding', 1536);
$table->index('embedding')->algorithm('ivfflat', 'vector_l2_ops');
$table->index('embedding')->algorithm('hnsw', 'vector_cosine_ops');

// Postgres pooler support (PgBouncer, RDS Proxy, Neon)
// Em config/database.php:
'pgsql' => [
    'driver' => 'pgsql',
    'pooled' => true,          // Laravel 13: ativa emulated prepares
    // ...
]
// Schema usando conexão direta:
Schema::connection('pgsql::direct')->create('big_table', fn ($table) => { ... });
```

## Migration Squashing

Quando você acumula centenas de migrations, pode "achatar" num schema dump:

```shell
php artisan schema:dump           # database/schema/mysql-schema.sql
php artisan schema:dump --prune   # dump + deleta migrations antigas
```

Novas migrations continuam rodando normalmente em cima do dump.

## Fresh with Seed

```shell
php artisan migrate:fresh --seed
php artisan migrate:refresh --seed --seeder=TestDataSeeder

# Em produção: nunca use fresh/refresh! Só migrate.
php artisan migrate --force     # Sem confirmação (CI/CD)
```

## Transações em Migrations

Laravel já embrulha cada migration em transação. Se um statement específico der problema, desabilite:

```php
public bool $withinTransaction = false;
```

## Queries Raw em Migrations

```php
DB::statement("ALTER TABLE posts ADD COLUMN search_vector TSVECTOR");
DB::statement("CREATE INDEX posts_search_idx ON posts USING GIN(search_vector)");
```

Mas prefira os métodos do Schema Builder quando existirem — são portáveis entre DB engines.

## Nomenclatura e Boas Práticas

- Use `ulid()` ou `uuid()` pra PKs públicas — evite vazar IDs sequenciais
- `foreignId()->constrained()` sempre — nunca FK sem constraint
- Sempre defina `down()` — em produção você quer rollback confiável
- Junte migrations pequenas antes de deployar pra prod com `schema:dump`
- Nunca use `migrate:fresh` em produção
- Coloque `nullable()` em colunas que podem ser adicionadas em tabela com dados existentes
- Colunas com `enum()` são difíceis de alterar — prefira `string()` + validação no código ou tabela de referência
