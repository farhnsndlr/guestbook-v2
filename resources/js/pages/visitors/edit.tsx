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
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Visitor } from '@/types';

type Props = {
    visitor: Visitor;
};

export default function VisitorEdit({ visitor }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Pengunjung',
            href: '/visitors',
        },
        {
            title: visitor.name,
            href: `/visitors/${visitor.id}`,
        },
        {
            title: 'Ubah',
            href: `/visitors/${visitor.id}/edit`,
        },
    ];

    const { data, setData, put, processing, errors } = useForm({
        name: visitor.name,
        gender: visitor.gender || '',
        phone: visitor.phone,
        email: visitor.email || '',
        address: visitor.address || '',
        identification_type: visitor.identification_type || '',
        identification_number: visitor.identification_number || '',
        is_active: visitor.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/visitors/${visitor.id}`, {
            onSuccess: () => {
                toast.success('Pengunjung berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ubah ${visitor.name} - Pengunjung`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/visitors">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Kembali</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Ubah Pengunjung
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Perbarui data untuk{' '}
                            <span className="font-medium text-foreground">
                                {visitor.name}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <UserPen className="h-5 w-5 text-primary" />
                                Informasi Pengunjung
                            </CardTitle>
                            <CardDescription>
                                Ubah data identitas dan kontak pengunjung.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-6">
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
                                        placeholder="Nama lengkap pengunjung"
                                        value={data.name}
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                {/* Jenis Kelamin */}
                                <div className="space-y-2">
                                    <Label htmlFor="gender">
                                        Jenis Kelamin{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.gender}
                                        onValueChange={(val) =>
                                            setData('gender', val)
                                        }
                                    >
                                        <SelectTrigger id="gender">
                                            <SelectValue placeholder="Pilih jenis kelamin..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="L">Laki-laki</SelectItem>
                                            <SelectItem value="P">Perempuan</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.gender} />
                                </div>

                                {/* Telepon */}
                                <div className="space-y-2">
                                    <Label htmlFor="phone">
                                        Telepon{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="phone"
                                        type="text"
                                        placeholder="Nomor telepon"
                                        value={data.phone}
                                        onChange={(e) =>
                                            setData('phone', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.phone} />
                                </div>

                                {/* Email */}
                                <div className="space-y-2">
                                    <Label htmlFor="email">
                                        Email{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        placeholder="Alamat email"
                                        value={data.email}
                                        onChange={(e) =>
                                            setData('email', e.target.value)
                                        }
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                {/* Tipe Identitas */}
                                <div className="space-y-2 pt-2">
                                    <Label htmlFor="identification_type">
                                        Tipe Identitas{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.identification_type}
                                        onValueChange={(val) =>
                                            setData('identification_type', val)
                                        }
                                    >
                                        <SelectTrigger id="identification_type">
                                            <SelectValue placeholder="Pilih tipe identitas..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="KTP">KTP</SelectItem>
                                            <SelectItem value="NIK">NIK</SelectItem>
                                            <SelectItem value="NIDN">NIDN</SelectItem>
                                            <SelectItem value="NUPTK">NUPTK</SelectItem>
                                            <SelectItem value="Paspor">Paspor</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.identification_type} />
                                </div>

                                {/* Nomor Identitas */}
                                <div className="space-y-2">
                                    <Label htmlFor="identification_number">
                                        Nomor Identitas{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="identification_number"
                                        type="text"
                                        placeholder="Nomor identitas"
                                        value={data.identification_number}
                                        onChange={(e) =>
                                            setData('identification_number', e.target.value)
                                        }
                                        className="font-mono"
                                    />
                                    <InputError message={errors.identification_number} />
                                </div>

                                {/* Alamat */}
                                <div className="space-y-2 pt-2">
                                    <Label htmlFor="address">
                                        Alamat{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="address"
                                        placeholder="Alamat lengkap"
                                        value={data.address}
                                        onChange={(e) => setData('address', e.target.value)}
                                        rows={3}
                                    />
                                    <InputError message={errors.address} />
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
                                        Status aktif
                                    </Label>
                                </div>

                                {/* Actions */}
                                <div className="flex items-center justify-end gap-3 pt-4 border-t">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link href="/visitors">Batal</Link>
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
