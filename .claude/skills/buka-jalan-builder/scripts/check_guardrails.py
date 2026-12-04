#!/usr/bin/env python3
"""Pemindai guardrail Buka Jalan (Blueprint v1.1).

Mencari pola yang melanggar aturan arsitektur, privasi, dan netralitas.
Tanpa dependensi eksternal.

Pemakaian:
    python3 check_guardrails.py <repo-dir> [--json]
Exit code 1 jika ada ERROR.
"""
from __future__ import annotations

import json
import re
import sys
from dataclasses import dataclass, asdict
from pathlib import Path

CODE_EXT = {".php", ".ts", ".tsx", ".js", ".jsx", ".sql", ".vue", ".blade.php"}
SKIP_DIRS = {"node_modules", "vendor", ".next", ".git", "dist", "build", "storage",
             "docs", "prototypes", "coverage", ".turbo"}
# File di dalam skill ini sendiri tidak dipindai
SELF = Path(__file__).resolve().parent.parent


@dataclass
class Rule:
    id: str
    level: str  # ERROR | WARN
    pattern: re.Pattern
    message: str
    ref: str
    exts: set[str] | None = None
    path_hint: str | None = None  # hanya file yang path-nya mengandung string ini


I = re.IGNORECASE
RULES: list[Rule] = [
    Rule("BJ001", "ERROR",
         re.compile(r"(localStorage|sessionStorage)\.setItem\(\s*['\"`][^'\"`]*(token|session|sid|auth|email|name|nama|passport|paspor|plan|rencana)", I),
         "Token/data pribadi disimpan di web storage browser.", "§5, §13", {".ts", ".tsx", ".js", ".jsx"}),
    Rule("BJ002", "ERROR",
         re.compile(r"\b(partai|party_affiliation|political_\w+|politik_\w+|\w+_politik|afiliasi_politik|pilihan_politik|dukungan_politik|voter_\w+|pemilih_\w+|campaign_segment|political_preference)\b", I),
         "Field/atribut politik terdeteksi di kode. Data layanan harus terisolasi dari politik.", "§1, §9, AC16"),
    Rule("BJ003", "ERROR",
         re.compile(r"""['"`]?\b(nik|no_ktp|nomor_ktp|ktp_number|national_id|religion|agama)\b['"`]?\s*(=>|:|,|\)|\s+(VARCHAR|CHAR|TEXT|INT|BIGINT))""", I),
         "Kolom/field identitas sensitif (NIK/KTP/agama). Data minimal: nama, email, lab.", "§16"),
    Rule("BJ004", "ERROR",
         re.compile(r"\b(leaderboard|ranking_peserta|participant_rank|rank_by_stamps)\b", I),
         "Leaderboard/ranking peserta dilarang.", "§4, §8.3, ADR-004"),
    Rule("BJ005", "ERROR",
         re.compile(r"Route::(post|put|patch)\(\s*['\"][^'\"]*stamps?(?![^'\"]*revoke)[^'\"]*['\"]", I),
         "Endpoint mutasi stempel langsung. Stempel hanya dari event aktivitas tervalidasi (revoke diperbolehkan).", "§12, AC07", {".php"}),
    Rule("BJ006", "ERROR",
         re.compile(r"(Log::\w+|logger\(|console\.log|error_log)\s*\([^\n]*\b(token|password|plain_?token)\b", I),
         "Token/password berpotensi tercatat di log.", "§16"),
    Rule("BJ007", "ERROR",
         re.compile(r"""['"]?reported_status['"]?\s*(=>|:|=)\s*['"]verified['"]""", I),
         "Self-report diset 'verified'. Verifikasi hanya lewat review petugas ter-scope.", "§8.4, AC08"),
    Rule("BJ008", "WARN",
         re.compile(r"Authorization['\"]?\s*[:=,]\s*[`'\"]Bearer", I),
         "Header Bearer di frontend — pastikan hanya di server (BFF), bukan di browser.", "§5", {".ts", ".tsx", ".js", ".jsx"}),
    Rule("BJ009", "WARN",
         re.compile(r"\b(product_switch\w*|product_registry|tenant_id|multi_tenant)\b", I),
         "Indikasi multi-produk/tenancy. Cakupan hanya Buka Jalan.", "§2"),
    Rule("BJ010", "WARN",
         re.compile(r"""name=["']DB_CONNECTION["']\s+value=["']sqlite["']""", I),
         "Test memakai SQLite — uji kuota/row lock (AC04) wajib di MySQL 8.", "AC04", {".xml"}),
    Rule("BJ011", "WARN",
         re.compile(r"\b(cv_required|upload_cv|ktp_upload|foto_ktp)\b", I),
         "Meminta CV/KTP untuk fungsi paspor dasar tidak diperbolehkan.", "§8.4"),
    Rule("BJ012", "WARN",
         re.compile(r"Route::get\(\s*['\"][^'\"]*verify[-_]?email[^'\"]*['\"][^\n]*(markEmailAsVerified|verify\()", I),
         "Token verifikasi dikonsumsi via GET — gunakan POST (hindari email scanner).", "§16", {".php"}),
]


@dataclass
class Finding:
    rule: str
    level: str
    file: str
    line: int
    text: str
    message: str
    ref: str


def iter_files(root: Path):
    for p in root.rglob("*"):
        if not p.is_file():
            continue
        rel_parts = p.relative_to(root).parts
        if any(part in SKIP_DIRS for part in rel_parts[:-1]):
            continue
        try:
            if SELF in p.resolve().parents:
                continue
        except OSError:
            continue
        name = p.name.lower()
        if name.endswith(".blade.php") or p.suffix.lower() in CODE_EXT or p.suffix.lower() == ".xml":
            yield p


def scan_file(path: Path, root: Path) -> list[Finding]:
    try:
        text = path.read_text(encoding="utf-8", errors="ignore")
    except OSError:
        return []
    ext = path.suffix.lower()
    out: list[Finding] = []
    for i, line in enumerate(text.splitlines(), 1):
        stripped = line.strip()
        if "bj-guardrail-ignore" in line:
            continue
        for r in RULES:
            if r.exts and ext not in r.exts:
                continue
            if r.path_hint and r.path_hint not in str(path):
                continue
            if r.pattern.search(line):
                out.append(Finding(r.id, r.level, str(path.relative_to(root)), i,
                                   stripped[:160], r.message, r.ref))
    return out


def check_private_pages(root: Path) -> list[Finding]:
    """Halaman paspor harus noindex (WARN jika tidak ada penanda)."""
    out = []
    for d in root.rglob("paspor"):
        if not d.is_dir() or any(part in SKIP_DIRS for part in d.relative_to(root).parts):
            continue
        if "app" not in d.parts:
            continue
        files = list(d.rglob("layout.tsx")) + list(d.rglob("page.tsx")) + list(d.rglob("layout.ts"))
        blob = "".join(f.read_text(encoding="utf-8", errors="ignore") for f in files)
        if files and not re.search(r"index\s*:\s*false|noindex", blob, I):
            out.append(Finding("BJ013", "WARN", str(d.relative_to(root)), 0, "",
                               "Halaman paspor tanpa noindex (robots index:false).", "§6"))
        if files and not re.search(r"force-dynamic|no-store|revalidate\s*=\s*0", blob, I):
            out.append(Finding("BJ014", "WARN", str(d.relative_to(root)), 0, "",
                               "Halaman paspor mungkin di-cache; gunakan no-store / force-dynamic.", "§6, §13"))
    return out


def main(argv: list[str]) -> int:
    if len(argv) < 2:
        print(__doc__)
        return 2
    root = Path(argv[1]).resolve()
    as_json = "--json" in argv
    if not root.is_dir():
        print(f"Bukan folder: {root}")
        return 2

    findings: list[Finding] = []
    n = 0
    for f in iter_files(root):
        n += 1
        findings.extend(scan_file(f, root))
    findings.extend(check_private_pages(root))

    errors = [f for f in findings if f.level == "ERROR"]
    warns = [f for f in findings if f.level == "WARN"]

    if as_json:
        print(json.dumps({"scanned_files": n, "errors": len(errors), "warnings": len(warns),
                          "findings": [asdict(f) for f in findings]}, ensure_ascii=False, indent=2))
    else:
        print(f"Buka Jalan guardrail check — {n} file dipindai")
        for f in findings:
            loc = f"{f.file}:{f.line}" if f.line else f.file
            print(f"[{f.level}] {f.rule} {loc}\n    {f.message} ({f.ref})")
            if f.text:
                print(f"    > {f.text}")
        print(f"\nHasil: {len(errors)} ERROR, {len(warns)} WARN")
        if not findings:
            print("Tidak ada pelanggaran terdeteksi. (Pemindai berbasis pola — tetap lakukan review manual.)")
        print("Abaikan baris tertentu dengan komentar: bj-guardrail-ignore (beri alasan).")
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
