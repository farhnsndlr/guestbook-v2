import { router } from '@inertiajs/react';
import { Bell, BellOff, CheckCheck, Loader2, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { NotificationData, NotificationItem } from '@/types';

function UnreadBadge({ count }: { count: number }) {
    if (count < 1) {
        return null;
    }

    return (
        <span className="absolute -top-1 -right-1 flex min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[10px] leading-5 font-bold text-destructive-foreground tabular-nums ring-2 ring-card">
            {count > 99 ? '99+' : count}
        </span>
    );
}

function NotificationButton({ count }: { count: number }) {
    return (
        <span className="relative flex size-11 items-center justify-center rounded-xl text-muted-foreground transition-colors hover:bg-primary/5 hover:text-primary focus-visible:outline-none">
            <Bell className="size-5" />
            <UnreadBadge count={count} />
            <span className="sr-only">Notifikasi, {count} belum dibaca</span>
        </span>
    );
}

function NotificationList({ data }: { data: NotificationData }) {
    const [processingId, setProcessingId] = useState<string | null>(null);
    const [processingAll, setProcessingAll] = useState(false);

    const markAllRead = () => {
        if (processingAll || processingId || data.unread_count < 1) {
            return;
        }

        setProcessingAll(true);
        router.post(
            '/notifications/read-all',
            {},
            {
                preserveScroll: true,
                preserveState: true,
                only: ['auth'],
                onError: () => toast.error('Gagal menandai notifikasi.'),
                onFinish: () => setProcessingAll(false),
            },
        );
    };

    const markRead = (item: NotificationItem) => {
        if (item.read_at || processingId) {
            return;
        }

        setProcessingId(item.id);
        router.post(
            `/notifications/${item.id}/read`,
            { stay: true },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['auth'],
                onError: () => toast.error('Gagal menandai notifikasi.'),
                onFinish: () => setProcessingId(null),
            },
        );
    };

    const deleteNotification = (item: NotificationItem) => {
        if (processingId) {
            return;
        }

        setProcessingId(item.id);
        router.delete(`/notifications/${item.id}`, {
            preserveScroll: true,
            preserveState: true,
            only: ['auth'],
            onError: () => toast.error('Gagal menghapus notifikasi.'),
            onFinish: () => setProcessingId(null),
        });
    };

    const openNotification = (item: NotificationItem) => {
        if (processingId || processingAll) {
            return;
        }

        if (item.read_at) {
            router.visit(item.url);

            return;
        }

        setProcessingId(item.id);
        router.post(
            `/notifications/${item.id}/read`,
            {},
            {
                onError: () => toast.error('Notifikasi tidak dapat dibuka.'),
                onFinish: () => setProcessingId(null),
            },
        );
    };

    return (
        <div className="flex min-h-0 flex-1 flex-col">
            <div className="flex shrink-0 items-center justify-between gap-3 border-b border-border px-4 py-3">
                <div>
                    <h2 className="font-semibold text-foreground">
                        Notifikasi
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        {data.unread_count} belum dibaca
                    </p>
                </div>
                {data.unread_count > 0 ? (
                    <button
                        type="button"
                        disabled={processingAll || processingId !== null}
                        onClick={markAllRead}
                        className="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-primary hover:bg-primary/5 disabled:opacity-50"
                    >
                        {processingAll ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : (
                            <CheckCheck className="size-4" />
                        )}
                        Tandai semua dibaca
                    </button>
                ) : null}
            </div>

            {data.items.length === 0 ? (
                <div className="flex flex-1 flex-col items-center justify-center px-6 py-12 text-center">
                    <BellOff className="mb-3 size-7 text-muted-foreground/50" />
                    <p className="text-sm font-semibold">
                        Belum ada notifikasi
                    </p>
                    <p className="mt-1 max-w-64 text-xs leading-relaxed text-muted-foreground">
                        Anda akan menerima pemberitahuan terbaru di sini.
                    </p>
                </div>
            ) : (
                <ul className="min-h-0 flex-1 divide-y divide-border overflow-y-auto overscroll-contain">
                    {data.items.map((item) => {
                        const isProcessing = processingId === item.id;

                        return (
                            <li
                                key={item.id}
                                className={
                                    item.read_at
                                        ? 'bg-card'
                                        : 'bg-primary/[0.07]'
                                }
                            >
                                <button
                                    type="button"
                                    disabled={
                                        processingAll || processingId !== null
                                    }
                                    onClick={() => openNotification(item)}
                                    className="flex min-h-20 w-full items-start gap-3 px-4 pt-3 pb-1 text-left transition-colors hover:bg-primary/5 disabled:opacity-60"
                                >
                                    <span
                                        className={`mt-1.5 size-2 shrink-0 rounded-full ${item.read_at ? 'bg-muted-foreground/30' : 'bg-primary'}`}
                                        aria-hidden="true"
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span
                                            className={`block text-sm break-words ${item.read_at ? 'font-medium' : 'font-bold'}`}
                                        >
                                            {item.title}
                                        </span>
                                        <span className="mt-0.5 line-clamp-2 block text-xs leading-relaxed break-words text-muted-foreground">
                                            {item.message}
                                        </span>
                                        <span className="mt-1 block text-[11px] text-muted-foreground/80">
                                            {item.created_at_human}
                                        </span>
                                    </span>
                                </button>
                                <div className="flex min-h-11 items-center justify-end gap-1 px-3 pb-2 pl-9">
                                    {!item.read_at ? (
                                        <button
                                            type="button"
                                            disabled={
                                                isProcessing || processingAll
                                            }
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                markRead(item);
                                            }}
                                            className="inline-flex min-h-11 items-center rounded-lg px-3 text-xs font-semibold text-primary hover:bg-primary/5 disabled:opacity-50"
                                        >
                                            {isProcessing ? (
                                                <Loader2 className="mr-1.5 size-4 animate-spin" />
                                            ) : null}
                                            Tandai sudah dibaca
                                        </button>
                                    ) : null}
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <button
                                                type="button"
                                                aria-label="Hapus notifikasi"
                                                disabled={
                                                    isProcessing ||
                                                    processingAll
                                                }
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    deleteNotification(item);
                                                }}
                                                className="neo-raised inline-flex size-11 items-center justify-center rounded-xl text-destructive hover:bg-destructive/10 focus-visible:ring-2 focus-visible:ring-destructive/30 focus-visible:outline-none disabled:opacity-50"
                                            >
                                                {isProcessing ? (
                                                    <Loader2 className="size-4 animate-spin" />
                                                ) : (
                                                    <Trash2 className="size-4" />
                                                )}
                                            </button>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            Hapus notifikasi
                                        </TooltipContent>
                                    </Tooltip>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}

export default function NotificationCenter({
    data,
}: {
    data: NotificationData;
}) {
    const [desktopOpen, setDesktopOpen] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);

    return (
        <>
            <div className="hidden md:block">
                <DropdownMenu open={desktopOpen} onOpenChange={setDesktopOpen}>
                    <DropdownMenuTrigger asChild>
                        <button type="button" aria-label="Buka notifikasi">
                            <NotificationButton count={data.unread_count} />
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        align="end"
                        side="right"
                        sideOffset={12}
                        className="neo-subtle flex max-h-[min(32rem,calc(100dvh-1rem))] w-[min(22rem,calc(100vw-1rem))] flex-col overflow-hidden rounded-xl border-border bg-card p-0"
                    >
                        <NotificationList data={data} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
            <div className="md:hidden">
                <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                    <SheetTrigger asChild>
                        <button type="button" aria-label="Buka notifikasi">
                            <NotificationButton count={data.unread_count} />
                        </button>
                    </SheetTrigger>
                    <SheetContent
                        side="bottom"
                        className="h-[min(85svh,42rem)] gap-0 overflow-hidden rounded-t-2xl border-border bg-card p-0 pb-[env(safe-area-inset-bottom)] [&>button]:top-2.5 [&>button]:right-2.5 [&>button]:size-11"
                    >
                        <SheetHeader className="sr-only">
                            <SheetTitle>Notifikasi</SheetTitle>
                            <SheetDescription>
                                Pemberitahuan terbaru untuk akun Anda.
                            </SheetDescription>
                        </SheetHeader>
                        <NotificationList data={data} />
                    </SheetContent>
                </Sheet>
            </div>
        </>
    );
}
