// The page in a real browser (Playwright/Chromium), loaded into a fake dashboard like OS 5 does it.
// Usage: node ui.test.js http://127.0.0.1:8099   (see test_nas.sh). Prints "UI OK" when everything passed.
const { chromium } = require('playwright');
const base = process.argv[2];
const assert = (cond, what) => { if (!cond) throw new Error('FAILED: ' + what); console.log('  ok  ' + what); };
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 950 } });
  await ctx.addCookies([{ name: 'PHPSESSID', value: 'adminsession1', domain: new URL(base).hostname, path: '/' }]);
  const p = await ctx.newPage();
  const errors = [];
  p.on('pageerror', e => errors.push(e.message));
  p.on('dialog', d => d.accept(d.type() === 'prompt' ? 'UiVaults' + Date.now() : undefined));
  await p.goto(base + '/dash.html');
  await p.waitForSelector('#cmv_vaults tbody tr');
  const btn = (t) => p.locator('#cmv_dbuttons button', { hasText: t });
  const dmsg = async () => (await p.locator('#cmv_dbody .cmv_msg').last().textContent()).trim();
  const name = 'UI Vault ' + Date.now();

  // Create New Vault wizard
  await p.click('#cmv_add');
  assert(await p.isVisible('#cmv_menu div[data-do=create]'), '+ opens the menu');
  await p.click('#cmv_menu div[data-do=create]');
  await btn('Next').click();
  assert(/Please enter a name/.test(await dmsg()), 'empty name refused');
  await p.fill('#cmv_w_name', name);
  await btn('Next').click();
  await p.waitForSelector('.cmv_pickbox tbody tr');
  await p.locator('.cmv_pickbox tbody tr', { hasText: 'Private' }).dblclick();
  await p.waitForFunction(() => document.querySelector('.cmv_pickhead .cmv_mono').textContent.includes('/Private'));
  await p.locator('.cmv_pickhead button', { hasText: 'New folder' }).click();
  await p.waitForSelector('.cmv_pickbox tr.cmv_cur');
  assert((await p.textContent('.cmv_result')).includes('/Private/UiVaults'), 'double-click opens a folder, New folder selects it');
  await btn('Next').click();
  await p.waitForSelector('input[name=cmv_mm]');
  await p.locator('label.cmv_check', { hasText: 'Share the unlocked vault' }).locator('input').check();
  await btn('Next').click();
  const pws = p.locator('#cmv_dbody input[type=password]');
  await pws.nth(0).fill('ui test password'); await pws.nth(1).fill('ui test passwor');
  await btn('Create Vault').click();
  assert(/do not match/.test(await dmsg()), 'password mismatch refused');
  await pws.nth(1).fill('ui test password');
  await btn('Create Vault').click();
  await p.waitForSelector('.cmv_key', { timeout: 180000 });
  assert((await p.textContent('.cmv_key')).trim().split(/\s+/).length === 44, 'recovery key shown (44 words)');
  assert(await p.isDisabled('#cmv_rk_next'), 'Next waits for "I have made a backup"');
  await p.locator('label.cmv_check', { hasText: 'secure backup' }).locator('input').check();
  await p.click('#cmv_rk_next');
  await p.waitForFunction(() => !document.querySelector('#cmv_t_lock').disabled, null, { timeout: 240000 });
  const test = await p.textContent('#cmv_dbody');
  assert(/Unlocked: .*\\\\/.test(test) && /The vault opens/.test(test), 'test step unlocks, shares and opens the vault');
  await p.click('#cmv_t_lock');
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_locked', { timeout: 120000 });
  assert(true, '"Lock vault" locks it');

  // Unlock dialog, Vault Options
  await p.locator('#cmv_detail button', { hasText: 'Unlock' }).click();
  await p.fill('#cmv_dbody input[type=password]', 'wrong wrong');
  await p.keyboard.press('Enter');
  await p.waitForFunction(() => !document.querySelector('#cmv_dbody .cmv_spin'), null, { timeout: 180000 });
  { const m = await dmsg(); assert(/Wrong password/.test(m), 'wrong password shown in the unlock dialog (' + m + ')'); }
  await p.fill('#cmv_dbody input[type=password]', 'ui test password');
  await btn('Unlock').click();
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_unlocked', { timeout: 180000 });
  assert(true, 'unlock dialog unlocks');
  await p.locator('#cmv_detail button', { hasText: 'Vault Options' }).click();
  await p.click('.cmv_tabs span[data-t=general]');
  assert(await p.isDisabled('#cmv_op_name'), 'general settings locked while unlocked');
  await p.click('.cmv_tabs span[data-t=recovery]');
  await p.fill('#cmv_dbody input[type=password]', 'ui test password');
  await p.locator('#cmv_dbody button', { hasText: 'Display Recovery Key' }).click();
  await p.waitForSelector('#cmv_dbody .cmv_key', { timeout: 180000 });
  assert(true, 'recovery key tab');
  await btn('Close').click();
  await p.locator('#cmv_detail button', { hasText: 'Lock' }).first().click();
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_locked', { timeout: 120000 });

  // list: Space ticks, - removes the ticked vault
  const row = p.locator('#cmv_vaults tbody tr', { hasText: name });
  await row.focus(); await p.keyboard.press('Space');
  assert(await row.locator('input').isChecked(), 'Space ticks a row');
  await p.click('#cmv_remove');
  await p.waitForFunction((n) => !document.querySelector('#cmv_vaults').textContent.includes(n), name);
  assert(/files were not touched/.test(await p.textContent('#cmv_msg')), '- removes the ticked vault from the list only');
  assert(errors.length === 0, 'no JavaScript errors (' + errors.join('; ') + ')');
  await b.close();
  console.log('UI OK');
})().catch(e => { console.log(e.message); process.exit(1); });
