import { useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

type Option = {
    id: string;
    name: string;
    is_active: boolean;
};

type TeamFormData = {
    code: string;
    name: string;
    description: string;
    is_active: boolean;
    staff_ids: string[];
    leader_staff_id: string | null;
    service_ids: string[];
};

export function TeamForm({
    initial,
    staff,
    services,
    action,
}: {
    initial: TeamFormData;
    staff: Option[];
    services: Option[];
    action: string;
}) {
    const { data, setData, post, put, processing, errors } = useForm(initial);

    const toggle = (
        field: 'staff_ids' | 'service_ids',
        id: string,
        checked: boolean,
    ) => {
        const values = checked
            ? [...data[field], id]
            : data[field].filter((value) => value !== id);

        setData(field, values);

        if (field === 'staff_ids' && !values.includes(data.leader_staff_id ?? '')) {
            setData('leader_staff_id', null);
        }
    };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (action === '/teams') {
            post(action);
        } else {
            put(action);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                    <Label htmlFor="code">Kode Tim</Label>
                    <Input
                        id="code"
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value.toUpperCase())}
                        required
                    />
                    <InputError message={errors.code} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="name">Nama Tim</Label>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        required
                    />
                    <InputError message={errors.name} />
                </div>
            </div>

            <div className="space-y-2">
                <Label htmlFor="description">Deskripsi</Label>
                <textarea
                    id="description"
                    rows={3}
                    className="w-full rounded-md border bg-transparent p-3 text-sm"
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                />
                <InputError message={errors.description} />
            </div>

            <label className="flex min-h-11 items-center gap-2">
                <Checkbox
                    checked={data.is_active}
                    onCheckedChange={(value) => setData('is_active', Boolean(value))}
                />
                Tim aktif
            </label>

            <fieldset className="space-y-2">
                <legend className="font-medium">Anggota Pegawai</legend>
                <div className="grid max-h-64 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-2">
                    {staff.map((item) => (
                        <label key={item.id} className="flex min-h-11 items-center gap-2">
                            <Checkbox
                                disabled={!item.is_active}
                                checked={data.staff_ids.includes(item.id)}
                                onCheckedChange={(value) => toggle('staff_ids', item.id, Boolean(value))}
                            />
                            {item.name}
                            {!item.is_active && ' (Tidak aktif)'}
                        </label>
                    ))}
                </div>
                <InputError message={errors.staff_ids} />
            </fieldset>

            <div className="space-y-2">
                <Label htmlFor="leader">Ketua</Label>
                <select
                    id="leader"
                    className="min-h-11 w-full rounded-md border bg-background px-3"
                    value={data.leader_staff_id ?? ''}
                    onChange={(e) => setData('leader_staff_id', e.target.value || null)}
                >
                    <option value="">Belum ditentukan</option>
                    {staff
                        .filter((item) => item.is_active && data.staff_ids.includes(item.id))
                        .map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                </select>
                <InputError message={errors.leader_staff_id} />
            </div>

            <fieldset className="space-y-2">
                <legend className="font-medium">Layanan</legend>
                <div className="grid max-h-64 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-2">
                    {services.map((item) => (
                        <label key={item.id} className="flex min-h-11 items-center gap-2">
                            <Checkbox
                                disabled={!item.is_active}
                                checked={data.service_ids.includes(item.id)}
                                onCheckedChange={(value) => toggle('service_ids', item.id, Boolean(value))}
                            />
                            {item.name}
                            {!item.is_active && ' (Tidak aktif)'}
                        </label>
                    ))}
                </div>
                <InputError message={errors.service_ids} />
            </fieldset>

            <Button type="submit" disabled={processing}>
                {processing && <Spinner />} Simpan
            </Button>
        </form>
    );
}
