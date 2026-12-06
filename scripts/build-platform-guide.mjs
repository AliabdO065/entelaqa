import { readFile, writeFile, mkdir, copyFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const source = resolve(root, 'docs/PLATFORM_GUIDE_AR.json');
const bytes = await readFile(source);
const guide = JSON.parse(bytes);
if (/\?{3,}/.test(bytes.toString('utf8'))) throw new Error('Possible source encoding corruption');
const output = resolve(root, 'docs/exports');
await mkdir(output, { recursive: true });
const file = resolve(output, 'Entelaqa-Platform-Guide-AR.pdf');
const htmlFile = resolve(output, 'Entelaqa-Platform-Guide-AR.html');
const escape = (value) =>
  String(value).replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  );
if (!/^\d+\.\d+$/.test(guide.meta.version) || !/^\d{4}-\d{2}-\d{2}$/.test(guide.meta.reviewedAt))
  throw new Error('Invalid report version/date');
if (!Array.isArray(guide.pages) || !guide.pages.length) throw new Error('No report chapters');
for (const [, url] of Object.values(guide.sources))
  if (!url.startsWith('https://')) throw new Error('Report source must use HTTPS');
const font = async (subset) =>
  (
    await readFile(
      resolve(
        root,
        `node_modules/@fontsource-variable/cairo/files/cairo-${subset}-wght-normal.woff2`,
      ),
    )
  ).toString('base64');
const logo = `<svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><rect width="48" height="48" rx="14" fill="#655CF6"/><path d="M13 33V22l7-4v15m4-2V15l7-4v20m4-1V21" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
const table = (data) => {
  if (!data) return '';
  for (const row of data.rows)
    if (row.length !== data.headers.length) throw new Error('Mismatched table columns');
  return `<div class="table-wrap"><table><thead><tr>${data.headers.map((x) => `<th>${escape(x)}</th>`).join('')}</tr></thead><tbody>${data.rows.map((row) => `<tr>${row.map((x) => `<td><bdi>${escape(x)}</bdi></td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
};
const section = (page, index) => `<article class="sheet chapter" id="chapter-${index + 1}">
<div class="running"><span>${logo}<b>${escape(guide.meta.brand)}</b></span><span>${escape(guide.meta.brandEnglish)} · v${escape(guide.meta.version)}</span></div>
<div class="chapter-tag">${escape(page.tag)}</div><h1><span>${String(index + 1).padStart(2, '0')}</span>${escape(page.title)}</h1>
${(page.paragraphs ?? []).map((x) => `<p>${escape(x)}</p>`).join('')}
${page.cards ? `<div class="cards">${page.cards.map(([title, body]) => `<div><h3>${escape(title)}</h3><p>${escape(body)}</p></div>`).join('')}</div>` : ''}
${table(page.table)}${table(page.table2)}
${page.bullets ? `<ul>${page.bullets.map((x) => `<li>${escape(x)}</li>`).join('')}</ul>` : ''}
${
  page.sourceIds
    ? `<div class="sources">${page.sourceIds
        .map((id) => {
          const [label, url] = guide.sources[id];
          return `<a href="${escape(url)}"><b>${escape(id)}</b> ${escape(label)}<small dir="ltr">${escape(url)}</small></a>`;
        })
        .join('')}</div>`
    : ''
}
${page.callout ? `<aside>${escape(page.callout)}</aside>` : ''}
</article>`;

const html = `<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><title>${escape(guide.meta.brand)} — ${escape(guide.meta.title)}</title>
<style>
@font-face{font-family:Guide;src:url(data:font/woff2;base64,${await font('arabic')}) format('woff2');font-weight:100 900;unicode-range:U+0600-06FF,U+0750-077F,U+08A0-08FF,U+FB50-FDFF,U+FE70-FEFF}
@font-face{font-family:Guide;src:url(data:font/woff2;base64,${await font('latin')}) format('woff2');font-weight:100 900;unicode-range:U+0000-00FF,U+0100-024F,U+2000-206F}
@page{size:A4;margin:14mm 15mm 17mm}*{box-sizing:border-box}html{font-family:Guide,Tahoma,sans-serif;color:#0C1427;background:#e8ebf2}body{margin:0;font-size:12px;line-height:1.85}.sheet{width:180mm;min-height:264mm;background:white;padding:0 0 7mm;margin:0 auto 14mm;break-after:page}.sheet:last-child{break-after:auto}.running{display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #e5e8f1;padding-bottom:10px;margin-bottom:20px;color:#6c7690;font-size:10px}.running>span:first-child{display:flex;align-items:center;gap:8px;color:#0C1427}.running svg{width:25px;height:25px}.chapter-tag{color:#655CF6;font-size:11px;font-weight:700;margin-bottom:6px}h1{font-size:25px;line-height:1.6;margin:0 0 17px;letter-spacing:-.3px}h1>span{font-size:13px;color:#8a83ef;display:inline-block;margin-inline-end:12px;vertical-align:middle}h3{font-size:13px;margin:0 0 5px}p{margin:0 0 12px}ul{padding-inline-start:20px;margin:14px 0}li{padding-inline-start:3px;margin-bottom:9px;break-inside:avoid}li::marker{color:#655CF6}aside{border-inline-start:3px solid #10B981;background:#effaf6;padding:13px 16px;margin-top:17px;border-radius:8px;font-size:11px;break-inside:avoid}.cards{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:16px 0}.cards>div{border:1px solid #e5e8f1;border-radius:13px;padding:16px;background:#f8f9fe}.cards p{font-size:11px;margin:0;color:#586681}.table-wrap{margin:15px 0}table{width:100%;border-collapse:collapse;font-size:10.5px;line-height:1.8;table-layout:auto}thead{display:table-header-group}th{text-align:start;background:#141f35;color:white;padding:10px 9px;font-weight:650}td{padding:10px 9px;border-bottom:1px solid #e5e8f1;vertical-align:top}tr{break-inside:avoid}tbody tr:nth-child(even){background:#f5f7fc}th:first-child{border-start-start-radius:8px}th:last-child{border-start-end-radius:8px}td:first-child{font-weight:650}a{color:#5146cd;text-decoration:none}.sources{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:14px 0}.sources a{display:block;border:1px solid #e5e8f1;padding:8px;border-radius:8px;font-size:10px;break-inside:avoid}.sources small{display:block;font-family:Arial,sans-serif;font-size:8px;overflow-wrap:anywhere;margin-top:3px;color:#6c7690}.toc{display:grid;grid-template-columns:1fr 1fr;gap:9px 22px}.toc a{display:flex;gap:9px;align-items:start;border-bottom:1px solid #edf0f6;padding:8px 0;font-size:11px}.toc b{color:#8b84e8;font-size:10px;min-width:20px}.cover{background:#0c1427;color:white;position:relative;display:flex;flex-direction:column;min-height:264mm;padding:22mm 17mm;overflow:hidden}.cover:after{content:'';position:absolute;width:240px;height:240px;border:1px solid #655cf65c;border-radius:50%;left:0;top:130px}.cover-brand{display:flex;align-items:center;gap:14px;font-size:34px;font-weight:800}.cover svg{width:62px;height:62px}.cover .english{font-size:16px;color:#bdb8ff;letter-spacing:3px;margin:9px 77px 0}.cover h1{font-size:38px;line-height:1.8;margin-top:40mm;position:relative;z-index:1}.cover .subtitle{font-size:16px;line-height:2;color:#c3cce2;max-width:460px}.cover .pills{display:flex;flex-wrap:wrap;gap:9px;margin:20px 0}.cover .pills span{border:1px solid #536188;border-radius:30px;padding:6px 13px;font-size:11px}.cover .bottom{margin-top:auto;border-top:1px solid #354261;padding-top:17px;color:#c3cce2;font-size:11px}.cover .accent{color:#51d8b0}.cover .notice{font-size:11px;margin-top:18px;line-height:2;color:#b8c3d9}
@media screen{body{padding:22px}.sheet{padding:12mm 10mm;box-shadow:0 10px 40px #17213d12}.cover{padding:22mm 17mm}}
@media print{html{background:white}body{padding:0}.sheet{margin:0;box-shadow:none}a{color:#5146cd}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body>
<article class="sheet cover"><div class="cover-brand">${logo}<span>${escape(guide.meta.brand)}</span></div><div class="english">${escape(guide.meta.brandEnglish)}</div><h1>${escape(guide.meta.title)}</h1><p class="subtitle">${escape(guide.meta.subtitle)}</p><div class="pills"><span>المنتج والمميزات</span><span>صلاحيات كل دور</span><span>الدومين والاستضافة</span><span>التكلفة والتجديد</span></div><div class="bottom"><p><b class="accent">الإصدار ${escape(guide.meta.version)}</b> · آخر مراجعة: ${escape(guide.meta.dateLabel)}</p><p class="notice">${escape(guide.meta.notice)}</p></div></article>
<article class="sheet"><div class="running"><span>${logo}<b>انطلاقة</b></span><span>دليل المحتويات</span></div><div class="chapter-tag">ابدأ من هنا</div><h1>المحتويات</h1><p>مرجع واحد للنسخة الحالية، مع حدود واضحة لكل صلاحية ومقارنة لتكاليف البداية والتجديد. اضغط عنوان القسم للانتقال إليه داخل الملف.</p><nav class="toc">${guide.pages.map((p, i) => `<a href="#chapter-${i + 1}"><b>${String(i + 1).padStart(2, '0')}</b><span>${escape(p.title)}</span></a>`).join('')}</nav><aside>أسماء الأدوار في هذا الملف: الأدمن العام، مالك المساحة، المدرس المساعد، الطالب، الزائر. المقترحات وخيارات الشراء ليست وظائف مفعّلة تلقائيًا.</aside></article>
${guide.pages.map(section).join('')}
</body></html>`;

await writeFile(htmlFile, html);
const browser = await chromium.launch({
  ...(process.platform === 'win32' &&
  existsSync('C:/Program Files/Google/Chrome/Application/chrome.exe')
    ? { channel: 'chrome' }
    : {}),
  headless: true,
});
try {
  const page = await browser.newPage({
    viewport: { width: 900, height: 1200 },
    deviceScaleFactor: 1,
  });
  await page.setContent(html, { waitUntil: 'load' });
  await page.emulateMedia({ media: 'print' });
  await page.evaluate(() => document.fonts.ready);
  const audit = await page.evaluate(() => ({
    fontReady: document.fonts.check('12px Guide'),
    horizontalOverflow: [...document.querySelectorAll('.sheet')].some(
      (el) => el.scrollWidth > el.clientWidth + 2,
    ),
    sections: [...document.querySelectorAll('.sheet')].map((el) => ({
      title: el.querySelector('h1')?.textContent,
      height: el.getBoundingClientRect().height,
      width: el.clientWidth,
      scrollWidth: el.scrollWidth,
    })),
  }));
  if (!audit.fontReady || audit.horizontalOverflow)
    throw new Error('Report font/layout verification failed: ' + JSON.stringify(audit));
  const maximum = (264 * 96) / 25.4;
  const oversized = audit.sections.filter((x) => x.height > maximum + 4);
  if (oversized.length)
    throw new Error('Oversized report chapters: ' + oversized.map((x) => x.title).join(', '));
  if (existsSync(file)) {
    const old = await readFile(file);
    const archive = resolve(output, 'archive');
    await mkdir(archive, { recursive: true });
    await copyFile(
      file,
      resolve(
        archive,
        `Entelaqa-Platform-Guide-AR-${createHash('sha256').update(old).digest('hex').slice(0, 12)}.pdf`,
      ),
    );
  }
  await page.pdf({
    path: file,
    format: 'A4',
    printBackground: true,
    preferCSSPageSize: true,
    tagged: true,
    outline: true,
    displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: `<div style="font-family:Arial,sans-serif;font-size:8px;color:#7a839b;width:100%;text-align:center">Entelaqa · v${escape(guide.meta.version)} · ${escape(guide.meta.reviewedAt)} &nbsp; | &nbsp; <span class="pageNumber"></span> / <span class="totalPages"></span></div>`,
  });
  const pdf = await readFile(file);
  const pdfText = pdf.toString('latin1');
  const pages = (pdfText.match(/\/Type\s*\/Page\b/g) ?? []).length;
  if (
    !pdfText.startsWith('%PDF-') ||
    pages !== guide.pages.length + 2 ||
    !pdfText.includes('/FontFile2')
  )
    throw new Error('PDF integrity, page count or embedded-font check failed');
  await page.locator('.cover').screenshot({ path: resolve(output, 'cover-preview.png') });
  for (const index of [6, 8, 14, 17]) {
    await page
      .locator('.chapter')
      .nth(index)
      .screenshot({ path: resolve(output, `chapter-${index + 1}-preview.png`) });
  }
  const manifest = {
    version: guide.meta.version,
    reviewedAt: guide.meta.reviewedAt,
    pages,
    sourceSHA256: createHash('sha256').update(bytes).digest('hex'),
    pdfSHA256: createHash('sha256').update(pdf).digest('hex'),
    bytes: pdf.length,
    embeddedFont: true,
    links: (pdfText.match(/\/Subtype\s*\/Link\b/g) ?? []).length,
    layout: audit,
  };
  await writeFile(
    resolve(output, 'Entelaqa-Platform-Guide-AR.manifest.json'),
    JSON.stringify(manifest, null, 2) + '\n',
  );
  console.log(
    JSON.stringify({ file, pages, bytes: pdf.length, embeddedFont: true, links: manifest.links }),
  );
} finally {
  await browser.close();
}
