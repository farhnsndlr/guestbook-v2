import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const require = createRequire(import.meta.url);

function renderGuestbookSuccess(successfulVisit) {
    const exports = {};
    const reactObj = {
        useState: (value) => [value, () => {}],
        useId: () => 'mock-id',
        useRef: () => ({ current: null }),
        useCallback: (fn) => fn,
        useMemo: (fn) => fn(),
        useEffect: () => {},
        createElement: (type, props, ...children) => ({
            type,
            props: { ...props, children: children.length === 1 ? children[0] : children },
        }),
    };
    reactObj.default = reactObj;

    runInNewContext(
        ts.transpileModule(
            readFileSync(
                new URL('../../resources/js/pages/public/guestbook.tsx', import.meta.url),
                'utf8',
            ),
            {
                compilerOptions: {
                    module: ts.ModuleKind.CommonJS,
                    jsx: ts.JsxEmit.React,
                },
            },
        ).outputText,
        {
            exports,
            React: reactObj,
            crypto: globalThis.crypto,
            require(name) {
                if (name === 'react') {
                    return reactObj;
                }

                if (name === '@inertiajs/react') {
                    return {
                        Head: 'head',
                        Link: 'a',
                        router: { post() {}, patch() {}, get() {} },
                        usePage: () => ({
                            props: {
                                flash: { guestbookVisit: successfulVisit },
                            },
                        }),
                        useForm: (initial) => ({
                            data: initial,
                            errors: {},
                            processing: false,
                            setData() {},
                            clearErrors() {},
                            post() {},
                        }),
                    };
                }

                if (name.startsWith('@/') || name === 'lucide-react' || name === 'sonner') {
                    return new Proxy({}, { get: (_, key) => key });
                }

                return require(name);
            },
        },
    );

    const tree = exports.default({ services: [] });
    const nodes = [];
    function walk(node) {
        if (!node || typeof node !== 'object') {
            return;
        }

        if (Array.isArray(node)) {
            return node.forEach(walk);
        }

        nodes.push(node);
        walk(node.props?.children);
    }
    walk(tree);

    return {
        tree,
        nodes,
        text: JSON.stringify(tree),
    };
}

test('guestbook success screen does not render registration_reference UUID when waiting for ticket', () => {
    const uuid = '01a15b1a-9301-7086-9cd5-e876b530bb60';
    const result = renderGuestbookSuccess({
        registration_reference: uuid,
        registration_status: 'waiting_pic',
        queue_number: null,
        queue_type: null,
        queue_date: null,
        service_name: 'Layanan Pendanaan Sarpras',
        ticket_number: null,
    });

    assert.equal(result.text.includes(uuid), false, 'UUID must not be displayed in guestbook success UI');
    assert.ok(result.text.includes('Menunggu nomor antrean'), 'Must display Menunggu nomor antrean');
    assert.equal(result.text.includes('Referensi:'), false, 'Label Referensi must not be rendered');
});

test('guestbook success screen renders ticket_number as primary identity when issued without UUID', () => {
    const uuid = '01a15b1a-9301-7086-9cd5-e876b530bb60';
    const result = renderGuestbookSuccess({
        registration_reference: uuid,
        registration_status: 'ticket_issued',
        queue_number: 5,
        queue_type: 'walk_in',
        queue_date: '2026-10-21',
        service_name: 'Layanan Pendanaan Sarpras',
        ticket_number: 'PS-05',
    });

    assert.equal(result.text.includes(uuid), false, 'UUID must not be displayed in guestbook success UI');
    assert.ok(result.text.includes('PS-05'), 'Must render ticket_number as primary identity');
    assert.ok(result.text.includes('Nomor tiket telah diterbitkan'), 'Must display confirmed ticket state');
});
