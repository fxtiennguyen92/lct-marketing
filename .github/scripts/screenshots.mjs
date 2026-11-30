// Chụp các màn hình chính với dữ liệu mẫu. Chạy trong CI (workflow screenshots.yml).
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const BASE = process.env.BASE_URL || 'http://127.0.0.1:8000';
const OUT = 'screenshots';
mkdirSync(OUT, { recursive: true });

const errors = [];
const browser = await chromium.launch();

async function session({ email, theme, viewport, name }) {
    const ctx = await browser.newContext({ viewport, deviceScaleFactor: 2, locale: 'vi-VN' });
    await ctx.addInitScript((t) => localStorage.setItem('limar-theme', t), theme);
    const page = await ctx.newPage();
    page.on('console', (m) => m.type() === 'error' && errors.push(`[${name}] ${m.text()}`));
    page.on('pageerror', (e) => errors.push(`[${name}] ${e.message}`));

    await page.goto(`${BASE}/login`);
    await page.waitForTimeout(1200); // chờ các khối màu xuất hiện xong
    await page.screenshot({ path: `${OUT}/${name}-login.png` });
    await page.fill('#email', email);
    await page.fill('#password', 'password');
    if (name === 'light') {
        await page.click('[aria-label="Hiện mật khẩu"]');
        await page.screenshot({ path: `${OUT}/${name}-login-show-password.png`, clip: { x: 0, y: 0, width: 1440, height: 900 } });
        await page.click('[aria-label="Ẩn mật khẩu"]');
    }
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Đăng nhập")')]);
    return { ctx, page };
}

/** Có nhiều công ty thì qua trang chọn công ty; chỉ 1 công ty thì đã vào thẳng dashboard. */
async function openDemo(page, file = null) {
    if (await page.locator('.grid-stack').count()) return;
    if (file) await shoot(page, file, false);
    await Promise.all([page.waitForNavigation(), page.click('button:has-text("Công ty Demo")')]);
}

async function shoot(page, file, full = true) {
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1500); // chờ animation biểu đồ
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    console.log(`${file}: cao ${height}px`);
    try {
        // Giới hạn chiều cao để không treo khi trang quá dài
        if (full && height > 6000) {
            errors.push(`[${file}] trang cao bất thường: ${height}px`);
            full = false;
        }
        if (full) {
            // Mở rộng khung nhìn bằng chiều cao trang rồi chụp, thay vì fullPage (fullPage của Chromium
            // chụp ngoài khung nhìn và bị treo với lưới Gridstack + ResizeObserver)
            const vp = page.viewportSize();
            await page.setViewportSize({ width: vp.width, height: height });
            await page.waitForTimeout(800);
            await page.screenshot({ path: `${OUT}/${file}.png`, timeout: 60000, animations: 'disabled' });
            await page.setViewportSize(vp);
        } else {
            await page.screenshot({ path: `${OUT}/${file}.png`, timeout: 60000, animations: 'disabled' });
        }
    } catch (e) {
        errors.push(`[${file}] không chụp được: ${e.message.split('\n')[0]}`);
    }
}

for (const theme of ['light', 'dark']) {
    const { ctx, page } = await session({ email: 'fx.tiennguyen92@gmail.com', theme, viewport: { width: 1440, height: 900 }, name: theme });
    // Có nhiều công ty thì qua trang chọn công ty; chỉ 1 công ty thì vào thẳng dashboard
    await openDemo(page, `${theme}-select-company`);
    await shoot(page, `${theme}-dashboard`);

    // Menu Widget → Thêm widget
    await page.click('button:has-text("Widget")');
    await page.waitForTimeout(200);
    await page.screenshot({ path: `${OUT}/${theme}-widget-menu.png` });
    await page.click('.menu-item:has-text("Thêm widget")');
    await page.waitForTimeout(400);
    await page.screenshot({ path: `${OUT}/${theme}-add-widget.png` });
    await page.keyboard.press('Escape');
    await page.waitForTimeout(600); // chờ hộp thoại đóng hẳn

    // Nhấn giữ một widget để vào chế độ chỉnh sửa
    const box = await page.locator('.widget').nth(1).boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.waitForTimeout(700);
    await page.mouse.up();
    await page.waitForTimeout(300);
    const editing = await page.locator('.editing').count();
    if (!editing) {
        errors.push(`[${theme}] nhấn giữ không vào được chế độ chỉnh sửa`);
        await page.click('button:has-text("Widget")');
        await page.click('.menu-item:has-text("Chỉnh sửa bố cục")');
        await page.waitForTimeout(300);
    }
    await page.screenshot({ path: `${OUT}/${theme}-editing.png` });
    await page.mouse.click(5, 5); // bấm ra ngoài để xong chỉnh sửa

    // Khoảng tuỳ chọn + xem theo tuần
    await page.click('button:has-text("Tuỳ chọn")');
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${OUT}/${theme}-custom-range.png` });
    await page.keyboard.press('Escape');
    await page.click('.segmented button:has-text("6 tháng")');
    await shoot(page, `${theme}-dashboard-6m-week`, false);

    // Bảng màu A và B
    for (const pal of ['a', 'b']) {
        await page.click('button[aria-label="Đổi bảng màu"]');
        await page.click(`.menu-item:has-text("${pal === 'a' ? 'Graphite' : 'Ink'}")`);
        await page.waitForTimeout(900);
        await page.screenshot({ path: `${OUT}/${theme}-palette-${pal}.png` });
    }

    await page.goto(`${BASE}/admin/settings`);
    await shoot(page, `${theme}-settings`);
    await page.goto(`${BASE}/guide`);
    await shoot(page, `${theme}-guide`);
    // Trang chi tiết widget "Lưu lượng truy cập"
    await page.goto(`${BASE}/?range=1m`);
    await page.waitForLoadState('networkidle');
    const traffic = page.locator('.widget', { hasText: 'Lưu lượng truy cập' }).first();
    await traffic.hover();
    await Promise.all([page.waitForNavigation(), traffic.locator('[data-detail]').click()]);
    await shoot(page, `${theme}-detail`);
    await page.click('button:has-text("Cột")');
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${OUT}/${theme}-detail-columns.png` });
    await page.keyboard.press('Escape');

    // Widget dạng bảng/danh sách: trang chi tiết vẫn có biểu đồ
    for (const [title, name] of [['Biến động bất thường', 'anomalies'], ['Cơ hội SEO', 'opportunities'], ['Bài đăng Facebook nổi bật', 'posts'], ['Người theo dõi Facebook', 'followers'], ['Lượt xem Facebook', 'fbviews'], ['Lượt xem theo loại nội dung', 'contenttypes'], ['Người theo dõi và chưa theo dõi', 'audience']]) {
        await page.goto(`${BASE}/?range=1m`);
        await page.waitForLoadState('networkidle');
        // Khớp đúng tiêu đề widget (tránh widget khác có chữ trùng trong nội dung)
        const w = page.locator('.widget').filter({ has: page.getByText(title, { exact: true }) }).first();
        await w.scrollIntoViewIfNeeded();
        await w.hover();
        await Promise.all([page.waitForNavigation(), w.locator('[data-detail]').click()]);
        await shoot(page, `${theme}-detail-${name}`);
    }

    await page.goto(`${BASE}/sources`);
    await shoot(page, `${theme}-sources`);
    await page.goto(`${BASE}/admin/users`);
    await shoot(page, `${theme}-users`, false);
    await page.goto(`${BASE}/admin/users/create`);
    await shoot(page, `${theme}-users-create`);
    await ctx.close();
}

// Mobile
{
    const { ctx, page } = await session({ email: 'fx.tiennguyen92@gmail.com', theme: 'light', viewport: { width: 390, height: 844 }, name: 'mobile' });
    await openDemo(page);
    await shoot(page, 'mobile-dashboard');
    await ctx.close();
}
{
    const { ctx, page } = await session({ email: 'fx.tiennguyen92@gmail.com', theme: 'dark', viewport: { width: 390, height: 844 }, name: 'mobile-dark' });
    await openDemo(page);
    await shoot(page, 'mobile-dark-dashboard', false);
    await ctx.close();
}

await browser.close();

if (errors.length) {
    console.log('Lỗi JavaScript trên trang:\n' + errors.join('\n'));
    process.exitCode = 1;
} else {
    console.log('Không có lỗi JavaScript.');
}
