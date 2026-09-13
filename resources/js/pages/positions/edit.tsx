import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Briefcase, Save } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position } from '@/types';

type Props = {
    position: Position;
};

export default function PositionEdit({ position }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        name: position.name,
        description: position.description || '',
        is_active: position.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/positions/${position.id}`, {
            onSuccess: () => {
                toast.success('Jabatan berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout variant="admin">
            <Head title={`Ubah Jabatan - ${position.name}`} />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/positions"
                            className="neo-raised active:neo-recessed inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">
                                Kembali ke daftar jabatan
                            </span>
                        </Link>
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Jabatan
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Perbarui data dan status jabatan{' '}
                                <span className="font-semibold text-foreground">
                                    {position.name}
                                </span>
                                .
                            </p>
                        </div>
                    </div>
                </section>

                {/* Form Section */}
                <form
                    onSubmit={handleSubmit}
                    className="flex max-w-3xl flex-col gap-5"
                >
                    <section className="neo-raised space-y-5 rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <h2 className="flex items-center gap-2 border-b border-border/50 pb-3 text-sm font-semibold text-foreground">
                            <Briefcase className="h-4 w-4 text-primary" />
                            Informasi Jabatan
                        </h2>

                        <div className="space-y-1.5">
                            <Label
                                htmlFor="name"
                                className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                            >
                                Nama Jabatan{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <Input
                                id="name"
                                type="text"
                                placeholder="Contoh: Direktur Sumber Daya, Pranata Komputer Ahli Muda"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                required
                                className="h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="space-y-1.5">
                            <Label
                                htmlFor="description"
                                className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                            >
                                Deskripsi Jabatan{' '}
                                <span className="text-xs font-normal text-muted-foreground/70">
                                    (Opsional)
                                </span>
                            </Label>
                            <textarea
                                id="description"
                                rows={3}
                                className="flex min-h-[90px] w-full rounded-xl border border-border bg-card p-3 text-sm text-foreground placeholder:text-muted-foreground/60 focus-visible:ring-2 focus-visible:ring-primary/20 focus-visible:outline-hidden"
                                placeholder="Deskripsi singkat mengenai tugas pokok dan tanggung jawab jabatan..."
                                value={data.description}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                            />
                            <InputError message={errors.description} />
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                            <label
                                htmlFor="is_active"
                                className="flex cursor-pointer items-center gap-3"
                            >
                                <Checkbox
                                    id="is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) =>
                                        setData('is_active', Boolean(checked))
                                    }
                                />
                                <div>
                                    <p className="text-sm font-semibold text-foreground">
                                        Status Aktif
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Jabatan ini dapat dipilih saat
                                        menambahkan atau mengubah akun pegawai.
                                    </p>
                                </div>
                            </label>
                        </div>
                    </section>

                    {/* Actions */}
                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/positions"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground transition-colors hover:text-primary"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-6 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                        >
                            {processing ? (
                                <span className="flex items-center gap-2">
                                    <Spinner className="h-4 w-4" />
                                    Menyimpan...
                                </span>
                            ) : (
                                <span className="flex items-center gap-2">
                                    <Save className="h-4 w-4" />
                                    Simpan Perubahan
                                </span>
                            )}
                        </Button>
                    </div>
                </form>
            </div>
        </AdminDashboardLayout>
    );
}
