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

type Option = {
    id: string;
    code: string;
    name: string;
    staff: Array<{ id: string; name: string }>;
};
type Props = {
    assignment: Assignment;
    canAssign: boolean;
    optionsUrl: string;
    assignmentUrl: string;
};

export function MeetingAssignmentCard({
    assignment,
    canAssign,
    optionsUrl,
    assignmentUrl,
}: Props) {
    const [open, setOpen] = useState(false);
    const [unassignOpen, setUnassignOpen] = useState(false);
    const [options, setOptions] = useState<Option[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [unassignErrors, setUnassignErrors] = useState<
        Record<string, string>
    >({});
    const [teamId, setTeamId] = useState(assignment.team_id ?? '');
    const [staffId, setStaffId] = useState(assignment.staff_id ?? '');
    const [reason, setReason] = useState('');
    const [unassignReason, setUnassignReason] = useState('');
    const [processing, setProcessing] = useState(false);
    const team = options.find((option) => option.id === teamId);
    const hasAssignment = Boolean(assignment.team_id || assignment.staff_id);
    const reassigning = requiresAssignmentReason(assignment, teamId, staffId);

    const openAssignment = async () => {
        if (!canAssign || processing) {
            return;
        }

        setTeamId(assignment.team_id ?? '');
        setStaffId(assignment.staff_id ?? '');
        setReason('');
        setErrors({});
        setOpen(true);

        if (options.length > 0 || loading) {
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

            setOptions((await response.json()) as Option[]);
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

        if (
            !canAssign ||
            processing ||
            !teamId ||
            !staffId ||
            (reassigning && !reason.trim())
        ) {
            return;
        }

        setProcessing(true);
        setErrors({});
        router.put(
            assignmentUrl,
            { team_id: teamId, staff_id: staffId, reason: reason || null },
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
            <Dialog
                open={open}
                onOpenChange={(value) => !processing && setOpen(value)}
            >
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Penanggung Jawab Pertemuan</DialogTitle>
                        <DialogDescription>
                            Pilih tim, lalu pegawai aktif dari tim tersebut.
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
                            <div className="space-y-2">
                                <Label htmlFor="assignment-team">Tim</Label>
                                <Select
                                    disabled={!canAssign || processing}
                                    value={teamId}
                                    onValueChange={(value) => {
                                        setTeamId(value);
                                        setStaffId('');
                                    }}
                                >
                                    <SelectTrigger
                                        id="assignment-team"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Pilih tim" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.map((option) => (
                                            <SelectItem
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.code} · {option.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.team_id}
                                    role="alert"
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="assignment-staff">
                                    Pegawai
                                </Label>
                                <Select
                                    value={staffId}
                                    onValueChange={setStaffId}
                                    disabled={
                                        !canAssign || processing || !teamId
                                    }
                                >
                                    <SelectTrigger
                                        id="assignment-staff"
                                        className="w-full"
                                    >
                                        <SelectValue placeholder="Pilih pegawai" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {team?.staff.map((staff) => (
                                            <SelectItem
                                                key={staff.id}
                                                value={staff.id}
                                            >
                                                {staff.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.staff_id}
                                    role="alert"
                                />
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
                                    maxLength={500}
                                    onChange={(event) =>
                                        setReason(event.target.value)
                                    }
                                />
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
                                    onClick={() => setOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button
                                    disabled={
                                        !canAssign ||
                                        processing ||
                                        !teamId ||
                                        !staffId ||
                                        (reassigning && !reason.trim())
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
