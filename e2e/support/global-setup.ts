import { artisan } from "./backend";
import { E2E_STAFF_PASSWORD, E2E_TOTP_SECRET } from "./accounts";

/** Siapkan data E2E lokal: program demo 00 terbuka + staf uji ber-MFA (local/testing saja). */
export default async function globalSetup() {
  artisan("e2e:prepare", `--password=${E2E_STAFF_PASSWORD}`, `--totp-secret=${E2E_TOTP_SECRET}`);
}
