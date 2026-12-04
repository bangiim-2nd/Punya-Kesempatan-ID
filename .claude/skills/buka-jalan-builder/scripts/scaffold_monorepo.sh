#!/usr/bin/env bash
# Scaffold monorepo Buka Jalan sesuai Blueprint v1.1 §17.
# Pemakaian: bash scaffold_monorepo.sh <target-dir>
# Tidak menjalankan composer/npm — hanya struktur, docs, ADR, dan aset acuan.
set -euo pipefail

TARGET="${1:-punyakesempatan}"
SKILL_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ -e "$TARGET" ] && [ -n "$(ls -A "$TARGET" 2>/dev/null)" ]; then
  echo "Folder $TARGET sudah ada dan tidak kosong. Hanya menambahkan yang belum ada."
fi

mods=(Identity Catalog Registration Participation Passport Mission Opportunity ActionPlan FollowUp Reporting Notification)

mkdir -p "$TARGET"/{apps/web,apps/backend/{resources/js,routes,database/migrations,tests/Feature,app/Modules},packages/{design-tokens,api-contracts},docs/{architecture,adr,openapi,runbooks},prototypes,infra,.github/workflows}
for m in "${mods[@]}"; do
  mkdir -p "$TARGET/apps/backend/app/Modules/$m"/{Actions,Models,Policies,Events,Listeners,Http}
  touch "$TARGET/apps/backend/app/Modules/$m/.gitkeep"
done

cp -n "$SKILL_DIR/assets/design-tokens.css" "$TARGET/packages/design-tokens/tokens.css" 2>/dev/null || true
cp -n "$SKILL_DIR/assets/openapi-v1.yaml" "$TARGET/docs/openapi/openapi-v1.yaml" 2>/dev/null || true
cp -n "$SKILL_DIR/assets/schema.sql" "$TARGET/docs/architecture/schema-reference.sql" 2>/dev/null || true
cp -n "$SKILL_DIR/references/blueprint-v1.1.md" "$TARGET/docs/architecture/BLUEPRINT_BUKA_JALAN_V1.1.md" 2>/dev/null || true

adr() { # adr <num> <slug> <title> <decision> <status>
  local f="$TARGET/docs/adr/ADR-$1-$2.md"
  [ -e "$f" ] && return
  cat > "$f" <<EOF
# ADR-$1: $3

- Status: $5
- Tanggal: $(date +%Y-%m-%d)
- Sumber: Blueprint Buka Jalan v1.1 §20

## Keputusan
$4

## Konsekuensi
_Isi saat direview._

## Pertanyaan terbuka
_Isi bila ada TBD terkait._
EOF
}
adr 001 domain-hierarchy "Domain dan hierarki produk" "punyakesempatan.id; Punya Kesempatan Sama = payung; Buka Jalan = satu-satunya produk. Landing di / dan /buka-jalan redirect 301 ke / (usulan)." "Accepted (domain) / Proposed (routing)"
adr 002 modular-monolith "Modular monolith + Next.js" "Laravel API modular monolith; Next.js untuk portal+paspor+BFF; admin Laravel React/Inertia." "Proposed"
adr 003 session-bff "Session BFF, tanpa token di browser" "Cookie opaque HttpOnly/Secure/SameSite=Lax di BFF. Login email-link vs password: TBD." "Proposed — TBD login"
adr 004 passport-per-registration "Paspor per registrasi" "Satu paspor per registrasi; tanpa leaderboard; stempel terpisah dari VOP." "Proposed"
adr 005 atomic-quota "Kuota atomik setelah verifikasi" "Pending tidak memesan kuota; konfirmasi dengan row lock lab; waitlist & perubahan lab perlu persetujuan." "Proposed"
adr 006 stamp-rules "Aturan stempel" "Connect divalidasi fasilitator; Start independen; perubahan jalur menyimpan riwayat." "Proposed"
adr 007 integrations "Integrasi manual dulu" "Zoom link manual oleh admin; referral resmi; tanpa asumsi Zoom/WhatsApp API." "Proposed"
adr 008 political-isolation "Isolasi dari sistem politik" "Data layanan terisolasi dari sistem/CRM politik; tanpa SSO lintas organisasi pada MVP." "Accepted"

[ -e "$TARGET/README.md" ] || cat > "$TARGET/README.md" <<'EOF'
# punyakesempatan — Buka Jalan

Monorepo Buka Jalan (Blueprint v1.1). Lihat `docs/architecture/BLUEPRINT_BUKA_JALAN_V1.1.md`.

## Langkah berikut
1. `cd apps/backend && composer create-project laravel/laravel .` (PHP 8.4, MySQL 8)
2. `cd apps/web && npx create-next-app@latest . --ts --tailwind --app`
3. Tulis migration dari `docs/architecture/schema-reference.sql`
4. Taruh prototipe P1/P2 di `prototypes/`
5. Jalankan guardrail: `python3 ~/.claude/skills/buka-jalan-builder/scripts/check_guardrails.py .`

Status: rancangan TARGET — belum ada fitur produksi. Label demo tetap sampai program resmi dikonfirmasi.
EOF

[ -e "$TARGET/docs/TBD.md" ] || cat > "$TARGET/docs/TBD.md" <<'EOF'
# Keputusan TBD sebelum go-live (Blueprint §20)
- [ ] Identitas resmi penyelenggara / pengendali data
- [ ] DNS & hosting
- [ ] Logo / aset final
- [ ] Mekanisme login (email-link vs password)
- [ ] Kapasitas per lab
- [ ] Kriteria peserta & kebijakan usia (<18 / wali)
- [ ] Kebijakan biaya & pembatalan
- [ ] Fasilitator & mitra
- [ ] Zoom link
- [ ] Retensi data
- [ ] Definisi milestone VOP
- [ ] Approval publish
- [ ] Tim & anggaran development
EOF

[ -e "$TARGET/.gitignore" ] || printf '.env\n.env.*\n!.env.example\nnode_modules/\nvendor/\n.next/\nstorage/*.key\n' > "$TARGET/.gitignore"

echo "Selesai: struktur Buka Jalan dibuat di $TARGET"
