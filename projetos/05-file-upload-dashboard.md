# Projeto 05 — File Upload Dashboard

**Conceitos aplicados:** Upload, storage, queue, jobs, eventos, S3/MinIO

## Objetivo

Dashboard de upload de arquivos com processamento assíncrono. Usuário faz upload, o sistema processa em background (thumbnail, metadados, antivírus simulado) e notifica quando concluído.

## Funcionalidades

- Upload via drag-and-drop (Dropzone ou vanilla JS)
- Barra de progresso real (upload progress)
- Lista de arquivos com status (pending, processing, completed, failed)
- Thumbnail generation pra imagens
- Download / delete de arquivos
- Compartilhar com link temporário assinado (S3/MinIO)
- Retry em caso de falha no processamento

## Schema

```
users: id, ...
files: id, user_id (FK), original_name, stored_path, mime_type, size, status (pending/processing/completed/failed), error_message (nullable), created_at, updated_at
```

## Passo a passo

### Passo 1 — Setup Storage

```shell
php artisan make:model File -m
composer require league/flysystem-aws-s3-v3
```

Configure disco `s3` apontando pra MinIO em Docker:

```yaml
# docker-compose.yml
services:
  minio:
    image: minio/minio
    environment:
      MINIO_ROOT_USER: minioadmin
      MINIO_ROOT_PASSWORD: minioadmin
    command: server /data --console-address ":9001"
    ports: ['9000:9000', '9001:9001']
```

```env
AWS_ACCESS_KEY_ID=minioadmin
AWS_SECRET_ACCESS_KEY=minioadmin
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=uploads
AWS_ENDPOINT=http://localhost:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
```

### Passo 2 — Upload (TDD)

```php
it('uploads a file', function () {
    Storage::fake('s3');
    $file = UploadedFile::fake()->image('photo.jpg', 800, 600);

    actingAs(User::factory()->create())
        ->post('/files', ['file' => $file])
        ->assertCreated()
        ->assertJsonPath('data.original_name', 'photo.jpg');

    Storage::disk('s3')->assertExists('files/' . $file->hashName());
});

it('rejects non-image files')
    ->defer(fn () => UploadedFile::fake()->create('malware.exe', 1024))
    ->actingAs(User::factory()->create())
    ->post('/files', ['file' => fn () => UploadedFile::fake()->create('malware.exe', 1024)])
    ->assertUnprocessable();

it('rejects files over 10MB')
    ->actingAs(User::factory()->create())
    ->post('/files', ['file' => UploadedFile::fake()->create('huge.zip', 11000)])
    ->assertUnprocessable();
```

Validação no `StoreFileRequest`: `mimes:jpg,png,webp,pdf,docx`, `max:10240`.

### Passo 3 — Processamento Assíncrono

```shell
php artisan make:job ProcessFile
```

```php
class ProcessFile implements ShouldQueue
{
    public function __construct(public File $file) {}

    public function handle(): void
    {
        $this->file->update(['status' => 'processing']);

        // Simula "antivírus" (sleep ou análise real)
        sleep(rand(1, 3));

        // Gera thumbnail se for imagem
        if (str_starts_with($this->file->mime_type, 'image/')) {
            $this->generateThumbnail();
        }

        $this->file->update(['status' => 'completed']);

        event(new FileProcessed($this->file));
    }
}
```

Dispatch no controller após upload:

```php
$file = $request->user()->files()->create([...]);
ProcessFile::dispatch($file)->onQueue('processing');
```

### Passo 4 — Thumbnails

Instale Intervention Image:

```shell
composer require intervention/image-laravel
```

```php
private function generateThumbnail(): void
{
    $contents = Storage::disk('s3')->get($this->file->stored_path);
    $image = ImageManager::imagick()->read($contents);

    $thumb = $image->scale(width: 200);

    Storage::disk('s3')->put(
        'thumbs/' . $this->file->id . '.webp',
        $thumb->toWebp(80)->toFilePointer(),
        'public'
    );
}
```

### Passo 5 — Status em tempo real

Use Laravel Echo + Reverb (ou polling simples) pra atualizar status na dashboard sem refresh.

**Polling (mais simples):**

```js
// Frontend: faz GET /files/{id}/status a cada 2s enquanto status não for completed/failed
setInterval(async () => {
    const res = await fetch(`/files/${fileId}/status`);
    const data = await res.json();
    if (data.status === 'completed' || data.status === 'failed') {
        clearInterval(interval);
        location.reload();
    }
}, 2000);
```

### Passo 6 — Download assinado

```php
// Gera URL temporária S3 (válida por 15min)
$url = Storage::disk('s3')->temporaryUrl($file->stored_path, now()->addMinutes(15));
```

Permita compartilhar gerando link assinado com TTL configurável (1h, 24h, 7d).

### Passo 7 — Retry de falhas

Se `ProcessFile` falhar (exceção), o job vai automaticamente pra `failed_jobs`. Crie comando `files:retry-failed` que reenfileira arquivos com status `failed`.

Adicione botão "Retry" na dashboard que dispara `ProcessFile::dispatch($file)`.

## Critérios de aceite

- [ ] Upload com validação de tipo e tamanho (FormRequest)
- [ ] Processamento assíncrono com Job + Queue
- [ ] Thumbnails gerados pra imagens
- [ ] Status do arquivo atualizado em tempo real (polling ou Echo)
- [ ] Download via S3 temporary URL
- [ ] Compartilhamento com TTL selecionável
- [ ] Retry de arquivos com falha
- [ ] Testes: upload, validação, job dispatched, status transition, download URL
