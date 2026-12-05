"use client";

import { useEffect, useRef, useState } from "react";

/**
 * Ambil token dari FRAGMENT `#t=` SEKALI, lalu hapus dari address bar.
 * - Fragment tidak pernah dikirim ke server → token tidak masuk access log proxy/CDN.
 * - replaceState → token tidak tersimpan di riwayat/bookmark.
 * - Token hanya hidup di memori komponen (ref); tidak pernah ke storage browser.
 * - Ref menahan hasil bacaan pertama: React StrictMode (dev) menjalankan effect dua kali,
 *   dan pada run kedua fragment sudah dihapus — tanpa ref token akan hilang.
 */
export function useUrlToken(): { token: string | null; ready: boolean } {
  const [state, setState] = useState<{ token: string | null; ready: boolean }>({ token: null, ready: false });
  const captured = useRef<string | null | undefined>(undefined);

  useEffect(() => {
    if (captured.current === undefined) {
      const url = new URL(window.location.href);
      const t = new URLSearchParams(url.hash.replace(/^#/, "")).get("t");
      captured.current = t && /^[A-Za-z0-9]{64}$/.test(t) ? t : null;
      if (url.hash) {
        window.history.replaceState(window.history.state, "", url.pathname + url.search);
      }
    }
    setState({ token: captured.current, ready: true });
  }, []);

  return state;
}
