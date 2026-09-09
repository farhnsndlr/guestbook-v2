import { Download, Eye, FileWarning } from 'lucide-react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type AssignmentLetterPreviewProps = {
    previewUrl: string;
    downloadUrl: string;
    triggerClassName?: string;
};

export function AssignmentLetterPreview({
    previewUrl,
    downloadUrl,
    triggerClassName,
}: AssignmentLetterPreviewProps) {
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(true);
    const [failed, setFailed] = useState(false);

    const handleOpenChange = (nextOpen: boolean) => {
        setOpen(nextOpen);

        if (nextOpen) {
            setLoading(true);
            setFailed(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <button
                type="button"
                onClick={() => handleOpenChange(true)}
                className={cn(
                    'neo-raised active:neo-recessed inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-all hover:text-primary',
                    triggerClassName,
                )}
            >
                <Eye className="h-4 w-4" />
                Preview
            </button>
            <DialogContent className="grid h-[calc(100dvh-1rem)] max-h-[900px] w-[calc(100vw-1rem)] max-w-6xl grid-rows-[auto_minmax(0,1fr)_auto] gap-0 overflow-hidden p-0 sm:h-[90dvh] sm:w-[calc(100vw-2rem)] sm:max-w-6xl">
                <DialogHeader className="border-b border-border px-4 py-4 pr-14 text-left sm:px-6">
                    <DialogTitle>Preview Surat Tugas</DialogTitle>
                    <DialogDescription className="sr-only">
                        Preview dokumen PDF Surat Tugas
                    </DialogDescription>
                </DialogHeader>

                <div className="relative min-h-0 overflow-hidden bg-muted/40">
                    {loading && !failed && (
                        <div className="absolute inset-0 z-10 flex items-center justify-center gap-2 bg-background text-sm text-muted-foreground">
                            <Spinner className="h-5 w-5" />
                            Memuat preview surat tugas...
                        </div>
                    )}
                    {failed ? (
                        <div className="flex h-full flex-col items-center justify-center gap-3 px-6 text-center text-sm text-muted-foreground">
                            <FileWarning className="h-10 w-10" />
                            <p>
                                Preview tidak dapat ditampilkan pada perangkat
                                ini.
                                <br />
                                Silakan download Surat Tugas untuk melihat
                                dokumen.
                            </p>
                        </div>
                    ) : (
                        <iframe
                            key={open ? previewUrl : undefined}
                            src={open ? previewUrl : undefined}
                            title="Preview Surat Tugas"
                            className="h-full min-h-[50dvh] w-full border-0"
                            onLoad={() => setLoading(false)}
                            onError={() => {
                                setLoading(false);
                                setFailed(true);
                            }}
                        />
                    )}
                </div>

                <DialogFooter className="border-t border-border p-3 sm:p-4">
                    <a
                        href={downloadUrl}
                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90 sm:w-auto"
                    >
                        <Download className="h-4 w-4" />
                        Download PDF
                    </a>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
