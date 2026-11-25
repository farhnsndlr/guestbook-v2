import { Link, useForm } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    Crown,
    Search,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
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
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';

export type StaffOption = {
    id: string;
    name: string;
    email?: string | null;
    is_active: boolean;
    has_user?: boolean;
    position_name?: string | null;
    active_team_code?: string | null;
};

export type ServiceOption = {
    id: string;
    code?: string | null;
    name: string;
    is_active: boolean;
};

type TeamFormData = {
    code: string;
    name: string;
    description: string;
    is_active: boolean;
    staff_ids: string[];
    leader_staff_id: string | null;
    service_ids: string[];
};

const NO_LEADER_VALUE = '__none__';

export function TeamForm({
    initial,
    staff,
    services,
    action,
    submitLabel = 'Simpan Perubahan',
}: {
    initial: TeamFormData;
    staff: StaffOption[];
    services: ServiceOption[];
    action: string;
    submitLabel?: string;
}) {
    const { data, setData, post, put, processing, errors } =
        useForm<TeamFormData>(initial);
    const [staffSearch, setStaffSearch] = useState('');
    const [serviceSearch, setServiceSearch] = useState('');

    const toggle = (
        field: 'staff_ids' | 'service_ids',
        id: string,
        checked: boolean,
    ) => {
        const current = data[field];
        const values = checked
            ? current.includes(id)
                ? current
                : [...current, id]
            : current.filter((value) => value !== id);

        setData(field, values);

        if (
            field === 'staff_ids' &&
            data.leader_staff_id &&
            !values.includes(data.leader_staff_id)
        ) {
            setData('leader_staff_id', null);
        }
    };

    const filteredStaff = useMemo(() => {
        const query = staffSearch.trim().toLowerCase();

        if (!query) {
            return staff;
        }

        return staff.filter((item) => {
            const haystack = [
                item.name,
                item.email ?? '',
                item.position_name ?? '',
                item.active_team_code ?? '',
            ]
                .join(' ')
                .toLowerCase();

            return haystack.includes(query);
        });
    }, [staff, staffSearch]);

    const filteredServices = useMemo(() => {
        const query = serviceSearch.trim().toLowerCase();

        if (!query) {
            return services;
        }

        return services.filter((item) => {
            const haystack = `${item.name} ${item.code ?? ''}`.toLowerCase();

            return haystack.includes(query);
        });
    }, [services, serviceSearch]);

    const selectedActiveStaff = useMemo(
        () =>
            staff.filter(
                (item) => item.is_active && data.staff_ids.includes(item.id),
            ),
        [staff, data.staff_ids],
    );

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (action === '/teams') {
            post(action);
        } else {
            put(action);
        }
    };

    return (
        <form onSubmit={submit} className="flex flex-col gap-5">
            {/* Section 1: Informasi Dasar Tim */}
            <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                <div className="mb-4 flex items-center gap-2">
                    <Building2 className="h-4 w-4 shrink-0 text-primary" />
                    <h2 className="text-sm font-semibold text-foreground sm:text-base">
                        Informasi Dasar Tim
                    </h2>
                </div>

                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div className="space-y-1.5">
                        <Label
                            htmlFor="code"
                            className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Kode Tim <span className="text-destructive">*</span>
                        </Label>
                        <Input
                            id="code"
                            value={data.code}
                            onChange={(e) =>
                                setData('code', e.target.value.toUpperCase())
                            }
                            placeholder="Contoh: SEKPRI"
                            className="h-10 rounded-xl border-border bg-background/70 font-mono text-sm"
                            required
                        />
                        <InputError message={errors.code} />
                    </div>

                    <div className="space-y-1.5">
                        <Label
                            htmlFor="name"
                            className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Nama Tim <span className="text-destructive">*</span>
                        </Label>
                        <Input
                            id="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder="Contoh: Sekretariat Pimpinan"
                            className="h-10 rounded-xl border-border bg-background/70 text-sm"
                            required
                        />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-1.5 md:col-span-2">
                        <Label
                            htmlFor="description"
                            className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                        >
                            Deskripsi
                        </Label>
                        <Textarea
                            id="description"
                            rows={3}
                            value={data.description}
                            onChange={(e) =>
                                setData('description', e.target.value)
                            }
                            placeholder="Jelaskan tugas pokok atau cakupan layanan tim kerja..."
                            className="min-h-[88px] resize-y rounded-xl border-border bg-background/70 text-sm"
                        />
                        <InputError message={errors.description} />
                    </div>

                    <div className="md:col-span-2">
                        <label
                            htmlFor="team_is_active"
                            className="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-background/60 p-3.5 transition-colors hover:bg-muted/40"
                        >
                            <Checkbox
                                id="team_is_active"
                                checked={data.is_active}
                                onCheckedChange={(value) =>
                                    setData('is_active', Boolean(value))
                                }
                                className="mt-0.5 shrink-0"
                            />
                            <div className="min-w-0 space-y-0.5">
                                <span className="block text-sm font-medium text-foreground">
                                    Tim aktif
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    Tim aktif dapat muncul di pencatatan
                                    kehadiran tim kerja dan penugasan layanan.
                                </span>
                            </div>
                        </label>
                    </div>
                </div>
            </section>

            {/* Section 2: Anggota Pegawai */}
            <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0 space-y-0.5">
                        <div className="flex items-center gap-2">
                            <Users className="h-4 w-4 shrink-0 text-primary" />
                            <h2 className="text-sm font-semibold text-foreground sm:text-base">
                                Anggota Pegawai
                            </h2>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Centang pegawai yang tergabung ke dalam tim kerja
                            ini. Filter pencarian hanya menyaring tampilan.
                        </p>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                        <Badge
                            variant="secondary"
                            className="border border-primary/20 bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary"
                        >
                            {data.staff_ids.length} dipilih
                        </Badge>
                        <span className="text-xs text-muted-foreground">
                            dari {staff.length} pegawai
                        </span>
                    </div>
                </div>

                <div className="relative mb-3.5">
                    <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        value={staffSearch}
                        onChange={(e) => setStaffSearch(e.target.value)}
                        placeholder="Cari nama, email, atau jabatan pegawai..."
                        aria-label="Cari anggota pegawai"
                        className="h-10 rounded-xl border-border bg-background/70 pr-9 pl-9 text-sm"
                    />
                    {staffSearch && (
                        <button
                            type="button"
                            onClick={() => setStaffSearch('')}
                            aria-label="Hapus pencarian pegawai"
                            className="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    )}
                </div>

                {filteredStaff.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-background/50 px-4 py-8 text-center text-sm text-muted-foreground">
                        {staff.length === 0
                            ? 'Belum ada data pegawai yang terdaftar.'
                            : `Tidak ada pegawai yang cocok dengan "${staffSearch}".`}
                    </div>
                ) : (
                    <div className="grid max-h-[380px] grid-cols-1 gap-2.5 overflow-y-auto pr-1 md:grid-cols-2 xl:grid-cols-3">
                        {filteredStaff.map((item) => {
                            const isChecked = data.staff_ids.includes(item.id);
                            const isDisabled = !item.is_active;

                            return (
                                <label
                                    key={item.id}
                                    className={cn(
                                        'flex min-h-[72px] items-start gap-3 rounded-xl border p-3.5 transition-all select-none',
                                        isDisabled
                                            ? 'cursor-not-allowed border-border/70 bg-muted/30 opacity-60'
                                            : isChecked
                                              ? 'cursor-pointer border-primary/50 bg-primary/5 ring-1 ring-primary/20'
                                              : 'cursor-pointer border-border bg-background/70 hover:border-primary/30 hover:bg-muted/40',
                                    )}
                                >
                                    <Checkbox
                                        disabled={isDisabled}
                                        checked={isChecked}
                                        onCheckedChange={(value) =>
                                            toggle(
                                                'staff_ids',
                                                item.id,
                                                Boolean(value),
                                            )
                                        }
                                        className="mt-0.5 shrink-0"
                                    />

                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <span className="text-sm leading-snug font-medium break-words text-foreground">
                                                {item.name}
                                            </span>
                                        </div>

                                        {item.position_name && (
                                            <p className="line-clamp-1 text-xs text-muted-foreground">
                                                {item.position_name}
                                            </p>
                                        )}

                                        <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                                            {item.has_user !== undefined && (
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'gap-1 px-1.5 py-0 text-[11px] font-medium',
                                                        item.has_user
                                                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                            : 'border-border bg-muted/50 text-muted-foreground',
                                                    )}
                                                >
                                                    <UserCheck className="h-3 w-3 shrink-0" />
                                                    {item.has_user
                                                        ? 'Terhubung akun'
                                                        : 'Belum ada akun'}
                                                </Badge>
                                            )}

                                            {item.active_team_code &&
                                                item.active_team_code !==
                                                    data.code && (
                                                    <Badge
                                                        variant="outline"
                                                        className="px-1.5 py-0 font-mono text-[11px] text-muted-foreground"
                                                    >
                                                        Tim:{' '}
                                                        {item.active_team_code}
                                                    </Badge>
                                                )}

                                            {!item.is_active && (
                                                <Badge
                                                    variant="outline"
                                                    className="border-amber-500/30 bg-amber-500/10 px-1.5 py-0 text-[11px] text-amber-700 dark:text-amber-300"
                                                >
                                                    Tidak aktif
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                </label>
                            );
                        })}
                    </div>
                )}

                <InputError message={errors.staff_ids} className="mt-2" />
            </section>

            {/* Section 3: Ketua Tim */}
            <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                <div className="mb-4 space-y-0.5">
                    <div className="flex items-center gap-2">
                        <Crown className="h-4 w-4 shrink-0 text-primary" />
                        <h2 className="text-sm font-semibold text-foreground sm:text-base">
                            Ketua Tim
                        </h2>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Ketua tim dipilih dari daftar anggota aktif yang
                        tergabung dalam tim kerja ini.
                    </p>
                </div>

                <div className="max-w-md space-y-1.5">
                    <Label
                        htmlFor="leader"
                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        Pilih Ketua Tim
                    </Label>
                    <Select
                        value={data.leader_staff_id ?? NO_LEADER_VALUE}
                        onValueChange={(value) =>
                            setData(
                                'leader_staff_id',
                                value === NO_LEADER_VALUE ? null : value,
                            )
                        }
                    >
                        <SelectTrigger
                            id="leader"
                            className="h-10 w-full rounded-xl border-border bg-background/70 text-sm"
                        >
                            <SelectValue placeholder="Belum ditentukan" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NO_LEADER_VALUE}>
                                Belum ditentukan
                            </SelectItem>
                            {selectedActiveStaff.map((item) => (
                                <SelectItem key={item.id} value={item.id}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {selectedActiveStaff.length === 0 && (
                        <p className="text-xs text-muted-foreground">
                            Pilih minimal satu anggota pegawai aktif di atas
                            untuk menentukan ketua tim.
                        </p>
                    )}

                    <InputError message={errors.leader_staff_id} />
                </div>
            </section>

            {/* Section 4: Penugasan Layanan */}
            <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0 space-y-0.5">
                        <div className="flex items-center gap-2">
                            <Briefcase className="h-4 w-4 shrink-0 text-primary" />
                            <h2 className="text-sm font-semibold text-foreground sm:text-base">
                                Penugasan Layanan
                            </h2>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Tentukan layanan yang ditangani oleh tim kerja ini.
                        </p>
                    </div>

                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                        <Badge
                            variant="secondary"
                            className="border border-primary/20 bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary"
                        >
                            {data.service_ids.length} dipilih
                        </Badge>
                        <span className="text-xs text-muted-foreground">
                            dari {services.length} layanan
                        </span>
                    </div>
                </div>

                {services.length > 6 && (
                    <div className="relative mb-3.5">
                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={serviceSearch}
                            onChange={(e) => setServiceSearch(e.target.value)}
                            placeholder="Cari nama atau kode layanan..."
                            aria-label="Cari layanan"
                            className="h-10 rounded-xl border-border bg-background/70 pr-9 pl-9 text-sm"
                        />
                        {serviceSearch && (
                            <button
                                type="button"
                                onClick={() => setServiceSearch('')}
                                aria-label="Hapus pencarian layanan"
                                className="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                <X className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </div>
                )}

                {filteredServices.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-border bg-background/50 px-4 py-8 text-center text-sm text-muted-foreground">
                        {services.length === 0
                            ? 'Belum ada data layanan.'
                            : `Tidak ada layanan yang cocok dengan "${serviceSearch}".`}
                    </div>
                ) : (
                    <div className="grid max-h-[300px] grid-cols-1 gap-2.5 overflow-y-auto pr-1 md:grid-cols-2">
                        {filteredServices.map((item) => {
                            const isChecked = data.service_ids.includes(
                                item.id,
                            );
                            const isDisabled = !item.is_active;

                            return (
                                <label
                                    key={item.id}
                                    className={cn(
                                        'flex min-h-[56px] items-start gap-3 rounded-xl border p-3.5 transition-all select-none',
                                        isDisabled
                                            ? 'cursor-not-allowed border-border/70 bg-muted/30 opacity-60'
                                            : isChecked
                                              ? 'cursor-pointer border-primary/50 bg-primary/5 ring-1 ring-primary/20'
                                              : 'cursor-pointer border-border bg-background/70 hover:border-primary/30 hover:bg-muted/40',
                                    )}
                                >
                                    <Checkbox
                                        disabled={isDisabled}
                                        checked={isChecked}
                                        onCheckedChange={(value) =>
                                            toggle(
                                                'service_ids',
                                                item.id,
                                                Boolean(value),
                                            )
                                        }
                                        className="mt-0.5 shrink-0"
                                    />

                                    <div className="min-w-0 flex-1 space-y-1">
                                        <span className="block text-sm leading-snug font-medium break-words text-foreground">
                                            {item.name}
                                        </span>
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            {item.code && (
                                                <span className="font-mono text-[11px] text-muted-foreground">
                                                    {item.code}
                                                </span>
                                            )}
                                            {!item.is_active && (
                                                <Badge
                                                    variant="outline"
                                                    className="border-amber-500/30 bg-amber-500/10 px-1.5 py-0 text-[11px] text-amber-700 dark:text-amber-300"
                                                >
                                                    Tidak aktif
                                                </Badge>
                                            )}
                                        </div>
                                    </div>
                                </label>
                            );
                        })}
                    </div>
                )}

                <InputError message={errors.service_ids} className="mt-2" />
            </section>

            {/* Action Buttons */}
            <div className="flex flex-col-reverse gap-3 pt-1 sm:flex-row sm:items-center sm:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    asChild
                    className="h-10 w-full rounded-xl px-5 text-sm font-medium sm:w-auto"
                >
                    <Link href="/teams">Batal</Link>
                </Button>
                <Button
                    type="submit"
                    disabled={processing}
                    className="h-10 w-full rounded-xl px-6 text-sm font-medium sm:w-auto"
                >
                    {processing && <Spinner className="mr-2 h-4 w-4" />}
                    {processing ? 'Menyimpan...' : submitLabel}
                </Button>
            </div>
        </form>
    );
}
