import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Check,
    Layers,
    Search,
    Shield,
    UserCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginatedData } from '@/types';

type ServiceStaff = {
    id: string;
    name: string;
    email: string;
};

type LeaderStaff = {
    id: string;
    name: string;
    email: string;
};

type OwnerTeam = {
    id: string;
    code: string;
    name: string;
    leader?: LeaderStaff | null;
    staff_count: number;
    staff: ServiceStaff[];
};

type SupportingTeam = {
    id: string;
    code: string;
    name: string;
    leader?: LeaderStaff | null;
};

type ServiceOwnershipItem = {
    id: string;
    code: string;
    name: string;
    workflow_type: string | null;
    queue_prefix: string | null;
    is_leadership: boolean;
    owner_team: OwnerTeam | null;
    supporting_teams: SupportingTeam[];
};

type AvailableTeam = {
    id: string;
    code: string;
    name: string;
    leader?: LeaderStaff | null;
};

type Props = {
    services: PaginatedData<ServiceOwnershipItem>;
    filters: {
        search?: string;
    };
    availableTeams: AvailableTeam[];
};

export default function ServiceOwnershipIndex({
    services,
    filters,
    availableTeams,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [manageModalOpen, setManageModalOpen] = useState(false);
    const [selectedService, setSelectedService] =
        useState<ServiceOwnershipItem | null>(null);
    const [selectedTeamId, setSelectedTeamId] = useState('');
    const [selectedHandlerTeamIds, setSelectedHandlerTeamIds] = useState<
        string[]
    >([]);
    const [teamSearch, setTeamSearch] = useState('');
    const [formError, setFormError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/service-ownership',
            { search: search || undefined },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const openManageModal = (service: ServiceOwnershipItem) => {
        setSelectedService(service);
        setSelectedTeamId(service.owner_team?.id || '');
        setSelectedHandlerTeamIds(service.supporting_teams.map((t) => t.id));
        setTeamSearch('');
        setFormError(null);
        setManageModalOpen(true);
    };

    const toggleHandlerTeam = (teamId: string) => {
        setSelectedHandlerTeamIds((prev) => {
            const next = prev.includes(teamId)
                ? prev.filter((id) => id !== teamId)
                : [...prev, teamId];

            if (!next.includes(selectedTeamId)) {
                setSelectedTeamId(next[0] || '');
            }

            return next;
        });
    };

    const handleUpdate = (e: React.FormEvent) => {
        e.preventDefault();

        if (
            !selectedService ||
            !selectedTeamId ||
            selectedHandlerTeamIds.length === 0
        ) {
            return;
        }

        if (!selectedHandlerTeamIds.includes(selectedTeamId)) {
            toast.error(
                'Unit kerja penanggung jawab (owner) wajib termasuk dalam tim pengampu layanan.',
            );

            return;
        }

        setProcessing(true);
        setFormError(null);

        router.put(
            `/service-ownership/${selectedService.id}`,
            {
                team_id: selectedTeamId,
                handler_team_ids: selectedHandlerTeamIds,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setManageModalOpen(false);
                    toast.success(
                        'Penanggung jawab & tim pengampu layanan berhasil diperbarui.',
                    );
                },
                onError: (errors) => {
                    const message =
                        errors.handler_team_ids ||
                        errors.team_id ||
                        Object.values(errors)[0] ||
                        'Gagal memperbarui penanggung jawab.';
                    setFormError(message);
                    toast.error(message);
                },
                onFinish: () => {
                    setProcessing(false);
                },
            },
        );
    };

    const filteredAvailableTeams = availableTeams.filter(
        (t) =>
            t.name.toLowerCase().includes(teamSearch.toLowerCase().trim()) ||
            t.code.toLowerCase().includes(teamSearch.toLowerCase().trim()),
    );

    return (
        <AdminDashboardLayout>
            <Head title="Penanggung Jawab Layanan" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
                {/* Header */}
                <header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 items-start gap-3 sm:items-center">
                            <Button
                                variant="outline"
                                size="icon"
                                asChild
                                className="h-9 w-9 shrink-0 rounded-xl shadow-sm"
                            >
                                <Link href="/services">
                                    <ArrowLeft className="h-4 w-4" />
                                    <span className="sr-only">
                                        Kembali ke Layanan
                                    </span>
                                </Link>
                            </Button>
                            <div className="min-w-0 flex-1">
                                <h1 className="text-xl font-bold tracking-tight break-words text-foreground sm:text-2xl">
                                    Penanggung Jawab Layanan
                                </h1>
                                <p className="mt-0.5 text-xs break-words text-muted-foreground sm:text-sm">
                                    Tetapkan unit kerja penanggung jawab (owner)
                                    dan tim pengampu aktif layanan.
                                </p>
                            </div>
                        </div>
                    </div>
                </header>

                {/* Filter and Search Bar */}
                <form
                    onSubmit={handleSearch}
                    className="flex flex-col gap-3 rounded-2xl bg-[#f0f2f5] p-4 shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)] sm:flex-row sm:items-center"
                >
                    <div className="relative min-w-0 flex-1">
                        <Search className="absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama atau kode layanan..."
                            className="h-10 pl-10 text-sm"
                        />
                    </div>
                    <Button
                        type="submit"
                        className="h-10 w-full shrink-0 px-5 sm:w-auto"
                    >
                        Cari Layanan
                    </Button>
                </form>

                {/* Grid Cards */}
                {services.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                        {services.data.map((item) => (
                            <div
                                key={item.id}
                                className="flex min-w-0 flex-col justify-between rounded-2xl border border-white/60 bg-[#f0f2f5] p-4 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] transition-all duration-200 sm:p-5"
                            >
                                <div className="min-w-0 space-y-3">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {item.is_leadership && (
                                                    <Shield className="h-4 w-4 shrink-0 text-amber-600" />
                                                )}
                                                <h3 className="text-sm font-semibold break-words text-foreground sm:text-base">
                                                    {item.name}
                                                </h3>
                                            </div>
                                            <p className="mt-0.5 font-mono text-xs break-all text-muted-foreground">
                                                Kode: {item.code}{' '}
                                                {item.queue_prefix
                                                    ? `· Tiket: [A/W]${item.queue_prefix}-xx`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="shrink-0">
                                            {item.is_leadership ? (
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 border-amber-300 bg-amber-50 text-[10px] text-amber-800"
                                                >
                                                    Pimpinan
                                                </Badge>
                                            ) : (
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 border-sky-300 bg-sky-50 text-[10px] text-sky-800"
                                                >
                                                    Umum
                                                </Badge>
                                            )}
                                        </div>
                                    </div>

                                    <div className="space-y-2.5 rounded-xl bg-white/40 p-3 text-xs shadow-inner sm:p-3.5">
                                        <div className="flex flex-col gap-0.5 sm:flex-row sm:items-start sm:justify-between sm:gap-2">
                                            <span className="shrink-0 text-muted-foreground">
                                                Unit Penanggung Jawab:
                                            </span>
                                            {item.owner_team ? (
                                                <span className="min-w-0 text-left font-medium break-words text-foreground sm:text-right">
                                                    {item.owner_team.name} (
                                                    {item.owner_team.code})
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 text-left font-semibold text-rose-600 sm:text-right">
                                                    <AlertTriangle className="h-3 w-3 shrink-0" />{' '}
                                                    Belum diatur
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex flex-col gap-0.5 sm:flex-row sm:items-start sm:justify-between sm:gap-2">
                                            <span className="shrink-0 text-muted-foreground">
                                                Penanggung Jawab Awal (Ketua
                                                Tim):
                                            </span>
                                            {item.owner_team?.leader ? (
                                                <span className="inline-flex min-w-0 items-center gap-1 text-left font-medium break-words text-foreground sm:text-right">
                                                    <UserCheck className="size-3 shrink-0 text-emerald-600" />
                                                    <span className="break-words">
                                                        {
                                                            item.owner_team
                                                                .leader.name
                                                        }
                                                    </span>
                                                </span>
                                            ) : (
                                                <span className="text-left text-xs text-amber-700 italic sm:text-right">
                                                    Belum ada ketua tim
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex flex-col gap-0.5 sm:flex-row sm:items-start sm:justify-between sm:gap-2">
                                            <span className="shrink-0 text-muted-foreground">
                                                Jumlah Pegawai Unit Owner:
                                            </span>
                                            <span className="text-left font-medium text-foreground sm:text-right">
                                                {item.owner_team
                                                    ? `${item.owner_team.staff_count} orang`
                                                    : '0 orang'}
                                            </span>
                                        </div>

                                        {/* Handler Teams */}
                                        <div className="space-y-1.5 border-t border-border/40 pt-2">
                                            <div className="flex items-center justify-between text-[11px]">
                                                <span className="font-medium text-muted-foreground">
                                                    Tim Pengampu Layanan (
                                                    {
                                                        item.supporting_teams
                                                            .length
                                                    }
                                                    ):
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {item.supporting_teams.length >
                                                0 ? (
                                                    item.supporting_teams.map(
                                                        (t) => {
                                                            const isOwner =
                                                                item.owner_team
                                                                    ?.id ===
                                                                t.id;

                                                            return (
                                                                <span
                                                                    key={t.id}
                                                                    className={`inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11px] font-medium break-words shadow-sm ${
                                                                        isOwner
                                                                            ? 'border border-primary/30 bg-primary/10 font-semibold text-primary'
                                                                            : 'border border-border/50 bg-white/70 text-foreground'
                                                                    }`}
                                                                    title={
                                                                        t.leader
                                                                            ? `Ketua: ${t.leader.name}`
                                                                            : undefined
                                                                    }
                                                                >
                                                                    <span className="break-words">
                                                                        {t.name}
                                                                    </span>
                                                                    <span className="font-mono text-[10px] text-muted-foreground">
                                                                        (
                                                                        {t.code}
                                                                        )
                                                                    </span>
                                                                    {isOwner && (
                                                                        <span className="py-0.2 rounded bg-primary/20 px-1 text-[9px] font-bold text-primary">
                                                                            Owner
                                                                        </span>
                                                                    )}
                                                                </span>
                                                            );
                                                        },
                                                    )
                                                ) : (
                                                    <span className="text-[11px] text-rose-600 italic">
                                                        Belum ada tim pengampu
                                                        aktif
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Staff snippet */}
                                    {item.owner_team &&
                                        item.owner_team.staff.length > 0 && (
                                            <div className="space-y-1">
                                                <p className="text-[11px] font-medium text-muted-foreground">
                                                    Pegawai Penanggung Jawab:
                                                </p>
                                                <div className="flex flex-wrap gap-1">
                                                    {item.owner_team.staff
                                                        .slice(0, 3)
                                                        .map((st) => (
                                                            <span
                                                                key={st.id}
                                                                className="inline-flex max-w-full min-w-0 items-center gap-1 rounded-md bg-white/70 px-2 py-0.5 text-[11px] font-medium text-foreground shadow-sm"
                                                            >
                                                                <Check className="h-3 w-3 shrink-0 text-emerald-600" />
                                                                <span className="break-words">
                                                                    {st.name}
                                                                </span>
                                                            </span>
                                                        ))}
                                                    {item.owner_team.staff
                                                        .length > 3 && (
                                                        <span className="shrink-0 rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                            +
                                                            {item.owner_team
                                                                .staff.length -
                                                                3}{' '}
                                                            lainnya
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                    {item.owner_team &&
                                        item.owner_team.staff_count === 0 && (
                                            <p className="flex items-center gap-1 text-[11px] text-amber-700">
                                                <AlertTriangle className="h-3 w-3 shrink-0" />
                                                Unit kerja belum memiliki
                                                pegawai aktif.
                                            </p>
                                        )}
                                </div>

                                <div className="mt-4 border-t border-muted/30 pt-3">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="min-h-9 w-full justify-center shadow-sm"
                                        onClick={() => openManageModal(item)}
                                    >
                                        <Users className="mr-1.5 h-3.5 w-3.5 shrink-0" />
                                        <span className="text-center break-words">
                                            Kelola Penanggung Jawab & Pengampu
                                        </span>
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center rounded-2xl bg-[#f0f2f5] p-12 text-center shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)]">
                        <Layers className="mb-3 h-10 w-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">
                            Tidak ada layanan ditemukan
                        </h3>
                        <p className="text-sm text-muted-foreground">
                            Coba ubah kata kunci pencarian Anda.
                        </p>
                    </div>
                )}

                {/* Pagination */}
                {services.total > services.per_page && (
                    <div className="mt-6">
                        <Pagination
                            links={services.links}
                            from={services.from}
                            to={services.to}
                            total={services.total}
                        />
                    </div>
                )}
            </div>

            {/* Manage Ownership & Handler Teams Dialog */}
            <Dialog
                open={manageModalOpen}
                onOpenChange={(open) => !processing && setManageModalOpen(open)}
            >
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="text-lg font-bold">
                            Kelola Penanggung Jawab & Tim Pengampu
                        </DialogTitle>
                        <DialogDescription className="text-xs text-muted-foreground">
                            Tentukan tim-tim pengampu yang berwenang menangani
                            tiket, serta tetapkan unit kerja penanggung jawab
                            utama (owner).
                        </DialogDescription>
                    </DialogHeader>

                    {selectedService && (
                        <form onSubmit={handleUpdate} className="space-y-4">
                            <div className="space-y-1.5 rounded-xl border bg-muted/30 p-3 text-xs">
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between">
                                    <span className="shrink-0 text-muted-foreground">
                                        Layanan:
                                    </span>
                                    <span className="text-left font-semibold break-words text-foreground sm:text-right">
                                        {selectedService.name}
                                    </span>
                                </div>
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between">
                                    <span className="shrink-0 text-muted-foreground">
                                        Kode Layanan:
                                    </span>
                                    <span className="text-left font-mono text-foreground sm:text-right">
                                        {selectedService.code}
                                    </span>
                                </div>
                            </div>

                            {/* Select Handler Teams (Multi-select) */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <Label
                                        htmlFor="handler-teams-search"
                                        className="text-xs font-semibold"
                                    >
                                        Tim Pengampu Layanan (
                                        {selectedHandlerTeamIds.length} dipilih)
                                    </Label>
                                    <span className="text-[11px] text-muted-foreground">
                                        Wajib minimal satu tim
                                    </span>
                                </div>

                                <Input
                                    id="handler-teams-search"
                                    type="search"
                                    value={teamSearch}
                                    onChange={(e) =>
                                        setTeamSearch(e.target.value)
                                    }
                                    placeholder="Cari tim pengampu (nama atau kode)..."
                                    className="h-9 text-xs"
                                    disabled={processing}
                                />

                                <div className="max-h-48 space-y-1 overflow-y-auto rounded-xl border bg-white/50 p-2">
                                    {filteredAvailableTeams.length > 0 ? (
                                        filteredAvailableTeams.map((team) => {
                                            const isChecked =
                                                selectedHandlerTeamIds.includes(
                                                    team.id,
                                                );
                                            const isSekpriProtected =
                                                selectedService.is_leadership &&
                                                team.code === 'SEKPRI';
                                            const isCurrentOwner =
                                                selectedTeamId === team.id;

                                            return (
                                                <div
                                                    key={team.id}
                                                    onClick={() => {
                                                        if (
                                                            processing ||
                                                            (isSekpriProtected &&
                                                                isChecked)
                                                        ) {
                                                            return;
                                                        }

                                                        toggleHandlerTeam(
                                                            team.id,
                                                        );
                                                    }}
                                                    className={`flex cursor-pointer items-start justify-between gap-2 rounded-lg p-2 text-xs transition-colors ${
                                                        isChecked
                                                            ? 'bg-primary/10 font-medium text-primary'
                                                            : 'text-foreground hover:bg-muted/60'
                                                    }`}
                                                >
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="font-semibold break-words">
                                                                {team.name}
                                                            </span>
                                                            <span className="font-mono text-[10px] text-muted-foreground">
                                                                ({team.code})
                                                            </span>
                                                            {isCurrentOwner && (
                                                                <span className="rounded bg-primary/20 px-1 py-0.5 text-[9px] font-bold text-primary">
                                                                    Owner
                                                                </span>
                                                            )}
                                                        </div>
                                                        <p className="mt-0.5 text-[11px] break-words text-muted-foreground">
                                                            {team.leader
                                                                ? `Ketua: ${team.leader.name}`
                                                                : 'Tanpa Ketua'}
                                                        </p>
                                                    </div>
                                                    <div
                                                        className={`mt-0.5 flex size-4 shrink-0 items-center justify-center rounded border ${
                                                            isChecked
                                                                ? 'border-primary bg-primary text-white'
                                                                : 'border-muted-foreground/40'
                                                        }`}
                                                    >
                                                        {isChecked && (
                                                            <Check className="size-3" />
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })
                                    ) : (
                                        <p className="p-3 text-center text-xs text-muted-foreground">
                                            Tidak ada tim kerja sesuai
                                            pencarian.
                                        </p>
                                    )}
                                </div>
                                {selectedHandlerTeamIds.length === 0 && (
                                    <p className="text-[11px] font-medium text-destructive">
                                        Pilih minimal satu tim pengampu layanan.
                                    </p>
                                )}
                            </div>

                            {/* Select Owner Team */}
                            <div className="space-y-2">
                                <Label
                                    htmlFor="owner-team"
                                    className="text-xs font-semibold"
                                >
                                    Unit Kerja Penanggung Jawab Utama (Owner)
                                </Label>
                                <Select
                                    value={selectedTeamId}
                                    onValueChange={setSelectedTeamId}
                                    disabled={
                                        processing ||
                                        (selectedService.is_leadership &&
                                            selectedService.owner_team?.code ===
                                                'SEKPRI')
                                    }
                                >
                                    <SelectTrigger
                                        id="owner-team"
                                        className="w-full text-xs"
                                    >
                                        <SelectValue placeholder="Pilih unit kerja penanggung jawab" />
                                    </SelectTrigger>
                                    <SelectContent className="max-h-56">
                                        {availableTeams
                                            .filter((team) =>
                                                selectedHandlerTeamIds.includes(
                                                    team.id,
                                                ),
                                            )
                                            .map((team) => (
                                                <SelectItem
                                                    key={team.id}
                                                    value={team.id}
                                                    className="text-xs"
                                                >
                                                    {team.code} · {team.name}
                                                    {team.leader
                                                        ? ` (Ketua: ${team.leader.name})`
                                                        : ' (Tanpa Ketua)'}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                                {selectedHandlerTeamIds.length > 0 &&
                                    !selectedHandlerTeamIds.includes(
                                        selectedTeamId,
                                    ) && (
                                        <p className="text-[11px] font-medium text-destructive">
                                            Unit owner wajib dipilih dari salah
                                            satu tim pengampu yang aktif di
                                            atas.
                                        </p>
                                    )}
                                {selectedService.is_leadership && (
                                    <p className="text-[11px] text-amber-700">
                                        Unit kerja layanan Korespondensi
                                        Pimpinan terproteksi khusus (SEKPRI).
                                    </p>
                                )}
                            </div>

                            {formError && (
                                <p className="text-xs font-medium text-destructive">
                                    {formError}
                                </p>
                            )}

                            <DialogFooter className="gap-2 pt-2 sm:gap-0">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => setManageModalOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        !selectedTeamId ||
                                        selectedHandlerTeamIds.length === 0 ||
                                        !selectedHandlerTeamIds.includes(
                                            selectedTeamId,
                                        )
                                    }
                                >
                                    {processing
                                        ? 'Menyimpan...'
                                        : 'Simpan Perubahan'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AdminDashboardLayout>
    );
}
