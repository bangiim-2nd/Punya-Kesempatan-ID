import { Head, Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Alert, type SharedProps } from './ui';

/** Menu Admin Center (§14). Item tampil sesuai role; otorisasi tetap di server (deny by default). */
const NAV: { href: string; label: string; roles?: string[] }[] = [
    { href: '/admin', label: 'Overview' },
    { href: '/admin/kehadiran', label: 'Kehadiran', roles: ['facilitator'] },
    { href: '/admin/review', label: 'Review', roles: ['follow_up_officer'] },
    { href: '/admin/tindak-lanjut', label: 'Tindak lanjut', roles: ['follow_up_officer'] },
    { href: '/admin/program', label: 'Program & Lab', roles: ['program_manager'] },
    { href: '/admin/registrasi', label: 'Registrasi', roles: ['program_manager'] },
    { href: '/admin/paspor', label: 'Paspor & progres', roles: ['program_manager'] },
    { href: '/admin/peluang', label: 'Peluang', roles: ['content_editor', 'program_manager'] },
    { href: '/admin/isu', label: 'Isu & Tindakan', roles: ['program_manager', 'follow_up_officer', 'facilitator'] },
    { href: '/admin/laporan', label: 'Laporan KPI/VOP', roles: ['program_manager', 'research_viewer', 'super_admin'] },
    { href: '/admin/akses', label: 'Akses & Privasi', roles: ['super_admin'] },
];

const ROLE_LABEL: Record<string, string> = {
    facilitator: 'Fasilitator',
    follow_up_officer: 'Petugas tindak lanjut',
    program_manager: 'Program manager',
    content_editor: 'Editor konten',
    super_admin: 'Super admin',
    research_viewer: 'Peninjau riset',
};

export default function AdminLayout({ title, children }: { title: string; children: ReactNode }) {
    const { staff, flash, errors } = usePage<SharedProps & { errors: Record<string, string> }>().props;
    const path = typeof window === 'undefined' ? '' : window.location.pathname;

    return (
        <>
            <Head title={title} />
            <a href="#main" className="absolute -left-[10000px] top-0 z-50 bg-paper p-2.5 focus:left-2.5 focus:top-2.5">
                Lewati ke konten
            </a>
            <header className="border-b border-line bg-paper">
                <div className="mx-auto flex w-[min(1200px,calc(100%-28px))] flex-wrap items-center justify-between gap-3 py-3">
                    <div className="flex items-center gap-3">
                        <span className="rounded-[10px] bg-ink px-2.5 py-1.5 text-xs font-extrabold tracking-[1.5px] text-white">ADMIN</span>
                        <span className="font-extrabold">Buka Jalan</span>
                    </div>
                    {staff ? (
                        <div className="flex items-center gap-3 text-sm">
                            <span>
                                <b>{staff.name}</b>
                                <span className="text-muted"> · {[...new Set(staff.roles.map((r) => ROLE_LABEL[r.role] ?? r.role))].join(', ')}</span>
                            </span>
                            <button type="button" onClick={() => router.post('/admin/keluar')} className="font-bold text-deep underline">
                                Keluar
                            </button>
                        </div>
                    ) : null}
                </div>
                <nav aria-label="Menu admin" className="mx-auto w-[min(1200px,calc(100%-28px))]">
                    <ul className="flex flex-wrap gap-1 pb-2">
                        {NAV.filter((item) => !item.roles || staff?.roles.some((r) => item.roles?.includes(r.role))).map((item) => (
                            <li key={item.href}>
                                <Link
                                    href={item.href}
                                    aria-current={path === item.href ? 'page' : undefined}
                                    className="inline-flex min-h-9 items-center rounded-lg px-3 text-sm font-bold text-[#4b535a] hover:bg-cream aria-[current=page]:bg-ink aria-[current=page]:text-white"
                                >
                                    {item.label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
            </header>
            <main id="main" className="mx-auto grid w-[min(1200px,calc(100%-28px))] gap-4 py-6">
                <h1 className="text-2xl font-extrabold tracking-tight">{title}</h1>
                {flash.success ? <Alert tone="success">{flash.success}</Alert> : null}
                {flash.error ? <Alert tone="error">{flash.error}</Alert> : null}
                {errors.action ? <Alert tone="error">{errors.action}</Alert> : null}
                {children}
            </main>
            <footer className="mx-auto w-[min(1200px,calc(100%-28px))] border-t border-line py-4 text-xs text-muted">
                Developed by bangiim from{' '}
                <a href="https://glopin.id/" target="_blank" rel="noopener noreferrer" className="font-bold text-deep underline">
                    GLOPIN
                </a>
            </footer>
        </>
    );
}
