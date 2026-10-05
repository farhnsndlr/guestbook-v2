import { useState } from 'react';
import { MobileFilterSheet } from '@/components/mobile-filter-sheet';
import { Button } from '@/components/ui/button';
import type {
    MonitoringFilters,
    MonitoringTeam,
} from '@/types/service-monitoring';

type Props = {
    filters: MonitoringFilters;
    teams: MonitoringTeam[];
    disabled: boolean;
    onApply: (filters: MonitoringFilters) => void;
};

export function MonitoringFilters({
    filters,
    teams,
    disabled,
    onApply,
}: Props) {
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState(filters);
    const activeCount = [
        filters.team_id,
        filters.activity_type,
        filters.status,
        filters.search,
        filters.service_id,
    ].filter(Boolean).length;
    const apply = (next: MonitoringFilters) => {
        onApply(next);
        setOpen(false);
    };
    const fields = (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                apply({
                    ...draft,
                    start_date: filters.start_date,
                    end_date: filters.end_date,
                });
            }}
            className="grid min-w-0 gap-3 md:grid-cols-3"
        >
            <label className="min-w-0 text-xs font-medium">
                Team
                <select
                    value={draft.team_id ?? ''}
                    onChange={(event) =>
                        setDraft({
                            ...draft,
                            team_id: event.target.value || null,
                        })
                    }
                    className="mt-1 h-11 w-full min-w-0 rounded-lg border border-border bg-background px-3 text-sm"
                >
                    <option value="">Semua Team</option>
                    <option value="unassigned">Belum ditugaskan</option>
                    <option value="legacy">Legacy</option>
                    {teams.map((team) => (
                        <option key={team.id} value={team.id}>
                            {team.name}
                        </option>
                    ))}
                </select>
            </label>
            <label className="text-xs font-medium">
                Jenis Aktivitas
                <select
                    value={draft.activity_type ?? ''}
                    onChange={(event) =>
                        setDraft({
                            ...draft,
                            activity_type: (event.target.value ||
                                null) as MonitoringFilters['activity_type'],
                        })
                    }
                    className="mt-1 h-11 w-full rounded-lg border border-border bg-background px-3 text-sm"
                >
                    <option value="">Semua Aktivitas</option>
                    <option value="visit">Kunjungan Langsung</option>
                    <option value="appointment">Janji Temu</option>
                </select>
            </label>
            <label className="text-xs font-medium">
                Status
                <select
                    value={draft.status ?? ''}
                    onChange={(event) =>
                        setDraft({
                            ...draft,
                            status: event.target.value || null,
                        })
                    }
                    className="mt-1 h-11 w-full rounded-lg border border-border bg-background px-3 text-sm"
                >
                    <option value="">Semua Status</option>
                    {[
                        'Created',
                        'Verified',
                        'Checked-in',
                        'Waiting',
                        'In Service',
                        'Completed',
                        'Pending',
                        'Approved',
                        'In Progress',
                        'Rejected',
                        'Rescheduled',
                        'Cancelled',
                        'No Show',
                    ].map((status) => (
                        <option key={status}>{status}</option>
                    ))}
                </select>
            </label>
            <label className="text-xs font-medium">
                Cari Layanan
                <input
                    value={draft.search}
                    maxLength={100}
                    onChange={(event) =>
                        setDraft({ ...draft, search: event.target.value })
                    }
                    className="mt-1 h-11 w-full rounded-lg border border-border bg-background px-3 text-sm"
                />
            </label>
            <label className="text-xs font-medium">
                Urutan
                <select
                    value={draft.sort}
                    onChange={(event) =>
                        setDraft({ ...draft, sort: event.target.value })
                    }
                    className="mt-1 h-11 w-full rounded-lg border border-border bg-background px-3 text-sm"
                >
                    <option value="activity_desc">Aktivitas terbanyak</option>
                    <option value="activity_asc">Aktivitas tersedikit</option>
                    <option value="rating_desc">Rating tertinggi</option>
                    <option value="rating_asc">Rating terendah</option>
                    <option value="name_asc">Nama layanan</option>
                </select>
            </label>
            <div className="flex items-end gap-2">
                <Button
                    type="button"
                    variant="outline"
                    disabled={disabled}
                    onClick={() => {
                        const next = {
                            ...filters,
                            team_id: null,
                            activity_type: null,
                            status: null,
                            service_id: null,
                            search: '',
                            sort: 'activity_desc',
                        };
                        setDraft(next);
                        apply(next);
                    }}
                >
                    Reset Filter
                </Button>
                <Button type="submit" disabled={disabled}>
                    Terapkan
                </Button>
            </div>
        </form>
    );

    return (
        <section
            className="neo-sunken min-w-0 rounded-xl bg-background p-3"
            aria-label="Filter monitoring"
        >
            <div className="hidden md:block">{fields}</div>
            <MobileFilterSheet
                title="Filter Monitoring"
                activeCount={activeCount}
                open={open}
                onOpenChange={setOpen}
            >
                {fields}
            </MobileFilterSheet>
        </section>
    );
}
