import { useState, useMemo } from 'react';

export function useEmailValidation(value: string, serverError?: string) {
    const [touched, setTouched] = useState(false);

    const emailError = useMemo(() => {
        // Server errors take precedence if they exist
        if (serverError) {
            if (serverError.includes('required')) {
return 'Email wajib diisi.';
}

            if (serverError.includes('valid') || serverError.includes('format')) {
return 'Format email tidak valid.';
}

            if (
                serverError.includes('taken') ||
                serverError.includes('terdaftar') ||
                serverError.includes('sudah digunakan')
            ) {
return 'Email tersebut sudah terdaftar.';
}

            return serverError;
        }

        // Client-side validation only shows if touched OR if they started typing
        if (!touched && value.length === 0) {
return null;
}

        if (value.trim() === '') {
            return touched ? 'Email wajib diisi.' : null;
        }

        // Very basic regex: something @ something . something without spaces
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (!emailRegex.test(value)) {
            return 'Format email tidak valid.';
        }

        return null;
    }, [value, touched, serverError]);

    return {
        emailError,
        isEmailValid: value.trim() !== '' && emailError === null,
        setEmailTouched: () => setTouched(true),
    };
}
