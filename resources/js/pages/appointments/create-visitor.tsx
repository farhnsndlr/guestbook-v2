import { Head, Link, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { CalendarPlus, CheckCircle, FileText, Lock, Upload, X } from 'lucide-react';
import { Spinner } from '@/components/ui/spinner';
import { home } from '@/routes';
import { store } from '@/routes/appointments';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Service, Staff as StaffType, Visitor } from '@/types';
type Props = {
    services: Service[];
    staff: StaffType[];
    visitor: Visitor;
};
// Helper: filter active staff that handle a given service
function filterStaffByService(staff: StaffType[], serviceId: string): StaffType[] {
    if (!serviceId) return [];
    return staff.filter(
        (s) => s.services && s.services.some((sv: { id: string }) => sv.id === serviceId)
    );
}
export default function CreateVisitorAppointment({ services, staff, visitor }: Props) {
    const { data, setData, post, processing, errors, clearErrors } = useForm<{
        service_id: string;
        staff_id: string;
        scheduled_at: string;
        purpose: string;
        description: string;
        letter: File | null;
    }>({
        service_id: '',
        staff_id: '',
        scheduled_at: '',
        purpose: '',
        description: '',
        letter: null,
    });
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [successOpen, setSuccessOpen] = useState(false);
    const [letterFile, setLetterFile] = useState<File | null>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [serverError, setServerError] = useState<string | null>(null);
    const [submittedData, setSubmittedData] = useState<{
        service_id: string;
        staff_id: string;
        scheduled_at: string;
    } | null>(null);
    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [data.service_id, staff]
    );
    const selectedService = services.find((s) => s.id === data.service_id);
    const selectedStaff = staff.find((s) => s.id === data.staff_id);
    const isFormValid =
        data.service_id !== '' &&
        data.staff_id !== '' &&
        data.scheduled_at !== '';
    const formatDateTime = (iso: string) => {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };
    const handleOpenConfirm = (e: React.FormEvent) => {
        e.preventDefault();
        if (!isFormValid) return;
        setServerError(null);
        setConfirmOpen(true);
    };
    const handleConfirmSubmit = () => {
        setConfirmOpen(false);
        if (letterFile) {
            setData('letter', letterFile as any);
        }
        post(store().url, {
            onSuccess: () => {
                setSuccessOpen(true);
            },
            onError: (err) => {
                const msg =
                    err.error ??
                    'Terjadi kendala saat mengajukan janji temu. Silakan coba lagi.';
                setServerError(typeof msg === 'string' ? msg : Object.values(err).flat().join(' '));
            },
            preserveScroll: true,
        });
    };
    const validateLetterFile = (file: File): string | null => {
        if (file.type !== 'application/pdf') return 'File harus berformat PDF.';
        if (file.size > 10 * 1024 * 1024) return 'Ukuran file maksimal 10 MB.';
        return null;
    };
    const handleLetterSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const err = validateLetterFile(file);
        if (err) { setLetterError(err); return; }
        setLetterError(null);
        setLetterFile(file);
        e.target.value = '';
    };
    const handleRemoveLetter = () => {
        setLetterFile(null);
        setLetterError(null);
    };
    const formatFileSize = (bytes: number) => {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };
    // Map backend English errors to Indonesian
    const translatedErrors = useMemo(() => {
        const result: Record<string, string> = {};
        for (const [key, msg] of Object.entries(errors)) {
            const m = String(msg);
            if (m.includes('required')) result[key] = 'Kolom ini wajib diisi.';
            else if (m.includes('after:now')) result[key] = 'Jadwal pertemuan harus berada di masa mendatang.';
            else result[key] = m;
        }
        return result;
    }, [errors]);
    return (
        <VisitorDashboardLayout>
            <Head title="Ajukan Janji Temu" />
            {/* Success Modal */}
            {successOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#0d1c2e]/40 backdrop-blur-sm p-4 sm:p-6">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-md w-full border border-white/40 shadow-xl flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#067ac1]">
                            <CheckCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Pengajuan Berhasil
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-2 max-w-[320px]">
                            Pengajuan janji temu Anda telah berhasil dikirim dan sedang menunggu verifikasi.
                        </p>
                        <div className="flex flex-col gap-3 w-full">
                            <Link
                                href="/appointments"
                                className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                            >
                                Lihat Janji Temu
                            </Link>
                        </div>
                    </div>
                </div>
            )}
            {/* Confirmation Modal */}
            {confirmOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-[#0d1c2e]/40 backdrop-blur-sm p-4 sm:p-6">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-md w-full border border-white/40 shadow-xl flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#067ac1]">
                            <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Konfirmasi Pengajuan
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Pastikan informasi janji temu yang Anda masukkan sudah benar sebelum dikirim.
                        </p>
                        <div className="w-full space-y-3 text-sm text-[#404751] mb-6">
                            <div className="flex justify-between border-b border-white/30 pb-2">
                                <span className="text-[#404751]/70">Layanan</span>
                                <span className="font-semibold">{selectedService?.name ?? '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-white/30 pb-2">
                                <span className="text-[#404751]/70">Pegawai</span>
                                <span className="font-semibold">{selectedStaff?.name ?? '-'}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-[#404751]/70">Tanggal/Waktu</span>
                                <span className="font-semibold">{formatDateTime(data.scheduled_at)}</span>
                            </div>
                        </div>
                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => setConfirmOpen(false)}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-6 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                onClick={handleConfirmSubmit}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                            >
                                Ajukan Janji Temu
                            </button>
                        </div>
                    </div>
                </div>
            )}
            {/* Main Form */}
            <div className="w-full h-full p-6 md:p-8 max-w-3xl mx-auto flex flex-col">
                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40 flex-1">
                    <div className="flex items-start mb-6 relative">
                        <div className="shrink-0 -ml-2 -mt-1 relative z-10">
                            <Link
                                href="/dashboard"
                                className="inline-flex w-10 h-10 items-center justify-center rounded-full bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] neo-raised hover:shadow-neo-subtle active:neo-recessed transition-all focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                aria-label="Kembali"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                    <path d="m12 19-7-7 7-7"/>
                                    <path d="M19 12H5"/>
                                </svg>
                            </Link>
                        </div>
                        <div className="flex-1 space-y-1 pt-1 -ml-8 pr-2 text-center">
                            <h2 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight">
                                Ajukan Janji Temu
                            </h2>
                            <p className="text-sm text-[#404751] px-4">
                                Lengkapi data berikut untuk mengajukan jadwal pertemuan dengan pegawai.
                            </p>
                        </div>
                    </div>
                            {/* Server Error Banner */}
                            {serverError && (
                                <div className="mb-6 p-4 rounded-xl bg-red-50 text-red-600 text-sm border border-red-100 text-center font-medium shadow-sm">
                                    {serverError}
                                </div>
                            )}
                            <form onSubmit={handleOpenConfirm} className="flex flex-col gap-5">
                                {/* Informasi Pengunjung (read-only, from profile) */}
                                <div className="rounded-xl border border-white/40 bg-[#f0f2f5] neo-sunken p-4">
                                    <div className="flex items-center justify-between mb-3">
                                        <h3 className="text-sm font-semibold text-[#0d1c2e]">
                                            Informasi Pengunjung
                                        </h3>
                                        <Link
                                            href="/settings/profile"
                                            className="inline-flex items-center gap-1 text-[11px] font-medium text-[#067ac1] hover:underline"
                                        >
                                            <Lock className="w-3 h-3" />
                                            Ubah dari Profil
                                        </Link>
                                    </div>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 text-sm">
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Nama</span>
                                            <span className="font-medium text-[#0d1c2e] truncate">{visitor.name}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Jenis Kelamin</span>
                                            <span className="font-medium text-[#0d1c2e]">
                                                {visitor.gender === 'L' ? 'Laki-laki' : visitor.gender === 'P' ? 'Perempuan' : '-'}
                                            </span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Jenis Identitas</span>
                                            <span className="font-medium text-[#0d1c2e]">{visitor.identification_type ?? '-'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Nomor Identitas</span>
                                            <span className="font-medium text-[#0d1c2e] truncate font-mono">{visitor.identification_number ?? '-'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Nomor Telepon</span>
                                            <span className="font-medium text-[#0d1c2e]">{visitor.phone}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Instansi</span>
                                            <span className="font-medium text-[#0d1c2e] truncate">{visitor.institution_name ?? '-'}</span>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 sm:col-span-2 border-b border-white/40 pb-1.5">
                                            <span className="text-xs text-[#404751]/70">Alamat</span>
                                            <span className="font-medium text-[#0d1c2e] text-right break-words max-w-[60%]">{visitor.address || '-'}</span>
                                        </div>
                                    </div>
                                    <p className="mt-3 text-[11px] text-[#404751]/60">
                                        Data ini diambil dari profil Anda dan tidak dapat diubah di sini.
                                    </p>
                                </div>
                                {/* Layanan */}
                                <div className="grid gap-2">
                                    <label htmlFor="service_id" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Layanan <span className="text-red-400">*</span>
                                    </label>
                                    <select
                                        id="service_id"
                                        value={data.service_id}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            setData((prev) => ({ ...prev, service_id: val, staff_id: '' }));
                                            setServerError(null);
                                            clearErrors();
                                        }}
                                        className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${translatedErrors.service_id ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                        aria-invalid={translatedErrors.service_id ? 'true' : 'false'}
                                    >
                                        <option value="">Pilih layanan...</option>
                                        {services.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                    </select>
                                    {translatedErrors.service_id && (
                                        <p className="text-sm font-medium text-red-500 mt-1">{translatedErrors.service_id}</p>
                                    )}
                                </div>
                                {/* Pegawai */}
                                <div className="grid gap-2">
                                    <label htmlFor="staff_id" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Pegawai yang Dituju <span className="text-red-400">*</span>
                                    </label>
                                    <select
                                        id="staff_id"
                                        value={data.staff_id}
                                        onChange={(e) => {
                                            setData('staff_id', e.target.value);
                                            setServerError(null);
                                            clearErrors();
                                        }}
                                        disabled={!data.service_id || filteredStaff.length === 0}
                                        className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${translatedErrors.staff_id ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'} disabled:opacity-50 disabled:cursor-not-allowed`}
                                        aria-invalid={translatedErrors.staff_id ? 'true' : 'false'}
                                    >
                                        <option value="">
                                            {!data.service_id
                                                ? 'Silakan pilih layanan terlebih dahulu.'
                                                : filteredStaff.length === 0
                                                ? 'Belum ada pegawai yang tersedia untuk layanan ini.'
                                                : 'Pilih pegawai...'}
                                        </option>
                                        {filteredStaff.map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.name}
                                            </option>
                                        ))}
                                    </select>
                                    {translatedErrors.staff_id && (
                                        <p className="text-sm font-medium text-red-500 mt-1">{translatedErrors.staff_id}</p>
                                    )}
                                </div>
                                {/* Tujuan/Keperluan */}
                                <div className="grid gap-2">
                                    <label htmlFor="purpose" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Tujuan / Keperluan <span className="text-red-400">*</span>
                                    </label>
                                    <input
                                        id="purpose"
                                        type="text"
                                        placeholder="Misal: Konsultasi akademik"
                                        value={data.purpose}
                                        onChange={(e) => setData('purpose', e.target.value)}
                                        className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${translatedErrors.purpose ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                    />
                                    {translatedErrors.purpose && (
                                        <p className="text-sm font-medium text-red-500 mt-1">{translatedErrors.purpose}</p>
                                    )}
                                </div>
                                {/* Keterangan */}
                                <div className="grid gap-2">
                                    <label htmlFor="description" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Keterangan <span className="text-xs text-[#404751]/40">(Opsional)</span>
                                    </label>
                                    <textarea
                                        id="description"
                                        rows={3}
                                        placeholder="Detail keperluan..."
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        className="w-full bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all resize-none"
                                    />
                                </div>
                                {/* Jadwal */}
                                <div className="grid gap-2">
                                    <label htmlFor="scheduled_at" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Jadwal Pertemuan <span className="text-red-400">*</span>
                                    </label>
                                    <input
                                        id="scheduled_at"
                                        type="datetime-local"
                                        value={data.scheduled_at}
                                        onChange={(e) => {
                                            setData('scheduled_at', e.target.value);
                                            setServerError(null);
                                            clearErrors();
                                        }}
                                        className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${translatedErrors.scheduled_at ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                        aria-invalid={translatedErrors.scheduled_at ? 'true' : 'false'}
                                    />
                                    {translatedErrors.scheduled_at && (
                                        <p className="text-sm font-medium text-red-500 mt-1">{translatedErrors.scheduled_at}</p>
                                    )}
                                </div>
                                {/* Dokumen Pendukung */}
                                <div className="grid gap-2">
                                    <label className="text-xs font-semibold text-[#404751]/70 pl-1">
                                        Surat Tugas <span className="text-xs text-[#404751]/40">(Opsional)</span>
                                    </label>
                                    <p className="text-[11px] text-[#404751]/50 pl-1 -mt-1">
                                        Unggah surat tugas dalam format PDF, maksimal 10 MB.
                                    </p>
                                    {!letterFile ? (
                                        <label className="flex items-center gap-3 w-full bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3 text-sm cursor-pointer hover:border-[#067ac1]/30 transition-colors">
                                            <Upload className="w-4 h-4 text-[#404751]/60 shrink-0" />
                                            <span className="text-[#404751]/60">Pilih File</span>
                                            <input
                                                type="file"
                                                accept="application/pdf"
                                                className="hidden"
                                                onChange={handleLetterSelect}
                                                disabled={processing}
                                            />
                                        </label>
                                    ) : (
                                        <div className="flex items-center justify-between bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3">
                                            <div className="flex items-center gap-3 min-w-0">
                                                <FileText className="w-4 h-4 text-[#067ac1] shrink-0" />
                                                <div className="text-sm text-[#404751] truncate">
                                                    <span className="font-medium">{letterFile.name}</span>
                                                    <span className="text-[#404751]/50 ml-2 text-xs">{formatFileSize(letterFile.size)}</span>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={handleRemoveLetter}
                                                className="shrink-0 ml-2 text-[#404751]/50 hover:text-red-500 transition-colors"
                                                aria-label="Hapus file"
                                            >
                                                <X className="w-4 h-4" />
                                            </button>
                                        </div>
                                    )}
                                    {letterError && (
                                        <p className="text-sm font-medium text-red-500 mt-1">{letterError}</p>
                                    )}
                                </div>
                                <div className="mt-4">
                                    <button
                                        type="submit"
                                        disabled={processing || !isFormValid}
                                        className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        {processing && <Spinner className="w-4 h-4" />}
                                        {processing ? 'MENGAJUKAN...' : 'AJUKAN JANJI TEMU'}
                                    </button>
                                </div>
                            </form>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}
CreateVisitorAppointment.layout = null;
