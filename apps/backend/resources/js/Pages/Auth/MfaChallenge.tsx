import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AuthCard, Field, primaryButton } from '@/Components/ui';

export default function MfaChallenge() {
    const form = useForm({ code: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/admin/mfa', { onFinish: () => form.reset('code') });
    }

    return (
        <>
            <Head title="Verifikasi dua langkah" />
            <AuthCard title="Verifikasi dua langkah">
                <form onSubmit={submit} noValidate className="grid gap-4" aria-busy={form.processing}>
                    <Field id="code" label="Kode dari aplikasi authenticator" inputMode="numeric" autoComplete="one-time-code"
                        maxLength={12} autoFocus value={form.data.code} onChange={(e) => form.setData('code', e.target.value)}
                        error={form.errors.code} hint="Tidak punya akses ke ponsel? Masukkan salah satu kode pemulihan (xxxxx-xxxxx)." required />
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Memeriksa…' : 'Verifikasi'}
                    </button>
                </form>
                <button type="button" onClick={() => router.post('/admin/keluar')} className="w-fit text-sm font-bold text-deep underline">
                    Batal dan keluar
                </button>
            </AuthCard>
        </>
    );
}
