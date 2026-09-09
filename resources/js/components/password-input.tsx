import { Eye, EyeOff } from 'lucide-react';
import type { ComponentProps, Ref } from 'react';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export default function PasswordInput({
    className,
    inputClassName,
    ref,
    ...props
}: Omit<ComponentProps<'input'>, 'type'> & {
    inputClassName?: string;
    ref?: Ref<HTMLInputElement>;
}) {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <div className={cn('relative w-full', className)}>
            <input
                type={showPassword ? 'text' : 'password'}
                className={cn(
                    'h-full w-full border-none bg-transparent px-4 py-3 pr-12 text-sm placeholder:text-muted-foreground/60 focus:ring-0 focus:outline-none',
                    inputClassName,
                )}
                ref={ref}
                {...props}
            />
            <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                className="absolute inset-y-0 right-0 flex items-center justify-center px-4 text-muted-foreground/60 transition-colors hover:text-primary focus:outline-none"
                aria-label={showPassword ? 'Hide password' : 'Show password'}
                tabIndex={-1}
            >
                {showPassword ? (
                    <EyeOff className="size-4.5" />
                ) : (
                    <Eye className="size-4.5" />
                )}
            </button>
        </div>
    );
}
