import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Alert, AuthCard, Field, primaryButton, type SharedProps } from '@/Components/ui';

/** Masuk staf: sandi, lalu MFA wajib. */
export default function Login() {
    const { flash } = usePage<SharedProps>().props;
    const form = useForm({ email: '', password: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/admin/masuk', { onFinish: () => form.reset('password') });
    }

    return (
        <>
            <Head title="Masuk" />
            <AuthCard title="Masuk staf">
                {flash.success ? <Alert tone="success">{flash.success}</Alert> : null}
                {flash.error ? <Alert tone="error">{flash.error}</Alert> : null}
                <form onSubmit={submit} noValidate className="grid gap-4" aria-busy={form.processing}>
                    <Field id="email" label="Email" type="email" autoComplete="username" value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} required />
                    <Field id="password" label="Kata sandi" type="password" autoComplete="current-password" value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password} required />
                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Memeriksa…' : 'Lanjut ke verifikasi dua langkah'}
                    </button>
                </form>
                <p className="text-xs text-muted">Akses hanya untuk staf dengan penugasan. Setiap aktivitas tercatat di audit log.</p>
            </AuthCard>
        </>
    );
}
