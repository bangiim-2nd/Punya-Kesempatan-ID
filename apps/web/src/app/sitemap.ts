import type { MetadataRoute } from "next";

/** Hanya halaman publik (Blueprint §6). Paspor, konfirmasi, verifikasi, BFF tidak pernah masuk. */
export default function sitemap(): MetadataRoute.Sitemap {
  const base = (process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000").replace(/\/+$/, "");
  return ["/", "/buka-jalan/00", "/tentang", "/bantuan", "/privasi"].map((path) => ({
    url: `${base}${path}`,
    changeFrequency: "weekly",
    priority: path === "/" ? 1 : 0.7,
  }));
}
