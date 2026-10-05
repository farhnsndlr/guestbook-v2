import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Layers } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
        description: service.description || '',
        default_duration_minutes:
            service.default_duration_minutes?.toString() || '',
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
        <AdminDashboardLayout variant="admin">
            <Head title={`Ubah ${service.name} - Manajemen Layanan`} />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3.5">
                        <Link
                            href={`/services/${service.id}`}
                            aria-label="Kembali ke Detail Layanan"
                            className="neo-raised active:neo-recessed flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Layanan
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Perbarui kode, nama, deskripsi, atau status
                                operasional layanan{' '}
                                <span className="font-semibold text-foreground">
                                    {service.name}
                                </span>
                            </p>
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-5"
                    noValidate
                >
                    <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <Layers className="h-4 w-4 text-primary" />
                            Informasi Layanan
                        </h2>

                        <div className="flex flex-col gap-4">
                            {/* Kode Layanan */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="code"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Kode Layanan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="code"
                                    type="text"
                                    placeholder="Contoh: BEASISWA, UJI-KOMPETENSI, PAK"
                                    value={data.code}
                                    onChange={(e) =>
                                        setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    required
                                    className="font-mono uppercase"
                                    aria-invalid={Boolean(errors.code)}
                                />
                                <p className="text-[11px] text-muted-foreground">
                                    Gunakan format huruf kapital singkat dan
                                    unik sebagai identifikasi sistem.
                                </p>
                                <InputError message={errors.code} />
                            </div>

                            {/* Nama Layanan */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="name"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Nama Layanan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    placeholder="Contoh: Layanan Beasiswa"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    required
                                    aria-invalid={Boolean(errors.name)}
                                />
                                <InputError message={errors.name} />
                            </div>

                            {/* Deskripsi Layanan */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="description"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Deskripsi Layanan{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Textarea
                                    id="description"
                                    rows={3}
                                    placeholder="Jelaskan cakupan layanan publik ini secara singkat..."
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    className="resize-none text-sm"
                                    aria-invalid={Boolean(errors.description)}
                                />
                                <InputError message={errors.description} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="default_duration_minutes"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Durasi Rencana Janji Temu (Menit){' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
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
                                    aria-invalid={Boolean(
                                        errors.default_duration_minutes,
                                    )}
                                />
                                <InputError
                                    message={errors.default_duration_minutes}
                                />
                            </div>

                            {/* Status Aktif */}
                            <div className="pt-2">
                                <label
                                    htmlFor="is_active"
                                    className={`flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition-colors ${
                                        data.is_active
                                            ? 'neo-sunken border-primary/40 bg-primary/5'
                                            : 'neo-subtle border-border bg-card'
                                    }`}
                                >
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData(
                                                'is_active',
                                                Boolean(checked),
                                            )
                                        }
                                        className="mt-0.5"
                                    />
                                    <div className="space-y-0.5 leading-none">
                                        <p className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                            Status Layanan Aktif
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Layanan aktif dapat dipilih oleh
                                            pengunjung pada form Janji Temu dan
                                            Kunjungan Langsung.
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        {/* Actions */}
                        <div className="mt-6 flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:items-center sm:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="neo-raised active:neo-recessed h-11 rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground hover:text-foreground"
                            >
                                <Link href={`/services/${service.id}`}>
                                    Batal
                                </Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-6 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                {processing && (
                                    <Spinner className="mr-2 h-4 w-4" />
                                )}
                                Perbarui Layanan
                            </Button>
                        </div>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
