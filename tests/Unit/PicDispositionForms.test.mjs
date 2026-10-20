import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const require = createRequire(import.meta.url);
function formPage(path, props) {
    let data;
    let visit;
    let transform;
    const exports = {};
    runInNewContext(
        ts.transpileModule(
            readFileSync(
                new URL(
                    `../../resources/js/pages/${path}.tsx`,
                    import.meta.url,
                ),
                'utf8',
            ),
            {
                compilerOptions: {
                    module: ts.ModuleKind.CommonJS,
                    jsx: ts.JsxEmit.ReactJSX,
                },
            },
        ).outputText,
        {
            exports,
            require(name) {
                if (name === 'react') {
                    return { useState: (value) => [value, () => {}] };
                }

                if (name === '@inertiajs/react') {
                    return {
                        Head: 'head',
                        Link: 'a',
                        router: {
                            get: (...args) => {
                                visit = args;
                            },
                        },
                        useForm(initial) {
                            data = initial;

                            return {
                                data,
                                errors: {},
                                processing: false,
                                setData(key, value) {
                                    data =
                                        typeof key === 'function'
                                            ? key(data)
                                            : { ...data, [key]: value };
                                },
                                transform(callback) {
                                    transform = callback;
                                },
                                post() {},
                                put() {},
                            };
                        },
                    };
                }

                if (name === 'sonner') {
                    return { toast: {} };
                }

                if (name.startsWith('@/') || name === 'lucide-react') {
                    return new Proxy({}, { get: (_, key) => key });
                }

                return require(name);
            },
        },
    );
    const tree = exports.default(props);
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
        nodes,
        data: () => data,
        visit: () => visit,
        transform: () => transform,
    };
}

for (const kind of ['appointments', 'visits']) {
    test(`${kind} create clears stale PIC and applies only latest explicit leader`, () => {
        const page = formPage(`${kind}/create`, {
            staff: [{ id: 'old', name: 'Old' }],
            services: [],
            visitors: [],
            defaultStaffId: 'old',
            selectedServiceId: 'old-service',
            serviceId: 'old-service',
            visitDate: '2026-10-20',
        });
        const select = page.nodes.find(
            (node) =>
                node.type === 'Select' && node.props.value === 'old-service',
        );
        select.props.onValueChange('new-service');
        assert.equal(page.data().service_id, 'new-service');
        assert.equal(page.data().staff_id, '');
        const request = page.visit();
        request[2].onSuccess({ props: { defaultStaffId: 'leader' } });
        assert.equal(page.data().staff_id, 'leader');
        select.props.onValueChange('no-leader');
        request[2].onSuccess({ props: { defaultStaffId: 'stale' } });
        assert.equal(page.data().staff_id, '');
        page.visit()[2].onSuccess({ props: { defaultStaffId: null } });
        assert.equal(page.data().staff_id, '');
    });

    test(`${kind} edit clears incompatible PIC but never submits assignment changes`, () => {
        const meeting = {
            id: 'meeting',
            staff_id: 'old',
            service_id: 'old-service',
            scheduled_at: '2026-10-20T10:00:00',
            visitor: {},
        };
        const page = formPage(`${kind}/edit`, {
            appointment: meeting,
            visit: meeting,
            staff: [],
            services: [],
            defaultStaffId: null,
        });
        page.nodes
            .find(
                (node) =>
                    node.type === 'Select' &&
                    node.props.value === 'old-service',
            )
            .props.onValueChange('new-service');
        page.visit()[2].onSuccess({ props: { staff: [{ id: 'new' }] } });
        assert.equal(page.data().service_id, 'new-service');
        assert.equal(page.data().staff_id, null);
        const staffSelect = page.nodes.find(
            (node) => node.type === 'Select' && node.props.value === 'old',
        );
        assert.equal(staffSelect.props.disabled, true);
        page.nodes
            .find((node) => node.type === 'form')
            .props.onSubmit({ preventDefault() {} });
        assert.equal(
            JSON.parse(JSON.stringify(page.transform()(page.data()))).staff_id,
            undefined,
        );
    });
}
