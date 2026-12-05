import { defineConfig, devices } from "@playwright/test";
import { fileURLToPath } from "node:url";

/**
 * E2E Buka Jalan (E08-b): journey DoD §21 + aksesibilitas AC14.
 *
 * Prasyarat lokal: MySQL jalan, `migrate --seed` sudah dilakukan, dan portal sudah di-build
 * (`pnpm web:build`) — server dijalankan otomatis bila belum hidup (reuseExistingServer).
 * Portal diuji dalam mode produksi (`next start`) agar CSP yang di-enforce ikut teruji.
 */
const backendDir = fileURLToPath(new URL("../apps/backend", import.meta.url));
export const WEB_URL = process.env.E2E_WEB_URL ?? "http://localhost:3000";
export const ADMIN_URL = process.env.E2E_ADMIN_URL ?? "http://127.0.0.1:8000";

export default defineConfig({
  testDir: "./tests",
  fullyParallel: false,
  workers: 1, // data bersama (kuota, MFA anti-replay) — jalankan berurutan
  retries: 0,
  timeout: 120_000,
  expect: { timeout: 15_000 },
  reporter: [["list"], ["html", { open: "never" }]],
  globalSetup: "./support/global-setup.ts",
  use: {
    baseURL: WEB_URL,
    locale: "id-ID",
    timezoneId: "Asia/Jakarta",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
  webServer: [
    {
      command: "php artisan serve --host=127.0.0.1 --port=8000",
      cwd: backendDir,
      url: `${ADMIN_URL}/up`,
      reuseExistingServer: true,
      timeout: 60_000,
    },
    {
      command: "pnpm --filter web start --port 3000",
      cwd: fileURLToPath(new URL("..", import.meta.url)),
      url: WEB_URL,
      reuseExistingServer: true,
      timeout: 120_000,
    },
  ],
});
