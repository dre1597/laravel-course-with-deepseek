# 14 — File Storage & Uploads

Laravel abstrai filesystem via Flysystem. Mesmo código pra local, S3, SFTP, R2, Spaces.

## Configuração

```php
// config/filesystems.php
'disks' => [
    'local' => [
        'driver' => 'local',
        'root'   => storage_path('app'),
        'throw'  => true,
    ],

    'public' => [
        'driver'     => 'local',
        'root'       => storage_path('app/public'),
        'url'        => env('APP_URL') . '/storage',
        'visibility' => 'public',
        'throw'      => true,
    ],

    's3' => [
        'driver'                  => 's3',
        'key'                     => env('AWS_ACCESS_KEY_ID'),
        'secret'                  => env('AWS_SECRET_ACCESS_KEY'),
        'region'                  => env('AWS_DEFAULT_REGION'),
        'bucket'                  => env('AWS_BUCKET'),
        'url'                     => env('AWS_URL'),
        'endpoint'                => env('AWS_ENDPOINT'),   // R2, Spaces, MinIO
        'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        'throw'                   => true,
    ],

    'sftp' => [
        'driver' => 'sftp',
        'host'   => env('SFTP_HOST'),
        'port'   => env('SFTP_PORT', 22),
        'username' => env('SFTP_USERNAME'),
        'password' => env('SFTP_PASSWORD'),
        'root'   => '/home/user/uploads',
        'throw'  => true,
    ],
],
```

`'throw' => true` faz operações lançarem exceção em falha em vez de retornar `false`.

### S3-compatible (MinIO, R2, Spaces)

```env
AWS_ACCESS_KEY_ID=minioadmin
AWS_SECRET_ACCESS_KEY=minioadmin
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=my-bucket
AWS_ENDPOINT=http://localhost:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
```

Pra R2: `endpoint = https://<account>.r2.cloudflarestorage.com`, `use_path_style_endpoint = true`.

## Storage Facade

```php
use Illuminate\Support\Facades\Storage;

// Disco padrão (config/filesystems.php → 'default')
Storage::put('avatars/1.jpg', $contents);
Storage::putFile('avatars', $request->file('avatar'));           // nome único automático
Storage::putFileAs('avatars', $request->file('avatar'), 'custom.jpg');

// Disco específico
Storage::disk('s3')->put('backups/db.sql', $dump);

// Verificar existência
Storage::exists('file.jpg');
Storage::disk('s3')->exists('file.jpg');
Storage::missing('file.jpg');

// Ler
$contents = Storage::get('file.txt');
$url = Storage::url('avatars/1.jpg');                            // URL pública
$url = Storage::disk('s3')->temporaryUrl('report.pdf', now()->addMinutes(30));

// Download forçado
return Storage::download('invoices/001.pdf');
return Storage::download('invoices/001.pdf', 'invoice-001.pdf');  // nome custom

// Metadados
Storage::size('file.jpg');
Storage::lastModified('file.jpg');
Storage::mimeType('file.jpg');

// Copiar / Mover
Storage::copy('old/file.jpg', 'new/file.jpg');
Storage::move('old/file.jpg', 'new/file.jpg');

// Deletar
Storage::delete('file.jpg');
Storage::delete(['file1.jpg', 'file2.jpg']);

// Diretórios
Storage::makeDirectory('exports');
Storage::deleteDirectory('temp');
Storage::files('avatars');                   // arquivos no diretório
Storage::allFiles('avatars');               // recursivo
Storage::directories('uploads');            // só diretórios
Storage::allDirectories('uploads');         // recursivo
```

## Upload de Arquivos

### Validação

```php
$request->validate([
    'avatar' => [
        'required',
        'image',
        'mimes:jpg,png,webp',
        'max:5120',                              // 5MB
        'dimensions:min_width=200,min_height=200,max_width=4000,max_height=4000',
    ],
    'documents.*' => [
        'required',
        'file',
        'mimetypes:application/pdf,text/plain',
        'max:10240',                             // 10MB
    ],
]);
```

### Armazenamento

```php
// Controller — single file
public function updateAvatar(Request $request)
{
    $request->validate(['avatar' => ['required', 'image', 'max:2048']]);

    // Deleta avatar antigo
    if ($request->user()->avatar_path) {
        Storage::disk('public')->delete($request->user()->avatar_path);
    }

    $path = $request->file('avatar')->store('avatars', 'public');

    $request->user()->update(['avatar_path' => $path]);

    return back()->with('success', 'Avatar updated.');
}

// Múltiplos
public function uploadDocuments(Request $request)
{
    $paths = [];

    foreach ($request->file('documents') as $file) {
        $paths[] = $file->store('documents/' . $request->user()->id, 'private');
    }

    $request->user()->documents()->createMany(
        array_map(fn ($path) => ['path' => $path, 'original_name' => $file->getClientOriginalName()], $paths)
    );
}

// Upload direto pro S3 sem passar pelo servidor (Laravel 13)
['url' => $uploadUrl, 'headers' => $headers] = Storage::disk('s3')
    ->temporaryUploadUrl('uploads/photo.jpg', now()->addMinutes(5));

return response()->json(['upload_url' => $uploadUrl, 'headers' => $headers]);
```

### UploadedFile API

```php
$file = $request->file('avatar');

$file->getClientOriginalName();  // 'profile_pic.png'
$file->getClientMimeType();      // 'image/png'
$file->getMimeType();            // detectado pelo servidor (mais confiável)
$file->getSize();                // bytes
$file->getClientOriginalExtension();
$file->guessExtension();         // baseado no MIME (mais confiável)
$file->extension();              // = guessExtension()
$file->isValid();                // upload sem erro
$file->store('path', 'disk');
$file->storeAs('path', 'name.ext', 'disk');
$file->storePublicly('path', 'disk');
$file->storePubliclyAs('path', 'name.ext', 'disk');
```

### Nomes de arquivo seguros

```php
// NUNCA use getClientOriginalName() direto — path traversal, caracteres bizarros
$safeName = Str::uuid() . '.' . $file->guessExtension();
$path = $file->storeAs('avatars', $safeName, 'public');

// Ou deixe o Laravel gerar (putFile / store sem As)
$path = $request->file('avatar')->store('avatars', 'public');
// Gera hash único: avatars/AbC123DeF456.jpg
```

## Disco Público (storage link)

```shell
php artisan storage:link
# public/storage → storage/app/public
```

URL pública: `Storage::disk('public')->url('avatars/1.jpg')` → `http://localhost/storage/avatars/1.jpg`

Em produção com S3: configure `AWS_URL` ou use CloudFront.

## Arquivos Privados (served via controller)

```php
Route::get('/files/{path}', fn (string $path) =>
    Storage::disk('private')->download($path)
)->middleware(['auth', 'can:download,file'])->where('path', '.*');
```

Pra inline display (imagem, PDF no browser):

```php
return Storage::disk('private')->response($path);
```

## Streaming

`putFile` e `store` já fazem streaming (não carregam o arquivo inteiro em memória):

```php
// Streaming manual — processar em chunks
$inputStream = Storage::disk('s3')->readStream('large-file.csv');
$outputStream = Storage::disk('local')->writeStream('processed.csv');

while (! feof($inputStream)) {
    $line = fgetcsv($inputStream);
    // processa
    fputcsv($outputStream, $line);
}

fclose($inputStream);
fclose($outputStream);
```

## Custom Filesystem (ex: Google Cloud Storage)

```shell
composer require league/flysystem-google-cloud-storage
```

```php
// AppServiceProvider::boot()
Storage::extend('gcs', fn ($app, $config) => {
    $client = new Google\Cloud\Storage\StorageClient([
        'projectId' => $config['project_id'],
        'keyFilePath' => $config['key_file'],
    ]);

    $adapter = new League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter(
        $client->bucket($config['bucket'])
    );

    return new FilesystemAdapter(
        new Filesystem($adapter, $config),
        $adapter,
        $config
    );
});
```

```php
// config/filesystems.php
'gcs' => [
    'driver'    => 'gcs',
    'project_id' => env('GCS_PROJECT_ID'),
    'key_file' => env('GCS_KEY_FILE'),
    'bucket'   => env('GCS_BUCKET'),
],
```

## S3 Temporary URLs

```php
// Download temporário (assinado)
$url = Storage::disk('s3')->temporaryUrl(
    'private/report.pdf',
    now()->addMinutes(30),
    ['ResponseContentDisposition' => 'attachment; filename=report.pdf']
);

// Upload direto do cliente (Laravel 13)
['url' => $uploadUrl, 'headers' => $headers] = Storage::disk('s3')->temporaryUploadUrl(
    'uploads/photo.jpg',
    now()->addMinutes(5)
);

// No frontend:
// fetch(uploadUrl, { method: 'PUT', body: file, headers })
```

## File Visibility

```php
Storage::setVisibility('file.jpg', 'public');
Storage::setVisibility('file.jpg', 'private');

$visibility = Storage::getVisibility('file.jpg');
```

S3: `public` = ACL `public-read`, `private` = ACL `private`. Local: `public` = permissões 0644, `private` = 0600.

## Testes

```php
// Fake — não escreve de verdade
Storage::fake('public');
Storage::fake('s3');

$file = UploadedFile::fake()->image('avatar.jpg', 400, 400);
$request->file('avatar')->store('avatars', 'public');

Storage::disk('public')->assertExists('avatars/' . $file->hashName());
Storage::disk('public')->assertMissing('old-file.jpg');

// Criar arquivo fake
Storage::fake('public');
Storage::disk('public')->put('existing.txt', 'content');
```

## Resumo

- `store()` / `putFile()` pra upload — nomes únicos automáticos, streaming out of the box
- Sempre valide tipo, tamanho e dimensões antes de armazenar
- `guessExtension()` sobre `getClientOriginalExtension()` pra tipo real
- Nunca use nome original do arquivo sem sanitização — prefira UUID
- `storage:link` pra disco público local; S3 URL ou CloudFront pra produção
- Arquivos privados → controller com auth + `download()` / `response()`
- `temporaryUrl()` pra acesso S3 por tempo limitado
- `temporaryUploadUrl()` (Laravel 13) pra upload direto cliente → S3
- `Storage::fake()` nos testes — rápido e isolado
- `'throw' => true` em todos os disks pra exceptions em vez de bools
