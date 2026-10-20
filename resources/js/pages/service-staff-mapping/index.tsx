import { Head, Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';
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
        if (!selectedServiceId || busy) {
            return;
        }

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

                if (flash?.error) {
                    setError(flash.error);
                } else {
                    toast.success(
                        member.mapped
                            ? 'Mapping dihapus.'
                            : 'Mapping ditambahkan.',
                    );
                }
            },
        };

        if (member.mapped) {
            router.delete(
                `/staff/${member.id}/services/${selectedServiceId}`,
                options,
            );
        } else {
            router.post(
                `/staff/${member.id}/services`,
                { service_id: selectedServiceId },
                options,
            );
        }
    }

    return (
        <AdminDashboardLayout>
            <Head title="Petugas per Layanan" />
            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
                {/* Header */}
                <header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <div className="neo-raised rounded-xl p-3 text-primary">
                            <Users className="size-6" />
                        </div>
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Petugas per Layanan
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Mapping menentukan kelayakan pegawai. PIC tiket
                                tetap dipilih secara manual.
                            </p>
                        </div>
                    </div>
                </header>

                <form
                    onSubmit={filter}
                    className="grid grid-cols-1 gap-4 rounded-xl border border-border bg-card p-4 sm:grid-cols-2 xl:grid-cols-4 [&>div]:min-w-0"
                >
                    <div>
                        <Label htmlFor="mapping-service">Layanan aktif</Label>
                        <select
                            id="mapping-service"
                            className="mt-2 min-h-11 w-full min-w-0 rounded-md border bg-background p-2 text-base focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:text-sm"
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
                            className="mt-2 min-h-11"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>
                    <div>
                        <Label htmlFor="mapping-team">Tim aktif</Label>
                        <select
                            id="mapping-team"
                            className="mt-2 min-h-11 w-full min-w-0 rounded-md border bg-background p-2 text-base focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:text-sm"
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
                        className="min-h-11 w-full self-end"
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
                <h2
                    id="mapping-results-heading"
                    className="text-lg font-semibold"
                >
                    {services.find(
                        (service) => service.id === selectedServiceId,
                    )?.name ?? 'Tidak ada layanan aktif'}
                </h2>
                <p
                    id="mapping-scroll-hint"
                    className="text-sm text-muted-foreground xl:hidden"
                >
                    Geser tabel ke samping untuk melihat semua kolom dan aksi.
                </p>
                <div
                    className="max-w-full overflow-x-auto rounded-xl border focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    role="region"
                    aria-labelledby="mapping-results-heading"
                    aria-describedby="mapping-scroll-hint"
                    tabIndex={0}
                    aria-busy={busy !== null || loading}
                >
                    <table className="w-full min-w-[960px] table-fixed text-left text-sm [&_td]:align-top">
                        <caption className="sr-only">
                            Pegawai dan mapping untuk layanan terpilih
                        </caption>
                        <colgroup>
                            <col className="w-[22%]" />
                            <col className="w-[26%]" />
                            <col className="w-[24%]" />
                            <col className="w-[14%]" />
                            <col className="w-[14%]" />
                        </colgroup>
                        <thead>
                            <tr className="border-b bg-muted/40">
                                <th
                                    scope="col"
                                    className="p-4 font-semibold text-foreground"
                                >
                                    Pegawai
                                </th>
                                <th
                                    scope="col"
                                    className="p-4 font-semibold text-foreground"
                                >
                                    Email efektif / akun
                                </th>
                                <th
                                    scope="col"
                                    className="p-4 font-semibold text-foreground"
                                >
                                    Tim aktif
                                </th>
                                <th
                                    scope="col"
                                    className="p-4 font-semibold text-foreground"
                                >
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    className="p-4 text-center font-semibold text-foreground"
                                >
                                    Aksi
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {staff.data.map((member) => (
                                <tr
                                    key={member.id}
                                    className="transition-colors hover:bg-muted/30"
                                >
                                    <td className="p-4 font-medium break-words text-foreground">
                                        {member.name}
                                    </td>
                                    <td className="p-4 [overflow-wrap:anywhere] break-all">
                                        <span className="font-mono text-xs text-foreground">
                                            {member.email ??
                                                'Email tidak valid'}
                                        </span>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {member.has_user
                                                ? 'Akun terhubung'
                                                : 'Tanpa akun User'}
                                        </p>
                                    </td>
                                    <td className="p-4 text-xs leading-relaxed break-words whitespace-normal text-muted-foreground">
                                        {member.teams
                                            .map((team) => team.name)
                                            .join(', ') || 'Belum memiliki tim'}
                                    </td>
                                    <td className="p-4 text-xs break-words whitespace-normal">
                                        <span
                                            className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ${
                                                member.mapped
                                                    ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                    : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {member.mapped
                                                ? 'Terpetakan'
                                                : 'Belum dipetakan'}
                                        </span>
                                        {member.unavailable_reason && (
                                            <p className="mt-1.5 text-xs break-words text-destructive">
                                                {member.unavailable_reason}
                                            </p>
                                        )}
                                    </td>
                                    <td className="p-4 text-center">
                                        <Button
                                            className="min-h-11 w-full"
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
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded border px-3 py-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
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
