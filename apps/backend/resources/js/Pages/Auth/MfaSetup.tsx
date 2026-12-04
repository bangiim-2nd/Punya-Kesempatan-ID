import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AuthCard, Field, primaryButton } from '@/Components/ui';

/**
 * Aktivasi MFA TOTP sekali: tambahkan akun ke aplikasi authenticator (Google Authenticator,
 * Aegis, 1Password, dll.) dengan kunci di bawah, lalu masukkan kode 6 digit.
 */
export default function MfaSetup({ secret, otpauth }: { secret: string; otpauth: string }) {
    const form = useForm({ code: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/admin/mfa', { onFinish: () => form.reset('code') });
    }

    return (
        <>
            <Head title="Aktifkan verifikasi dua langkah" />
            <AuthCard title="Aktifkan verifikasi dua langkah">
                <ol className="grid list-decimal gap-2 pl-5 text-sm">
                    <li>Buka aplikasi authenticator di ponselmu dan pilih tambah akun secara manual.</li>
                    <li>
                        Masukkan kunci berikut (tipe: berbasis waktu):
                        <code className="mt-1 block rounded-lg bg-cream px-3 py-2 font-mono text-base tracking-wider break-all select-all">{secret}</code>
                    </li>
                    <li>Masukkan kode 6 digit yang muncul.</li>
                </ol>
                <details className="text-xs text-muted">
                    <summary className="cursor-pointer font-bold">URI otpauth (untuk aplikasi yang mendukung tempel tautan)</summary>
                    <code className="mt-1 block break-all select-all">{otpauth}</code>
                </details>
                <form onSubmit={submit} noValidate className="grid gap-4" aria-busy={form.processing}>
                    <Field id="code" label="Kode 6 digit" inputMode="numeric" autoComplete="one-time-code" maxLength={8}
                        value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} error={form.errors.code} required />
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Memeriksa…' : 'Aktifkan'}
                    </button>
                </form>
            </AuthCard>
        </>
    );
}
