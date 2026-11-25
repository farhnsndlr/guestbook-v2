import { cn } from '@/lib/utils';

const INSTITUTION_IDENTITY = {
    directorate: 'Direktorat Sumber Daya',
    directorateGeneral: 'Direktorat Jenderal Pendidikan Tinggi',
    ministry: 'Kementerian Pendidikan Tinggi, Sains, dan Teknologi',
} as const;

type HeadingTag = 'h1' | 'p' | 'span';

type InstitutionBrandHeaderProps = {
    layout?: 'centered' | 'inline';
    size?: 'lg' | 'md' | 'compact';
    logoVariant?: 'plain' | 'raised';
    titleAs?: HeadingTag;
    className?: string;
};

const logoSizeClasses: Record<
    NonNullable<InstitutionBrandHeaderProps['size']>,
    string
> = {
    lg: 'size-14 sm:size-16',
    md: 'size-14 sm:size-16',
    compact: 'size-10 sm:size-11',
};

const logoVariantClasses: Record<
    NonNullable<InstitutionBrandHeaderProps['logoVariant']>,
    string
> = {
    plain: '',
    raised: 'neo-raised rounded-full bg-card p-1.5 sm:p-2',
};

const typographyClasses: Record<
    NonNullable<InstitutionBrandHeaderProps['size']>,
    {
        directorate: string;
        directorateGeneral: string;
        ministry: string;
        linesGap: string;
    }
> = {
    lg: {
        directorate:
            'text-lg leading-snug font-bold tracking-tight text-primary sm:text-2xl sm:leading-tight',
        directorateGeneral:
            'text-sm leading-snug font-medium text-foreground/90 sm:text-base',
        ministry:
            'text-xs leading-snug font-normal text-muted-foreground sm:text-sm',
        linesGap: 'gap-0.5 sm:gap-1',
    },
    md: {
        directorate:
            'text-lg leading-snug font-bold tracking-tight text-primary sm:text-[22px] sm:leading-tight',
        directorateGeneral:
            'text-sm leading-snug font-medium text-foreground/90 sm:text-[15px]',
        ministry:
            'text-xs leading-snug font-normal text-muted-foreground sm:text-sm',
        linesGap: 'gap-0.5 sm:gap-1',
    },
    compact: {
        directorate:
            'text-[13px] leading-tight font-bold tracking-tight text-primary sm:text-[15px]',
        directorateGeneral:
            'text-[11px] leading-tight font-medium text-foreground/90 sm:text-xs',
        ministry:
            'text-[10px] leading-tight font-normal text-muted-foreground sm:text-[11.5px]',
        linesGap: 'gap-0.5',
    },
};

export function InstitutionBrandHeader({
    layout = 'centered',
    size = 'lg',
    logoVariant = 'plain',
    titleAs = 'p',
    className,
}: InstitutionBrandHeaderProps) {
    const TitleTag = titleAs;
    const LineTag = layout === 'inline' ? 'span' : 'p';
    const typeScale = typographyClasses[size];

    return (
        <div
            className={cn(
                layout === 'centered'
                    ? 'flex w-full flex-col items-center gap-2.5 text-center sm:gap-3'
                    : 'flex min-w-0 items-center gap-3 text-left sm:gap-3.5',
                className,
            )}
        >
            <div
                className={cn(
                    'flex shrink-0 items-center justify-center',
                    logoSizeClasses[size],
                    logoVariantClasses[logoVariant],
                )}
            >
                <img
                    alt="Logo Kemdiktisaintek"
                    className="h-full w-full rounded-full object-contain"
                    src="/logo-kemdiktisaintek.webp"
                />
            </div>

            <div
                className={cn(
                    'flex min-w-0 flex-col',
                    layout === 'centered' ? 'items-center' : 'items-start',
                    typeScale.linesGap,
                )}
            >
                <TitleTag className={typeScale.directorate}>
                    {INSTITUTION_IDENTITY.directorate}
                </TitleTag>
                <LineTag className={typeScale.directorateGeneral}>
                    {INSTITUTION_IDENTITY.directorateGeneral}
                </LineTag>
                <LineTag className={typeScale.ministry}>
                    {INSTITUTION_IDENTITY.ministry}
                </LineTag>
            </div>
        </div>
    );
}
