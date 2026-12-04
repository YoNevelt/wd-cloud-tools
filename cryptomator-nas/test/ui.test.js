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

  // working in the app keeps the dashboard login alive
  {
    const asks = [];
    p.on('request', r => { if (r.method() === 'POST' && /"action":"keepalive"/.test(r.postData() || '')) asks.push(1); });
    await p.evaluate(() => { window.RESTARTS = 0; window.restart_web_timeout = () => { window.RESTARTS++; }; window.disable_click_event = false; CMV.lastTouch = 0; CMV.lastAsk = 0; });
    await p.dispatchEvent('#cmv', 'keydown'); await p.dispatchEvent('#cmv', 'mousedown'); await p.dispatchEvent('#cmv', 'wheel');
    await p.waitForTimeout(800);
    assert(await p.evaluate(() => window.RESTARTS) === 1 && asks.length === 1, 'working in the app restarts the dashboard\'s idle timer and refreshes the login on the NAS (once): ' + asks.length);
    await p.evaluate(() => { CMV.lastTouch = 0; window.disable_click_event = true; });
    await p.dispatchEvent('#cmv', 'keydown');
    assert(await p.evaluate(() => window.RESTARTS) === 1, '... not while the dashboard holds its timer');
    await p.evaluate(() => { window.disable_click_event = false; });
  }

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

  // YubiKey (a simulated key is "plugged in": test_nas.sh): create a vault with it, unlock, then unplug
  const yname = 'UI YK ' + Date.now();
  await p.click('#cmv_add'); await p.click('#cmv_menu div[data-do=create]');
  await p.fill('#cmv_w_name', yname); await btn('Next').click();
  await p.waitForSelector('.cmv_pickbox tbody tr');
  await p.locator('.cmv_pickbox tbody tr', { hasText: 'Private' }).dblclick();
  await p.waitForFunction(() => document.querySelector('.cmv_result').textContent.includes('/Private/'));
  await btn('Next').click();
  await p.waitForSelector('input[name=cmv_mm]');
  await btn('Next').click();
  await p.waitForSelector('#cmv_dbody .cmv_yk_use');
  assert(!(await p.isChecked('.cmv_yk_use')) && await p.isChecked('.cmv_yk_usepw') && await p.isVisible('#cmv_dbody .cmv_meter'),
    'new password frame: "Use YubiKey" (key plugged in) and "Use password" (ticked)');
  await p.uncheck('.cmv_yk_usepw');
  await btn('Create Vault').click();
  assert(/and\/or "Use password"/.test(await dmsg()), 'neither ticked: refused');
  await p.check('.cmv_yk_use');
  await p.waitForSelector('.cmv_yk_seedtext');
  assert(/^Set up the key for "UI YK/.test(await p.textContent('.cmv_yk_new .cmv_frame_t')) && /multi component vault key/.test(await p.textContent('#cmv_dbody .cmv_keywarn')),
    'create: the warning, frame "Set up the key for ..."');
  await p.waitForFunction(() => /Detected YubiKey: /.test((document.querySelector('#cmv_dbody .cmv_ykinfo') || {}).textContent || ''));
  assert(/Detected YubiKey: YubiKey OTP\+FIDO\+CCID \(simulated 1\) · serial 12345678 · firmware 5\.4\.3/.test(await p.textContent('#cmv_dbody .cmv_ykinfo'))
    && !(await p.isVisible('.cmv_yk_keysel')), 'one key: "Detected YubiKey" with its details under the warning, no drop-down');
  assert((await p.$$eval('input[name=cmv_yk_slot]', a => a.map(e => e.value).join(','))) === '1,2' && await p.isChecked('input[name=cmv_yk_slot][value="2"]'), 'slot 1 above slot 2 (slot 2 chosen)');
  {
    const f1 = await p.$eval('.cmv_yk_usecur', e => getComputedStyle(e.parentNode).fontSize), f2 = await p.$eval('.cmv_yk_newcfg', e => getComputedStyle(e.parentNode).fontSize);
    assert(f1 === f2, '"Use the current setup" (not possible) keeps the font size: ' + f1 + ' / ' + f2);
  }
  await p.click('.cmv_yk_note .cmv_x');
  assert(!(await p.isVisible('.cmv_yk_note')), 'the YubiKey note closes');
  await p.locator('label.cmv_radio', { hasText: 'Enter a secret' }).locator('input').check();
  assert(!(await p.isVisible('.cmv_yk_note')) && await p.isDisabled('.cmv_yk_program') && /cmv_danger/.test(await p.getAttribute('.cmv_yk_program', 'class')),
    'it stays closed; "Configure slot 2" red and disabled without a secret');
  await p.fill('.cmv_yk_seedin', '0123');
  assert(await p.isDisabled('.cmv_yk_program'), '... and with a short one');
  await p.fill('.cmv_yk_seedin', '01234567 89abcdef 01234567 89abcdef 01234567');
  assert(!(await p.isDisabled('.cmv_yk_program')), '... enabled with 40 hex digits');
  await p.locator('label.cmv_radio', { hasText: 'Generate a secret' }).locator('input').check();
  await p.waitForSelector('.cmv_yk_seedtext');
  assert(await p.isDisabled('.cmv_yk_usecur') && await p.isChecked('.cmv_yk_newcfg') && /Slot 2 \(long touch\): empty/.test(await p.textContent('.cmv_yk_box')),
    'slot 2 empty: "Use the current setup" not possible, new configuration with a generated seed');
  await btn('Create Vault').click();
  assert(/Configure slot 2 of the YubiKey first/.test(await dmsg()), 'not configured yet: refused');
  await p.click('.cmv_yk_program');
  await p.waitForSelector('.cmv_yk_done', { timeout: 60000 });
  assert(await p.isChecked('.cmv_yk_usecur') && /set up for challenge-response/.test(await p.textContent('.cmv_yk_box')), 'slot 2 configured and tested, its current setup chosen');
  await p.check('.cmv_yk_usepw');
  const npw = p.locator('.cmv_yk_new input[type=password]');
  await npw.nth(0).fill('ui'); await npw.nth(1).fill('ux');
  await btn('Create Vault').click();
  assert(/do not match/.test(await dmsg()), 'password mismatch refused (any length with the key)');
  await npw.nth(1).fill('ui');
  await btn('Create Vault').click();
  await p.waitForSelector('#cmv_rk_next', { timeout: 180000 });
  await p.locator('label.cmv_check', { hasText: 'secure backup' }).locator('input').check();
  await p.click('#cmv_rk_next');
  await p.waitForFunction(() => !document.querySelector('#cmv_t_lock').disabled, null, { timeout: 240000 });
  assert(/The vault opens/.test(await p.textContent('#cmv_dbody')), 'created with YubiKey slot 2 + password; the test step unlocks with them');
  await p.click('#cmv_t_lock');
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_locked', { timeout: 120000 });
  assert(!/YubiKey/.test(await p.textContent('#cmv_detail')), 'details: nothing says the vault uses a key');
  { const c = await p.locator('#cmv_count').boundingBox(); assert(/^\d+ vaults$/.test(await p.textContent('#cmv_count')) && c.height < 24, 'the vault count stays on one line (' + Math.round(c.height) + 'px)'); }
  await p.locator('#cmv_detail button', { hasText: 'Unlock' }).click();
  await p.waitForSelector('#cmv_dbody .cmv_yk_slot');
  assert(/Provide the multi component vault key for "UI YK/.test(await p.textContent('#cmv_dbody')) && /^Key/.test(await p.textContent('.cmv_yk_now .cmv_frame_t'))
    && await p.textContent('.cmv_yk_now label.cmv_l') === 'Password', 'unlock: "Provide the multi component vault key for", "Key" frame, "Password" label');
  assert((await p.locator('#cmv_dbody .cmv_yk_slot').count()) === 2 && !(await p.isChecked('.cmv_yk_slot[data-slot="2"]')), 'unlock: slot 1 and slot 2 offered, none ticked');
  {
    const fr = await p.locator('#cmv_dbody .cmv_yk_now').boundingBox(), cb = await p.locator('.cmv_yk_slot[data-slot="2"]').boundingBox(), pw = await p.locator('#cmv_dbody .cmv_yk_pw').boundingBox();
    const lab = await p.locator('#cmv_dbody .cmv_yk_now label.cmv_check').first().boundingBox();
    assert(cb.y > fr.y && pw.y + pw.height <= fr.y + fr.height && pw.y > cb.y && lab.height < 30, 'unlock: the slots and the password box sit inside the "Password" frame, each slot on one line');
    const t = await p.locator('#cmv_dtitle').boundingBox(), d0 = await p.locator('.cmv_dialog').boundingBox();
    await p.mouse.move(t.x + 40, t.y + 10); await p.mouse.down(); await p.mouse.move(t.x - 100, t.y + 90, { steps: 5 }); await p.mouse.up();
    const d1 = await p.locator('.cmv_dialog').boundingBox();
    assert(Math.round(d1.x - d0.x) === -140 && Math.round(d1.y - d0.y) === 80, 'the dialog moves with its title bar (' + Math.round(d1.x - d0.x) + ', ' + Math.round(d1.y - d0.y) + ')');
    await p.mouse.move(t.x - 100, t.y + 90); await p.mouse.down(); await p.mouse.move(-500, -500, { steps: 5 }); await p.mouse.up();
    const d2 = await p.locator('.cmv_dialog').boundingBox();
    assert(d2.x === 0 && d2.y === 0, 'and stays on the screen');
  }
  await p.check('.cmv_yk_slot[data-slot="1"]'); await p.check('.cmv_yk_slot[data-slot="2"]');
  assert(!(await p.isChecked('.cmv_yk_slot[data-slot="1"]')), 'one slot at most');
  await p.fill('#cmv_dbody .cmv_yk_pw', 'not it');
  await p.keyboard.press('Enter');
  await p.waitForFunction(() => !document.querySelector('#cmv_dbody .cmv_spin'), null, { timeout: 180000 });
  { const m = await dmsg(); assert(m === 'Wrong password.', 'wrong: just "Wrong password." (' + m + ')'); }
  await p.fill('#cmv_dbody .cmv_yk_pw', 'ui');
  await btn('Unlock').click();
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_unlocked', { timeout: 180000 });
  assert(true, 'unlocked with slot 2 + password');
  await p.locator('#cmv_detail button', { hasText: 'Vault Options' }).click();
  await p.click('.cmv_tabs span[data-t=password]');
  assert(await p.textContent('.cmv_tabs span[data-t=password]') === 'Unlock key' && /Current key/.test(await p.textContent('.cmv_yk_now .cmv_frame_t'))
    && /New key/.test(await p.textContent('.cmv_yk_new .cmv_frame_t')) && /multi component vault key/.test(await p.textContent('#cmv_dbody .cmv_keywarn')),
    '"Unlock key" tab: the warning, "Current key" and "New key" frames');
  assert(!(await p.isVisible('.cmv_yk_cmd')), 'how to open a vault on a computer: hidden until "Info"');
  await p.click('.cmv_yk_infobtn');
  assert(await p.isVisible('.cmv_yk_cmd') && /ykman otp calculate SLOT [0-9a-f]{64}/.test(await p.textContent('.cmv_yk_cmd')), '"Info": how to open a vault on a computer (for every vault)');
  await p.check('.cmv_yk_now .cmv_yk_slot[data-slot="2"]'); await p.fill('.cmv_yk_now .cmv_yk_pw', 'ui');
  { const n = p.locator('.cmv_yk_new input[type=password]'); await n.nth(0).fill('ui new password 9'); await n.nth(1).fill('ui new password 9'); }
  await p.locator('#cmv_dbody button', { hasText: 'Change Key' }).click();
  await p.waitForSelector('.cmv_bknow', { timeout: 180000 });
  assert(/OLD key/.test(await p.textContent('#cmv_dbody')) && /cmv_danger/.test(await p.getAttribute('.cmv_bknow', 'class')), 'key changed: the old masterkey backup, red "Delete now"');
  await p.click('.cmv_bknow');
  assert(/the old masterkey backup of .* cannot be undone/.test(await p.textContent('.cmv_bkq')) && await p.isVisible('.cmv_bkq svg'), 'asks first, with a warning');
  await p.locator('.cmv_bkq button', { hasText: 'Cancel' }).click();
  assert(await p.isVisible('.cmv_bknow') && !(await p.isVisible('.cmv_bkq')), 'Cancel: nothing deleted');
  await p.click('.cmv_bknow'); await p.click('.cmv_bkdel');
  await p.waitForFunction(() => /Deleted 1 old masterkey backup\./.test(document.querySelector('.cmv_bkups').textContent), null, { timeout: 30000 });
  assert(true, 'Delete: the old masterkey backup is gone');
  await p.click('.cmv_tabs span[data-t=recovery]');
  assert(/^Key/.test(await p.textContent('.cmv_yk_now .cmv_frame_t')) && await p.isVisible('.cmv_yk_now label.cmv_l') && await p.getAttribute('.cmv_showrk', 'class') === 'cmv_danger cmv_showrk'
    && (await p.locator('#cmv_dbody button', { hasText: /^Reset password$/ }).count()) === 1, 'Recovery Key tab: "Key" frame, "Password" label, red "Display Recovery Key", "Reset password"');
  // a second key plugged in
  const sim2 = require('child_process').spawn('python3', [__dirname + '/yk_sim.py', '/tmp/cv-yk.sock.2', '--serial', '10300555'], { stdio: 'ignore' });
  try {
    await p.click('.cmv_tabs span[data-t=password]');
    await p.waitForFunction(() => /Multiple YubiKeys detected \(2\)/.test((document.querySelector('#cmv_dbody .cmv_ykinfo') || {}).textContent || ''), null, { timeout: 15000 });
    assert(/overwriting the settings of the wrong key could lose the access/.test(await p.textContent('#cmv_dbody .cmv_ykinfo')), 'two keys: "Multiple YubiKeys detected" under the warning');
    await p.waitForSelector('.cmv_yk_now .cmv_yk_keysel');
    const opts = await p.$$eval('.cmv_yk_now .cmv_yk_keysel option', o => o.map(e => e.value + '=' + e.textContent));
    assert(opts.length === 2 && /^sim1=.*serial 12345678 · firmware 5\.4\.3$/.test(opts[0]) && /^sim2=.*serial 10300555/.test(opts[1]), 'Current key: a drop-down of the keys with their details: ' + opts.join(' | '));
    await p.check('.cmv_yk_use');
    await p.waitForSelector('.cmv_yk_new .cmv_yk_keysel');
    assert(/Slot 2 \(long touch\): set up for challenge-response/.test(await p.textContent('.cmv_yk_box')), 'New key, first key: its slot 2 is set up');
    await p.selectOption('.cmv_yk_new .cmv_yk_keysel', 'sim2');
    assert(/Slot 2 \(long touch\): empty/.test(await p.textContent('.cmv_yk_box')) && await p.isChecked('.cmv_yk_newcfg'), '... the second key: its own slots (empty)');
  } finally { sim2.kill(); try { require('fs').unlinkSync('/tmp/cv-yk.sock.2'); } catch (e) {} }
  await p.waitForFunction(() => /Detected YubiKey: /.test((document.querySelector('#cmv_dbody .cmv_ykinfo') || {}).textContent || ''), null, { timeout: 15000 });
  assert(!(await p.isVisible('.cmv_yk_keysel')), 'unplugged again: one key, no drop-downs');
  await btn('Close').click();
  await p.locator('#cmv_detail button', { hasText: 'Lock' }).first().click();
  await p.waitForSelector('#cmv_detail .cmv_badge.cmv_locked', { timeout: 120000 });
  await p.locator('#cmv_detail button', { hasText: 'Unlock' }).click();
  await p.waitForSelector('#cmv_dbody .cmv_yk_slot');
  require('fs').unlinkSync('/tmp/cv-yk.sock');              // "unplug" the key
  await p.waitForSelector('#cmv_dbody .cmv_yk_slot', { state: 'detached', timeout: 10000 });
  assert(!/YubiKey/.test(await p.textContent('#cmv_dbody')), 'key unplugged: no YubiKey anywhere in the open dialog');
  await btn('Cancel').click();

  // list: Space ticks, - removes the ticked vault
  const row = p.locator('#cmv_vaults tbody tr', { hasText: name });
  await row.focus(); await p.keyboard.press('Space');
  assert(await row.locator('input').isChecked(), 'Space ticks a row');
  await p.click('#cmv_remove');
  await p.waitForFunction((n) => !document.querySelector('#cmv_vaults').textContent.includes(n), name);
  assert(/files were not touched/.test(await p.textContent('#cmv_msg')), '- removes the ticked vault from the list only');
  // the dashboard takes the page away (another page, logging out): the dialogs go too
  await p.click('#cmv_add'); await p.click('#cmv_menu div[data-do=create]');
  await p.waitForSelector('#cmv_overlay', { state: 'visible' });
  await p.evaluate(() => { document.getElementById('cmv').remove(); });
  await p.waitForFunction(() => !document.querySelector('.cmv_dlgwrap'), null, { timeout: 3000 });
  assert(true, 'page taken away by the dashboard: no dialog left behind');
  assert(errors.length === 0, 'no JavaScript errors (' + errors.join('; ') + ')');
  await b.close();
  console.log('UI OK');
})().catch(e => { console.log(e.message); process.exit(1); });
