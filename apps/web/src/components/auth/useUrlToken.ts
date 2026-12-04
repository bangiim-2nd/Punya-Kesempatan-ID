"use client";

import { useEffect, useState } from "react";

/**
 * Ambil token dari FRAGMENT `#t=` SEKALI, lalu hapus dari address bar.
 * - Fragment tidak pernah dikirim ke server → token tidak masuk access log proxy/CDN.
 * - replaceState → token tidak tersimpan di riwayat/bookmark.
 * - Token hanya hidup di memori komponen; tidak pernah ke storage browser.
 */
export function useUrlToken(): { token: string | null; ready: boolean } {
  const [state, setState] = useState<{ token: string | null; ready: boolean }>({ token: null, ready: false });

  useEffect(() => {
    const url = new URL(window.location.href);
    const t = new URLSearchParams(url.hash.replace(/^#/, "")).get("t");
    if (url.hash) {
      window.history.replaceState(window.history.state, "", url.pathname + url.search);
    }
    // eslint-disable-next-line react-hooks/set-state-in-effect -- sinkronisasi satu kali dari URL browser
    setState({ token: t && /^[A-Za-z0-9]{64}$/.test(t) ? t : null, ready: true });
  }, []);

  return state;
}
