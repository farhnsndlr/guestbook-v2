import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Layers } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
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
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Service } from '@/types';

type Props = {
    service: Service;
};

export default function ServiceEdit({ service }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        code: service.code,
        name: service.name,
        queue_prefix: service.queue_prefix || '',
        workflow_type: service.workflow_type || 'general',
        description: service.description || '',
        default_duration_minutes:
            service.default_duration_minutes?.toString() || '30',
        is_active: service.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/services/${service.id}`, {
            onSuccess: () => {
                toast.success('Layanan berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${service.name} - Manajemen Layanan`} />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
                <header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="outline"
                            size="icon"
                            asChild
                            className="h-9 w-9 shrink-0 rounded-xl shadow-sm"
                        >
                            <Link href="/services">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Layanan
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Perbarui konfigurasi operasional untuk{' '}
                                {service.name}.
                            </p>
                        </div>
                    </div>
                </header>

                <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] sm:p-6">
                    <form
                        onSubmit={handleSubmit}
                        className="max-w-2xl space-y-6"
                    >
                        <div className="space-y-4">
                            <div>
                                <Label
                                    htmlFor="name"
                                    className="text-xs font-semibold"
                                >
                                    Nama Layanan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    placeholder="Contoh: Layanan Penilaian Angka Kredit"
                                    className="mt-1.5 h-10 text-sm"
                                    disabled={processing}
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-1"
                                />
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <Label
                                        htmlFor="code"
                                        className="text-xs font-semibold"
                                    >
                                        Kode Layanan{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="code"
                                        type="text"
                                        value={data.code}
                                        onChange={(e) =>
                                            setData(
                                                'code',
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        placeholder="Contoh: PAK"
                                        className="mt-1.5 h-10 font-mono text-sm"
                                        disabled={processing}
                                    />
                                    <InputError
                                        message={errors.code}
                                        className="mt-1"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="queue_prefix"
                                        className="text-xs font-semibold"
                                    >
                                        Prefix Tiket Antrean (1-3 Huruf)
                                    </Label>
                                    <Input
                                        id="queue_prefix"
                                        type="text"
                                        maxLength={3}
                                        value={data.queue_prefix}
                                        onChange={(e) =>
                                            setData(
                                                'queue_prefix',
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        placeholder="Contoh: P"
                                        className="mt-1.5 h-10 font-mono text-sm"
                                        disabled={processing}
                                    />
                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                        Format tiket:
                                        [Channel][Prefix]-[Sequence] (contoh:
                                        WP-01)
                                    </p>
                                    <InputError
                                        message={errors.queue_prefix}
                                        className="mt-1"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <Label
                                        htmlFor="workflow_type"
                                        className="text-xs font-semibold"
                                    >
                                        Tipe Alur Kerja (Workflow)
                                    </Label>
                                    <Select
                                        value={data.workflow_type}
                                        onValueChange={(val) =>
                                            setData('workflow_type', val)
                                        }
                                        disabled={processing}
                                    >
                                        <SelectTrigger
                                            id="workflow_type"
                                            className="mt-1.5 h-10 text-sm"
                                        >
                                            <SelectValue placeholder="Pilih alur kerja" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="general">
                                                General
                                            </SelectItem>
                                            <SelectItem value="leadership_correspondence">
                                                Leadership Correspondence
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.workflow_type}
                                        className="mt-1"
                                    />
                                </div>

                                <div>
                                    <Label
                                        htmlFor="default_duration_minutes"
                                        className="text-xs font-semibold"
                                    >
                                        Durasi Janji Temu (Menit)
                                    </Label>
                                    <Input
                                        id="default_duration_minutes"
                                        type="number"
                                        min={1}
                                        max={1440}
                                        value={data.default_duration_minutes}
                                        onChange={(e) =>
                                            setData(
                                                'default_duration_minutes',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="30"
                                        className="mt-1.5 h-10 text-sm"
                                        disabled={processing}
                                    />
                                    <InputError
                                        message={
                                            errors.default_duration_minutes
                                        }
                                        className="mt-1"
                                    />
                                </div>
                            </div>

                            <div>
                                <Label
                                    htmlFor="description"
                                    className="text-xs font-semibold"
                                >
                                    Deskripsi Layanan
                                </Label>
                                <Textarea
                                    id="description"
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    placeholder="Jelaskan ruang lingkup layanan publik ini..."
                                    rows={3}
                                    className="mt-1.5 text-sm"
                                    disabled={processing}
                                />
                                <InputError
                                    message={errors.description}
                                    className="mt-1"
                                />
                            </div>

                            <div className="space-y-2 rounded-xl border bg-white/40 p-4">
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'is_active',
                                                Boolean(checked),
                                            )
                                        }
                                        disabled={processing}
                                    />
                                    <Label
                                        htmlFor="is_active"
                                        className="cursor-pointer text-xs font-medium"
                                    >
                                        Layanan aktif dan tersedia untuk publik
                                    </Label>
                                </div>
                                <p className="ml-6 text-[11px] text-muted-foreground">
                                    Layanan yang aktif dapat dipilih oleh
                                    pengunjung saat mendaftar buku tamu atau
                                    janji temu.
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-3 border-t pt-4">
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
                                        <Layers className="size-4" />
                                        Perbarui Layanan
                                    </>
                                )}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                disabled={processing}
                            >
                                <Link href="/services">Batal</Link>
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
