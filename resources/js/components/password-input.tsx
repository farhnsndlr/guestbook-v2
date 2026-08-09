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
}: Omit<ComponentProps<'input'>, 'type'> & { inputClassName?: string, ref?: Ref<HTMLInputElement> }) {
    const [showPassword, setShowPassword] = useState(false);

    return (
        <div className={cn("relative w-full", className)}>
            <input
                type={showPassword ? 'text' : 'password'}
                className={cn("w-full h-full bg-transparent border-none px-4 py-3 text-sm focus:outline-none focus:ring-0 placeholder:text-[#404751]/50 pr-12", inputClassName)}
                ref={ref}
                {...props}
            />
            <button
                type="button"
                onClick={() => setShowPassword((prev) => !prev)}
                className="absolute inset-y-0 right-0 flex items-center justify-center px-4 text-[#404751]/60 hover:text-[#067ac1] transition-colors focus:outline-none"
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
