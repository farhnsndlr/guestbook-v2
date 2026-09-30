import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';

type Team = { id: string; code: string; name: string; is_active: boolean; is_leader: boolean; services: { id: string; name: string }[] };
const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }, { title: 'Tim Saya', href: '/teams' }];
export default function MyTeams({ teams }: { teams: Team[] }) {
    return <AppLayout breadcrumbs={breadcrumbs}><Head title="Tim Saya" /><div className="space-y-4 p-4 md:p-6"><h1 className="text-2xl font-bold">Tim Saya</h1>{teams.length === 0 ? <Card><CardContent className="p-6 text-muted-foreground">Belum ada membership Tim Kerja aktif.</CardContent></Card> : <div className="grid gap-4 md:grid-cols-2">{teams.map((team) => <Card key={team.id}><CardHeader><CardTitle className="break-words"><Link href={`/teams/${team.id}`}>{team.name}</Link></CardTitle></CardHeader><CardContent className="space-y-3"><p className="font-mono text-sm">{team.code}</p><Badge>{team.is_leader ? 'Ketua' : 'Anggota aktif'}</Badge><div><p className="font-medium">Layanan</p><ul className="list-inside list-disc text-sm text-muted-foreground">{team.services.map((service) => <li key={service.id}>{service.name}</li>)}</ul></div></CardContent></Card>)}</div>}</div></AppLayout>;
}
