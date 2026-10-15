import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    Building2,
    Check,
    Link2,
    Mail,
    Pencil,
    Phone,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Service, Staff } from '@/types';

type AvailableTeam = {
    id: string;
    code: string;
    name: string;
    active_services?: Array<{ id: string; code: string; name: string }>;
    services?: Array<{ id: string; code: string; name: string }>;
};

type Props = {
    staff: Staff;
    availableTeams?: AvailableTeam[];
    availableServices?: Service[];
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function StaffShow({
    staff,
    availableTeams = [],
    can,
}: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const staffTeams = staff.teams ?? staff.active_teams ?? [];
    const assignedTeamIds = new Set(staffTeams.map((t) => t.id).filter(Boolean));
    const unassignedTeams = availableTeams.filter((t) => !assignedTeamIds.has(t.id));

    const teamForm = useForm({
        team_ids: [] as string[],
    });

    const [selectedTeamId, setSelectedTeamId] = useState<string>('');

    const handleAssignTeam = (e: React.FormEvent) => {
        e.preventDefault();

        if (!selectedTeamId) {
return;
}

        teamForm.transform((current) => ({
            ...current,
            team_ids: [selectedTeamId],
        }));

        teamForm.post(`/staff/${staff.id}/teams`, {
            onSuccess: () => {
                setSelectedTeamId('');
                toast.success('Unit kerja berhasil ditugaskan ke pegawai.');
            },
            onError: () => {
                toast.error('Gagal menambahkan unit kerja.');
            },
        });
    };

    const handleRemoveTeam = (teamId?: string) => {
        if (!teamId) {
return;
}

        router.delete(`/staff/${staff.id}/teams/${teamId}`, {
            onSuccess: () => {
                toast.success('Unit kerja berhasil dinonaktifkan.');
            },
            onError: () => {
                toast.error('Gagal menghapus unit kerja.');
            },
        });
    };

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/staff/${staff.id}`, {
            onSuccess: () => {
                toast.success('Pegawai berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus data pegawai.');
                setIsDeleting(false);
            },
        });
    };

    // Calculate all services handled via active teams (team_service)
    const teamServicesMap = new Map<string, { code: string; name: string; teamNames: string[] }>();
    staffTeams.forEach((team) => {
        const srvs = team.services ?? [];
        srvs.forEach((srv) => {
            const existing = teamServicesMap.get(srv.code);

            if (existing) {
                if (!existing.teamNames.includes(team.name)) {
                    existing.teamNames.push(team.name);
                }
            } else {
                teamServicesMap.set(srv.code, {
                    code: srv.code,
                    name: srv.name,
                    teamNames: [team.name],
                });
            }
        });
    });
    const handledServices = Array.from(teamServicesMap.values());

    return (
        <AdminDashboardLayout>
            <Head title={`${staff.name} - Detail Pegawai`} />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-3">
                        <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                            <Link href="/staff">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">{staff.name}</h1>
                            <p className="text-xs text-muted-foreground flex items-center gap-1.5 mt-0.5">
                                <Briefcase className="size-3.5" />
                                {staff.position?.name ?? 'Tanpa Jabatan'}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2 shadow-sm">
                                <Link href={`/staff/${staff.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Ubah
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2 shadow-sm">
                                <Trash2 className="h-4 w-4" />
                                Hapus
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    {/* Left Column: Staff Info */}
                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-1 space-y-4">
                        <h2 className="font-semibold text-foreground text-sm border-b pb-2">Informasi Pegawai</h2>

                        <div className="space-y-3 text-xs">
                            <div>
                                <span className="text-muted-foreground block text-[11px]">Status</span>
                                <Badge
                                    variant="outline"
                                    className={`mt-1 text-[10px] ${
                                        staff.is_active
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-rose-300 bg-rose-50 text-rose-800'
                                    }`}
                                >
                                    {staff.is_active ? 'Aktif' : 'Non-aktif'}
                                </Badge>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Email Kedinasan</span>
                                <p className="font-medium text-foreground mt-0.5 flex items-center gap-1.5">
                                    <Mail className="size-3.5 text-muted-foreground" />
                                    {staff.email}
                                </p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Telepon</span>
                                <p className="font-medium text-foreground mt-0.5 flex items-center gap-1.5">
                                    <Phone className="size-3.5 text-muted-foreground" />
                                    {staff.phone ?? '—'}
                                </p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Akun Pengguna Sistem</span>
                                {staff.user ? (
                                    <span className="inline-flex items-center gap-1 font-medium text-sky-700 mt-1">
                                        <Link2 className="size-3.5" />
                                        Terhubung ({staff.user.email})
                                    </span>
                                ) : (
                                    <p className="text-muted-foreground mt-0.5">Belum terhubung akun login</p>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Unit Kerja Pegawai & Layanan yang Dikelola */}
                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-2 space-y-6">
                        {/* Section: Unit Kerja Pegawai */}
                        <div className="space-y-3">
                            <h2 className="font-semibold text-foreground text-sm flex items-center justify-between border-b pb-2">
                                <span className="flex items-center gap-2">
                                    <Building2 className="size-4 text-primary" />
                                    Unit Kerja Pegawai ({staffTeams.length})
                                </span>
                            </h2>

                            {can.update && unassignedTeams.length > 0 && (
                                <form onSubmit={handleAssignTeam} className="flex gap-2">
                                    <Select
                                        value={selectedTeamId}
                                        onValueChange={setSelectedTeamId}
                                    >
                                        <SelectTrigger className="h-9 text-xs flex-1">
                                            <SelectValue placeholder="Pilih unit kerja untuk ditambahkan..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {unassignedTeams.map((team) => (
                                                <SelectItem key={team.id} value={team.id}>
                                                    [{team.code}] {team.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={!selectedTeamId || teamForm.processing}
                                        className="h-9 text-xs gap-1"
                                    >
                                        {teamForm.processing ? (
                                            <Spinner className="size-3.5" />
                                        ) : (
                                            <Plus className="size-3.5" />
                                        )}
                                        Tambah Unit Kerja
                                    </Button>
                                </form>
                            )}

                            {staffTeams.length > 0 ? (
                                <div className="space-y-3">
                                    {staffTeams.map((team, idx) => {
                                        const srvList = team.services ?? [];

                                        return (
                                            <div
                                                key={team.id || team.code || idx}
                                                className="p-3.5 rounded-xl bg-white/70 border text-xs space-y-2 shadow-2xs"
                                            >
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <span className="font-semibold text-foreground text-sm">
                                                            [{team.code}] {team.name}
                                                        </span>
                                                        <span className="text-[11px] text-muted-foreground block mt-0.5">
                                                            Menangani {srvList.length} layanan terikat
                                                        </span>
                                                    </div>
                                                    {can.update && team.id && (
                                                        <Button
                                                            variant="ghost"
                                                            size="sm"
                                                            className="h-7 text-xs text-rose-600 hover:text-rose-700 hover:bg-rose-50"
                                                            onClick={() => handleRemoveTeam(team.id)}
                                                        >
                                                            Hapus
                                                        </Button>
                                                    )}
                                                </div>

                                                {srvList.length > 0 ? (
                                                    <div className="flex flex-wrap gap-1.5 pt-1">
                                                        {srvList.map((srv) => (
                                                            <span
                                                                key={srv.code}
                                                                className="inline-flex items-center gap-1 rounded-md bg-white px-2 py-0.5 text-[11px] text-foreground border shadow-2xs"
                                                            >
                                                                <Check className="size-3 text-emerald-600" />
                                                                {srv.name} ({srv.code})
                                                            </span>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    <p className="text-[11px] text-muted-foreground italic">
                                                        Belum ada layanan yang terhubung ke unit kerja ini.
                                                    </p>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground p-4 text-center bg-white/30 rounded-xl border border-dashed">
                                    Pegawai belum terdaftar di unit kerja mana pun.
                                </p>
                            )}
                        </div>

                        {/* Section: Layanan yang Dikelola (Otomatis dari Unit Kerja) */}
                        <div className="space-y-3">
                            <h2 className="font-semibold text-foreground text-sm flex items-center justify-between border-b pb-2">
                                <span>Layanan yang Dikelola ({handledServices.length})</span>
                                <Badge variant="outline" className="text-[10px] font-normal">
                                    Service → Team → Staff
                                </Badge>
                            </h2>

                            {handledServices.length > 0 ? (
                                <div className="space-y-1.5">
                                    {handledServices.map((srv) => (
                                        <div
                                            key={srv.code}
                                            className="flex items-center justify-between p-2.5 rounded-lg bg-white/50 border text-xs"
                                        >
                                            <div>
                                                <p className="font-medium text-foreground">{srv.name}</p>
                                                <p className="font-mono text-[10px] text-muted-foreground">
                                                    {srv.code} • Via {srv.teamNames.join(', ')}
                                                </p>
                                            </div>
                                            <Badge variant="outline" className="text-[10px] border-emerald-300 text-emerald-800 bg-emerald-50">
                                                Aktif
                                            </Badge>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground p-4 text-center bg-white/30 rounded-xl">
                                    Tidak ada layanan aktif. Layanan otomatis mengikuti penugasan Unit Kerja pegawai.
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus pegawai "${staff.name}"?`}
                confirmText="Hapus"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
