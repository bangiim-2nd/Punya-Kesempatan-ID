import { createHmac } from "node:crypto";

/** TOTP RFC 6238 (SHA1, 30 detik, 6 digit) — cermin app/Modules/Identity/Support/Totp.php. */
function base32(secret: string): Buffer {
  const alphabet = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
  let bits = "";
  for (const c of secret.replace(/=+$/, "").toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, "0");
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}

export function totp(secret: string, step: number): string {
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(step));
  const h = createHmac("sha1", base32(secret)).update(counter).digest();
  const o = h[h.length - 1] & 0xf;
  const n = (h.readUInt32BE(o) & 0x7fffffff) % 1_000_000;
  return n.toString().padStart(6, "0");
}

const lastStep = new Map<string, number>();

/**
 * Kode untuk login berikutnya akun tsb. Server menolak replay (step harus naik); server
 * menerima toleransi +1 langkah, jadi gunakan step berikutnya bila step kini sudah terpakai.
 */
export async function nextCode(account: string, secret: string): Promise<string> {
  let step = Math.floor(Date.now() / 30_000);
  const used = lastStep.get(account) ?? -1;
  if (step <= used) step = used + 1;
  while (step > Math.floor(Date.now() / 30_000) + 1) await new Promise((r) => setTimeout(r, 1000));
  lastStep.set(account, step);
  return totp(secret, step);
}
