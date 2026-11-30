import fs from 'node:fs';
import path from 'node:path';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    resolve: {
        alias: [
            { find: /^@\/routes\/two-factor\/login$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/two-factor-login.ts') },
            { find: /^@\/routes\/two-factor$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/two-factor.ts') },
            { find: /^@\/routes\/profile$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/profile.ts') },
            { find: /^@\/routes\/security$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/security.ts') },
            { find: /^@\/routes\/appearance$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/appearance.ts') },
            { find: /^@\/routes\/verification$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/verification.ts') },
            { find: /^@\/routes\/register$/, replacement: path.resolve(import.meta.dirname, 'resources/js/route-stubs/register.ts') },
            { find: '@', replacement: path.resolve(import.meta.dirname, 'resources/js') },
        ],
    },
    plugins: [
        {
            name: 'stub-missing-wayfinder-modules',
            enforce: 'pre',
            resolveId(id, importer) {
                if (id.startsWith('\0wayfinder-wrap:')) {
                    return id;
                }

                const routesDir = path.resolve(import.meta.dirname, 'resources/js/routes');
                const actionsDir = path.resolve(import.meta.dirname, 'resources/js/actions');
                let base: string | null = null;

                if (id === '@/routes' || id.startsWith('@/routes/')) {
                    base = path.resolve(import.meta.dirname, 'resources/js', id.slice(2));
                } else if (id === '@/actions' || id.startsWith('@/actions/')) {
                    base = path.resolve(import.meta.dirname, 'resources/js', id.slice(2));
                } else if (path.isAbsolute(id)) {
                    const normalized = path.normalize(id);
                    if (
                        !normalized.includes(`${path.sep}route-stubs${path.sep}`) &&
                        (normalized.startsWith(routesDir + path.sep) || normalized.startsWith(actionsDir + path.sep))
                    ) {
                        base = normalized.replace(/\.(ts|tsx|js)$/, '');
                    }
                }

                if (!base) {
                    return null;
                }

                const candidates = [
                    base,
                    `${base}.ts`,
                    `${base}.tsx`,
                    `${base}.js`,
                    path.join(base, 'index.ts'),
                    path.join(base, 'index.tsx'),
                    path.join(base, 'index.js'),
                ];

                const real = candidates.find((candidate) => fs.existsSync(candidate));
                if (real) {
                    return {
                        id: `\0wayfinder-wrap:${real}`,
                        syntheticNamedExports: true,
                    };
                }

                return {
                    id: path.resolve(import.meta.dirname, 'resources/js/route-stubs/_stub.ts'),
                    syntheticNamedExports: true,
                };
            },
            load(id) {
                if (!id.startsWith('\0wayfinder-wrap:')) {
                    const routesDir = path.resolve(import.meta.dirname, 'resources/js/routes');
                    const actionsDir = path.resolve(import.meta.dirname, 'resources/js/actions');
                    const normalized = path.normalize(id);
                    const inScope =
                        !normalized.includes(`${path.sep}route-stubs${path.sep}`) &&
                        (normalized.startsWith(routesDir + path.sep) || normalized.startsWith(actionsDir + path.sep));
                    if (!inScope || !fs.existsSync(normalized)) {
                        return null;
                    }
                    const stub = path.resolve(import.meta.dirname, 'resources/js/route-stubs/_stub.ts');
                    const stubUrl = JSON.stringify(stub.replace(/\\/g, '/'));
                    const code = fs.readFileSync(normalized, 'utf8');
                    const names = [
                        'login', 'logout', 'register', 'dashboard', 'home', 'email', 'password', 'confirm',
                        'reset', 'verify', 'send', 'edit', 'update', 'destroy', 'store', 'create', 'show',
                        'index', 'appearance', 'profile', 'security', 'enable', 'disable', 'qrCode',
                        'recoveryCodes', 'secretKey', 'regenerateRecoveryCodes', 'notice', 'request',
                        'twoFactor', 'challenge', 'toggle', 'authenticate', 'confirmPassword',
                    ];
                    const extras = names
                        .filter((name) => !new RegExp(`\\bexport\\s+(?:const|let|var|function|class)\\s+${name}\\b|\\bexport\\s*\\{[^}]*\\b${name}\\b`).test(code))
                        .map((name) => `export const ${name} = __stub;`)
                        .join('\n');
                    return `
import __stub from ${stubUrl};
${code}
${extras}
`;
                }

                const real = id.slice('\0wayfinder-wrap:'.length);
                const stub = path.resolve(import.meta.dirname, 'resources/js/route-stubs/_stub.ts');
                const realUrl = JSON.stringify(real.replace(/\\/g, '/'));
                const stubUrl = JSON.stringify(stub.replace(/\\/g, '/'));
                const names = [
                    'login', 'logout', 'register', 'dashboard', 'home', 'email', 'password', 'confirm',
                    'reset', 'verify', 'send', 'edit', 'update', 'destroy', 'store', 'create', 'show',
                    'index', 'appearance', 'profile', 'security', 'enable', 'disable', 'qrCode',
                    'recoveryCodes', 'secretKey', 'regenerateRecoveryCodes', 'notice', 'request',
                    'twoFactor', 'challenge', 'toggle', 'authenticate', 'confirmPassword',
                ];
                const extras = names
                    .map((name) => `export const ${name} = __real.${name} ?? __default?.${name} ?? __stub;`)
                    .join('\n');
                return `
import * as __real from ${realUrl};
import __stub from ${stubUrl};
export * from ${realUrl};
const __default = __real.default ?? __real;
${extras}
export default new Proxy((typeof __default === 'object' && __default !== null) || typeof __default === 'function' ? __default : {}, {
    get(target, prop, receiver) {
        if (prop in target) return Reflect.get(target, prop, receiver);
        if (prop === '__esModule') return true;
        return __stub;
    },
});
`;
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react({
            babel: {
                plugins: ['babel-plugin-react-compiler'],
            },
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ],
});
