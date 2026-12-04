import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Alert, AuthCard, Field, primaryButton } from '@/Components/ui';

/**
 * Atur sandi staf dari tautan undangan. Token dibaca dari FRAGMENT (#t=) lalu dihapus
 * dari address bar; dikonsumsi via POST (tidak pernah ke access log).
 */
export default function SetPassword({ minLength }: { minLength: number }) {
    const [ready, setReady] = useState(false);
    const form = useForm({ token: '', password: '', password_confirmation: '' });

    useEffect(() => {
        const t = new URLSearchParams(window.location.hash.replace(/^#/, '')).get('t') ?? '';
        if (window.location.hash) window.history.replaceState(window.history.state, '', window.location.pathname);
        // eslint-disable-next-line react-hooks/set-state-in-effect
        form.setData('token', /^[A-Za-z0-9]{64}$/.test(t) ? t : '');
        setReady(true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post('/admin/atur-sandi', { onFinish: () => form.reset('password', 'password_confirmation') });
    }

    return (
        <>
            <Head title="Atur kata sandi staf" />
            <AuthCard title="Atur kata sandi staf">
                {ready && !form.data.token ? <Alert tone="error">Tautan undangan tidak lengkap atau tidak valid.</Alert> : null}
                {form.errors.token ? <Alert tone="error">{form.errors.token}</Alert> : null}
                <form onSubmit={submit} noValidate className="grid gap-4" aria-busy={form.processing}>
                    <Field id="password" label="Kata sandi baru" type="password" autoComplete="new-password" value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password}
                        hint={`Minimal ${minLength} karakter dengan huruf besar, huruf kecil, dan angka.`} required />
                    <Field id="password_confirmation" label="Ulangi kata sandi" type="password" autoComplete="new-password"
                        value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} required />
                    <button type="submit" className={primaryButton} disabled={form.processing || !form.data.token}>
                        {form.processing ? 'Menyimpan…' : 'Simpan kata sandi'}
                    </button>
                </form>
            </AuthCard>
        </>
    );
}
