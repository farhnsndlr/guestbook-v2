import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPen } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Position, Staff, Team, WorkUnit } from '@/types';

type Props = {
    staff: Staff;
    workUnits: WorkUnit[];
    teams: Team[];
    positions: Position[];
};

export default function StaffEdit({ staff, workUnits, teams, positions }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Pegawai',
            href: '/staff',
        },
        {
            title: staff.name,
            href: `/staff/${staff.id}`,
        },
        {
            title: 'Ubah',
            href: `/staff/${staff.id}/edit`,
        },
    ];

    const { data, setData, put, processing, errors } = useForm({
        work_unit_id: staff.work_unit_id,
        team_id: staff.team_id,
        position_id: staff.position_id || '',
        employee_number: staff.employee_number || '',
        name: staff.name,
        email: staff.email,
        phone: staff.phone || '',
        is_active: staff.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ubah ${staff.name} - Master Data`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/staff">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Kembali</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Ubah Pegawai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Perbarui data untuk{' '}
                            <span className="font-medium text-foreground">
                                {staff.name}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <UserPen className="h-5 w-5 text-primary" />
                                Informasi Pegawai
                            </CardTitle>
                            <CardDescription>
                                Ubah unit kerja, tim, jabatan, atau data kontak pegawai.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-6">
                                {/* Unit Kerja */}
                                <div className="space-y-2">
                                    <Label htmlFor="work_unit_id">
                                        Unit Kerja{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.work_unit_id}
                                        onValueChange={(val) =>
                                            setData('work_unit_id', val)
                                        }
                                    >
                                        <SelectTrigger id="work_unit_id">
                                            <SelectValue placeholder="Pilih unit kerja..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {workUnits.map((wu) => (
                                                <SelectItem
                                                    key={wu.id}
                                                    value={wu.id}
                                                >
                                                    {wu.code} - {wu.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.work_unit_id} />
                                </div>

                                {/* Tim */}
                                <div className="space-y-2">
                                    <Label htmlFor="team_id">
                                        Tim{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.team_id}
                                        onValueChange={(val) =>
                                            setData('team_id', val)
                                        }
                                    >
                                        <SelectTrigger id="team_id">
                                            <SelectValue placeholder="Pilih tim..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {teams.map((t) => (
                                                <SelectItem
                                                    key={t.id}
                                                    value={t.id}
                                                >
                                                    {t.code} - {t.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.team_id} />
                                </div>

                                {/* Jabatan */}
                                <div className="space-y-2">
                                    <Label htmlFor="position_id">
                                        Jabatan{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.position_id}
                                        onValueChange={(val) =>
                                            setData('position_id', val)
                                        }
                                    >
                                        <SelectTrigger id="position_id">
                                            <SelectValue placeholder="Pilih jabatan..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {positions.map((p) => (
                                                <SelectItem
                                                    key={p.id}
                                                    value={p.id}
                                                >
                                                    {p.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.position_id} />
                                </div>

                                {/* NIP */}
                                <div className="space-y-2">
                                    <Label htmlFor="employee_number">
                                        NIP{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="employee_number"
                                        type="text"
                                        placeholder="Nomor Induk Pegawai"
                                        value={data.employee_number}
                                        onChange={(e) =>
                                            setData('employee_number', e.target.value)
                                        }
                                        className="font-mono"
                                    />
                                    <InputError message={errors.employee_number} />
                                </div>

                                {/* Nama */}
                                <div className="space-y-2">
                                    <Label htmlFor="name">
                                        Nama{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="name"
                                        type="text"
                                        placeholder="Nama lengkap pegawai"
                                        value={data.name}
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                {/* Email */}
                                <div className="space-y-2">
                                    <Label htmlFor="email">
                                        Email{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        placeholder="Alamat email pegawai"
                                        value={data.email}
                                        onChange={(e) =>
                                            setData('email', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                {/* Telepon */}
                                <div className="space-y-2">
                                    <Label htmlFor="phone">
                                        Telepon{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="phone"
                                        type="text"
                                        placeholder="Nomor telepon pegawai"
                                        value={data.phone}
                                        onChange={(e) =>
                                            setData('phone', e.target.value)
                                        }
                                    />
                                    <InputError message={errors.phone} />
                                </div>

                                {/* Status Aktif */}
                                <div className="flex items-center space-x-2 pt-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData('is_active', Boolean(checked))
                                        }
                                    />
                                    <Label
                                        htmlFor="is_active"
                                        className="text-sm font-medium leading-none cursor-pointer"
                                    >
                                        Status aktif (dapat menerima kunjungan)
                                    </Label>
                                </div>

                                {/* Actions */}
                                <div className="flex items-center justify-end gap-3 pt-4 border-t">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link href="/staff">Batal</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Simpan
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
