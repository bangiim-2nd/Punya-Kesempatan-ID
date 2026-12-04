import Link from "next/link";
import { Alert } from "./ui";

export function AuthUnavailable({ retryHref }: { retryHref: string }) {
  return (
    <div className="grid gap-3">
      <Alert tone="error">Layanan akun sedang tidak dapat dihubungi. Silakan coba lagi beberapa saat lagi.</Alert>
      <Link href={retryHref} prefetch={false} className="text-sm font-bold text-deep underline">
        Coba lagi
      </Link>
    </div>
  );
}

export function AuthLoading() {
  return (
    <p role="status" aria-busy="true" className="text-sm text-muted">
      Memuat…
    </p>
  );
}
