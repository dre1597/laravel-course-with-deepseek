# Exercícios — File Storage & Uploads

### Fácil

**E14.1 — Upload simples**
`POST /upload`: valida tipo (jpeg/png/webp, max 2MB), armazena em `public/uploads/` com UUID, retorna URL pública.

**E14.2 — Private files**
Armazene em disco `local`. Rota protegida por auth serve via `Storage::download()`.

### Médio

**E14.3 — S3 com MinIO**
Configure disco S3 → MinIO (Docker). Upload com `temporaryUploadUrl()` (Laravel 13) pra frontend direto. Teste com `Storage::fake('s3')`.

**E14.4 — Avatar system**
Upload com crop (min 200x200). 3 tamanhos: thumbnail 50x50, medium 200x200, original. Use Intervention Image.

### Difícil

**E14.5 — File processor com queue**
Upload → `temp/`. Job `ProcessUpload`: valida → thumbnail → move pra `processed/`. Notifica usuário (email). Scheduler limpa `temp/` diariamente.
