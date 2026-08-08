import { Head, Link, useForm, usePage } from '@inertiajs/react';
import React, { useId, useMemo, useRef } from 'react';
import { toast } from 'sonner';

type ServiceItem = {
    id: string;
    code: string;
    name: string;
};

type StaffItem = {
    id: string;
    name: string;
    email: string;
    services?: ServiceItem[];
};

type Props = {
    services: ServiceItem[];
    staff: StaffItem[];
    identificationTypes?: string[];
};

export default function GuestbookCreate({ services, staff }: Props) {
    const fileInputRef = useRef<HTMLInputElement>(null);
    const dateInputId = useId();
    const timeInputId = useId();
    const { flash } = usePage<{ flash?: { success?: string; error?: string } }>().props;

    const { data, setData, post, processing, errors, reset } = useForm<{
        nama_lengkap: string;
        jenis_kelamin: string;
        alamat: string;
        jenis_identitas: string;
        nomor_identitas: string;
        telepon: string;
        email: string;
        instansi: string;
        jabatan: string;
        layanan_id: string;
        pegawai_id: string;
        catatan: string;
        surat_tugas: File | null;
    }>({
        nama_lengkap: '',
        jenis_kelamin: '',
        alamat: '',
        jenis_identitas: 'KTP',
        nomor_identitas: '',
        telepon: '',
        email: '',
        instansi: '',
        jabatan: '',
        layanan_id: '',
        pegawai_id: '',
        catatan: '',
        surat_tugas: null,
    });

    // Display currentDate (formatted in Indonesian)
    const todayFormatted = useMemo(() => {
        const d = new Date();
        const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        const months = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        return `${days[d.getDay()]}, ${String(d.getDate()).padStart(2, '0')} ${months[d.getMonth()]} ${d.getFullYear()}`;
    }, []);

    // Filter staff according to selected service
    const filteredStaff = useMemo(() => {
        if (!data.layanan_id) {
            return [];
        }
        return staff.filter((s) =>
            s.services?.some((srv) => srv.id === data.layanan_id),
        );
    }, [data.layanan_id, staff]);

    const handleServiceChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
        const newServiceId = e.target.value;
        setData((prev) => ({
            ...prev,
            layanan_id: newServiceId,
            pegawai_id: '', // reset staff when service changes
        }));
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files[0]) {
            setData('surat_tugas', e.target.files[0]);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/guestbook', {
            forceFormData: true,
            onSuccess: () => {
                reset();
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
                toast.success('Buku tamu berhasil diisi.');
            },
            onError: () => {
                toast.error('Mohon periksa kembali isian formulir.');
            },
        });
    };

    return (
        <div className="bg-[#f8f9ff] min-h-screen bg-pattern font-sans text-[#0d1c2e] flex flex-col justify-between">
            <Head>
                <title>Kunjungan Langsung - Buku Tamu Kemdiktisaintek</title>
                <link
                    rel="stylesheet"
                    href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap"
                />
            </Head>

            <div className="w-full max-w-[1200px] mx-auto px-4 sm:px-6 pt-4 sm:pt-6 flex-1 flex flex-col gap-4 sm:gap-6">
                {/* Top Compact Navbar / Header */}
                <header className="w-full">
                    <div className="flex items-center justify-between h-14 sm:h-16 px-6 sm:px-8 md:px-10 bg-[#f8f9ff] rounded-xl neo-raised border border-white/40">
                        <div className="flex items-center gap-3">
                            <div className="size-9 sm:size-10 rounded-full neo-raised bg-[#f0f2f5] p-1 flex items-center justify-center shrink-0">
                                <img
                                    alt="Logo Kemdiktisaintek"
                                    className="size-full object-contain rounded-full"
                                    src="/logo-kemdiktisaintek.webp"
                                />
                            </div>
                            <div className="flex flex-col">
                                <span className="text-[13px] sm:text-[15px] font-bold text-[#00609b] leading-tight">
                                    Direktorat Sumber Daya
                                </span>
                                <span className="text-[10px] sm:text-[12px] text-[#404751] leading-tight">
                                    Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                                </span>
                            </div>
                        </div>
                    </div>
                </header>

                <main className="w-full pb-6">
                    {/* Main Form Container */}
                    <div className="bg-[#f8f9ff] rounded-xl neo-raised p-6 sm:p-8 md:p-10 border border-white/40">
                        {/* Header Section */}
                        <div className="flex items-start gap-4 mb-8 border-b border-[#d5e3fc] pb-5">
                            <Link
                                href="/"
                                aria-label="Kembali"
                                className="mt-1 p-2 bg-[#f8f9ff] rounded-full neo-raised hover:shadow-neo-subtle active:neo-sunken transition-all flex items-center justify-center text-[#00609b]"
                            >
                                <span className="material-symbols-outlined">arrow_back</span>
                            </Link>
                            <div>
                                <h1 className="text-[22px] md:text-[28px] font-bold text-[#00609b] mb-1">
                                    Kunjungan Langsung
                                </h1>
                                <p className="text-[13px] md:text-[15px] text-[#404751]">
                                    Lengkapi data berikut untuk mencatat kunjungan Anda.
                                </p>
                            </div>
                        </div>

                    {flash?.success && (
                        <div className="mb-8 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                            {flash.success}
                        </div>
                    )}

                    <form onSubmit={handleSubmit} className="space-y-8">
                        {/* SECTION 1: DATA PENGUNJUNG */}
                        <div>
                            <h2 className="text-[18px] md:text-[20px] font-semibold text-[#00609b] mb-6 mt-4 flex items-center gap-2">
                                <span className="material-symbols-outlined text-xl">person</span>
                                Data Pengunjung
                            </h2>
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 md:gap-6">
                                {/* Nama Lengkap */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="nama_lengkap">
                                        Nama Lengkap <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="nama_lengkap"
                                        name="nama_lengkap"
                                        required
                                        type="text"
                                        value={data.nama_lengkap}
                                        onChange={(e) => setData('nama_lengkap', e.target.value)}
                                    />
                                    {errors.nama_lengkap && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.nama_lengkap}</span>
                                    )}
                                </div>

                                {/* Jenis Kelamin */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="jenis_kelamin">
                                        Jenis Kelamin <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <select
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="jenis_kelamin"
                                        name="jenis_kelamin"
                                        required
                                        value={data.jenis_kelamin}
                                        onChange={(e) => setData('jenis_kelamin', e.target.value)}
                                    >
                                        <option disabled value="">-- Pilih Jenis Kelamin --</option>
                                        <option value="L">Laki-laki</option>
                                        <option value="P">Perempuan</option>
                                    </select>
                                    {errors.jenis_kelamin && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.jenis_kelamin}</span>
                                    )}
                                </div>

                                {/* Alamat */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="alamat">
                                        Alamat Tempat Tinggal <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <textarea
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="alamat"
                                        name="alamat"
                                        required
                                        rows={2}
                                        value={data.alamat}
                                        onChange={(e) => setData('alamat', e.target.value)}
                                    />
                                    {errors.alamat && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.alamat}</span>
                                    )}
                                </div>

                                {/* Jenis Identitas (ONLY KTP/NIK & NUPTK) */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="jenis_identitas">
                                        Jenis Identitas <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <select
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="jenis_identitas"
                                        name="jenis_identitas"
                                        required
                                        value={data.jenis_identitas}
                                        onChange={(e) => setData('jenis_identitas', e.target.value)}
                                    >
                                        <option value="KTP">KTP / NIK</option>
                                        <option value="NUPTK">NUPTK</option>
                                    </select>
                                    {errors.jenis_identitas && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.jenis_identitas}</span>
                                    )}
                                </div>

                                {/* Nomor Identitas */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="nomor_identitas">
                                        Nomor Identitas <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="nomor_identitas"
                                        name="nomor_identitas"
                                        required
                                        type="text"
                                        value={data.nomor_identitas}
                                        onChange={(e) => setData('nomor_identitas', e.target.value)}
                                    />
                                    {errors.nomor_identitas && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.nomor_identitas}</span>
                                    )}
                                </div>

                                {/* Email */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="email">
                                        Alamat Email
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="email"
                                        name="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                    />
                                    {errors.email && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.email}</span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* SECTION 2: INFORMASI PENGUNJUNG */}
                        <div>
                            <h2 className="text-[18px] md:text-[20px] font-semibold text-[#00609b] mb-6 mt-8 flex items-center gap-2">
                                <span className="material-symbols-outlined text-xl">business_center</span>
                                Informasi Pengunjung
                            </h2>
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 md:gap-6">
                                {/* Instansi */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="instansi">
                                        Nama Instansi <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="instansi"
                                        name="instansi"
                                        required
                                        type="text"
                                        value={data.instansi}
                                        onChange={(e) => setData('instansi', e.target.value)}
                                    />
                                    {errors.instansi && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.instansi}</span>
                                    )}
                                </div>

                                {/* Jabatan */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="jabatan">
                                        Jabatan <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="jabatan"
                                        name="jabatan"
                                        required
                                        type="text"
                                        value={data.jabatan}
                                        onChange={(e) => setData('jabatan', e.target.value)}
                                    />
                                    {errors.jabatan && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.jabatan}</span>
                                    )}
                                </div>

                                {/* Telepon */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="telepon">
                                        Nomor Telepon <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="telepon"
                                        name="telepon"
                                        required
                                        type="tel"
                                        value={data.telepon}
                                        onChange={(e) => setData('telepon', e.target.value)}
                                    />
                                    {errors.telepon && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.telepon}</span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* SECTION 3: KEPERLUAN KUNJUNGAN */}
                        <div>
                            <h2 className="text-[18px] md:text-[20px] font-semibold text-[#00609b] mb-6 mt-8 flex items-center gap-2">
                                <span className="material-symbols-outlined text-xl">assignment</span>
                                Keperluan Kunjungan
                            </h2>
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 md:gap-6">
                                {/* Layanan (Dynamic from backend) */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="layanan">
                                        Layanan <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <select
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="layanan"
                                        name="layanan_id"
                                        required
                                        value={data.layanan_id}
                                        onChange={handleServiceChange}
                                    >
                                        <option value="">-- Pilih Layanan --</option>
                                        {services.map((srv) => (
                                            <option key={srv.id} value={srv.id}>
                                                {srv.name}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.layanan_id && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.layanan_id}</span>
                                    )}
                                </div>

                                {/* Pegawai (Dynamic filtered by service) */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="pegawai">
                                        Berkeinginan Bertemu <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <select
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="pegawai"
                                        name="pegawai_id"
                                        required
                                        disabled={!data.layanan_id}
                                        value={data.pegawai_id}
                                        onChange={(e) => setData('pegawai_id', e.target.value)}
                                    >
                                        <option value="">
                                            {data.layanan_id
                                                ? filteredStaff.length > 0
                                                    ? '-- Pilih Pegawai --'
                                                    : '-- Tidak ada pegawai untuk layanan ini --'
                                                : '-- Pilih Layanan Terlebih Dahulu --'}
                                        </option>
                                        {filteredStaff.map((st) => (
                                            <option key={st.id} value={st.id}>
                                                {st.name}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.pegawai_id && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.pegawai_id}</span>
                                    )}
                                </div>

                                {/* Tanggal Pertemuan (Display only for Walk-in) */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor={dateInputId}>
                                        Tanggal Pertemuan <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e] cursor-default opacity-85"
                                        id={dateInputId}
                                        name="tanggal_pertemuan"
                                        readOnly
                                        type="text"
                                        value={todayFormatted}
                                    />
                                </div>

                                {/* Waktu Pertemuan (Display real-time / saat registrasi) */}
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor={timeInputId}>
                                        Waktu Pertemuan <span className="text-[#ba1a1a]">*</span>
                                    </label>
                                    <input
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e] cursor-default opacity-85"
                                        id={timeInputId}
                                        name="waktu_pertemuan"
                                        readOnly
                                        type="text"
                                        value="Saat Kedatangan (Langsung)"
                                    />
                                </div>
                            </div>
                        </div>

                        {/* SECTION 4 & 5: DOKUMEN & CATATAN */}
                        <div>
                            <h2 className="text-[18px] md:text-[20px] font-semibold text-[#00609b] mb-6 mt-8 flex items-center gap-2">
                                <span className="material-symbols-outlined text-xl">attach_file</span>
                                Dokumen Tambahan
                            </h2>
                            <div className="grid grid-cols-1 gap-4">
                                <div className="flex flex-col">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block">
                                        Surat Tugas
                                    </label>
                                    <div
                                        role="button"
                                        tabIndex={0}
                                        onClick={() => fileInputRef.current?.click()}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter' || e.key === ' ') {
                                                e.preventDefault();
                                                fileInputRef.current?.click();
                                            }
                                        }}
                                        className="w-full bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] rounded-lg border-2 border-dashed border-[#dce9ff] p-8 flex flex-col items-center justify-center cursor-pointer hover:bg-[#f8f9ff] transition-colors focus:outline-none focus:ring-2 focus:ring-[#00609b]/30"
                                    >
                                        <span className="material-symbols-outlined text-4xl text-[#00609b] mb-3 opacity-80">
                                            upload_file
                                        </span>
                                        <span className="text-[16px] font-semibold text-[#0d1c2e] mb-1">
                                            {data.surat_tugas ? data.surat_tugas.name : 'Unggah Surat Tugas'}
                                        </span>
                                        <span className="text-[12px] text-[#404751]">
                                            {data.surat_tugas
                                                ? `${(data.surat_tugas.size / 1024 / 1024).toFixed(2)} MB - Klik untuk mengganti`
                                                : 'PDF, maksimal 10 MB'}
                                        </span>
                                        <input
                                            ref={fileInputRef}
                                            accept=".pdf"
                                            className="hidden"
                                            id="surat_tugas"
                                            name="surat_tugas"
                                            type="file"
                                            onChange={handleFileChange}
                                        />
                                    </div>
                                    {errors.surat_tugas && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.surat_tugas}</span>
                                    )}
                                </div>

                                <div className="flex flex-col mt-4">
                                    <label className="text-[12px] font-semibold tracking-wider text-[#404751] mb-2 block" htmlFor="catatan">
                                        Catatan Tambahan
                                    </label>
                                    <textarea
                                        className="bg-[#f0f2f5] shadow-[inset_2px_2px_5px_#d1d9e6,inset_-2px_-2px_5px_#ffffff] border-none rounded-lg focus:ring-2 focus:ring-[#00609b]/20 focus:outline-none transition-all duration-200 w-full py-3 px-4 text-[14px] text-[#0d1c2e]"
                                        id="catatan"
                                        name="catatan"
                                        placeholder="Tambahkan catatan jika perlu..."
                                        rows={4}
                                        value={data.catatan}
                                        onChange={(e) => setData('catatan', e.target.value)}
                                    />
                                    {errors.catatan && (
                                        <span className="text-xs text-[#ba1a1a] mt-1.5">{errors.catatan}</span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Bottom Actions */}
                        <div className="pt-8 mt-4 border-t border-[#d5e3fc] flex flex-col md:flex-row justify-end items-center gap-4">
                            <Link
                                href="/"
                                className="w-full md:w-auto text-center bg-[#f8f9ff] text-[#00609b] rounded-lg neo-raised py-3 px-8 font-semibold text-[16px] transition-all duration-200 hover:shadow-neo-subtle active:neo-sunken"
                            >
                                Kembali
                            </Link>
                            <button
                                className="w-full md:w-auto bg-[#067ac1] text-white rounded-lg neo-raised py-3 px-8 font-semibold text-[16px] transition-all duration-200 hover:shadow-neo-subtle active:neo-sunken disabled:opacity-50 disabled:cursor-not-allowed"
                                disabled={processing}
                                type="submit"
                            >
                                {processing ? 'Menyimpan...' : 'Simpan Kunjungan'}
                            </button>
                        </div>
                    </form>
                </div>
            </main>
        </div>

        <footer className="w-full text-center pb-4 pt-4">
            <p className="text-[12px] font-medium text-[#404751]/60">
                Copyright 2026 Direktorat Sumber Daya, Kementerian Pendidikan Tinggi, Sains, dan Teknologi
            </p>
        </footer>
    </div>
);
}
