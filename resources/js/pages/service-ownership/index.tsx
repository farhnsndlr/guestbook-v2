import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    Layers,
    Search,
    Shield,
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

type OwnerTeam = {
    id: string;
    code: string;
    name: string;
    staff_count: number;
    staff: ServiceStaff[];
};

type SupportingTeam = {
    id: string;
    code: string;
    name: string;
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
};

type AvailableStaff = {
    id: string;
    name: string;
    email: string;
};

type Props = {
    services: PaginatedData<ServiceOwnershipItem>;
    filters: {
        search?: string;
    };
    availableTeams: AvailableTeam[];
    availableStaff: AvailableStaff[];
};

export default function ServiceOwnershipIndex({
    services,
    filters,
    availableTeams,
    availableStaff,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [manageModalOpen, setManageModalOpen] = useState(false);
    const [selectedService, setSelectedService] = useState<ServiceOwnershipItem | null>(null);
    const [selectedTeamId, setSelectedTeamId] = useState('');
    const [selectedStaffIds, setSelectedStaffIds] = useState<string[]>([]);
    const [staffSearch, setStaffSearch] = useState('');
    const [processing, setProcessing] = useState(false);

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/service-ownership', { search: search || undefined }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const openManageModal = (service: ServiceOwnershipItem) => {
        setSelectedService(service);
        setSelectedTeamId(service.owner_team?.id || '');
        setSelectedStaffIds(service.owner_team?.staff.map((s) => s.id) || []);
        setStaffSearch('');
        setManageModalOpen(true);
    };

    const toggleStaff = (staffId: string) => {
        setSelectedStaffIds((prev) =>
            prev.includes(staffId)
                ? prev.filter((id) => id !== staffId)
                : [...prev, staffId],
        );
    };

    const handleUpdate = (e: React.FormEvent) => {
        e.preventDefault();

        if (!selectedService || !selectedTeamId) {
            return;
        }

        setProcessing(true);
        router.put(
            `/service-ownership/${selectedService.id}`,
            {
                team_id: selectedTeamId,
                staff_ids: selectedStaffIds,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setManageModalOpen(false);
                    toast.success('Penanggung jawab layanan berhasil diperbarui.');
                },
                onError: (errors) => {
                    const message = Object.values(errors)[0] || 'Gagal memperbarui penanggung jawab.';
                    toast.error(message);
                },
                onFinish: () => {
                    setProcessing(false);
                },
            },
        );
    };

    const filteredAvailableStaff = availableStaff.filter((s) =>
        s.name.toLowerCase().includes(staffSearch.toLowerCase().trim()) ||
        s.email.toLowerCase().includes(staffSearch.toLowerCase().trim())
    );

    return (
        <AdminDashboardLayout>
            <Head title="Penanggung Jawab Layanan" />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Penanggung Jawab Layanan
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola relasi kepemilikan unit kerja dan delegasi pegawai untuk seluruh layanan Ditdaya.
                        </p>
                    </div>
                </div>

                {/* Filter and Search Bar */}
                <form
                    onSubmit={handleSearch}
                    className="flex flex-col gap-3 rounded-2xl bg-[#f0f2f5] p-4 shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)] sm:flex-row sm:items-center"
                >
                    <div className="relative flex-1">
                        <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama atau kode layanan..."
                            className="h-10 pl-10 text-sm"
                        />
                    </div>
                    <Button type="submit" className="h-10 px-5">
                        Cari Layanan
                    </Button>
                </form>

                {/* Grid Cards */}
                {services.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                        {services.data.map((item) => (
                            <div
                                key={item.id}
                                className="flex flex-col justify-between rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] transition-all duration-200"
                            >
                                <div className="space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="flex items-center gap-1.5">
                                                {item.is_leadership && (
                                                    <Shield className="h-4 w-4 text-amber-600" />
                                                )}
                                                <h3 className="font-semibold text-foreground">
                                                    {item.name}
                                                </h3>
                                            </div>
                                            <p className="font-mono text-xs text-muted-foreground">
                                                Kode: {item.code} {item.queue_prefix ? `· Tiket: [A/W]${item.queue_prefix}-xx` : ''}
                                            </p>
                                        </div>
                                        {item.is_leadership ? (
                                            <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-800 text-[10px]">
                                                Pimpinan
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline" className="border-sky-300 bg-sky-50 text-sky-800 text-[10px]">
                                                Umum
                                            </Badge>
                                        )}
                                    </div>

                                    <div className="space-y-2 rounded-xl bg-white/40 p-3 text-xs shadow-inner">
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">Unit Penanggung Jawab:</span>
                                            {item.owner_team ? (
                                                <span className="font-medium text-foreground">
                                                    {item.owner_team.name} ({item.owner_team.code})
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 font-semibold text-rose-600">
                                                    <AlertTriangle className="h-3 w-3" /> Belum diatur
                                                </span>
                                            )}
                                        </div>

                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">Jumlah Pegawai:</span>
                                            <span className="font-medium text-foreground">
                                                {item.owner_team ? `${item.owner_team.staff_count} orang` : '0 orang'}
                                            </span>
                                        </div>
                                    </div>

                                    {/* Staff snippet */}
                                    {item.owner_team && item.owner_team.staff.length > 0 && (
                                        <div className="space-y-1">
                                            <p className="text-[11px] font-medium text-muted-foreground">
                                                Pegawai Penanggung Jawab:
                                            </p>
                                            <div className="flex flex-wrap gap-1">
                                                {item.owner_team.staff.slice(0, 3).map((st) => (
                                                    <span
                                                        key={st.id}
                                                        className="inline-flex items-center gap-1 rounded-md bg-white/70 px-2 py-0.5 text-[11px] font-medium text-foreground shadow-sm"
                                                    >
                                                        <Check className="h-3 w-3 text-emerald-600" />
                                                        {st.name}
                                                    </span>
                                                ))}
                                                {item.owner_team.staff.length > 3 && (
                                                    <span className="rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                        +{item.owner_team.staff.length - 3} lainnya
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {item.owner_team && item.owner_team.staff_count === 0 && (
                                        <p className="flex items-center gap-1 text-[11px] text-amber-700">
                                            <AlertTriangle className="h-3 w-3" />
                                            Unit kerja belum memiliki pegawai aktif.
                                        </p>
                                    )}
                                </div>

                                <div className="mt-4 pt-3 border-t border-muted/30">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="w-full justify-center shadow-sm"
                                        onClick={() => openManageModal(item)}
                                    >
                                        <Users className="mr-1.5 h-3.5 w-3.5" />
                                        Kelola Penanggung Jawab
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center rounded-2xl bg-[#f0f2f5] p-12 text-center shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)]">
                        <Layers className="mb-3 h-10 w-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">Tidak ada layanan ditemukan</h3>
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

            {/* Manage Ownership Dialog */}
            <Dialog
                open={manageModalOpen}
                onOpenChange={(open) => !processing && setManageModalOpen(open)}
            >
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Kelola Penanggung Jawab Layanan</DialogTitle>
                        <DialogDescription>
                            Atur unit kerja utama dan delegasi pegawai penanggung jawab layanan.
                        </DialogDescription>
                    </DialogHeader>

                    {selectedService && (
                        <form onSubmit={handleUpdate} className="space-y-4">
                            <div className="rounded-xl border bg-muted/30 p-3 text-xs space-y-1">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Layanan:</span>
                                    <span className="font-semibold text-foreground">{selectedService.name}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Kode Layanan:</span>
                                    <span className="font-mono text-foreground">{selectedService.code}</span>
                                </div>
                            </div>

                            {/* Select Owner Team */}
                            <div className="space-y-2">
                                <Label htmlFor="owner-team">Unit Kerja Penanggung Jawab</Label>
                                <Select
                                    value={selectedTeamId}
                                    onValueChange={setSelectedTeamId}
                                    disabled={processing || (selectedService.is_leadership && selectedService.owner_team?.code === 'SEKPRI')}
                                >
                                    <SelectTrigger id="owner-team" className="w-full">
                                        <SelectValue placeholder="Pilih unit kerja penanggung jawab" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableTeams.map((team) => (
                                            <SelectItem key={team.id} value={team.id}>
                                                {team.code} · {team.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {selectedService.is_leadership && (
                                    <p className="text-[11px] text-amber-700">
                                        Unit kerja layanan Korespondensi Pimpinan terproteksi khusus (SEKPRI).
                                    </p>
                                )}
                            </div>

                            {/* Select Staff Members */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <Label>Daftar Pegawai Anggota</Label>
                                    <span className="text-xs text-muted-foreground">
                                        {selectedStaffIds.length} dipilih
                                    </span>
                                </div>

                                <Input
                                    type="search"
                                    value={staffSearch}
                                    onChange={(e) => setStaffSearch(e.target.value)}
                                    placeholder="Cari pegawai..."
                                    className="h-9 text-xs"
                                    disabled={processing}
                                />

                                <div className="max-h-52 overflow-y-auto rounded-xl border bg-white/50 p-2 space-y-1">
                                    {filteredAvailableStaff.length > 0 ? (
                                        filteredAvailableStaff.map((staff) => {
                                            const isChecked = selectedStaffIds.includes(staff.id);

                                            return (
                                                <div
                                                    key={staff.id}
                                                    onClick={() => !processing && toggleStaff(staff.id)}
                                                    className={`flex cursor-pointer items-center justify-between rounded-lg px-3 py-2 text-xs transition-colors ${
                                                        isChecked
                                                            ? 'bg-primary/10 text-primary font-medium'
                                                            : 'hover:bg-muted/60 text-foreground'
                                                    }`}
                                                >
                                                    <div>
                                                        <p className="font-medium">{staff.name}</p>
                                                        <p className="text-[11px] text-muted-foreground">{staff.email}</p>
                                                    </div>
                                                    <div className={`flex size-4 items-center justify-center rounded border ${
                                                        isChecked ? 'border-primary bg-primary text-white' : 'border-muted-foreground/40'
                                                    }`}>
                                                        {isChecked && <Check className="size-3" />}
                                                    </div>
                                                </div>
                                            );
                                        })
                                    ) : (
                                        <p className="p-3 text-center text-xs text-muted-foreground">
                                            Pegawai tidak ditemukan.
                                        </p>
                                    )}
                                </div>
                                <p className="text-[11px] text-muted-foreground">
                                    Pegawai yang dipilih akan terdaftar sebagai anggota aktif unit kerja penanggung jawab.
                                </p>
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0 pt-2">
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
                                    disabled={processing || !selectedTeamId}
                                >
                                    Simpan Perubahan
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AdminDashboardLayout>
    );
}
