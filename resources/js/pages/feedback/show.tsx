import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calendar, Hash, MessageSquare, Star, User, Users } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Feedback } from '@/types';

type Props = { feedback: Feedback; can: { delete: boolean } };

export default function FeedbackShow({ feedback }: Props) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }, { title: 'Feedback', href: '/feedback' }, { title: feedback.visit?.visitor?.name ?? 'Detail', href: `/feedback/${feedback.id}` }]}>
            <Head title={`Feedback - ${feedback.visit?.visitor?.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild><Link href="/feedback"><ArrowLeft className="h-4 w-4" /></Link></Button>
                    <div><h1 className="text-2xl font-bold">Detail Feedback</h1><p className="text-sm text-muted-foreground">{feedback.visit?.visitor?.name}</p></div>
                </div>
                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2"><CardHeader><CardTitle className="text-lg font-semibold flex items-center gap-2"><MessageSquare className="h-5 w-5 text-primary" />Umpan Balik</CardTitle></CardHeader>
                        <CardContent className="space-y-6">
                            <div className="flex items-center gap-2"><span className="text-xs font-medium uppercase text-muted-foreground">Rating</span><div className="flex gap-0.5">{Array.from({ length: 5 }, (_, i) => <Star key={i} className={`h-6 w-6 ${i < feedback.rating ? 'fill-amber-400 text-amber-400' : 'text-muted'}`} />)}</div><span className="text-sm font-medium ml-2">{feedback.rating}/5</span></div>
                            <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Komentar</span><p className="text-sm mt-1">{feedback.comment || 'Tidak ada komentar.'}</p></div>
                            <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Dikirim</span><p className="text-sm">{new Date(feedback.submitted_at).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</p></div>
                        </CardContent>
                    </Card>
                    <Card><CardHeader><CardTitle className="text-base font-semibold">Terkait</CardTitle></CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            {feedback.visit?.visitor && <div className="flex items-start gap-3"><User className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/visitors/${feedback.visit.visitor.id}`} className="font-medium hover:underline">{feedback.visit.visitor.name}</Link></div></div>}
                            {feedback.visit?.staff && <div className="flex items-start gap-3 border-t pt-3"><Users className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/staff/${feedback.visit.staff.id}`} className="font-medium hover:underline">{feedback.visit.staff.name}</Link></div></div>}
                            {feedback.visit?.service && <div className="flex items-start gap-3 border-t pt-3"><Hash className="mt-0.5 h-4 w-4 shrink-0" /><div><p className="font-medium">{feedback.visit.service.name}</p></div></div>}
                            {feedback.visit && <div className="flex items-start gap-3 border-t pt-3"><Calendar className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/visits/${feedback.visit.id}`} className="font-medium hover:underline">Kunjungan</Link></div></div>}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
