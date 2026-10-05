import { cn } from '@/lib/utils';
import type { CorrespondenceStatus } from '@/types/leadership-correspondence';

const statuses: Record<
    CorrespondenceStatus,
    { label: string; className: string }
> = {
    Submitted: { label: 'Diajukan', className: 'bg-blue-500' },
    'Under Secretary Review': {
        label: 'Dalam Tinjauan Sekretaris',
        className: 'bg-amber-500',
    },
    Verified: { label: 'Terverifikasi', className: 'bg-cyan-500' },
    Approved: { label: 'Disetujui', className: 'bg-emerald-500' },
    'Forwarded to Leadership': {
        label: 'Diteruskan kepada Pimpinan',
        className: 'bg-indigo-500',
    },
    Responded: { label: 'Ditanggapi', className: 'bg-violet-500' },
    Completed: { label: 'Selesai', className: 'bg-emerald-700' },
    'Under Review': { label: 'Dalam Tinjauan', className: 'bg-amber-600' },
    'Needs Revision': { label: 'Perlu Revisi', className: 'bg-orange-500' },
    Rejected: { label: 'Ditolak', className: 'bg-red-500' },
    Cancelled: { label: 'Dibatalkan', className: 'bg-slate-500' },
};

export function correspondenceStatusLabel(status: CorrespondenceStatus) {
    return statuses[status].label;
}

export function CorrespondenceStatusBadge({
    status,
}: {
    status: CorrespondenceStatus;
}) {
    const config = statuses[status];

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-medium">
            <span className={cn('size-1.5 rounded-full', config.className)} />
            {config.label}
        </span>
    );
}
