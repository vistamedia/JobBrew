#!/usr/bin/env node
/**
 * Builds the 7 PDF documents of DOCS/ from their Markdown sources (decision 0015).
 *
 * Markdown is rendered to HTML with markdown-it, Mermaid diagrams are drawn in
 * the page from the local npm package (no network), and Playwright's Chromium
 * prints the PDF. A PDF is only rewritten when its content changed, so that an
 * unchanged document does not show up as modified in Git.
 *
 * Run by "make docs", inside the app container. With --check, prints nothing:
 * fails when a PDF is missing or older than its sources (continuous
 * integration, decision 0074). DOCS_ROOT points the script at another copy of
 * the repository (tests).
 */
import { createHash } from 'node:crypto';
import { existsSync } from 'node:fs';
import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import MarkdownIt from 'markdown-it';
import { chromium } from 'playwright';

const scriptRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const root = path.resolve(process.env.DOCS_ROOT || scriptRoot);
const sourceDir = path.join(root, 'DOCS/src');
const decisionDir = path.join(sourceDir, 'decisions');
const buildDir = path.join(sourceDir, '.build');
const hashFile = path.join(sourceDir, 'pdf-hashes.json');
const logoFile = path.join(root, 'DOCS/assets/jobbrew-logo.png');
const mermaidScript = path.join(scriptRoot, 'node_modules/mermaid/dist/mermaid.min.js');
const checkOnly = process.argv.includes('--check');

const documents = [
    { name: '01-specification-fonctionnelle', title: 'Spécification fonctionnelle' },
    { name: '02-architecture-technique', title: 'Architecture technique' },
    { name: '03-schema-base-de-donnees', title: 'Schéma de la base de données' },
    { name: '04-readme', title: 'README', source: path.join(root, 'README.md'), baseDir: root },
    { name: '05-guide-installation', title: "Guide d'installation" },
    { name: '06-guide-utilisation', title: "Guide d'utilisation" },
    { name: '07-journal-des-decisions', title: 'Journal des décisions', assemble: assembleDecisionLog },
];

const markdown = createMarkdown();

async function main() {
    const previousHashes = existsSync(hashFile) ? JSON.parse(await readFile(hashFile, 'utf8')) : {};
    const builder = await readFile(fileURLToPath(import.meta.url), 'utf8');
    const pages = [];

    for (const doc of documents) {
        const baseDir = doc.baseDir ?? sourceDir;
        const body = withoutRemoteImages(doc.assemble
            ? await doc.assemble()
            : await readFile(doc.source ?? path.join(sourceDir, `${doc.name}.md`), 'utf8'));

        const html = renderPage(doc.title, body, baseDir);
        const hash = await contentHash(html, body, baseDir, builder);
        const target = path.join(root, 'DOCS', `${doc.name}.pdf`);
        const upToDate = previousHashes[doc.name] === hash && existsSync(target);

        pages.push({ doc, html, hash, target, upToDate });
    }

    if (checkOnly) {
        const outdated = pages.filter((page) => !page.upToDate);

        for (const { doc } of outdated) {
            console.error(`DOCS/${doc.name}.pdf ne correspond plus à ses sources : lancez « make docs ».`);
        }

        if (outdated.length > 0) {
            process.exit(1);
        }

        console.log(`Les ${pages.length} PDF de DOCS/ sont à jour.`);

        return;
    }

    await rm(buildDir, { recursive: true, force: true });
    await mkdir(buildDir, { recursive: true });

    const browser = await chromium.launch();

    try {
        for (const { doc, html, target, upToDate } of pages) {
            if (upToDate) {
                console.log(`inchangé  DOCS/${doc.name}.pdf`);
                continue;
            }

            await printPdf(browser, doc, html, target);
            console.log(`généré    DOCS/${doc.name}.pdf`);
        }
    } finally {
        await browser.close();
        await rm(buildDir, { recursive: true, force: true });
    }

    const hashes = Object.fromEntries(pages.map(({ doc, hash }) => [doc.name, hash]));

    await writeFile(hashFile, `${JSON.stringify(hashes, null, 4)}\n`);
}

/**
 * Remote images (the CI badge of the README) become their text, a link where
 * they were one: the PDF is built without network, and the badge's state would
 * be out of date in a printed document anyway.
 */
function withoutRemoteImages(body) {
    return body.replace(/!\[([^\]]*)\]\(https?:\/\/[^)\s]+\)/g, '$1');
}

/**
 * Markdown renderer: Mermaid fences become diagrams, headings get anchors.
 */
function createMarkdown() {
    const md = new MarkdownIt({ html: true, linkify: true });
    const defaultFence = md.renderer.rules.fence;

    md.renderer.rules.fence = (tokens, index, options, env, self) => {
        const token = tokens[index];

        if (token.info.trim() === 'mermaid') {
            return `<pre class="mermaid">${md.utils.escapeHtml(token.content)}</pre>\n`;
        }

        return defaultFence(tokens, index, options, env, self);
    };

    md.core.ruler.push('heading_ids', (state) => {
        const used = new Set();

        state.tokens.forEach((token, index) => {
            if (token.type !== 'heading_open' || token.attrGet('id')) {
                return;
            }

            let id = slugify(state.tokens[index + 1].content);
            let suffix = 2;

            while (used.has(id)) {
                id = `${slugify(state.tokens[index + 1].content)}-${suffix++}`;
            }

            used.add(id);
            token.attrSet('id', id);
        });
    });

    return md;
}

function slugify(text) {
    return text
        .toLowerCase()
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[`*_]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');
}

/**
 * Full HTML page; a table of contents follows the title of long documents.
 */
function renderPage(title, body, baseDir) {
    const tokens = markdown.parse(body, {});
    const sections = tokens
        .map((token, index) => ({ token, inline: tokens[index + 1] }))
        .filter(({ token }) => token.type === 'heading_open' && token.tag === 'h2');

    let content = markdown.renderer.render(tokens, markdown.options, {});

    if (sections.length >= 4) {
        const items = sections
            .map(({ token, inline }) => `<li><a href="#${token.attrGet('id')}">${markdown.renderInline(inline.content)}</a></li>`)
            .join('');

        content = content.replace(/<\/h1>/, `</h1>\n<nav class="toc"><p>Sommaire</p><ol>${items}</ol></nav>`);
    }

    return `<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<base href="${pathToFileURL(baseDir).href}/">
<title>JobBrew — ${markdown.utils.escapeHtml(title)}</title>
<style>${stylesheet()}</style>
<script src="${pathToFileURL(mermaidScript).href}"></script>
</head>
<body>
${content}
</body>
</html>
`;
}

async function printPdf(browser, doc, html, target) {
    const page = await browser.newPage();
    const errors = [];

    page.on('pageerror', (error) => errors.push(error.message));

    try {
        const file = path.join(buildDir, `${doc.name}.html`);
        await writeFile(file, html);
        await page.goto(pathToFileURL(file).href, { waitUntil: 'load' });

        await page.evaluate(async () => {
            if (document.querySelector('pre.mermaid') === null) {
                return;
            }

            window.mermaid.initialize({
                startOnLoad: false,
                theme: 'neutral',
                securityLevel: 'strict',
                fontFamily: 'Liberation Sans, sans-serif',
            });

            await window.mermaid.run({ querySelector: 'pre.mermaid' });
        });

        const broken = await page.evaluate(() => [...document.images]
            .filter((image) => !image.complete || image.naturalWidth === 0)
            .map((image) => image.getAttribute('src')));

        if (broken.length > 0) {
            throw new Error(`${doc.name} : image introuvable (${broken.join(', ')})`);
        }

        if (errors.length > 0) {
            throw new Error(`${doc.name} : ${errors.join(' ; ')}`);
        }

        await page.pdf({
            path: target,
            format: 'A4',
            printBackground: true,
            margin: { top: '22mm', bottom: '20mm', left: '18mm', right: '18mm' },
            displayHeaderFooter: true,
            headerTemplate: `<div style="font: 8px 'Liberation Sans', sans-serif; color: #888; width: 100%; padding: 0 18mm; display: flex; justify-content: space-between; align-items: center;"><img src="${await logoDataUri()}" alt="JobBrew" style="height: 4.5mm;"><span>${markdown.utils.escapeHtml(doc.title)}</span></div>`,
            footerTemplate: `<div style="font: 8px 'Liberation Sans', sans-serif; color: #888; width: 100%; padding: 0 18mm; text-align: right;"><span class="pageNumber"></span> / <span class="totalPages"></span></div>`,
        });
    } finally {
        await page.close();
    }
}

/**
 * Logo of the page header, inlined: a header template cannot load files.
 */
async function logoDataUri() {
    return `data:image/png;base64,${(await readFile(logoFile)).toString('base64')}`;
}

/**
 * Hash of everything that shapes a PDF: page, images, header logo, and this script.
 * Paths to the repository are left out, so the hash is the same in every copy of it.
 */
async function contentHash(html, body, baseDir, builder) {
    const page = html
        .replaceAll(pathToFileURL(root).href, 'file:///jobbrew')
        .replaceAll(pathToFileURL(scriptRoot).href, 'file:///jobbrew');
    const hash = createHash('sha256').update(page).update(builder).update(await readFile(logoFile));
    const images = [
        ...[...body.matchAll(/!\[[^\]]*\]\(([^)\s]+)\)/g)].map((match) => match[1]),
        ...[...body.matchAll(/<img[^>]+src="([^"]+)"/g)].map((match) => match[1]),
    ];

    for (const image of images.sort()) {
        const file = path.join(baseDir, image);

        if (existsSync(file)) {
            hash.update(await readFile(file));
        }
    }

    return hash.digest('hex');
}

/**
 * Document 07: summary table, then every decision of DOCS/src/decisions/.
 */
async function assembleDecisionLog() {
    const files = (await readdir(decisionDir)).filter((file) => /^\d{4}-.+\.md$/.test(file)).sort();
    const decisions = [];

    for (const file of files) {
        const text = await readFile(path.join(decisionDir, file), 'utf8');
        const [, number, title] = text.match(/^# (\d{4}) — (.+)$/m);
        const status = text.match(/^- \*\*Statut\*\* : (.+)$/m)[1];
        const step = text.match(/^- \*\*Étape\*\* : (.+)$/m)[1];

        decisions.push({ number, title, status, step, text });
    }

    const rows = decisions
        .map(({ number, title, status, step }) => `| ${number} | ${escapeCell(title)} | ${escapeCell(status)} | ${escapeCell(step)} |`)
        .join('\n');

    const entries = decisions
        .map(({ text }) => text.replace(/^(#{1,5}) /gm, '#$1 '))
        .join('\n\n---\n\n');

    return `# Journal des décisions

Ce journal rassemble toutes les décisions que le cahier des charges ne dicte pas, chacune avec au moins une alternative. Claude Code écrit chaque entrée au moment de décider ; Emmanuel relit les décisions « proposées » à la fin de chaque étape et les valide ou demande un changement. Les sources sont dans \`DOCS/src/decisions/\`, une décision par fichier.

| N° | Titre | Statut | Étape |
| --- | --- | --- | --- |
${rows}

${entries}
`;
}

function escapeCell(text) {
    return text.replace(/\|/g, '\\|');
}

function stylesheet() {
    return `
        @page { size: A4; }
        html { font-family: 'Liberation Sans', 'DejaVu Sans', Arial, sans-serif; font-size: 10.5pt; color: #1f2328; line-height: 1.5; }
        body { margin: 0; }
        h1 { font-size: 22pt; color: #b45309; margin: 0 0 12pt; padding-bottom: 6pt; border-bottom: 2px solid #f59e0b; }
        h2 { font-size: 15pt; margin: 20pt 0 8pt; padding-bottom: 3pt; border-bottom: 1px solid #e5e7eb; break-after: avoid; }
        h3 { font-size: 12.5pt; margin: 16pt 0 6pt; break-after: avoid; }
        h4 { font-size: 11pt; margin: 12pt 0 4pt; break-after: avoid; }
        h5 { font-size: 10.5pt; margin: 10pt 0 4pt; break-after: avoid; }
        p, ul, ol { margin: 0 0 8pt; }
        li { margin: 2pt 0; }
        a { color: #b45309; text-decoration: none; }
        code { font-family: 'Liberation Mono', monospace; font-size: 9pt; background: #f6f8fa; padding: 1pt 3pt; border-radius: 3pt; }
        pre { background: #f6f8fa; padding: 8pt 10pt; border-radius: 4pt; overflow-wrap: anywhere; white-space: pre-wrap; break-inside: avoid; }
        pre code { background: none; padding: 0; }
        pre.mermaid { background: none; text-align: center; padding: 0; }
        pre.mermaid svg { max-width: 100%; height: auto; }
        table { border-collapse: collapse; width: 100%; margin: 0 0 10pt; font-size: 9pt; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        th, td { border: 1px solid #d0d7de; padding: 4pt 6pt; text-align: left; vertical-align: top; }
        th { background: #fef3c7; }
        blockquote { margin: 0 0 8pt; padding: 4pt 10pt; border-left: 3pt solid #f59e0b; background: #fffbeb; }
        hr { border: none; border-top: 1px solid #e5e7eb; margin: 18pt 0; }
        img { max-width: 100%; border: 1px solid #d0d7de; border-radius: 4pt; }
        h1 img { border: none; border-radius: 0; height: 18mm; width: auto; }
        nav.toc { margin: 0 0 14pt; padding: 8pt 12pt; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 4pt; }
        nav.toc p { font-weight: bold; margin: 0 0 4pt; }
        nav.toc ol { margin: 0; }
    `;
}

main().catch((error) => {
    console.error(error.message ?? error);
    process.exit(1);
});
