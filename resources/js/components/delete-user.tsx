import { useForm } from '@inertiajs/react';
import { AlertTriangle, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

export default function DeleteUser() {
    const [isOpen, setIsOpen] = useState(false);
    const passwordInput = useRef<HTMLInputElement>(null);

    const {
        data,
        setData,
        delete: destroy,
        processing,
        reset,
        errors,
        clearErrors,
    } = useForm({
        password: '',
    });

    const handleDeleteUser = (e: React.FormEvent) => {
        e.preventDefault();

        destroy(ProfileController.destroy().url, {
            preserveScroll: true,
            onSuccess: () => {
                setIsOpen(false);
                reset();
            },
            onError: () => {
                passwordInput.current?.focus();
            },
        });
    };

    const handleOpenChange = (open: boolean) => {
        setIsOpen(open);

        if (!open) {
            reset();
            clearErrors();
        }
    };

    return (
        <section className="neo-raised rounded-xl border border-destructive/30 bg-destructive/5 p-5 sm:p-6">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="space-y-1">
                    <h2 className="text-base font-semibold text-destructive">
                        Hapus Akun
                    </h2>
                    <p className="text-xs text-muted-foreground sm:text-sm">
                        Menghapus akun beserta seluruh data terkait. Tindakan
                        ini tidak dapat dibatalkan.
                    </p>
                </div>

                <Dialog open={isOpen} onOpenChange={handleOpenChange}>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-user-button"
                            className="shrink-0 font-semibold"
                        >
                            <Trash2 className="mr-1.5 h-4 w-4" />
                            Hapus Akun
                        </Button>
                    </DialogTrigger>

                    <DialogContent className="sm:max-w-[425px]">
                        <form onSubmit={handleDeleteUser} className="space-y-4">
                            <DialogHeader>
                                <DialogTitle className="flex items-center gap-2 text-base font-semibold text-destructive">
                                    <AlertTriangle className="h-5 w-5 shrink-0 text-destructive" />
                                    Konfirmasi Hapus Akun
                                </DialogTitle>
                                <DialogDescription className="pt-1 text-xs leading-relaxed text-muted-foreground">
                                    Penghapusan akun bersifat permanen. Seluruh
                                    data yang terkait dengan akun Anda akan
                                    dihapus dan tidak dapat dipulihkan. Masukkan
                                    kata sandi akun Anda untuk mengonfirmasi.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="space-y-2 py-1">
                                <Label
                                    htmlFor="delete-password"
                                    className="text-xs font-semibold text-foreground"
                                >
                                    Kata Sandi{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <PasswordInput
                                    id="delete-password"
                                    name="password"
                                    ref={passwordInput}
                                    value={data.password}
                                    onChange={(e) =>
                                        setData('password', e.target.value)
                                    }
                                    placeholder="Masukkan kata sandi akun"
                                    autoComplete="current-password"
                                    className="h-10 w-full rounded-lg border border-border bg-background text-sm"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <DialogFooter className="gap-2 pt-2 sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => handleOpenChange(false)}
                                    disabled={processing}
                                    className="h-9 px-4 text-xs font-medium"
                                >
                                    Batal
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    data-test="confirm-delete-user-button"
                                    className="h-9 px-4 text-xs font-semibold"
                                >
                                    {processing && (
                                        <Spinner className="mr-1.5 h-3.5 w-3.5" />
                                    )}
                                    {processing
                                        ? 'Menghapus...'
                                        : 'Hapus Akun Secara Permanen'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </section>
    );
}
