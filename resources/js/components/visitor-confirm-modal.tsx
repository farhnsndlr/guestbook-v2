import { useEffect, useRef } from 'react';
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
    iconClassName = 'text-[#067ac1]',
    children,
    confirmLabel,
    onConfirm,
    processing = false,
    processingLabel,
    confirmClassName = 'bg-[#067ac1] text-white',
    dismissOnly = false,
    dismissLabel,
}: Props) {
    const titleId = useRef(`rv-modal-${Math.random().toString(36).slice(2)}`).current;
    const dialogRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!open) return;

        const previouslyFocused = document.activeElement as HTMLElement | null;
        const dialog = dialogRef.current;

        // Move focus into the dialog (first focusable element or the dialog itself).
        const firstFocusable = dialog?.querySelector<HTMLElement>(
            'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])',
        );
        firstFocusable?.focus() ?? dialog?.focus();

        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key !== 'Escape' || processing) return;
            e.stopPropagation();
            onClose();
        };
        const onFocusIn = (e: FocusEvent) => {
            // Trap focus inside the dialog while open.
            if (dialog && !dialog.contains(e.target as Node)) {
                firstFocusable?.focus() ?? dialog.focus();
            }
        };

        document.addEventListener('keydown', onKeyDown);
        document.addEventListener('focusin', onFocusIn);

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            document.removeEventListener('focusin', onFocusIn);
            previouslyFocused?.focus?.();
        };
    }, [open, processing, onClose]);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity animate-in fade-in-0 duration-200">
            <div
                ref={dialogRef}
                role="dialog"
                aria-modal="true"
                aria-labelledby={titleId}
                tabIndex={-1}
                className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-8 max-w-md w-full border border-white/40 flex flex-col items-center text-center max-h-[90vh] overflow-y-auto outline-none animate-in fade-in-0 zoom-in-95 duration-200 ease-out"
            >
                {icon && (
                    <div className={`w-14 h-14 sm:w-20 sm:h-20 mb-4 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 shrink-0 ${iconClassName}`}>
                        {icon}
                    </div>
                )}
                <h3 id={titleId} className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-2 sm:mb-3">
                    {title}
                </h3>
                {description && (
                    <p className="text-sm text-[#404751] leading-relaxed mb-6">{description}</p>
                )}

                {children}

                <div className="flex flex-col-reverse sm:flex-row gap-2.5 sm:gap-3 w-full mt-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={processing}
                        className="flex-1 flex items-center justify-center h-12 sm:h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50"
                    >
                        {dismissOnly ? (dismissLabel ?? 'Tutup') : 'Batal'}
                    </button>
                    {!dismissOnly && confirmLabel && (
                        <button
                            type="button"
                            onClick={onConfirm}
                            disabled={processing}
                            className={`flex-1 flex items-center justify-center gap-2 h-12 sm:h-[52px] px-4 rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50 disabled:cursor-not-allowed ${confirmClassName}`}
                        >
                            {processing && <Spinner className="w-4 h-4" />}
                            {processing ? (processingLabel ?? 'Memproses...') : confirmLabel}
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
}

