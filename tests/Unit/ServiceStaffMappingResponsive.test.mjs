import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import React from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';

const source = readFileSync(
    new URL(
        '../../resources/js/pages/service-staff-mapping/index.tsx',
        import.meta.url,
    ),
    'utf8',
);
const require = createRequire(import.meta.url);
const exports = {};
runInNewContext(
    ts.transpileModule(source, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            jsx: ts.JsxEmit.ReactJSX,
        },
    }).outputText,
    {
        exports,
        require(name) {
            if (name === '@inertiajs/react') {
                return {
                    Head: () => null,
                    Link: ({ preserveScroll, ...props }) => {
                        assert.equal(preserveScroll, true);

                        return React.createElement('a', props);
                    },
                    router: {},
                };
            }

            if (name === 'sonner') {
                return { toast: {} };
            }

            if (name.includes('admin-dashboard-layout')) {
                return { default: ({ children }) => children };
            }

            if (name === 'lucide-react') {
                return { Users: () => null };
            }

            if (name === '@/components/ui/button') {
                return { Button: 'button' };
            }

            if (name === '@/components/ui/input') {
                return { Input: 'input' };
            }

            if (name === '@/components/ui/label') {
                return { Label: 'label' };
            }

            return require(name);
        },
    },
);
const longName = 'Layanan'.repeat(40);
const member = {
    id: 'staff',
    name: longName,
    email: `${'email'.repeat(40)}@example.test`,
    has_user: true,
    teams: [{ id: 'team', name: longName }],
    mapped: false,
    unavailable_reason: null,
};
function render(
    members = [member],
    services = [{ id: 'service', name: longName }],
) {
    return renderToStaticMarkup(
        React.createElement(exports.default, {
            services,
            teams: [],
            selectedServiceId: services[0]?.id ?? null,
            filters: { search: '', team_id: '' },
            staff: {
                data: members,
                links: [
                    {
                        url: '/service-staff-mapping?page=2',
                        label: '2',
                        active: false,
                    },
                ],
            },
        }),
    );
}

test('mapping uses responsive fields and bounded keyboard-accessible table scroll', () => {
    const html = render();
    assert.match(html, /grid-cols-1/);
    assert.match(html, /sm:grid-cols-2/);
    assert.match(html, /xl:grid-cols-4/);
    assert.doesNotMatch(html, /md:grid-cols-4/);
    assert.match(html, /max-w-7xl/);
    assert.match(html, /neo-subtle rounded-2xl/);
    assert.match(html, /max-w-full overflow-x-auto/);
    assert.match(
        html,
        /role="region"[^>]*aria-labelledby="mapping-results-heading"[^>]*aria-describedby="mapping-scroll-hint"[^>]*tabindex="0"/,
    );
    assert.match(html, /min-w-\[960px\] table-fixed/);
    assert.match(html, /<colgroup>/);
    assert.match(html, /col class="w-\[22%\]"/);
    assert.match(html, /col class="w-\[26%\]"/);
    assert.match(html, /col class="w-\[24%\]"/);
    assert.match(html, /col class="w-\[14%\]"/);
    assert.match(html, /\[overflow-wrap:anywhere\] break-all/);
    assert.equal((html.match(/scope="col"/g) ?? []).length, 5);
    assert.match(html, /min-h-11 w-full/);
    assert.match(html, /min-h-11 min-w-11/);
    assert.ok(html.includes(member.email));
    assert.ok(html.includes(longName));
});

test('unavailable staff keeps disabled action and visible reason', () => {
    const html = render([
        { ...member, unavailable_reason: 'Email tidak valid' },
    ]);
    assert.match(html, /Email tidak valid/);
    assert.match(html, /disabled=""[^>]*aria-label="Petakan/);
});

test('empty services and staff keep usable empty states', () => {
    const html = render([], []);
    assert.match(html, /Tidak ada layanan aktif/);
    assert.match(html, /Tidak ada pegawai sesuai filter/);
    assert.match(html, /aria-busy="false"/);
});
