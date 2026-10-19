import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('services index uses max-w-7xl page shell and consistent neo-subtle header', () => {
    const page = readFileSync(
        new URL('../../resources/js/pages/services/index.tsx', import.meta.url),
        'utf8',
    );
    assert.match(
        page,
        /mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8/,
    );
    assert.match(
        page,
        /<header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">/,
    );
    assert.match(
        page,
        /<h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">/,
    );
    assert.match(page, /w-full flex-col gap-2 sm:w-auto sm:flex-row/);
});

test('service-staff-mapping index uses max-w-7xl page shell and consistent neo-subtle header', () => {
    const page = readFileSync(
        new URL(
            '../../resources/js/pages/service-staff-mapping/index.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        page,
        /mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8/,
    );
    assert.match(
        page,
        /<header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">/,
    );
    assert.match(
        page,
        /<h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">/,
    );
});

test('services create and edit forms use max-w-7xl page shell and neo-subtle header', () => {
    for (const form of ['create.tsx', 'edit.tsx', 'show.tsx']) {
        const page = readFileSync(
            new URL(
                `../../resources/js/pages/services/${form}`,
                import.meta.url,
            ),
            'utf8',
        );
        assert.match(
            page,
            /mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8/,
        );
        assert.match(
            page,
            /<header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">/,
        );
    }
});
