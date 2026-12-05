import { expect, test } from "@playwright/test";
import { registerParticipant, STAFF, staffLogin } from "../support/accounts";

/**
 * Definition of Done §21 — satu perjalanan lengkap dengan akun fiktif:
 * halaman publik → registrasi terverifikasi → paspor → pilih jalur → aktivitas terkonfirmasi
 * fasilitator → simpan rencana → self-report → review → laporan agregat.
 */
test("journey DoD §21: publik → registrasi → paspor → Connect → rencana → review → laporan", async ({ page, browser }) => {
  const run = Date.now().toString(36);
  const name = `Peserta E2E ${run}`;
  const email = `peserta.${run}@example.test`;
  const cspViolations: string[] = [];
  page.on("console", (m) => {
    if (m.type() === "error" && /Content Security Policy/i.test(m.text())) cspViolations.push(m.text());
  });

  await test.step("halaman publik + program 00 (label demo tetap tampil)", async () => {
    await page.goto("/");
    await expect(page.locator("h1").first()).toBeVisible();
    await page.goto("/buka-jalan/00");
    await expect(page.getByText(/demo/i).first()).toBeVisible();
  });

  await test.step("registrasi + verifikasi email → sesi peserta", async () => {
    await registerParticipant(page, name, email);
  });

  await test.step("Opportunity Check-In sukarela (asesmen)", async () => {
    await page.goto("/buka-jalan/paspor/check-in");
    await page.locator("input[name=opportunity][value=skill]").check();
    await page.locator("input[name=barrier][value=informasi]").check();
    await page.getByLabel("Mentor atau konsultasi").check();
    await page.getByLabel("Kelas atau pelatihan").check();
    await page.getByRole("button", { name: "Kirim check-in" }).click();
    await expect(page.getByText("Jawabanmu tersimpan")).toBeVisible();
  });

  await test.step("paspor: pilih jalur → stempel Explore", async () => {
    await page.goto("/buka-jalan/paspor/misi");
    await page.locator("input[name=selected_path][value=skill]").check();
    await page.getByRole("button", { name: /Simpan jalur/ }).click();
    await expect(page.locator("[aria-live=polite] [role=status]").first()).toBeVisible();
    // Peserta tidak punya tombol klaim Connect (AC07).
    await expect(page.getByRole("button", { name: /klaim/i })).toHaveCount(0);
  });

  await test.step("fasilitator: hadir + konfirmasi Connect", async () => {
    const admin = await staffLogin(browser, STAFF.facilitator);
    await admin.goto("/admin/kehadiran");
    const row = admin.locator("li", { hasText: name });
    await row.getByRole("button", { name: "Hadir", exact: true }).click();
    await expect(row).toContainText("Hadir");
    await row.getByRole("button", { name: "Konfirmasi Connect" }).click();
    await expect(row).toContainText("Stempel Connect aktif");
    await admin.context().close();
  });

  await test.step("rencana (Start) + lapor selesai", async () => {
    await page.goto("/buka-jalan/paspor/tindak-lanjut");
    await page.locator("#goal").fill("Membuat portofolio desain");
    await page.locator("#action").fill("Menyusun satu studi kasus minggu ini");
    await page.getByRole("button", { name: "Simpan rencana" }).click();
    await expect(page.locator("#active-plan-title")).toBeVisible();
    await page.locator("input[name=reported_status][value=self_reported_done]").check();
    await page.getByRole("button", { name: "Simpan kemajuan" }).click();
    await expect(page.locator("#active-plan-title").locator("xpath=following-sibling::*[1]")).toContainText(/menunggu|review|selesai/i);
  });

  await test.step("paspor 100% (Explore + Connect + Start)", async () => {
    await page.goto("/buka-jalan/paspor");
    await expect(page.locator("[role=progressbar]")).toHaveAttribute("aria-valuetext", "3 dari 3 stempel");
  });

  await test.step("petugas tindak lanjut memverifikasi", async () => {
    const admin = await staffLogin(browser, STAFF.officer);
    await admin.goto("/admin/review");
    const item = admin.locator("li", { hasText: name });
    await item.getByRole("button", { name: "Verifikasi" }).click();
    await expect(admin.getByText("Laporan diverifikasi.")).toBeVisible();
    await admin.context().close();
  });

  await test.step("program manager melihat laporan agregat (tanpa data pribadi)", async () => {
    const admin = await staffLogin(browser, STAFF.manager);
    await admin.goto("/admin/laporan");
    await expect(admin.locator("main h1")).toHaveText("Laporan KPI & VOP");
    await expect(admin.getByRole("rowheader", { name: "VOP D+30" })).toBeVisible();
    await expect(admin.locator("main")).not.toContainText(email);
    await admin.context().close();
  });

  expect(cspViolations, "tidak boleh ada pelanggaran CSP di portal").toEqual([]);
});
