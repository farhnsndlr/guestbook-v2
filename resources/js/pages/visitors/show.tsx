import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    CheckCircle2,
    ClipboardCheck,
    Eye,
    Mail,
    MessageSquare,
    MoreVertical,
    Pencil,
    Copy,
    Star,
    Trash2,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { ServiceResultSection } from '@/components/service-result-section';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import type {
    Appointment,
    Feedback,
    PaginationLink,
    Visitor,
    Visit,
} from '@/types';

type Paginator<T> = {
    data: T[];
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
};
type Tab = 'visits' | 'appointments' | 'feedback';
type ResultRecord = Appointment | Visit;
type Props = {
    visitor: Visitor;
    appointments: Paginator<Appointment>;
    visits: Paginator<Visit>;
    feedback: Paginator<Feedback>;
    summary: Record<Tab, number>;
    active_tab: Tab;
    can: { update: boolean; delete: boolean; viewIdentity: boolean };
    layout_variant: 'admin' | 'front_office' | 'staff';
    index_url?: string;
};

const tabDetails: Record<Tab, { label: string; icon: typeof CalendarDays }> = {
    visits: { label: 'Kunjungan Langsung', icon: ClipboardCheck },
    appointments: { label: 'Janji Temu', icon: CalendarDays },
    feedback: { label: 'Feedback', icon: MessageSquare },
};

function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return `${date.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Jakarta',
    })}, ${date.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    })} WIB`;
}

function StatusBadge({
    status,
    type,
}: {
    status: string;
    type: 'appointment' | 'visit';
}) {
    const config =
        type === 'appointment'
            ? appointmentStatusConfig(status)
            : visitStatusConfig(status);

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-background/60 px-2.5 py-1 text-xs font-medium">
            <span className={cn('size-1.5 rounded-full', config.dotColor)} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function InfoItem({
    label,
    value,
}: {
    label: string;
    value?: React.ReactNode;
}) {
    return (
        <div className="min-w-0">
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <p className="mt-1 text-sm break-words text-foreground">
                {value || '—'}
            </p>
        </div>
    );
}

export default function VisitorShow(props: Props) {
    const {
        visitor,
        appointments,
        visits,
        feedback,
        summary,
        can,
        layout_variant,
    } = props;
    const activeTab = Object.hasOwn(tabDetails, props.active_tab)
        ? props.active_tab
        : 'visits';
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [resultRecord, setResultRecord] = useState<ResultRecord | null>(null);
    const [fullComment, setFullComment] = useState<Feedback | null>(null);

    const changeTab = (tab: Tab) => {
        router.get(
            `${layout_variant === 'staff' ? `/pegawai/pengunjung/${visitor.id}` : `/visitors/${visitor.id}`}`,
            { active_tab: tab, return_to: props.index_url },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    };

    const copyEmail = async () => {
        if (!visitor.contact_email) {
            return;
        }

        await navigator.clipboard.writeText(visitor.contact_email);
        toast.success('Email berhasil disalin.');
    };

    const gender =
        visitor.gender === 'L'
            ? 'Laki-laki'
            : visitor.gender === 'P'
              ? 'Perempuan'
              : '—';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={visitor.name} />
            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <section className="neo-subtle rounded-xl border border-border bg-card p-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex min-w-0 flex-1 items-center gap-3">
                            <Link
                                href={props.index_url ?? '/visitors'}
                                aria-label="Kembali ke Pengunjung"
                                className="neo-raised active:neo-recessed flex size-10 shrink-0 items-center justify-center rounded-lg bg-card text-muted-foreground hover:text-primary"
                            >
                                <ArrowLeft className="size-4" />
                            </Link>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-lg font-bold break-words text-foreground sm:text-xl">
                                        {visitor.name}
                                    </h1>
                                    <span
                                        className={cn(
                                            'neo-raised inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
                                            visitor.is_active
                                                ? 'text-emerald-600'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {visitor.is_active ? (
                                            <CheckCircle2 className="size-3" />
                                        ) : (
                                            <XCircle className="size-3" />
                                        )}
                                        {visitor.is_active
                                            ? 'Aktif'
                                            : 'Tidak Aktif'}
                                    </span>
                                </div>
                                <p className="mt-0.5 text-sm break-words text-muted-foreground">
                                    {visitor.contact_email ||
                                        'Email belum tersedia'}
                                </p>
                                <p className="mt-0.5 text-xs break-words text-muted-foreground">
                                    {visitor.institution_name ||
                                        'Tanpa instansi'}
                                </p>
                            </div>
                        </div>
                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/visitors/${visitor.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground"
                                >
                                    <Pencil className="size-3.5" />
                                    Ubah
                                </Link>
                            )}
                            {can.delete && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Aksi pengunjung"
                                            className="size-9"
                                        >
                                            <MoreVertical className="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="neo-subtle bg-card"
                                    >
                                        <DropdownMenuItem
                                            onClick={() => setDeleteOpen(true)}
                                            className="text-destructive"
                                        >
                                            <Trash2 className="size-4" />
                                            Hapus
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>
                </section>

                <div
                    className={cn(
                        'grid gap-4',
                        can.viewIdentity && 'lg:grid-cols-3',
                    )}
                >
                    <section
                        className={cn(
                            'neo-sunken rounded-xl bg-background p-4',
                            can.viewIdentity && 'lg:col-span-2',
                        )}
                    >
                        <h2 className="mb-4 text-sm font-semibold">
                            Informasi Pengunjung
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <InfoItem label="Nama" value={visitor.name} />
                            <InfoItem
                                label="Email"
                                value={
                                    visitor.contact_email ||
                                    'Email belum tersedia'
                                }
                            />
                            <InfoItem label="Jenis Kelamin" value={gender} />
                            <InfoItem
                                label="Nomor Telepon"
                                value={visitor.phone}
                            />
                            <InfoItem
                                label="Instansi"
                                value={visitor.institution_name}
                            />
                            <InfoItem label="Alamat" value={visitor.address} />
                        </div>
                        <div className="mt-5 flex flex-col gap-2 sm:flex-row">
                            {visitor.contact_email ? (
                                <a
                                    href={`mailto:${visitor.contact_email}?subject=${encodeURIComponent('Tindak Lanjut Layanan Ditdaya')}`}
                                    aria-label={`Kirim email kepada ${visitor.name}`}
                                    className="neo-raised active:neo-recessed inline-flex h-10 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold text-primary"
                                >
                                    <Mail className="size-4" />
                                    Kirim Email
                                </a>
                            ) : (
                                <Button disabled className="w-full sm:w-auto">
                                    <Mail className="size-4" />
                                    Kirim Email
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                disabled={!visitor.contact_email}
                                onClick={copyEmail}
                                aria-label={`Salin email ${visitor.name}`}
                                className="neo-raised w-full sm:w-auto"
                            >
                                <Copy className="size-4" />
                                Salin Email
                            </Button>
                        </div>
                    </section>
                    {can.viewIdentity && (
                        <section className="neo-sunken rounded-xl bg-background p-4">
                            <h2 className="mb-4 text-sm font-semibold">
                                Identitas
                            </h2>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
                                <InfoItem
                                    label="Jenis Identitas"
                                    value={visitor.identification_type}
                                />
                                <InfoItem
                                    label="Nomor Identitas"
                                    value={visitor.identification_number}
                                />
                            </div>
                        </section>
                    )}
                </div>

                <section className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {(Object.keys(tabDetails) as Tab[]).map((tab) => {
                        const Icon = tabDetails[tab].icon;

                        return (
                            <button
                                key={tab}
                                type="button"
                                onClick={() => changeTab(tab)}
                                className="neo-sunken flex items-center gap-3 rounded-xl bg-background p-4 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <span className="flex size-9 items-center justify-center rounded-lg bg-background/50 text-primary">
                                    <Icon className="size-4" />
                                </span>
                                <span>
                                    <strong className="block text-xl tabular-nums">
                                        {summary[tab]}
                                    </strong>
                                    <span className="text-xs text-muted-foreground">
                                        {tabDetails[tab].label}
                                    </span>
                                </span>
                            </button>
                        );
                    })}
                </section>

                <section className="neo-sunken min-w-0 overflow-hidden rounded-xl bg-background">
                    <div
                        className="flex overflow-x-auto border-b border-border p-2"
                        role="tablist"
                        aria-label="Riwayat pengunjung"
                    >
                        {(Object.keys(tabDetails) as Tab[]).map((tab) => (
                            <button
                                key={tab}
                                role="tab"
                                aria-selected={activeTab === tab}
                                onClick={() => changeTab(tab)}
                                className={cn(
                                    'min-h-10 shrink-0 rounded-lg px-3 text-xs font-semibold transition-colors sm:px-4',
                                    activeTab === tab
                                        ? 'neo-recessed bg-primary/10 text-primary'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tabDetails[tab].label} ({summary[tab]})
                            </button>
                        ))}
                    </div>
                    {activeTab === 'visits' && (
                        <HistoryList
                            records={visits}
                            type="visit"
                            onResult={setResultRecord}
                        />
                    )}
                    {activeTab === 'appointments' && (
                        <HistoryList
                            records={appointments}
                            type="appointment"
                            onResult={setResultRecord}
                        />
                    )}
                    {activeTab === 'feedback' && (
                        <FeedbackList
                            records={feedback}
                            onFullComment={setFullComment}
                        />
                    )}
                </section>
            </div>

            <Dialog
                open={resultRecord !== null}
                onOpenChange={(open) => !open && setResultRecord(null)}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto p-4 sm:max-w-2xl sm:p-6">
                    <DialogHeader>
                        <DialogTitle>Hasil Pelayanan</DialogTitle>
                        <DialogDescription>
                            Rincian hasil pertemuan dan tindak lanjut.
                        </DialogDescription>
                    </DialogHeader>
                    {resultRecord && (
                        <ServiceResultSection
                            record={resultRecord}
                            canRecord={false}
                            url=""
                        />
                    )}
                </DialogContent>
            </Dialog>
            <Dialog
                open={fullComment !== null}
                onOpenChange={(open) => !open && setFullComment(null)}
            >
                <DialogContent className="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Komentar Feedback</DialogTitle>
                        <DialogDescription>
                            {fullComment
                                ? formatDate(fullComment.submitted_at)
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm leading-relaxed break-words whitespace-pre-wrap">
                        {fullComment?.comment}
                    </p>
                </DialogContent>
            </Dialog>
            <ConfirmationDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                title="Hapus Pengunjung"
                description={`Apakah Anda yakin ingin menghapus "${visitor.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={deleting}
                onConfirm={() => {
                    setDeleting(true);
                    router.delete(`/visitors/${visitor.id}`, {
                        onSuccess: () =>
                            toast.success('Pengunjung berhasil dihapus.'),
                        onError: () => {
                            setDeleting(false);
                            toast.error('Gagal menghapus pengunjung.');
                        },
                    });
                }}
            />
        </AdminDashboardLayout>
    );
}

function HistoryList<T extends Appointment | Visit>({
    records,
    type,
    onResult,
}: {
    records: Paginator<T>;
    type: 'appointment' | 'visit';
    onResult: (record: T) => void;
}) {
    if (!records.data.length) {
        return (
            <EmptyState
                icon={type === 'visit' ? ClipboardCheck : CalendarDays}
                text={`Belum ada ${type === 'visit' ? 'kunjungan langsung' : 'janji temu'}.`}
            />
        );
    }

    return (
        <>
            <div className="hidden lg:block">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-b border-border bg-muted/30 text-xs text-muted-foreground uppercase">
                            <th className="px-5 py-3">Layanan</th>
                            <th className="px-5 py-3">Pegawai</th>
                            <th className="px-5 py-3">Waktu</th>
                            <th className="px-5 py-3">Status</th>
                            <th className="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border/50">
                        {records.data.map((record) => (
                            <HistoryCells
                                key={record.id}
                                record={record}
                                type={type}
                                onResult={onResult}
                            />
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="space-y-3 p-3 lg:hidden">
                {records.data.map((record) => (
                    <HistoryCard
                        key={record.id}
                        record={record}
                        type={type}
                        onResult={onResult}
                    />
                ))}
            </div>
            <Pagination {...records} className="border-t border-border p-4" />
        </>
    );
}

function historyValues(
    record: Appointment | Visit,
    type: 'appointment' | 'visit',
) {
    const status =
        type === 'visit'
            ? (record as Visit).visit_status
            : (record as Appointment).status;
    const time =
        type === 'visit'
            ? (record as Visit).created_at
            : (record as Appointment).scheduled_at;

    return { status, time, completed: status === 'Completed' };
}

function HistoryCells<T extends Appointment | Visit>({
    record,
    type,
    onResult,
}: {
    record: T;
    type: 'appointment' | 'visit';
    onResult: (record: T) => void;
}) {
    const values = historyValues(record, type);

    return (
        <tr>
            <td className="px-5 py-3 font-medium break-words">
                {record.service?.name ?? '—'}
            </td>
            <td className="px-5 py-3">{record.staff?.name ?? '—'}</td>
            <td className="px-5 py-3 whitespace-nowrap">
                {formatDate(values.time)}
            </td>
            <td className="px-5 py-3">
                <StatusBadge status={values.status} type={type} />
            </td>
            <td className="px-5 py-3 text-right">
                {values.completed && (
                    <ResultButton onClick={() => onResult(record)} />
                )}
            </td>
        </tr>
    );
}

function HistoryCard<T extends Appointment | Visit>({
    record,
    type,
    onResult,
}: {
    record: T;
    type: 'appointment' | 'visit';
    onResult: (record: T) => void;
}) {
    const values = historyValues(record, type);

    return (
        <article className="rounded-xl bg-transparent p-4">
            <div className="flex items-start justify-between gap-2">
                <p className="min-w-0 font-semibold break-words">
                    {record.service?.name ?? '—'}
                </p>
                <StatusBadge status={values.status} type={type} />
            </div>
            <p className="mt-2 text-xs break-words text-muted-foreground">
                {record.staff?.name ?? 'Belum ditugaskan'}
            </p>
            <p className="mt-1 text-xs text-muted-foreground">
                {formatDate(values.time)}
            </p>
            {values.completed && (
                <ResultButton
                    onClick={() => onResult(record)}
                    className="mt-3 w-full"
                />
            )}
        </article>
    );
}

function ResultButton({
    onClick,
    className,
}: {
    onClick: () => void;
    className?: string;
}) {
    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={onClick}
            className={cn('neo-raised gap-1.5', className)}
        >
            <Eye className="size-3.5" />
            Lihat Hasil
        </Button>
    );
}

function FeedbackList({
    records,
    onFullComment,
}: {
    records: Paginator<Feedback>;
    onFullComment: (feedback: Feedback) => void;
}) {
    if (!records.data.length) {
        return <EmptyState icon={MessageSquare} text="Belum ada feedback." />;
    }

    return (
        <>
            <div className="grid gap-3 p-3 sm:grid-cols-2">
                {records.data.map((feedback) => (
                    <article
                        key={feedback.id}
                        className="min-w-0 rounded-xl bg-transparent p-4"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span
                                className="flex text-amber-400"
                                aria-label={`Rating ${feedback.rating} dari 5`}
                            >
                                {Array.from({ length: 5 }, (_, index) => (
                                    <Star
                                        key={index}
                                        aria-hidden="true"
                                        className={cn(
                                            'size-3.5',
                                            index < feedback.rating &&
                                                'fill-current',
                                            index >= feedback.rating &&
                                                'text-muted-foreground/20',
                                        )}
                                    />
                                ))}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {formatDate(feedback.submitted_at)}
                            </span>
                        </div>
                        <p className="mt-3 line-clamp-3 text-sm break-words text-muted-foreground">
                            {feedback.comment || <em>Tanpa komentar</em>}
                        </p>
                        {feedback.comment && feedback.comment.length > 140 && (
                            <Button
                                variant="link"
                                size="sm"
                                className="mt-1 h-auto p-0 text-xs"
                                onClick={() => onFullComment(feedback)}
                            >
                                Baca selengkapnya
                            </Button>
                        )}
                        <p className="mt-2 text-xs font-medium break-words">
                            {feedback.visit?.service?.name ?? '—'}
                        </p>
                    </article>
                ))}
            </div>
            <Pagination {...records} className="border-t border-border p-4" />
        </>
    );
}

function EmptyState({
    icon: Icon,
    text,
}: {
    icon: typeof CalendarDays;
    text: string;
}) {
    return (
        <div className="px-6 py-12 text-center">
            <span className="neo-raised mx-auto flex size-11 items-center justify-center rounded-full text-muted-foreground">
                <Icon className="size-5" />
            </span>
            <p className="mt-3 text-sm font-medium">{text}</p>
        </div>
    );
}
