// Dev helper: log in and screenshot admin pages. node tests/shots.mjs <outdir>
const { chromium } = require('playwright');
(async () => {
const out = process.argv[2] || '.';
const base = 'http://127.0.0.1:8080';
const b = await chromium.launch({ executablePath: process.env.CHROME || '/opt/pw-browsers/chromium', args: ['--no-sandbox'] });
const pg = await b.newPage({ viewport: { width: 1280, height: 900 } });
await pg.goto(base + '/admin/login');
await pg.screenshot({ path: `${out}/login.png` });
await pg.fill('input[name=email]', 'admin@example.com'); await pg.fill('input[name=password]', 'supersecret123');
await pg.click('button'); await pg.waitForURL('**/admin');
await pg.waitForTimeout(800);
for (const p of ['', '/access', '/playground', '/settings', '/system', '/logs']) {
  await pg.goto(base + '/admin' + p); await pg.waitForTimeout(1800);
  await pg.screenshot({ path: `${out}/admin${p.replace('/', '_') || '_dashboard'}.png`, fullPage: true });
}
await b.close();
})();
