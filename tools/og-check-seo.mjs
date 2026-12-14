// Sinh public/og-check-seo.png: ảnh xem trước khi chia sẻ link check-seo.licortech.com (1200×630).
// Cần: npm run build (để có CSS và font), Chrome/Chromium, playwright-core (npm i --no-save playwright-core).
// Chạy: CHROME=/usr/bin/google-chrome node tools/og-check-seo.mjs
import { chromium } from 'playwright-core';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', 'public');
const manifest = JSON.parse(readFileSync(join(root, 'build/manifest.json'), 'utf8'));
const css = manifest['resources/css/app.css'].file;

const html = `<!DOCTYPE html><html lang="vi" data-theme="light" data-palette="h"><head><meta charset="utf-8">
<link rel="stylesheet" href="/build/${css}">
<style>
body{margin:0;width:1200px;height:630px;overflow:hidden;background:var(--bg);font-family:'Be Vietnam Pro',sans-serif;color:var(--text)}
.wrap{width:1200px;height:630px;display:grid;grid-template-columns:560px 640px;box-sizing:border-box}
.l{padding:64px 0 64px 72px;display:flex;flex-direction:column}
.brand{display:flex;align-items:center;gap:12px;font-weight:600;font-size:26px}
.brand .mark{width:40px;height:40px;border-radius:10px;background:var(--text);display:grid;place-items:center;color:var(--accent);font-size:26px}
.brand span{color:var(--text-2);font-weight:500}
h1{margin:auto 0 0;font-size:52px;line-height:1.12;font-weight:600;letter-spacing:-.025em}
p{margin:22px 0 0;font-size:24px;line-height:1.45;color:var(--text-2);max-width:500px}
.r{display:flex;align-items:center;padding:0 64px 0 16px}
.card{width:100%;border:1px solid var(--border);border-radius:16px;background:var(--surface);box-shadow:var(--lift-2);overflow:hidden}
.head{padding:14px 20px;border-bottom:1px solid var(--border);background:var(--surface-2);font-size:18px;color:var(--text-2)}
.rows{padding:18px;display:grid;gap:14px}
.row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border-radius:10px}
.row.bad{background:var(--danger-soft)}
pre{margin:0;font-size:16px;line-height:1.5;color:var(--text)}
pre b{font-weight:400;color:var(--text-3)}
.v{font-size:15px;font-weight:600;padding:6px 10px;border-radius:8px;white-space:nowrap}
.ok{background:var(--success-soft);color:var(--success)} .no{background:var(--danger-soft);color:var(--danger)}
</style></head><body><div class="wrap">
<div class="l">
  <div class="brand"><div class="mark"><i class="ti ti-radar-2"></i></div><div>Check SEO <span>· LiMar</span></div></div>
  <h1>Kiểm tra SEO cho Google và AI search</h1>
  <p>Website của bạn có được ChatGPT, Gemini, Claude đọc và trích dẫn không? Miễn phí, kèm cách sửa.</p>
</div>
<div class="r"><div class="card">
  <div class="head">tenmiencuaban.vn/robots.txt</div>
  <div class="rows">
    <div class="row"><pre><b>User-agent:</b> Googlebot
<b>Allow:</b> /</pre><span class="v ok">Google đọc được</span></div>
    <div class="row bad"><pre><b>User-agent:</b> OAI-SearchBot
<b>Disallow:</b> /</pre><span class="v no">ChatGPT bị chặn</span></div>
    <div class="row"><pre><b>User-agent:</b> Claude-SearchBot
<b>Allow:</b> /</pre><span class="v ok">Claude đọc được</span></div>
  </div>
</div></div>
</div></body></html>`;

const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
await page.route('**/*', (route) => {
    const url = route.request().url();
    if (url === 'http://og.test/') return route.fulfill({ body: html, contentType: 'text/html; charset=utf-8' });
    if (!url.startsWith('http://og.test/')) return route.abort();
    const path = join(root, url.replace('http://og.test/', '').split('?')[0]);
    const type = path.endsWith('.css') ? 'text/css; charset=utf-8' : path.endsWith('.woff2') ? 'font/woff2' : 'application/octet-stream';
    return route.fulfill({ body: readFileSync(path), contentType: type });
});
await page.goto('http://og.test/');
await page.waitForTimeout(1500);
await page.screenshot({ path: join(root, 'og-check-seo.png') });
await browser.close();
console.log('Đã tạo public/og-check-seo.png');
