"use client";

import { useEffect, useState } from "react";

/**
 * Ambil token `?t=` SEKALI, lalu hapus dari address bar (history.replaceState)
 * agar token tidak tersimpan di riwayat, bookmark, atau tangkapan layar.
 * Token hanya hidup di memori komponen; tidak pernah ke storage browser.
 */
export function useUrlToken(): { token: string | null; ready: boolean } {
  const [state, setState] = useState<{ token: string | null; ready: boolean }>({ token: null, ready: false });

  useEffect(() => {
    const url = new URL(window.location.href);
    const t = url.searchParams.get("t");
    if (t) {
      url.searchParams.delete("t");
      window.history.replaceState(window.history.state, "", url.pathname + url.search + url.hash);
    }
    // eslint-disable-next-line react-hooks/set-state-in-effect -- sinkronisasi satu kali dari URL browser
    setState({ token: t && /^[A-Za-z0-9]{64}$/.test(t) ? t : null, ready: true });
  }, []);

  return state;
}
