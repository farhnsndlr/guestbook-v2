export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header className={variant === 'small' ? '' : 'mb-8 space-y-0.5'}>
            <h2
                className={
                    variant === 'small'
                        ? 'mb-1 text-sm font-semibold tracking-tight text-foreground'
                        : 'text-lg font-bold tracking-tight text-foreground sm:text-xl'
                }
            >
                {title}
            </h2>
            {description && (
                <p className="text-xs text-muted-foreground sm:text-sm">{description}</p>
            )}
        </header>
    );
}
