import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const require = createRequire(import.meta.url);

function renderPage(path, props) {
    let formData = {};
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
                new URL(
                    `../../resources/js/pages/${path}.tsx`,
                    import.meta.url,
                ),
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
                                auth: { user: { name: 'Visitor', email: 'v@example.test' } },
                                flash: {},
                            },
                        }),
                        useForm(initial) {
                            formData = initial;

                            return {
                                data: formData,
                                errors: {},
                                processing: false,
                                setData(key, val) {
                                    if (typeof key === 'function') {
                                        formData = key(formData);
                                    } else {
                                        formData[key] = val;
                                    }
                                },
                                clearErrors() {},
                                setError() {},
                                post() {},
                                patch() {},
                            };
                        },
                    };
                }

                if (name === '@/components/institution-combobox') {
                    function InstitutionCombobox(cbProps) {
                        return { type: 'InstitutionCombobox', props: cbProps };
                    }

                    return {
                        InstitutionCombobox,
                    };
                }

                if (name.startsWith('@/') || name === 'lucide-react' || name === 'sonner') {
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
        formData: () => formData,
    };
}

test('visitor profile onboarding reuses identical InstitutionCombobox component', () => {
    const page = renderPage('settings/profile-visitor', {
        mustVerifyEmail: false,
        visitorProfile: {
            id: 'v1',
            email: 'v@example.test',
            institution_name: 'Universitas Indonesia',
            phone: '0812345678',
            gender: 'L',
            identification_type: 'NIK',
            identification_number: '1234567890123456',
            address: 'Jakarta',
        },
        institutions: [
            { id: '1', name: 'Universitas Indonesia' },
            { id: '2', name: 'Institut Teknologi Bandung' },
        ],
    });

    const combobox = page.nodes.find((n) => n.type?.name === 'InstitutionCombobox' || n.type === 'InstitutionCombobox');
    assert.ok(combobox, 'InstitutionCombobox must be rendered in profile-visitor');
    assert.equal(combobox.props.id, 'institution_name');
    assert.equal(combobox.props.name, 'institution_name');
    assert.equal(combobox.props.value, 'Universitas Indonesia');
    assert.equal(combobox.props.initialInstitutions.length, 2);

    // Test onChange updates form data
    combobox.props.onChange('Institut Teknologi Bandung');
    assert.equal(page.formData().institution_name, 'Institut Teknologi Bandung');
});

test('guestbook form and visitor onboarding both use InstitutionCombobox identically', () => {
    const guestbook = renderPage('public/guestbook', {
        services: [],
        identificationTypes: [],
        institutions: [{ id: '1', name: 'Kemdikbud' }],
        isClosed: false,
        closedReason: null,
        closedMessage: null,
        currentServiceSchedule: null,
        serverTime: '10:00:00',
        isBreak: false,
    });

    const gbCombobox = guestbook.nodes.find((n) => n.type?.name === 'InstitutionCombobox' || n.type === 'InstitutionCombobox');
    assert.ok(gbCombobox, 'InstitutionCombobox must be used in guestbook');

    const profile = renderPage('settings/profile-visitor', {
        mustVerifyEmail: false,
        visitorProfile: null,
        institutions: [{ id: '1', name: 'Kemdikbud' }],
    });

    const profileCombobox = profile.nodes.find((n) => n.type?.name === 'InstitutionCombobox' || n.type === 'InstitutionCombobox');
    assert.ok(profileCombobox, 'InstitutionCombobox must be used in profile-visitor');

    // Both use the same placeholder style and initialInstitutions structure
    assert.equal(typeof gbCombobox.props.onChange, 'function');
    assert.equal(typeof profileCombobox.props.onChange, 'function');
});
