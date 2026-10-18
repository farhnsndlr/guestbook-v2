import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const source = ts.createSourceFile(
    'app.tsx',
    readFileSync(new URL('../../resources/js/app.tsx', import.meta.url), 'utf8'),
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TSX,
);
const createApp = source.statements.find(
    (node) => ts.isExpressionStatement(node)
        && ts.isCallExpression(node.expression)
        && node.expression.expression.getText(source) === 'createInertiaApp',
).expression;
const layout = createApp.arguments[0].properties.find(
    (node) => node.name?.getText(source) === 'layout',
).initializer;
const layouts = { AppLayout: {}, AuthLayout: {}, SettingsLayout: {} };
const resolveLayout = runInNewContext(
    ts.transpile(`(${layout.getText(source)})`),
    layouts,
);

for (const name of ['service-staff-mapping', 'service-ownership', 'services', 'teams']) {
    test(`${name} renders its admin layout without starter sidebar wrapper`, () => {
        assert.equal(resolveLayout(`${name}/index`), null);
        const page = readFileSync(
            new URL(`../../resources/js/pages/${name}/index.tsx`, import.meta.url),
            'utf8',
        );
        assert.equal((page.match(/<AdminDashboardLayout>/g) ?? []).length, 1);
    });
}

test('unrelated default, auth, and settings layouts remain unchanged', () => {
    assert.equal(resolveLayout('unlisted/index'), layouts.AppLayout);
    assert.equal(resolveLayout('auth/login'), layouts.AuthLayout);
    assert.equal(resolveLayout('settings/profile'), layouts.SettingsLayout);
});
