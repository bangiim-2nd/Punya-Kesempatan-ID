import { Head, Link } from '@inertiajs/react';
import { Alert, AuthCard, primaryButton } from '@/Components/ui';

/** Kode pemulihan — ditampilkan SEKALI; server hanya menyimpan hash. */
export default function RecoveryCodes({ codes }: { codes: string[] }) {
    return (
        <>
            <Head title="Kode pemulihan" />
            <AuthCard title="Simpan kode pemulihan">
                <Alert tone="info">
                    Kode ini hanya ditampilkan sekali. Simpan di tempat aman (pengelola sandi). Setiap kode hanya bisa dipakai sekali
                    bila kamu kehilangan akses ke aplikasi authenticator.
                </Alert>
                <ul className="grid grid-cols-2 gap-2 rounded-lg bg-cream p-3 font-mono text-sm select-all">
                    {codes.map((c) => (
                        <li key={c}>{c}</li>
                    ))}
                </ul>
                <Link href="/admin" className={primaryButton}>
                    Sudah disimpan — lanjut ke Admin Center
                </Link>
            </AuthCard>
        </>
    );
}
