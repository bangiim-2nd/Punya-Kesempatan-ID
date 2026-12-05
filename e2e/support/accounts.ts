import { expect, type Browser, type Page } from "@playwright/test";
import { latestLink } from "./backend";
import { nextCode } from "./totp";

/** Kredensial fiktif khusus E2E lokal (dibuat `php artisan e2e:prepare`, ditolak di staging/production). */
export const E2E_STAFF_PASSWORD = process.env.E2E_STAFF_PASSWORD ?? "E2eStafUji2026x";
export const E2E_TOTP_SECRET = process.env.E2E_TOTP_SECRET ?? "JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP";
export const ADMIN_URL = process.env.E2E_ADMIN_URL ?? "http://127.0.0.1:8000";

export const STAFF = {
  facilitator: "e2e.fasilitator@example.test",
  officer: "e2e.petugas@example.test",
  manager: "e2e.pm@example.test",
} as const;

/** Masuk Admin Center: sandi → MFA → Overview. */
export async function staffLogin(browser: Browser, email: string): Promise<Page> {
  const page = await (await browser.newContext({ baseURL: ADMIN_URL })).newPage();
  await page.goto("/admin/masuk");
  await page.locator("#email").fill(email);
  await page.locator("#password").fill(E2E_STAFF_PASSWORD);
  await page.locator("form").getByRole("button").click();
  await expect(page).toHaveURL(/\/admin\/mfa$/);
  await page.locator("#code").fill(await nextCode(email, E2E_TOTP_SECRET));
  await page.locator("form").getByRole("button").click();
  await expect(page.locator("main h1")).toHaveText("Overview");
  return page;
}

/** Peserta fiktif: daftar di program 00 → verifikasi email → sesi portal aktif. */
export async function registerParticipant(page: Page, name: string, email: string): Promise<void> {
  await page.goto("/buka-jalan/00?lab=career#registrasi");
  await page.locator("#name").fill(name);
  await page.locator("#email").fill(email);
  await page.locator("#lab_code").selectOption("career");
  await page.locator("#service_consent").check();
  await page.locator("#age_confirmed").check();
  await page.getByRole("button", { name: "Daftar dan verifikasi email" }).click();
  await expect(page.getByRole("heading", { name: "Cek email kamu" })).toBeVisible();

  await page.goto(latestLink(email, "/verifikasi-email").replace(/^https?:\/\/[^/]+/, ""));
  await page.locator("main").getByRole("button").first().click();
  await page.waitForURL((url) => !url.pathname.startsWith("/verifikasi-email"));
}
