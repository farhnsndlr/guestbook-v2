import { Head, Link, router } from '@inertiajs/react';
import { Eye, Search, Star, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Feedback, FeedbackFilters, PaginatedData } from '@/types';

type Props = { feedback: PaginatedData<Feedback>; filters: FeedbackFilters };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }, { title: 'Feedback', href: '/feedback' }];

export default function FeedbackIndex({ feedback, filters }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Feedback | null>(null);

    const applyFilters = () => {
        router.get('/feedback', { search: search || undefined }, { preserveState: true, replace: true });
    };

    const handleDelete = (f: Feedback) => { setSelected(f); setDeleteModalOpen(true); };
    const handleConfirmDelete = () => {
        if (!selected) return;
        router.delete(`/feedback/${selected.id}`, {
            onSuccess: () => { setDeleteModalOpen(false); toast.success('Feedback dihapus.'); },
            onError: () => toast.error('Gagal.'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daftar Feedback" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div><h1 className="text-2xl font-bold">Daftar Feedback</h1><p className="text-sm text-muted-foreground">Umpan balik dari pengunjung.</p></div>
                <Card><CardContent className="p-4">
                    <form onSubmit={(e) => { e.preventDefault(); applyFilters(); }} className="flex gap-3">
                        <div className="relative flex-1"><Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" /><Input type="search" placeholder="Cari..." value={search} onChange={(e) => setSearch(e.target.value)} className="pl-9" /></div>
                        <Button type="submit" variant="secondary">Cari</Button>
                    </form>
                </CardContent></Card>
                {feedback.data.length === 0 ? <Card className="p-12 text-center"><p className="text-muted-foreground">Belum ada feedback.</p></Card> : (
                    <Card><div className="overflow-x-auto"><table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                            <tr><th className="px-6 py-3.5">Pengunjung</th><th className="px-6 py-3.5">Rating</th><th className="hidden px-6 py-3.5 md:table-cell">Layanan</th><th className="hidden px-6 py-3.5 md:table-cell">Komentar</th><th className="hidden px-6 py-3.5 md:table-cell">Tanggal</th><th className="px-6 py-3.5 text-right">Aksi</th></tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {feedback.data.map((f) => (
                                <tr key={f.id} className="hover:bg-muted/40">
                                    <td className="px-6 py-4"><Link href={`/feedback/${f.id}`} className="font-medium hover:underline">{f.visit?.visitor?.name}</Link></td>
                                    <td className="px-6 py-4"><div className="flex items-center gap-1"><Star className="h-4 w-4 fill-amber-400 text-amber-400" /><span className="font-medium">{f.rating}/5</span></div></td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{f.visit?.service?.code}</td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell truncate max-w-[200px]">{f.comment || '-'}</td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{new Date(f.submitted_at).toLocaleDateString('id-ID')}</td>
                                    <td className="px-6 py-4 text-right">
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="icon" asChild className="h-8 w-8"><Link href={`/feedback/${f.id}`}><Eye className="h-4 w-4" /></Link></Button>
                                            <Button variant="ghost" size="icon" onClick={() => handleDelete(f)} className="h-8 w-8 text-destructive"><Trash2 className="h-4 w-4" /></Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <div className="border-t px-6"><Pagination links={feedback.links} from={feedback.from} to={feedback.to} total={feedback.total} /></div></Card>
                )}
            </div>
            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Feedback" description={`Hapus feedback dari "${selected?.visit?.visitor?.name}"?`} confirmText="Hapus" variant="destructive" onConfirm={handleConfirmDelete} />
        </AppLayout>
    );
}
