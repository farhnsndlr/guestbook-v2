import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type Option = { id: string; name: string };
type Member = Option & {
    email: string | null;
    has_user: boolean;
    teams: Option[];
    mapped: boolean;
    unavailable_reason: string | null;
};
type Props = {
    services: Option[];
    teams: Option[];
    selectedServiceId: string | null;
    filters: { search: string; team_id: string };
    staff: {
        data: Member[];
        links: { url: string | null; label: string; active: boolean }[];
    };
};

export default function ServiceStaffMapping({
    services,
    teams,
    selectedServiceId,
    filters,
    staff,
}: Props) {
    const [serviceId, setServiceId] = useState(selectedServiceId ?? '');
    const [search, setSearch] = useState(filters.search);
    const [teamId, setTeamId] = useState(filters.team_id);
    const [busy, setBusy] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    function filter(event: React.FormEvent) {
        event.preventDefault();
        setError('');
        router.get(
            '/service-staff-mapping',
            { service_id: serviceId, search, team_id: teamId || undefined },
            {
                preserveScroll: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
                onError: (errors) => setError(Object.values(errors).join(' ')),
            },
        );
    }

    function toggle(member: Member) {
        if (!selectedServiceId || busy) return;
        setError('');
        const options = {
            preserveScroll: true,
            onStart: () => setBusy(member.id),
            onFinish: () => setBusy(null),
            onError: (errors: Record<string, string>) =>
                setError(Object.values(errors).join(' ')),
            onSuccess: (page: { props: Record<string, unknown> }) => {
                const flash = page.props.flash as
                    { error?: string } | undefined;
                if (flash?.error) setError(flash.error);
                else
                    toast.success(
                        member.mapped
                            ? 'Mapping dihapus.'
                            : 'Mapping ditambahkan.',
                    );
            },
        };
        if (member.mapped)
            router.delete(
                `/staff/${member.id}/services/${selectedServiceId}`,
                options,
            );
        else
            router.post(
                `/staff/${member.id}/services`,
                { service_id: selectedServiceId },
                options,
            );
    }

    return (
        <AdminDashboardLayout>
            <Head title="Mapping Pegawai–Layanan" />
            <div className="space-y-6">
                <h1 className="text-2xl font-bold">Mapping Pegawai–Layanan</h1>
                <p className="text-sm text-muted-foreground">
                    Mapping menentukan kelayakan pegawai. PIC tiket tetap
                    dipilih secara manual.
                </p>
                <form
                    onSubmit={filter}
                    className="grid gap-4 rounded-xl border p-4 md:grid-cols-4"
                >
                    <div>
                        <Label htmlFor="mapping-service">Layanan aktif</Label>
                        <select
                            id="mapping-service"
                            className="mt-2 w-full rounded-md border bg-background p-2"
                            value={serviceId}
                            onChange={(e) => setServiceId(e.target.value)}
                        >
                            {services.length === 0 && (
                                <option value="">
                                    Tidak ada layanan aktif
                                </option>
                            )}
                            {services.map((service) => (
                                <option key={service.id} value={service.id}>
                                    {service.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <Label htmlFor="mapping-search">Nama atau email</Label>
                        <Input
                            id="mapping-search"
                            className="mt-2"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>
                    <div>
                        <Label htmlFor="mapping-team">Tim aktif</Label>
                        <select
                            id="mapping-team"
                            className="mt-2 w-full rounded-md border bg-background p-2"
                            value={teamId}
                            onChange={(e) => setTeamId(e.target.value)}
                        >
                            <option value="">Semua tim</option>
                            {teams.map((team) => (
                                <option key={team.id} value={team.id}>
                                    {team.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button
                        className="self-end"
                        disabled={loading || busy !== null}
                    >
                        {loading ? 'Memuat…' : 'Tampilkan'}
                    </Button>
                </form>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <h2 className="text-lg font-semibold">
                    {services.find(
                        (service) => service.id === selectedServiceId,
                    )?.name ?? 'Tidak ada layanan aktif'}
                </h2>
                <div
                    className="overflow-x-auto rounded-xl border"
                    aria-busy={busy !== null || loading}
                >
                    <table className="w-full text-left text-sm">
                        <caption className="sr-only">
                            Pegawai dan mapping untuk layanan terpilih
                        </caption>
                        <thead>
                            <tr className="border-b">
                                <th className="p-4">Pegawai</th>
                                <th className="p-4">Email efektif / akun</th>
                                <th className="p-4">Tim aktif</th>
                                <th className="p-4">Status</th>
                                <th className="p-4">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            {staff.data.map((member) => (
                                <tr key={member.id} className="border-b">
                                    <td className="p-4">{member.name}</td>
                                    <td className="p-4">
                                        {member.email ?? 'Email tidak valid'}
                                        <p className="text-xs text-muted-foreground">
                                            {member.has_user
                                                ? 'Akun terhubung'
                                                : 'Tanpa akun User'}
                                        </p>
                                    </td>
                                    <td className="p-4">
                                        {member.teams
                                            .map((team) => team.name)
                                            .join(', ') || 'Belum memiliki tim'}
                                    </td>
                                    <td className="p-4">
                                        {member.mapped
                                            ? 'Terpetakan'
                                            : 'Belum dipetakan'}
                                        {member.unavailable_reason && (
                                            <p className="text-xs text-muted-foreground">
                                                {member.unavailable_reason}
                                            </p>
                                        )}
                                    </td>
                                    <td className="p-4">
                                        <Button
                                            variant={
                                                member.mapped
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            disabled={
                                                loading ||
                                                busy !== null ||
                                                serviceId !==
                                                    selectedServiceId ||
                                                !selectedServiceId ||
                                                (!member.mapped &&
                                                    !!member.unavailable_reason)
                                            }
                                            onClick={() => toggle(member)}
                                            aria-label={`${member.mapped ? 'Hapus mapping' : 'Petakan'} ${member.name}`}
                                        >
                                            {busy === member.id
                                                ? 'Menyimpan…'
                                                : member.mapped
                                                  ? 'Hapus mapping'
                                                  : 'Tambahkan'}
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {staff.data.length === 0 && (
                        <p className="p-6 text-muted-foreground">
                            Tidak ada pegawai sesuai filter.
                        </p>
                    )}
                </div>
                <nav
                    aria-label="Halaman pegawai"
                    className="flex flex-wrap gap-2"
                >
                    {staff.links.map((link, index) =>
                        link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                preserveScroll
                                aria-current={link.active ? 'page' : undefined}
                                className="rounded border px-3 py-2"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ) : (
                            <span
                                key={index}
                                className="px-3 py-2 text-muted-foreground"
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ),
                    )}
                </nav>
            </div>
        </AdminDashboardLayout>
    );
}
