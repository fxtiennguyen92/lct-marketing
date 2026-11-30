# Sinh public/og-image.jpg (ảnh xem trước khi chia sẻ link). Cần: npm run build, python playwright, Pillow.
# Chạy: python3 tools/og-image.py && python3 -c "from PIL import Image; Image.open('/tmp/og/og.png').convert('RGB').save('public/og-image.jpg', quality=88, optimize=True, progressive=True)"
import json,re
from playwright.sync_api import sync_playwright
ROOT='/home/claude/lct-marketing/public'
man=json.load(open(ROOT+'/build/manifest.json'))
css=man['resources/css/app.css']['file']
art=open('/home/claude/lct-marketing/resources/views/components/hero-art.blade.php').read()
art=re.sub(r"\{\{--.*?--\}\}","",art,flags=re.S)
logo='''<svg width="44" height="44" viewBox="0 0 24 24"><rect width="24" height="24" rx="6" fill="var(--text)"/><rect x="6" y="12" width="3" height="6" rx="1" fill="var(--accent)"/><rect x="10.5" y="8" width="3" height="10" rx="1" fill="var(--accent)" opacity=".75"/><rect x="15" y="5" width="3" height="13" rx="1" fill="var(--accent)" opacity=".5"/></svg>'''
html=f'''<!DOCTYPE html><html lang="vi" data-theme="dark" data-palette="c"><head><meta charset="utf-8"><link rel="stylesheet" href="/build/{css}">
<style>
body{{margin:0;width:1200px;height:630px;overflow:hidden;background:var(--bg);font-family:'Be Vietnam Pro',sans-serif;color:var(--text)}}
.wrap{{position:relative;width:1200px;height:630px;display:grid;grid-template-columns:640px 560px;
 background:radial-gradient(900px 500px at 85% 40%, color-mix(in srgb,var(--accent) 16%, transparent), transparent 60%),var(--bg)}}
.l{{padding:64px 0 60px 72px;display:flex;flex-direction:column}}
.brand{{display:flex;align-items:center;gap:14px;font-weight:600;font-size:30px;letter-spacing:-.01em}}
.brand span{{color:var(--text-2);font-weight:500}}
h1{{margin:auto 0 0;font-size:50px;line-height:1.16;font-weight:600;letter-spacing:-.02em}}
p{{margin:22px 0 0;font-size:23px;line-height:1.5;color:var(--text-2)}}
.chips{{display:flex;gap:10px;margin-top:30px}}
.chip{{white-space:nowrap;font-size:16px;font-weight:500;padding:7px 14px;border-radius:999px;border:1px solid var(--border-strong);color:var(--text-2)}}
.r{{display:flex;align-items:center;justify-content:center;padding-right:24px}}
.r svg.iso-art{{width:600px !important;max-width:none !important;height:auto !important;margin-left:-40px;transform:scale(1.3);transform-origin:center}} .r *{{animation:none !important}}
.bar{{position:absolute;left:0;right:0;bottom:0;height:6px;background:var(--accent)}}
</style></head><body><div class="wrap">
<div class="l"><div class="brand">{logo}<div>Licor<span>Marketing</span></div></div>
<h1>Toàn bộ kết quả marketing, gói gọn trên một màn hình.</h1>
<p>Website, tìm kiếm và mạng xã hội của từng khách hàng, tổng hợp mỗi ngày.</p>
<div class="chips"><div class="chip">Google Analytics</div><div class="chip">Search Console</div><div class="chip">Facebook</div><div class="chip">Instagram</div></div>
</div><div class="r">{art}</div><div class="bar"></div></div></body></html>'''
def handle(route):
    url=route.request.url
    if url.endswith('/'): return route.fulfill(body=html, content_type='text/html; charset=utf-8')
    if 'app.test' not in url: return route.abort()
    path=ROOT+url.split('app.test')[1].split('?')[0]
    ct='text/css; charset=utf-8' if path.endswith('.css') else 'font/woff2'
    return route.fulfill(body=open(path,'rb').read(), content_type=ct)
with sync_playwright() as p:
    b=p.chromium.launch(executable_path='/usr/bin/google-chrome', args=['--no-sandbox'])
    pg=b.new_page(viewport={'width':1200,'height':630})
    pg.route('**/*', handle); pg.goto('http://app.test/'); pg.wait_for_timeout(2500)
    pg.screenshot(path='/tmp/og/og.png')
    b.close()
