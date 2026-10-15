import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPen } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position, Staff } from '@/types';

type AvailableTeam = {
    id: string;
    code: string;
    name: string;
    active_services?: Array<{ id: string; code: string; name: string }>;
    services?: Array<{ id: string; code: string; name: string }>;
};

type Props = {
    staff: Staff;
    positions: Position[];
    teams?: AvailableTeam[];
};

export default function StaffEdit({
    staff,
    positions = [],
    teams = [],
}: Props) {
    const initialTeams = staff.teams ?? staff.active_teams ?? [];
    const initialTeamIds = initialTeams
        .map((t) => t.id)
        .filter(Boolean) as string[];

    const { data, setData, put, processing, errors, setError, clearErrors } =
        useForm({
            position_id: staff.position_id || '',
            name: staff.name,
            email: staff.email,
            phone: staff.phone || '',
            is_active: staff.is_active,
            team_ids: initialTeamIds,
        });

    const handleTeamToggle = (teamId: string, checked: boolean) => {
        if (checked) {
            setData('team_ids', [...data.team_ids, teamId]);
        } else {
            setData(
                'team_ids',
                data.team_ids.filter((id) => id !== teamId),
            );
        }
    };

    const selectedTeams = teams.filter((t) => data.team_ids.includes(t.id));
    const derivedServices = new Map<string, { code: string; name: string; teamNames: string[] }>();

    selectedTeams.forEach((team) => {
        const srvs = team.active_services ?? team.services ?? [];
        srvs.forEach((srv) => {
            const existing = derivedServices.get(srv.code);

            if (existing) {
                if (!existing.teamNames.includes(team.name)) {
                    existing.teamNames.push(team.name);
                }
            } else {
                derivedServices.set(srv.code, {
                    code: srv.code,
                    name: srv.name,
                    teamNames: [team.name],
                });
            }
        });
    });
    const derivedServicesList = Array.from(derivedServices.values());

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        clearErrors();

        if (!data.position_id) {
            setError('position_id', 'Jabatan wajib dipilih.');

            return;
        }

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');

            return;
        }

        put(`/staff/${staff.id}`, {
            onSuccess: () => {
                toast.success('Pegawai berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${staff.name} - Manajemen Pegawai`} />

            <div className="space-y-6">
                <div className="flex items-center gap-3">
                    <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                        <Link href="/staff">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Kembali</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Ubah Data Pegawai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Perbarui identitas, kontak, jabatan, dan penugasan unit kerja untuk {staff.name}.
                        </p>
                    </div>
                </div>

                <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)]">
                    <form onSubmit={handleSubmit} className="space-y-6 max-w-2xl">
                        <div className="space-y-4">
                            <div>
                                <Label htmlFor="name" className="text-xs font-semibold">
                                    Nama Lengkap <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Contoh: Anis Apriliawati"
                                    className="mt-1.5 h-10 text-sm"
                                    disabled={processing}
                                />
                                <InputError message={errors.name} className="mt-1" />
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="email" className="text-xs font-semibold">
                                        Email Kedinasan <span className="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="nama@ditdaya.kemdiktisaintek.go.id"
                                        className="mt-1.5 h-10 text-sm"
                                        disabled={processing}
                                    />
                                    <InputError message={errors.email} className="mt-1" />
                                </div>

                                <div>
                                    <Label htmlFor="phone" className="text-xs font-semibold">
                                        Nomor Telepon
                                    </Label>
                                    <Input
                                        id="phone"
                                        type="tel"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', e.target.value)}
                                        placeholder="081234567890"
                                        className="mt-1.5 h-10 text-sm"
                                        disabled={processing}
                                    />
                                    <InputError message={errors.phone} className="mt-1" />
                                </div>
                            </div>

                            <div>
                                <Label htmlFor="position" className="text-xs font-semibold">
                                    Jabatan <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.position_id}
                                    onValueChange={(value) => setData('position_id', value)}
                                    disabled={processing}
                                >
                                    <SelectTrigger id="position" className="mt-1.5 h-10 text-sm">
                                        <SelectValue placeholder="Pilih jabatan pegawai" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {positions.map((position) => (
                                            <SelectItem key={position.id} value={position.id}>
                                                {position.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.position_id} className="mt-1" />
                            </div>

                            <div className="rounded-xl border bg-white/40 p-4 space-y-2">
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData('is_active', Boolean(checked))
                                        }
                                        disabled={processing}
                                    />
                                    <Label htmlFor="is_active" className="text-xs font-medium cursor-pointer">
                                        Pegawai aktif bertugas
                                    </Label>
                                </div>
                                <p className="text-[11px] text-muted-foreground ml-6">
                                    Pegawai yang non-aktif tidak akan muncul di daftar pilihan penugasan rapat/kunjungan baru.
                                </p>
                            </div>

                            {/* Section: Unit Kerja Pegawai */}
                            <div className="space-y-3 pt-2">
                                <div>
                                    <Label className="text-xs font-semibold text-foreground">
                                        Unit Kerja Pegawai
                                    </Label>
                                    <p className="text-xs text-muted-foreground mt-0.5">
                                        Pilih unit kerja (tim kerja) yang menaungi pegawai. Layanan yang ditangani otomatis mengikuti unit kerja yang dipilih.
                                    </p>
                                </div>

                                {teams.length > 0 ? (
                                    <div className="max-h-60 overflow-y-auto rounded-xl border bg-white/40 p-3 space-y-2.5">
                                        {teams.map((team) => {
                                            const isSelected = data.team_ids.includes(team.id);
                                            const teamServices = team.active_services ?? team.services ?? [];

                                            return (
                                                <div
                                                    key={team.id}
                                                    className={`flex items-start space-x-3 rounded-lg border p-3 transition-colors ${
                                                        isSelected
                                                            ? 'border-primary/40 bg-primary/5'
                                                            : 'border-border/60 bg-white/60 hover:bg-white/80'
                                                    }`}
                                                >
                                                    <Checkbox
                                                        id={`team-${team.id}`}
                                                        checked={isSelected}
                                                        onCheckedChange={(checked) =>
                                                            handleTeamToggle(team.id, Boolean(checked))
                                                        }
                                                        disabled={processing}
                                                        className="mt-0.5"
                                                    />
                                                    <div className="flex-1 text-xs">
                                                        <Label
                                                            htmlFor={`team-${team.id}`}
                                                            className="font-semibold text-foreground cursor-pointer flex items-center justify-between"
                                                        >
                                                            <span>
                                                                [{team.code}] {team.name}
                                                            </span>
                                                            <span className="font-normal text-[11px] text-muted-foreground">
                                                                {teamServices.length} layanan terikat
                                                            </span>
                                                        </Label>
                                                        {teamServices.length > 0 && (
                                                            <div className="flex flex-wrap gap-1 mt-2">
                                                                {teamServices.map((srv) => (
                                                                    <span
                                                                        key={srv.code}
                                                                        className="inline-flex items-center rounded-md bg-muted px-2 py-0.5 text-[10px] text-muted-foreground"
                                                                    >
                                                                        {srv.name}
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground p-3 border rounded-xl bg-white/30">
                                        Tidak ada unit kerja aktif yang tersedia.
                                    </p>
                                )}
                                <InputError message={errors.team_ids} className="mt-1" />
                            </div>

                            {/* Section: Layanan yang Dikelola (Read-Only) */}
                            <div className="space-y-3 pt-2">
                                <div>
                                    <Label className="text-xs font-semibold text-foreground">
                                        Layanan yang Dikelola (Read-Only)
                                    </Label>
                                    <p className="text-xs text-muted-foreground mt-0.5">
                                        Daftar layanan yang otomatis ditangani pegawai berdasarkan keanggotaan unit kerja (Service → Team → Staff).
                                    </p>
                                </div>

                                {derivedServicesList.length > 0 ? (
                                    <div className="rounded-xl border bg-white/60 p-3 space-y-2">
                                        <div className="flex items-center justify-between text-xs text-muted-foreground pb-1 border-b">
                                            <span>Total Layanan: {derivedServicesList.length}</span>
                                            <span>Unit Kerja Terpilih: {selectedTeams.length}</span>
                                        </div>
                                        <div className="max-h-48 overflow-y-auto space-y-1.5 pr-1">
                                            {derivedServicesList.map((srv) => (
                                                <div
                                                    key={srv.code}
                                                    className="flex items-center justify-between p-2 rounded-lg bg-white border text-xs"
                                                >
                                                    <div>
                                                        <span className="font-medium text-foreground">{srv.name}</span>
                                                        <span className="text-[10px] text-muted-foreground block font-mono">
                                                            {srv.code} • Unit: {srv.teamNames.join(', ')}
                                                        </span>
                                                    </div>
                                                    <Badge variant="outline" className="text-[10px] text-emerald-700 border-emerald-300 bg-emerald-50">
                                                        Otomatis Terikat
                                                    </Badge>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ) : (
                                    <div className="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 text-center">
                                        <p className="text-xs text-amber-800">
                                            Pilih minimal satu unit kerja di atas untuk menghubungkan layanan yang dikelola pegawai.
                                        </p>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="flex items-center gap-3 pt-4 border-t">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="gap-2 shadow-sm"
                            >
                                {processing ? (
                                    <>
                                        <Spinner className="size-4" />
                                        Menyimpan...
                                    </>
                                ) : (
                                    <>
                                        <UserPen className="size-4" />
                                        Perbarui Pegawai
                                    </>
                                )}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                disabled={processing}
                            >
                                <Link href="/staff">Batal</Link>
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
