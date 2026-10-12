import { Head, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { AttendanceStatCard } from '@/components/attendance-stat-card';
import { LeadershipServiceStatusCard } from '@/components/leadership-service-status-card';
import type { LeadershipServiceAvailabilityData } from '@/components/leadership-service-status-card';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { saveTeamAttendance } from '@/lib/team-attendance';
import { exportMethod, index, store } from '@/routes/team-attendances';
import type { PaginatedData } from '@/types';

type Status = 'present' | 'absent';
type Team = {
    id: string;
    code: string;
    name: string;
    services: { id: string; name: string }[];
    attendance: {
        status: Status;
        notes?: string | null;
        recorded_by?: { name: string } | null;
        recorded_at?: string | null;
    } | null;
};
type Filters = {
    date: string;
    search: string | null;
    team_id: string | null;
    service_id: string | null;
    status: string | null;
};
type Props = {
    leadershipServiceAvailability?: LeadershipServiceAvailabilityData | null;
    teams: PaginatedData<Team>;
    summary: {
        team_count: number;
        present_count: number;
        absent_count: number;
        unrecorded_count: number;
    };
    filters: Filters;
    teamOptions: { id: string; name: string }[];
    serviceOptions: { id: string; name: string }[];
    canManage: boolean;
    canExport: boolean;
    supportsBulk?: boolean;
    supportsNotes?: boolean;
    layout_variant: 'admin' | 'front_office' | 'secretary';
};
const field =
    'neo-recessed min-h-11 w-full rounded-lg border border-border bg-background px-3 py-2 text-sm';
const labels = {
    present: 'Hadir',
    absent: 'Tidak Hadir',
    unrecorded: 'Belum Dicatat',
};

export default function TeamAttendanceIndex(props: Props) {
    // Server filters and page define selection scope; navigation discards stale selections.
    return (
        <AttendancePage
            key={JSON.stringify([props.filters, props.teams.current_page])}
            {...props}
        />
    );
}

function AttendancePage({
    leadershipServiceAvailability,
    teams,
    summary,
    filters,
    teamOptions,
    serviceOptions,
    canManage,
    canExport,
    supportsBulk = false,
    supportsNotes = false,
    layout_variant,
}: Props) {
    const [form, setForm] = useState(filters);
    const [selected, setSelected] = useState<string[]>([]);
    const [status, setStatus] = useState<Status>('present');
    const [notes, setNotes] = useState('');
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const locked = useRef(false);
    const query = Object.fromEntries(
        Object.entries(filters).filter(([, value]) => value),
    );
    const navigate = (
        url: string,
        data: Record<string, string | null> = {},
    ) => {
        if (locked.current) {
            return;
        }

        locked.current = true;
        setBusy(true);
        setError('');
        router.get(url, data, {
            preserveScroll: true,
            onError: (errors) => setError(Object.values(errors).join(' ')),
            onFinish: () => {
                locked.current = false;
                setBusy(false);
            },
        });
    };
    const apply = (event: FormEvent) => {
        event.preventDefault();
        navigate(index.url(), form);
    };
    const save = async () => {
        if (locked.current || !canManage || !selected.length) {
            return;
        }

        locked.current = true;
        setBusy(true);
        setError('');
        setMessage('');
        const ids = [...selected];
        const write = (teamIds: string[]) =>
            new Promise<boolean>((resolve) => {
                let success = false;
                router.post(
                    store.url(),
                    {
                        ...(supportsBulk
                            ? { team_ids: teamIds }
                            : { team_id: teamIds[0] }),
                        attendance_date: filters.date,
                        status,
                        ...(supportsNotes ? { notes } : {}),
                    },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess: () => {
                            success = true;
                        },
                        onError: (errors) =>
                            setError(Object.values(errors).join(' ')),
                        onFinish: () => resolve(success),
                    },
                );
            });

        try {
            const completed = await saveTeamAttendance(
                ids,
                supportsBulk,
                write,
                (batch) => {
                    setSelected((current) =>
                        current.filter((id) => !batch.includes(id)),
                    );
                },
            );

            if (completed !== ids.length) {
                setError(
                    (current) =>
                        current ||
                        'Penyimpanan gagal. Pilihan yang belum tersimpan tetap dipilih.',
                );
            }

            setMessage(
                `${completed} dari ${ids.length} tim berhasil disimpan.`,
            );

            if (completed === ids.length) {
                setConfirm(false);
                setNotes('');
            }
        } catch {
            setError(
                'Koneksi bermasalah. Periksa data sebelum mencoba kembali.',
            );
        } finally {
            locked.current = false;
            setBusy(false);
        }
    };

    const exportExcel = async () => {
        if (locked.current) {
            return;
        }

        locked.current = true;
        setBusy(true);
        setError('');

        try {
            const response = await fetch(exportMethod.url({ query }), {
                headers: {
                    Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                },
            });

            if (
                !response.ok ||
                response.redirected ||
                !response.headers
                    .get('content-type')
                    ?.includes(
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    )
            ) {
                throw new Error();
            }

            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = `Kehadiran_Tim_${filters.date}.xlsx`;
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch {
            setError('Export gagal. Silakan coba kembali.');
        } finally {
            locked.current = false;
            setBusy(false);
        }
    };
    const feedback = (
        <>
            <p role="alert" className="text-sm text-destructive">
                {error}
            </p>
            <p role="status" className="text-sm text-muted-foreground">
                {message || (busy ? 'Memproses...' : '')}
            </p>
        </>
    );

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kehadiran Tim Kerja" />
            <main
                className="flex min-w-0 flex-1 flex-col gap-4 p-3 sm:p-6"
                aria-busy={busy}
            >
                <header className="neo-subtle flex flex-wrap items-center justify-between gap-4 rounded-xl bg-card p-5">
                    <div>
                        <h1 className="text-xl font-bold sm:text-2xl">
                            Kehadiran Tim Kerja
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Catat kehadiran tim untuk ketersediaan layanan
                            harian.
                        </p>
                    </div>
                    {canExport && (
                        <Button
                            variant="outline"
                            disabled={busy}
                            onClick={exportExcel}
                        >
                            Export Excel
                        </Button>
                    )}
                </header>
                <section
                    aria-label="Ringkasan hasil filter"
                    className="grid grid-cols-2 gap-3 lg:grid-cols-4"
                >
                    <AttendanceStatCard
                        value={summary.team_count}
                        label="Tim Kerja"
                        tone="blue"
                    />
                    <AttendanceStatCard
                        value={summary.present_count}
                        label="Hadir"
                        tone="green"
                    />
                    <AttendanceStatCard
                        value={summary.absent_count}
                        label="Tidak Hadir"
                        tone="red"
                    />
                    <AttendanceStatCard
                        value={summary.unrecorded_count}
                        label="Belum Dicatat"
                        tone="amber"
                    />
                </section>

                <LeadershipServiceStatusCard availability={leadershipServiceAvailability} />

                <form onSubmit={apply} className="neo-sunken rounded-xl p-4">
                    <fieldset
                        disabled={busy}
                        className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <label className="space-y-1 text-sm">
                            Tanggal
                            <input
                                required
                                type="date"
                                className={field}
                                value={form.date}
                                onChange={(e) =>
                                    setForm({ ...form, date: e.target.value })
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            Cari tim
                            <input
                                type="search"
                                className={field}
                                placeholder="Nama atau kode tim"
                                value={form.search ?? ''}
                                onChange={(e) =>
                                    setForm({ ...form, search: e.target.value })
                                }
                            />
                        </label>
                        <label className="space-y-1 text-sm">
                            Status
                            <select
                                className={field}
                                value={form.status ?? ''}
                                onChange={(e) =>
                                    setForm({ ...form, status: e.target.value })
                                }
                            >
                                <option value="">Semua status</option>
                                {Object.entries(labels).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </select>
                        </label>
                        <label className="space-y-1 text-sm">
                            Layanan
                            <select
                                className={field}
                                value={form.service_id ?? ''}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        service_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">Semua layanan</option>
                                {serviceOptions.map((service) => (
                                    <option key={service.id} value={service.id}>
                                        {service.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1 text-sm">
                            Tim kerja
                            <select
                                className={field}
                                value={form.team_id ?? ''}
                                onChange={(e) =>
                                    setForm({
                                        ...form,
                                        team_id: e.target.value,
                                    })
                                }
                            >
                                <option value="">Semua tim</option>
                                {teamOptions.map((team) => (
                                    <option key={team.id} value={team.id}>
                                        {team.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="flex items-end gap-2">
                            <Button type="submit">Terapkan</Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    navigate(index.url(), {
                                        date: filters.date,
                                    })
                                }
                            >
                                Reset filter
                            </Button>
                        </div>
                    </fieldset>
                </form>
                {!confirm && feedback}
                {!canManage && (
                    <p className="text-sm text-muted-foreground">
                        Kehadiran pada tanggal ini hanya dapat dilihat.
                    </p>
                )}
                <section className="neo-sunken min-w-0 rounded-xl p-4">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 className="font-semibold">
                            {teams.total} tim · {filters.date}
                        </h2>
                        {canManage && (
                            <Button
                                disabled={busy || !selected.length}
                                onClick={() => {
                                    setError('');
                                    setMessage('');
                                    setConfirm(true);
                                }}
                            >
                                Catat {selected.length || ''} tim terpilih
                            </Button>
                        )}
                    </div>
                    {canManage && teams.data.length > 0 && (
                        <label className="mb-4 flex min-h-11 items-center gap-3 text-sm">
                            <input
                                type="checkbox"
                                disabled={busy}
                                checked={teams.data.every((team) =>
                                    selected.includes(team.id),
                                )}
                                onChange={(e) =>
                                    setSelected(
                                        e.target.checked
                                            ? teams.data.map((team) => team.id)
                                            : [],
                                    )
                                }
                            />
                            Pilih semua pada halaman ini
                        </label>
                    )}
                    <div className="grid gap-3 lg:grid-cols-2">
                        {teams.data.map((team) => (
                            <article
                                key={team.id}
                                className="neo-raised min-w-0 rounded-xl bg-card p-4"
                            >
                                <div className="flex items-start gap-3">
                                    {canManage && (
                                        <input
                                            type="checkbox"
                                            className="mt-1 size-5"
                                            aria-label={`Pilih ${team.name}`}
                                            disabled={busy}
                                            checked={selected.includes(team.id)}
                                            onChange={(e) =>
                                                setSelected((current) =>
                                                    e.target.checked
                                                        ? [...current, team.id]
                                                        : current.filter(
                                                              (id) =>
                                                                  id !==
                                                                  team.id,
                                                          ),
                                                )
                                            }
                                        />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <h3 className="font-semibold break-words">
                                            {team.name}
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            {team.code}
                                        </p>
                                    </div>
                                    <span
                                        className={`rounded-lg px-2 py-1 text-xs font-semibold ${team.attendance?.status === 'present' ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : team.attendance?.status === 'absent' ? 'bg-red-500/10 text-red-700 dark:text-red-300' : 'bg-amber-500/10 text-amber-700 dark:text-amber-300'}`}
                                    >
                                        {
                                            labels[
                                                team.attendance?.status ??
                                                    'unrecorded'
                                            ]
                                        }
                                    </span>
                                </div>
                                <p className="mt-3 text-sm break-words text-muted-foreground">
                                    Layanan:{' '}
                                    {team.services
                                        .map((service) => service.name)
                                        .join(', ') ||
                                        'Belum ada layanan aktif'}
                                </p>
                                {team.attendance?.notes && (
                                    <p className="mt-2 text-sm break-words whitespace-pre-wrap">
                                        Catatan: {team.attendance.notes}
                                    </p>
                                )}
                                {canManage && (
                                    <Button
                                        className="mt-3"
                                        variant="outline"
                                        disabled={busy}
                                        onClick={() => {
                                            setSelected([team.id]);
                                            setStatus(
                                                team.attendance?.status ??
                                                    'present',
                                            );
                                            setNotes(
                                                team.attendance?.notes ?? '',
                                            );
                                            setError('');
                                            setMessage('');
                                            setConfirm(true);
                                        }}
                                    >
                                        {team.attendance
                                            ? 'Ubah kehadiran'
                                            : 'Catat kehadiran'}
                                    </Button>
                                )}
                            </article>
                        ))}
                    </div>
                    {!teams.data.length && (
                        <p className="py-10 text-center text-sm text-muted-foreground">
                            Tidak ada tim sesuai filter.
                        </p>
                    )}
                    <nav
                        aria-label="Halaman tim"
                        className="mt-4 flex flex-wrap gap-2"
                    >
                        {teams.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                disabled={busy || !link.url || link.active}
                                aria-current={link.active ? 'page' : undefined}
                                onClick={() => link.url && navigate(link.url)}
                            >
                                {link.label
                                    .replace(/&laquo;|&raquo;/g, '')
                                    .replace('Previous', 'Sebelumnya')
                                    .replace('Next', 'Berikutnya')
                                    .trim()}
                            </Button>
                        ))}
                    </nav>
                </section>
                <Dialog
                    open={confirm}
                    onOpenChange={(open) => {
                        if (!locked.current) {
                            setConfirm(open);
                        }
                    }}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Konfirmasi kehadiran tim</DialogTitle>
                            <DialogDescription>
                                {selected.length} tim terpilih untuk tanggal{' '}
                                {filters.date}. Status sebelumnya akan diganti.
                                {!supportsBulk &&
                                    ' Tim disimpan satu per satu. Jika gagal, perubahan yang sudah tersimpan tidak dibatalkan.'}
                            </DialogDescription>
                        </DialogHeader>
                        <label className="space-y-1 text-sm">
                            Status
                            <select
                                disabled={busy}
                                className={field}
                                value={status}
                                onChange={(e) =>
                                    setStatus(e.target.value as Status)
                                }
                            >
                                <option value="present">Hadir</option>
                                <option value="absent">Tidak Hadir</option>
                            </select>
                        </label>
                        <label className="space-y-1 text-sm">
                            Catatan
                            <textarea
                                className={field}
                                rows={3}
                                maxLength={2000}
                                disabled={busy || !supportsNotes}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                aria-describedby="notes-help"
                            />
                        </label>
                        <p
                            id="notes-help"
                            className="text-xs text-muted-foreground"
                        >
                            {supportsNotes
                                ? 'Maksimal 2000 karakter. Catatan berlaku untuk semua tim terpilih.'
                                : 'Catatan belum didukung server dan tidak akan dikirim.'}
                        </p>
                        {feedback}
                        <DialogFooter>
                            <Button
                                variant="outline"
                                disabled={busy}
                                onClick={() => setConfirm(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                disabled={busy || !selected.length}
                                onClick={save}
                            >
                                {busy ? 'Menyimpan...' : 'Simpan kehadiran'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </main>
        </AdminDashboardLayout>
    );
}
