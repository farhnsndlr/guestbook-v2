import { router } from '@inertiajs/react';
import { UserRoundCog } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
import {
    assignmentStatus,
    requiresAssignmentReason,
} from '@/lib/meeting-assignment';

export type Assignment = {
    team_id: string | null;
    staff_id: string | null;
    assigned_at: string | null;
    team: { id: string; code: string; name: string } | null;
    staff: { id: string; name: string } | null;
    assigned_by: { id: number; name: string } | null;
};

type AssignmentHistory = {
    id: string;
    action: string;
    reason: string | null;
    assigned_at: string;
    assigned_by: { id: number; name: string } | null;
    previous_team: { id: string; code: string; name: string } | null;
    new_team: { id: string; code: string; name: string } | null;
    previous_staff: { id: string; name: string } | null;
    new_staff: { id: string; name: string } | null;
};

type Candidate = {
    id: string;
    name: string;
    team_id?: string;
    team_name?: string;
    team_code?: string;
};

type IneligibleCandidate = {
    name: string;
    email?: string | null;
    reason: string;
};

type Option = {
    id: string;
    code: string;
    name: string;
    staff: Array<{ id: string; name: string }>;
    leader_id?: string | null;
};

type AssignmentOptionsResponse = {
    service?: { id: string; code?: string; name: string } | null;
    owner_team?: {
        id: string;
        code: string;
        name: string;
        status?: string;
    } | null;
    teams: Option[];
    default_staff_id?: string | null;
    candidates?: Candidate[];
    ineligible_candidates?: IneligibleCandidate[];
    operational_date?: string;
    team_status?: string;
    empty_reason?: string | null;
};
type Props = {
    assignment: Assignment;
    assignmentHistories?: AssignmentHistory[];
    canAssign: boolean;
    optionsUrl: string;
    assignmentUrl: string;
};

export function MeetingAssignmentCard({
    assignment,
    assignmentHistories = [],
    canAssign,
    optionsUrl,
    assignmentUrl,
}: Props) {
    const [open, setOpen] = useState(false);
    const [unassignOpen, setUnassignOpen] = useState(false);
    const [options, setOptions] = useState<Option[]>([]);
    const [candidates, setCandidates] = useState<Candidate[]>([]);
    const [ineligibleCandidates, setIneligibleCandidates] = useState<
        IneligibleCandidate[]
    >([]);
    const [serviceInfo, setServiceInfo] = useState<{ name: string } | null>(
        null,
    );
    const [ownerTeamInfo, setOwnerTeamInfo] = useState<{
        id: string;
        code: string;
        name: string;
        status?: string;
    } | null>(null);
    const [emptyReason, setEmptyReason] = useState<string | null>(null);
    const [defaultStaffId, setDefaultStaffId] = useState<string | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [unassignErrors, setUnassignErrors] = useState<
        Record<string, string>
    >({});
    const [teamId, setTeamId] = useState(assignment.team_id ?? '');
    const [staffId, setStaffId] = useState(assignment.staff_id ?? '');
    const [staffSearch, setStaffSearch] = useState('');
    const [reason, setReason] = useState('');
    const [unassignReason, setUnassignReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const team = options.find((option) => option.id === teamId);
    const hasAssignment = Boolean(assignment.team_id || assignment.staff_id);
    const reassigning = requiresAssignmentReason(assignment, teamId, staffId);

    const availableCandidates = team
        ? (team.staff ?? []).map((s) => ({
              id: s.id,
              name: s.name,
              team_id: team.id,
              team_name: team.name,
              team_code: team.code,
          }))
        : candidates;
    const reasonMissingForReassign = reassigning && !reason.trim();

    const filteredStaff = availableCandidates.filter((s) =>
        s.name.toLowerCase().includes(staffSearch.toLowerCase().trim()),
    );

    const handleDialogOpenChange = (value: boolean) => {
        if (processing) {
            return;
        }

        setOpen(value);

        if (!value) {
            setStaffSearch('');
            setReason('');
            setErrors({});
        }
    };

    const openAssignment = async () => {
        if (!canAssign || processing) {
            return;
        }

        setTeamId(assignment.team_id ?? '');
        setStaffId(assignment.staff_id ?? '');
        setStaffSearch('');
        setReason('');
        setErrors({});
        setIneligibleCandidates([]);
        setOpen(true);

        if (loading) {
            return;
        }

        setLoading(true);
        setError('');

        try {
            const response = await fetch(optionsUrl, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Gagal memuat pilihan penugasan.');
            }

            const rawData = await response.json();
            const parsedTeams: Option[] = Array.isArray(rawData)
                ? rawData
                : ((rawData as AssignmentOptionsResponse).teams ?? []);

            const parsedCandidates: Candidate[] = Array.isArray(rawData)
                ? []
                : ((rawData as AssignmentOptionsResponse).candidates ?? []);

            const derivedCandidates: Candidate[] =
                parsedCandidates.length > 0
                    ? parsedCandidates
                    : parsedTeams.flatMap((t) =>
                          (t.staff ?? []).map((s) => ({
                              id: s.id,
                              name: s.name,
                              team_id: t.id,
                              team_name: t.name,
                              team_code: t.code,
                          })),
                      );

            setOptions(parsedTeams);
            setCandidates(derivedCandidates);

            if (!Array.isArray(rawData)) {
                const structured = rawData as AssignmentOptionsResponse;
                setServiceInfo(structured.service ?? null);
                setOwnerTeamInfo(structured.owner_team ?? null);
                setEmptyReason(structured.empty_reason ?? null);
                setDefaultStaffId(structured.default_staff_id ?? null);
                setIneligibleCandidates(structured.ineligible_candidates ?? []);

                if (!assignment.staff_id) {
                    setStaffId(structured.default_staff_id ?? '');
                }

                const existingTeamValid =
                    Boolean(assignment.team_id) &&
                    parsedTeams.some(
                        (option) => option.id === assignment.team_id,
                    );

                if (!existingTeamValid) {
                    const ownerOption = parsedTeams.find(
                        (option) => option.id === structured.owner_team?.id,
                    );
                    setTeamId(
                        ownerOption?.id ??
                            (parsedTeams.length === 1 ? parsedTeams[0].id : ''),
                    );
                }
            } else if (parsedTeams.length === 1 && !assignment.team_id) {
                setTeamId(parsedTeams[0].id);
            }
        } catch (caught) {
            setError(
                caught instanceof Error
                    ? caught.message
                    : 'Gagal memuat pilihan penugasan.',
            );
        } finally {
            setLoading(false);
        }
    };

    const assign = (event: React.FormEvent) => {
        event.preventDefault();

        const targetTeamId =
            teamId || candidates.find((c) => c.id === staffId)?.team_id || '';

        if (
            !canAssign ||
            processing ||
            !staffId ||
            (reassigning && !reason.trim())
        ) {
            return;
        }

        setProcessing(true);
        setErrors({});
        router.put(
            assignmentUrl,
            {
                team_id: targetTeamId || null,
                staff_id: staffId,
                reason: reason || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    setReason('');
                    toast.success('Penanggung jawab berhasil disimpan.');
                },
                onError: (errors) => setErrors(errors),
                onFinish: () => setProcessing(false),
            },
        );
    };

    const unassign = (event: React.FormEvent) => {
        event.preventDefault();

        if (
            !canAssign ||
            !hasAssignment ||
            processing ||
            !unassignReason.trim()
        ) {
            return;
        }

        setProcessing(true);
        setUnassignErrors({});
        router.delete(assignmentUrl, {
            data: { reason: unassignReason },
            preserveScroll: true,
            onSuccess: () => {
                setUnassignOpen(false);
                setUnassignReason('');
                toast.success('Penanggung jawab berhasil dilepas.');
            },
            onError: (errors) => setUnassignErrors(errors),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <>
            <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold">
                    <UserRoundCog className="size-4 text-primary" />
                    Penanggung Jawab
                </h2>
                <p className="mb-4 text-sm text-muted-foreground">
                    {assignmentStatus(assignment)}
                </p>
                <dl className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt className="text-xs text-muted-foreground">Tim</dt>
                        <dd className="text-sm font-medium">
                            {assignment.team
                                ? `${assignment.team.code} · ${assignment.team.name}`
                                : 'Belum ada tim'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Pegawai
                        </dt>
                        <dd className="text-sm font-medium">
                            {assignment.staff?.name ?? 'Belum ditugaskan'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Ditetapkan oleh
                        </dt>
                        <dd className="text-sm">
                            {assignment.assigned_by?.name ?? '—'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Waktu penetapan
                        </dt>
                        <dd className="text-sm">
                            {assignment.assigned_at
                                ? new Date(
                                      assignment.assigned_at,
                                  ).toLocaleString('id-ID') + ' WIB'
                                : '—'}
                        </dd>
                    </div>
                </dl>
                {assignmentHistories.length > 0 && (
                    <div className="mt-5 border-t border-border pt-4">
                        <h3 className="text-sm font-semibold">
                            Riwayat Penugasan
                        </h3>
                        <ol className="mt-3 space-y-3 border-l border-border pl-4">
                            {assignmentHistories.map((history) => (
                                <li
                                    key={history.id}
                                    className="relative text-sm"
                                >
                                    <span className="absolute top-1.5 -left-[21px] size-2 rounded-full bg-primary" />
                                    <p className="font-medium">
                                        {history.action === 'unassigned'
                                            ? 'Penugasan dilepas'
                                            : history.action === 'reassigned'
                                              ? 'Penugasan diubah'
                                              : 'Penugasan ditetapkan'}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {history.new_team
                                            ? `${history.new_team.code} · ${history.new_team.name}`
                                            : history.previous_team
                                              ? `${history.previous_team.code} · ${history.previous_team.name}`
                                              : '—'}
                                        {' · '}
                                        {history.new_staff?.name ??
                                            history.previous_staff?.name ??
                                            '—'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {new Date(
                                            history.assigned_at,
                                        ).toLocaleString('id-ID')}{' '}
                                        WIB
                                        {' · '}
                                        {history.assigned_by?.name ?? '—'}
                                    </p>
                                    {history.reason && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Catatan: {history.reason}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ol>
                    </div>
                )}
                {canAssign && (
                    <div className="mt-4 flex flex-col gap-2 sm:flex-row">
                        <Button onClick={openAssignment} disabled={processing}>
                            {hasAssignment
                                ? 'Ubah Penugasan'
                                : 'Tetapkan Penanggung Jawab'}
                        </Button>
                        {hasAssignment && (
                            <Button
                                variant="destructive"
                                disabled={processing}
                                onClick={() => {
                                    setUnassignReason('');
                                    setUnassignErrors({});
                                    setUnassignOpen(true);
                                }}
                            >
                                Lepas Penugasan
                            </Button>
                        )}
                    </div>
                )}
            </section>
            <Dialog open={open} onOpenChange={handleDialogOpenChange}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Penanggung Jawab Pertemuan</DialogTitle>
                        <DialogDescription>
                            Daftar pegawai berasal dari anggota unit kerja
                            penanggung jawab layanan.
                        </DialogDescription>
                    </DialogHeader>
                    {loading ? (
                        <div className="flex justify-center gap-2 py-10">
                            <Spinner /> Memuat pilihan...
                        </div>
                    ) : error ? (
                        <p
                            role="alert"
                            className="bg-destructive/10 p-3 text-sm text-destructive"
                        >
                            {error}
                        </p>
                    ) : (
                        <form onSubmit={assign} className="space-y-4">
                            {Object.entries(errors)
                                .filter(
                                    ([field]) =>
                                        ![
                                            'team_id',
                                            'staff_id',
                                            'reason',
                                        ].includes(field),
                                )
                                .map(([field, message]) => (
                                    <InputError
                                        key={field}
                                        message={message}
                                        role="alert"
                                    />
                                ))}
                            {serviceInfo && (
                                <div className="space-y-1 rounded-lg border bg-muted/40 p-3 text-xs">
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Layanan:
                                        </span>
                                        <span className="font-semibold text-foreground">
                                            {serviceInfo.name}
                                        </span>
                                    </div>
                                    {(ownerTeamInfo || team) && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">
                                                Unit Penanggung Jawab:
                                            </span>
                                            <span className="font-medium text-foreground">
                                                {ownerTeamInfo?.name ??
                                                    team?.name}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}

                            {options.length > 1 ? (
                                <div className="space-y-2">
                                    <Label htmlFor="assignment-team">
                                        Unit Penanggung Jawab
                                    </Label>
                                    <Select
                                        disabled={!canAssign || processing}
                                        value={teamId}
                                        onValueChange={(value) => {
                                            setTeamId(value);
                                            setStaffId('');
                                            setStaffSearch('');
                                        }}
                                    >
                                        <SelectTrigger
                                            id="assignment-team"
                                            className="w-full"
                                        >
                                            <SelectValue placeholder="Pilih unit kerja penanggung jawab" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.map((option) => (
                                                <SelectItem
                                                    key={option.id}
                                                    value={option.id}
                                                >
                                                    {option.code} ·{' '}
                                                    {option.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.team_id}
                                        role="alert"
                                    />
                                </div>
                            ) : (
                                (options[0] || ownerTeamInfo) && (
                                    <div className="space-y-1">
                                        <Label className="text-xs text-muted-foreground">
                                            Unit Penanggung Jawab
                                        </Label>
                                        <div className="rounded-md border bg-muted/20 px-3 py-2 text-xs font-medium">
                                            {
                                                (options[0] ?? ownerTeamInfo!)
                                                    .code
                                            }{' '}
                                            ·{' '}
                                            {
                                                (options[0] ?? ownerTeamInfo!)
                                                    .name
                                            }
                                            {!options[0] && ownerTeamInfo
                                                ? ownerTeamInfo.status ===
                                                  'absent'
                                                    ? ' (Tidak Hadir)'
                                                    : ownerTeamInfo.status ===
                                                        'unrecorded'
                                                      ? ' (Belum Dicatat)'
                                                      : ' (Tidak tersedia)'
                                                : ''}
                                        </div>
                                    </div>
                                )
                            )}

                            <div className="space-y-2">
                                {candidates.length === 0 ? (
                                    <div
                                        role="alert"
                                        className="space-y-1 rounded-lg border border-destructive/20 bg-destructive/10 p-3 text-xs text-destructive"
                                    >
                                        <p className="font-semibold">
                                            Tidak ada pegawai (PIC) eligible
                                            yang tersedia untuk layanan ini.
                                        </p>
                                        <p className="text-muted-foreground">
                                            {emptyReason ||
                                                'Langkah perbaikan: pastikan unit kerja pengampu telah mencatat kehadiran pada tanggal kunjungan atau perbarui keanggotaan unit kerja pengampu layanan.'}
                                        </p>
                                    </div>
                                ) : (
                                    !defaultStaffId && (
                                        <p
                                            role="status"
                                            className="text-sm text-amber-700"
                                        >
                                            Owner atau ketua tim eligible belum
                                            tersedia. Pilih PIC yang sah secara
                                            manual.
                                        </p>
                                    )
                                )}
                                <Label htmlFor="assignment-staff">
                                    Petugas (PIC)
                                </Label>
                                {availableCandidates.length > 5 && (
                                    <Input
                                        type="search"
                                        placeholder="Cari nama pegawai / PIC..."
                                        value={staffSearch}
                                        onChange={(
                                            e: React.ChangeEvent<HTMLInputElement>,
                                        ) => setStaffSearch(e.target.value)}
                                        className="mb-1.5 h-9 text-xs"
                                        disabled={
                                            !canAssign ||
                                            processing ||
                                            availableCandidates.length === 0
                                        }
                                    />
                                )}
                                <Select
                                    value={staffId}
                                    onValueChange={(val) => {
                                        setStaffId(val);
                                        const chosen = candidates.find(
                                            (c) => c.id === val,
                                        );

                                        if (chosen?.team_id && !teamId) {
                                            setTeamId(chosen.team_id);
                                        }
                                    }}
                                    disabled={
                                        !canAssign ||
                                        processing ||
                                        availableCandidates.length === 0
                                    }
                                >
                                    <SelectTrigger
                                        id="assignment-staff"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Pilih pegawai (PIC)" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableCandidates.length === 0 ? (
                                            <div className="p-3 text-center text-xs text-muted-foreground">
                                                Tidak ada pegawai tersedia untuk
                                                penugasan layanan ini.
                                            </div>
                                        ) : filteredStaff.length > 0 ? (
                                            filteredStaff.map((staff) => (
                                                <SelectItem
                                                    key={staff.id}
                                                    value={staff.id}
                                                >
                                                    {staff.name}
                                                    {staff.id === defaultStaffId
                                                        ? ' (Ketua Tim Owner)'
                                                        : !teamId &&
                                                            staff.team_code
                                                          ? ` (${staff.team_code})`
                                                          : ''}
                                                </SelectItem>
                                            ))
                                        ) : (
                                            <div className="p-2 text-center text-xs text-muted-foreground">
                                                Pegawai tidak ditemukan
                                            </div>
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.staff_id}
                                    role="alert"
                                />
                                {ineligibleCandidates.length > 0 && (
                                    <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs text-amber-900 dark:text-amber-200">
                                        <p className="font-semibold">
                                            Kandidat SEKPRI yang belum memenuhi
                                            syarat:
                                        </p>
                                        <ul className="mt-1 list-disc space-y-0.5 pl-4">
                                            {ineligibleCandidates.map(
                                                (item, idx) => (
                                                    <li
                                                        key={`${item.name}-${idx}`}
                                                    >
                                                        <span className="font-medium">
                                                            {item.name}
                                                            {item.email
                                                                ? ` (${item.email})`
                                                                : ''}
                                                        </span>
                                                        : {item.reason}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="assignment-reason">
                                    Catatan / alasan{' '}
                                    {reassigning && (
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    )}
                                </Label>
                                <Textarea
                                    id="assignment-reason"
                                    disabled={!canAssign || processing}
                                    value={reason}
                                    required={reassigning}
                                    aria-invalid={reasonMissingForReassign}
                                    className={
                                        reasonMissingForReassign
                                            ? 'border-amber-500 focus-visible:ring-amber-500/30'
                                            : undefined
                                    }
                                    placeholder={
                                        reassigning
                                            ? 'Tuliskan alasan perubahan PIC (wajib diisi)...'
                                            : 'Catatan tambahan penugasan (opsional)...'
                                    }
                                    maxLength={500}
                                    onChange={(event) =>
                                        setReason(event.target.value)
                                    }
                                />
                                {reasonMissingForReassign && (
                                    <p
                                        role="status"
                                        className="text-xs font-medium text-amber-700 dark:text-amber-300"
                                    >
                                        Alasan penugasan ulang wajib diisi untuk
                                        mengaktifkan tombol Simpan.
                                    </p>
                                )}
                                <InputError
                                    message={errors.reason}
                                    role="alert"
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() =>
                                        handleDialogOpenChange(false)
                                    }
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        !canAssign ||
                                        processing ||
                                        !teamId ||
                                        !staffId ||
                                        reasonMissingForReassign
                                    }
                                >
                                    {processing && <Spinner />}
                                    {processing ? 'Menyimpan...' : 'Simpan'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
            <Dialog
                open={unassignOpen}
                onOpenChange={(value) => !processing && setUnassignOpen(value)}
            >
                <DialogContent className="w-[calc(100%-2rem)] sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Lepas Penugasan?</DialogTitle>
                        <DialogDescription>
                            Pertemuan tidak lagi memiliki tim dan pegawai
                            penanggung jawab.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={unassign} className="space-y-4">
                        {Object.entries(unassignErrors).map(
                            ([field, message]) => (
                                <InputError
                                    key={field}
                                    message={message}
                                    role="alert"
                                />
                            ),
                        )}
                        <div className="space-y-2">
                            <Label htmlFor="unassign-reason">
                                Alasan{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <Textarea
                                id="unassign-reason"
                                disabled={!canAssign || processing}
                                required
                                maxLength={500}
                                value={unassignReason}
                                onChange={(event) =>
                                    setUnassignReason(event.target.value)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={processing}
                                onClick={() => setUnassignOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                variant="destructive"
                                disabled={
                                    !canAssign ||
                                    !hasAssignment ||
                                    processing ||
                                    !unassignReason.trim()
                                }
                            >
                                {processing && <Spinner />}
                                {processing ? 'Melepas...' : 'Lepas Penugasan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
