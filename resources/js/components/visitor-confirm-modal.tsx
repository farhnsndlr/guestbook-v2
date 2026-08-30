import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: string;
    icon?: React.ReactNode;
    iconClassName?: string;
    children?: React.ReactNode;
    confirmLabel?: string;
    onConfirm?: () => void;
    processing?: boolean;
    processingLabel?: string;
    confirmClassName?: string;
    /** Read-only variant: only a single dismiss action, no confirm button. */
    dismissOnly?: boolean;
    dismissLabel?: string;
};

/**
 * Accessible RV modal: role="dialog" + aria-modal + aria-labelledby, focus is
 * moved in, trapped, restored on close, and Escape dismisses (unless busy).
 * Matches the Ditdaya neo-brutalism language used by the visitor pages.
 */
export default function VisitorConfirmModal({
    open,
    onClose,
    title,
    description,
    icon,
    iconClassName = 'text-primary',
    children,
    confirmLabel,
    onConfirm,
    processing = false,
    processingLabel,
    confirmClassName = 'bg-primary text-primary-foreground',
    dismissOnly = false,
    dismissLabel,
}: Props) {
    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (!nextOpen && !processing) {
                    onClose();
                }
            }}
        >
            <DialogContent
                onPointerDownOutside={(event) => event.preventDefault()}
                onEscapeKeyDown={(event) => {
                    if (processing) {
                        event.preventDefault();
                    }
                }}
                className="flex max-h-[90vh] w-[calc(100%-2rem)] max-w-md flex-col items-center gap-0 overflow-y-auto rounded-2xl bg-card p-5 text-center outline-none sm:rounded-3xl sm:p-8 [&>button]:hidden"
            >
                {icon && (
                    <div
                        className={`neo-sunken mb-4 flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-border bg-card sm:mb-6 sm:h-20 sm:w-20 ${iconClassName}`}
                    >
                        {icon}
                    </div>
                )}
                <DialogTitle className="mb-2 text-xl font-bold tracking-tight text-foreground sm:mb-3 sm:text-2xl">
                    {title}
                </DialogTitle>
                {description && (
                    <DialogDescription className="mb-6 text-sm leading-relaxed text-muted-foreground">
                        {description}
                    </DialogDescription>
                )}

                {children}

                <div className="mt-2 flex w-full flex-col-reverse gap-2.5 sm:flex-row sm:gap-3">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-12 flex-1 items-center justify-center rounded-xl bg-card px-4 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-all duration-200 focus:ring-2 focus:ring-ring focus:outline-none disabled:opacity-50 sm:h-[52px]"
                    >
                        {dismissOnly ? (dismissLabel ?? 'Tutup') : 'Batal'}
                    </button>
                    {!dismissOnly && confirmLabel && (
                        <button
                            type="button"
                            onClick={onConfirm}
                            disabled={processing}
                            className={`flex h-12 flex-1 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold tracking-[0.05em] shadow-sm transition-all duration-200 focus:ring-2 focus:ring-ring focus:outline-none disabled:cursor-not-allowed disabled:opacity-50 sm:h-[52px] ${confirmClassName}`}
                        >
                            {processing && <Spinner className="h-4 w-4" />}
                            {processing
                                ? (processingLabel ?? 'Memproses...')
                                : confirmLabel}
                        </button>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
