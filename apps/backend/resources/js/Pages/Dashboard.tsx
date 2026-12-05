import AdminLayout from '@/Components/AdminLayout';

/** Overview — KPI & antrean tugas diisi di E07-b/E07-c. */
export default function Dashboard() {
    return (
        <AdminLayout title="Overview">
            <section className="rounded-[18px] border border-line bg-paper p-5">
                <p className="text-sm text-muted">
                    Admin Center aktif. Menu yang tampil mengikuti role dan scope Anda; akses data tetap diperiksa di server dan
                    dicatat di jejak audit.
                </p>
            </section>
        </AdminLayout>
    );
}
