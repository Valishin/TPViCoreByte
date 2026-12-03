import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

/** Carpeta del paquete de node_modules al que pertenece un módulo (o null: es código propio). */
export function packageDir(id) {
    const match = /^(.*\/node_modules\/(?:@[^/]+\/)?[^/]+)\//.exec(id.replace(/^\0/, '').split('?')[0]);
    return match ? match[1] : null;
}

/** Ficha de un paquete: nombre, versión, licencia, autor, web y el texto de su licencia. */
export function describe(dir) {
    const pkg = JSON.parse(readFileSync(join(dir, 'package.json'), 'utf8'));
    const files = readdirSync(dir).filter((f) => /^(licen[sc]e|copying|notice)/i.test(f)).sort();
    const repo = typeof pkg.repository === 'string' ? pkg.repository : pkg.repository?.url;
    const url = pkg.homepage ?? repo?.replace(/^git\+/, '').replace(/\.git$/, '').replace(/^git:/, 'https:');
    return {
        name: pkg.name,
        version: pkg.version,
        license: typeof pkg.license === 'string' ? pkg.license : (pkg.license?.type ?? ''),
        author: typeof pkg.author === 'string' ? pkg.author.replace(/\s*[<(].*$/, '') : (pkg.author?.name ?? ''),
        url: /^https?:/.test(url ?? '') ? url : null,
        text: files.map((f) => readFileSync(join(dir, f), 'utf8').trim()).join('\n\n----\n\n'),
    };
}

export function collect(moduleIds) {
    const dirs = [...new Set(moduleIds.map(packageDir).filter(Boolean))].filter((d) => existsSync(join(d, 'package.json')));
    const byName = new Map(dirs.map(describe).map((p) => [`${p.name}@${p.version}`, p]));
    return [...byName.values()].sort((a, b) => a.name.localeCompare(b.name));
}

/**
 * Licencias de las librerías npm que entran en la compilación (no las de desarrollo):
 * public/build/licencias-npm.json. Las enseña «Acerca de» (App\Support\ThirdPartyLicenses).
 */
export default function licencias() {
    return {
        name: 'tpv-licencias',
        apply: 'build',
        generateBundle(_options, bundle) {
            const ids = Object.values(bundle).flatMap((c) => c.moduleIds ?? Object.keys(c.modules ?? {}));
            this.emitFile({ type: 'asset', fileName: 'licencias-npm.json', source: JSON.stringify(collect(ids)) });
        },
    };
}
