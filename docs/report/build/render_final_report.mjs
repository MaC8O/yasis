// Renders docs/report/ISMS_Final_Report.md: every Mermaid diagram to a PNG in docs/report/images,
// then an HTML copy (diagrams as images) and ISMS_Final_Report.pdf through headless Edge.
// The Word file is made from the same HTML by html_to_docx.py.
//
// Wide diagrams go on landscape pages. A diagram that would still print with text smaller than
// about half its natural size is shown whole and then in parts, each part on its own page.
//
// Needs (outside the repository): puppeteer-core, mermaid and marked. Set TOOLS_PUPPETEER,
// TOOLS_NODE_MODULES and EDGE if they are elsewhere. Run from the repository root:
//   node docs/report/build/render_final_report.mjs
import fs from 'fs';
import path from 'path';
import { pathToFileURL } from 'url';

const PUPPETEER = process.env.TOOLS_PUPPETEER || 'D:/SDP/tools/lighthouse/node_modules/puppeteer-core/lib/puppeteer/puppeteer-core.js';
const MODULES = process.env.TOOLS_NODE_MODULES || 'D:/SDP/tools/mermaid/node_modules';
const EDGE = process.env.EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const { default: puppeteer } = await import(pathToFileURL(PUPPETEER).href);
const { marked } = await import(pathToFileURL(path.join(MODULES, 'marked/lib/marked.esm.js')).href);

const DIR = 'docs/report';
const IMG = path.join(DIR, 'images');
fs.rmSync(IMG, { recursive: true, force: true });
fs.mkdirSync(IMG, { recursive: true });
const md = fs.readFileSync(path.join(DIR, 'ISMS_Final_Report.md'), 'utf8');

const MM_PER_PX = 25.4 / 96;
const PORTRAIT = { w: 178, h: 228 };   // A4 inside the margins, room left for the caption
const LANDSCAPE = { w: 265, h: 150 };
const MIN_SCALE = 0.44;                // below this, the diagram is also shown in parts
const PART_SCALE = 0.6;                // the scale the parts are cut for

// Each diagram with the nearest heading or bold label above it, for the caption.
const blocks = [];
const re = /```mermaid\n([\s\S]*?)```/g;
let m;
while ((m = re.exec(md))) {
  const before = md.slice(0, m.index).split('\n').reverse();
  const label = before.find((l) => /^#{2,6} /.test(l) || /^\*\*[^*]+\*\*\s*$/.test(l)) || '';
  blocks.push({ code: m[1], start: m.index, end: m.index + m[0].length, caption: label.replace(/^#+ |\*\*/g, '').trim() });
}

const browser = await puppeteer.launch({ executablePath: EDGE, headless: true });
const page = await browser.newPage();
await page.setViewport({ width: 1600, height: 1000, deviceScaleFactor: 2 });
await page.setContent('<!DOCTYPE html><html><body style="margin:0;background:#fff"><div id="out" style="display:inline-block;padding:12px;background:#fff"></div></body></html>');
await page.addScriptTag({ path: path.join(MODULES, 'mermaid/dist/mermaid.min.js') });
await page.evaluate(() => window.mermaid.initialize({ startOnLoad: false, theme: 'default', securityLevel: 'strict', gantt: { useWidth: 1100, fontSize: 13 } }));

const fit = (w, h, box) => Math.min(box.w / w, box.h / h, 1);
let failed = 0;
for (const [i, b] of blocks.entries()) {
  const n = String(i + 1).padStart(2, '0');
  const res = await page.evaluate(async (code, id) => {
    try {
      const { svg } = await window.mermaid.render(id, code);
      if (/Syntax error|Parse error/i.test(svg)) return { ok: false, error: 'Mermaid drew an error' };
      const out = document.getElementById('out');
      out.innerHTML = svg;
      // Natural size: some diagram types otherwise shrink to fit their box.
      const s = out.querySelector('svg');
      const vb = s.viewBox.baseVal;
      s.setAttribute('width', vb.width);
      s.setAttribute('height', vb.height);
      s.style.maxWidth = 'none';
      const r = out.getBoundingClientRect();
      return { ok: true, w: r.width, h: r.height };
    } catch (e) {
      return { ok: false, error: String(e.message || e).slice(0, 200) };
    }
  }, b.code, 'd' + n);
  if (!res.ok) { failed++; console.log(`FAIL diagram ${n} (${b.caption}): ${res.error}`); continue; }
  await page.setViewport({ width: Math.ceil(res.w) + 40, height: Math.ceil(res.h) + 40, deviceScaleFactor: 2 });
  const el = await page.$('#out');
  b.file = `images/diagram-${n}.png`;
  await el.screenshot({ path: path.join(DIR, b.file) });

  const W = res.w * MM_PER_PX, H = res.h * MM_PER_PX;
  const sP = fit(W, H, PORTRAIT), sL = fit(W, H, LANDSCAPE);
  b.landscape = sL > sP * 1.15;
  b.scale = Math.max(sP, sL);
  b.parts = [];
  if (b.scale < MIN_SCALE) {
    // Parts for a landscape page at PART_SCALE, overlapping a little so nothing is cut in half unseen.
    const box = LANDSCAPE;
    const cols = Math.ceil((W * PART_SCALE) / box.w), rows = Math.ceil((H * PART_SCALE) / box.h);
    const tw = res.w / cols, th = res.h / rows, ov = 0.06;
    for (let r = 0; r < rows; r++) {
      for (let c = 0; c < cols; c++) {
        const x = Math.max(0, c * tw - tw * ov), y = Math.max(0, r * th - th * ov);
        const clip = { x, y, width: Math.min(res.w - x, tw * (1 + 2 * ov)), height: Math.min(res.h - y, th * (1 + 2 * ov)) };
        const file = `images/diagram-${n}-part${b.parts.length + 1}.png`;
        await page.screenshot({ path: path.join(DIR, file), clip });
        b.parts.push(file);
      }
    }
  }
  console.log(`ok   diagram ${n} ${Math.round(W)}x${Math.round(H)} mm, ${b.landscape ? 'landscape' : 'portrait'}, scale ${b.scale.toFixed(2)}${b.parts.length ? `, ${b.parts.length} parts` : ''}  ${b.caption.slice(0, 50)}`);
}
if (failed) { console.log(`${failed} diagram(s) failed`); await browser.close(); process.exit(1); }

// The report with each diagram as a figure (raw HTML, passed through by marked).
const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
let out = '';
let last = 0;
blocks.forEach((b, i) => {
  const cap = `Figure ${i + 1}: ${esc(b.caption)}`;
  let fig = `<div class="figure ${b.landscape || b.parts.length ? 'wide' : ''}"><img src="${b.file}" alt="${cap}"><p class="caption">${cap}</p></div>`;
  b.parts.forEach((p, k) => {
    fig += `\n<div class="figure wide part"><img src="${p}" alt="${cap}, part ${k + 1} of ${b.parts.length}"><p class="caption">${cap}, part ${k + 1} of ${b.parts.length}</p></div>`;
  });
  out += md.slice(last, b.start) + '\n' + fig + '\n';
  last = b.end;
});
out += md.slice(last);
marked.setOptions({ gfm: true, breaks: false });
const bodyHtml = marked.parse(out);
const css = `
@page { size: A4; margin: 18mm 16mm 18mm 16mm; }
@page wide { size: A4 landscape; margin: 14mm 16mm 14mm 16mm; }
body { font-family: "Segoe UI", Calibri, Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #1a1a1a; }
h1 { font-size: 20pt; color: #1F573D; margin: 0 0 6pt; }
h2 { font-size: 15pt; color: #1F573D; border-bottom: 1px solid #c9d8cf; padding-bottom: 3pt; margin-top: 18pt; break-after: avoid; }
h3 { font-size: 12.5pt; margin-top: 14pt; break-after: avoid; }
h4, h5, h6 { font-size: 11pt; margin-top: 12pt; break-after: avoid; }
table { border-collapse: collapse; width: 100%; margin: 6pt 0 10pt; font-size: 9pt; }
tr { break-inside: avoid; }
th, td { border: 1px solid #b7c4bc; padding: 3pt 5pt; vertical-align: top; text-align: left; }
th { background: #e8f0eb; }
.figure { break-inside: avoid; margin: 8pt 0 10pt; text-align: center; }
.figure img { max-width: ${PORTRAIT.w}mm; max-height: ${PORTRAIT.h}mm; }
.figure.wide { page: wide; }
.figure.wide img { max-width: ${LANDSCAPE.w}mm; max-height: ${LANDSCAPE.h + 25}mm; }
.figure.part { break-before: page; }
.caption { font-size: 9pt; color: #444; font-style: italic; margin: 3pt 0 0; }
code { font-family: Consolas, monospace; font-size: 9pt; background: #f3f5f4; padding: 0 2pt; }
pre { background: #f3f5f4; padding: 6pt; font-size: 8.5pt; white-space: pre-wrap; }
blockquote { border-left: 3px solid #1F573D; margin: 8pt 0; padding: 2pt 10pt; color: #333; background: #f6f9f7; }
hr { border: 0; border-top: 1px solid #ddd; margin: 14pt 0; }
a { color: #1F573D; }`;
const base = pathToFileURL(path.resolve(DIR)).href + '/';
const html = `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><base href="${base}"><title>ISMS final report</title><style>${css}</style></head><body>${bodyHtml}</body></html>`;
const htmlPath = path.join(DIR, 'build', 'ISMS_Final_Report.html');
fs.writeFileSync(htmlPath, html);

const pdfPage = await browser.newPage();
await pdfPage.goto(pathToFileURL(path.resolve(htmlPath)).href, { waitUntil: 'networkidle0' });
await pdfPage.pdf({
  path: path.join(DIR, 'ISMS_Final_Report.pdf'), printBackground: true, preferCSSPageSize: true,
  displayHeaderFooter: true,
  headerTemplate: '<div></div>',
  footerTemplate: '<div style="font-size:8pt;width:100%;text-align:center;color:#666">ISMS final report (IT484) | page <span class="pageNumber"></span> of <span class="totalPages"></span></div>',
});
await browser.close();
console.log(`diagrams ${blocks.length}, parts ${blocks.reduce((a, b) => a + b.parts.length, 0)}, pdf written`);
