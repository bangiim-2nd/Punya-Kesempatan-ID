import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";
import { ADMIN_URL, registerParticipant, STAFF, staffLogin } from "../support/accounts";

/**
 * AC14 — 360px, tablet, desktop; keyboard, fokus, kontras (axe), reduced motion.
 * Gagal bila axe menemukan pelanggaran serious/critical (WCAG 2.1 A/AA) atau ada scroll horizontal.
 */
const VIEWPORTS = [
  { name: "360", width: 360, height: 800 },
  { name: "tablet", width: 768, height: 1024 },
  { name: "desktop", width: 1280, height: 900 },
] as const;

async function audit(page: Page, label: string) {
  const result = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const blocking = result.violations
    .filter((v) => v.impact === "serious" || v.impact === "critical")
    .map((v) => `${v.id} (${v.impact}): ${v.nodes.slice(0, 3).map((n) => n.target.join(" ")).join(" | ")}`);
  expect(blocking, `axe ${label}`).toEqual([]);

  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow, `scroll horizontal ${label}`).toBeLessThanOrEqual(0);
}

const PUBLIC_PAGES = ["/", "/buka-jalan/00", "/tentang", "/bantuan", "/privasi", "/masuk"];

for (const vp of VIEWPORTS) {
  test(`publik @${vp.name}`, async ({ page }) => {
    await page.setViewportSize({ width: vp.width, height: vp.height });
    for (const path of PUBLIC_PAGES) {
      await page.goto(path);
      await audit(page, `${path} @${vp.name}`);
    }
  });
}

test("paspor peserta di semua viewport", async ({ page }) => {
  const run = Date.now().toString(36);
  await registerParticipant(page, `Peserta A11y ${run}`, `a11y.${run}@example.test`);
  for (const vp of VIEWPORTS) {
    await page.setViewportSize({ width: vp.width, height: vp.height });
    for (const path of ["/buka-jalan/paspor", "/buka-jalan/paspor/misi", "/buka-jalan/paspor/peluang", "/buka-jalan/paspor/tindak-lanjut", "/buka-jalan/paspor/saya", "/buka-jalan/paspor/check-in"]) {
      await page.goto(path);
      await audit(page, `${path} @${vp.name}`);
    }
  }
});

test("Admin Center di semua viewport", async ({ browser }) => {
  const admin = await staffLogin(browser, STAFF.manager);
  for (const vp of VIEWPORTS) {
    await admin.setViewportSize({ width: vp.width, height: vp.height });
    for (const path of ["/admin", "/admin/program", "/admin/registrasi", "/admin/laporan"]) {
      await admin.goto(`${ADMIN_URL}${path}`);
      await audit(admin, `${path} @${vp.name}`);
    }
  }
  await admin.context().close();
});

test("Admin Center: halaman petugas & fasilitator", async ({ browser }) => {
  for (const [account, paths] of [
    [STAFF.officer, ["/admin/review", "/admin/tindak-lanjut"]],
    [STAFF.facilitator, ["/admin/kehadiran"]],
  ] as const) {
    const admin = await staffLogin(browser, account);
    for (const vp of [VIEWPORTS[0], VIEWPORTS[2]]) {
      await admin.setViewportSize({ width: vp.width, height: vp.height });
      for (const path of paths) {
        await admin.goto(`${ADMIN_URL}${path}`);
        await audit(admin, `${path} @${vp.name}`);
      }
    }
    await admin.context().close();
  }
});

test("keyboard: tautan lewati konten menjadi fokus pertama dan terlihat", async ({ page }) => {
  await page.goto("/");
  await page.keyboard.press("Tab");
  const focused = page.locator(":focus");
  await expect(focused).toHaveText(/Lewati ke konten/);
  await expect(focused).toBeInViewport();
  await page.keyboard.press("Enter");
  await expect(page).toHaveURL(/#main$/);
});

test("reduced motion: tidak ada animasi/transisi berjalan", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  for (const path of ["/", "/buka-jalan/00"]) {
    await page.goto(path);
    const moving = await page.evaluate(() =>
      [...document.querySelectorAll("*")].filter((el) => {
        const s = getComputedStyle(el);
        const ms = (v: string) => Math.max(...v.split(",").map((x) => parseFloat(x) * (x.trim().endsWith("ms") ? 1 : 1000)));
        return (s.animationName !== "none" && ms(s.animationDuration) > 1) || ms(s.transitionDuration) > 1;
      }).length,
    );
    expect(moving, `elemen bergerak di ${path}`).toBe(0);
  }
});
