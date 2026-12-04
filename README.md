# punyakesempatan — Buka Jalan

Monorepo Buka Jalan (Blueprint v1.1, `docs/architecture/BLUEPRINT_BUKA_JALAN_V1.1.md`).
Punya Kesempatan Sama = gagasan payung; **Buka Jalan = satu-satunya produk**.

Status: **E01 Foundation**. Ini masih rancangan TARGET dan belum punya fitur produksi. Label demo tetap tampil sampai program resmi dikonfirmasi.

| Path | Isi |
|---|---|
| `apps/backend` | Laravel 13 API (modular monolith, `app/Modules/*`) + admin Inertia (E07) |
| `apps/web` | Next.js 16 — portal publik, Digital Passport, BFF |
| `packages/design-tokens` | Token CSS P1 (`@bukajalan/design-tokens`) |
| `docs/adr` | ADR-001…009 · `docs/TBD.md` keputusan terbuka §20 |

## Menjalankan lokal (Laragon / MySQL 8)

```bash
# backend
cd apps/backend
cp .env.example .env && php artisan key:generate
mysql -uroot -e "CREATE DATABASE bukajalan; CREATE DATABASE bukajalan_test;"
php artisan migrate --seed
vendor/bin/pest            # test memakai MySQL bukajalan_test (bukan SQLite)
php artisan serve          # http://127.0.0.1:8000

# web (dari root repo)
pnpm install
cp apps/web/.env.example apps/web/.env.local
pnpm web:dev               # http://localhost:3000
```

## Pemeriksaan sebelum PR
```bash
pnpm web:lint && pnpm web:typecheck && pnpm web:build
(cd apps/backend && vendor/bin/pint --test && vendor/bin/pest)
pnpm guardrails            # tidak boleh ada ERROR
```
