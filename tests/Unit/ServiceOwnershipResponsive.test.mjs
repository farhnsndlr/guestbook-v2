import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('service-ownership index uses max-w-7xl page shell and responsive neo-subtle header', () => {
    const page = readFileSync(
        new URL(
            '../../resources/js/pages/service-ownership/index.tsx',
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
        /<h1 className="[^"]*text-xl[^"]*font-bold[^"]*break-words[^"]*">/,
    );
});

test('service-ownership index uses responsive card grid and text-wrapping containers', () => {
    const page = readFileSync(
        new URL(
            '../../resources/js/pages/service-ownership/index.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        page,
        /grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3/,
    );
    assert.match(
        page,
        /flex min-w-0 flex-col justify-between rounded-2xl border/,
    );
    assert.match(page, /break-words/);
    assert.match(page, /break-all/);
    assert.match(page, /flex flex-wrap gap-1\.5/);
    assert.match(page, /Tim Pengampu Layanan/);
});

test('service-ownership dialog is bounded and responsive across viewports', () => {
    const page = readFileSync(
        new URL(
            '../../resources/js/pages/service-ownership/index.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(
        page,
        /max-h-\[90vh\] w-\[calc\(100%-2rem\)\] max-w-lg overflow-y-auto sm:max-w-xl/,
    );
    assert.match(page, /handler-teams-search/);
    assert.match(page, /handler_team_ids/);
    assert.match(page, /Kelola Penanggung Jawab & Tim Pengampu/);
});
