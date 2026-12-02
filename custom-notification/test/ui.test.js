// The page in a real browser (Playwright/Chromium), loaded into a fake dashboard like OS 5 does it.
// Usage: node ui.test.js http://127.0.0.1:8099 HOOK_PORT   (run by test_nas.sh, after it saved custom settings)
const { chromium } = require('playwright');
const base = process.argv[2], hookPort = process.argv[3];
let fails = 0;
const assert = (cond, what) => { console.log((cond ? '  ok    ' : '  FAIL  ') + what); if (!cond) fails++; };
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 950 } });
  await ctx.addCookies([{ name: 'PHPSESSID', value: 'cnadmin1', domain: new URL(base).hostname, path: '/' }]);
  const p = await ctx.newPage();
  const errors = [];
  p.on('pageerror', e => errors.push(e.message));
  p.on('dialog', d => d.accept());
  // the NAS asks Telegram for the chats; the browser test stands in for that answer
  await p.route('**/apps/customnotify/api.php', async (route) => {
    const body = JSON.parse(route.request().postData() || '{}');
    if (body.action !== 'chats') return route.continue();
    route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, chats: [
      { id: '555', type: 'private', name: 'Zed' }, { id: '-1001234567890', type: 'channel', name: 'NAS alerts' },
      { id: '-4711', type: 'group', name: 'Family' }] }) });
  });
  const msg = async () => (await p.textContent('#cnf_msg')).trim();
  const waitIdle = () => p.waitForFunction(() => !document.querySelector('#cnf_msg .cnf_spin'), null, { timeout: 120000 });

  await p.goto(base + '/cn-dash.html');
  await p.waitForFunction(() => /custom web service/.test(document.querySelector('#cnf_status').textContent));
  assert(await p.isChecked('input[name=cnf_mode][value=custom]'), 'saved mode selected');
  assert(await p.isVisible('#cnf_cu_box') && !(await p.isVisible('#cnf_tg_box')) && !(await p.isVisible('#cnf_sms_box')), 'only the custom panel shown');
  assert((await p.inputValue('#cnf_cu_url')).endsWith('/alerts') && (await p.inputValue('#cnf_cu_headers')) === 'Title: NAS {host}', 'saved request shown');

  await p.selectOption('#cnf_cu_preset', 'discord');
  assert((await p.inputValue('#cnf_cu_url')).includes('discord.com') && (await p.inputValue('#cnf_cu_type')) === 'json', 'preset fills the request (after asking)');
  await p.selectOption('#cnf_cu_method', 'GET');
  assert(!(await p.isVisible('#cnf_cu_bodyrow')), 'GET hides the body');
  await p.selectOption('#cnf_cu_method', 'POST');
  await p.selectOption('#cnf_cu_type', 'text');
  await p.fill('#cnf_cu_body', 'UI: {text}');
  await p.fill('#cnf_cu_url', 'http://127.0.0.1:' + hookPort + '/ui');
  await p.fill('#cnf_cu_headers', '');
  await p.click('#cnf_test'); await waitIdle();
  assert(/^Test sent: .*OK   custom test/.test(await msg()), 'Send test uses the unsaved settings: ' + await msg());

  await p.check('input[name=cnf_mode][value=telegram]');
  assert(await p.isVisible('#cnf_tg_box') && !(await p.isVisible('#cnf_cu_box')), 'Telegram panel shown');
  await p.fill('#cnf_tg_token', '123456789:AAHabcdefghijklmnopqrstuvwxyz012345');
  assert((await p.getAttribute('#cnf_tg_token', 'type')) === 'password', 'token hidden');
  await p.check('#cnf_tg_show');
  assert((await p.getAttribute('#cnf_tg_token', 'type')) === 'text', '"show" reveals the token');
  await p.click('#cnf_tg_find');
  await p.waitForSelector('#cnf_chats tbody tr[data-id]');
  assert(await p.locator('#cnf_chats tbody tr[data-id]').count() === 3, 'chats listed');
  await p.click('#cnf_chats th[data-key=name]');
  const names = await p.locator('#cnf_chats tbody tr td:nth-child(4)').allTextContents();
  assert(names.join() === 'Family,NAS alerts,Zed', 'header click sorts (' + names + ')');
  await p.click('#cnf_chats th[data-key=name]');
  assert((await p.locator('#cnf_chats tbody tr td:nth-child(4)').first().textContent()) === 'Zed', 'second click sorts the other way');
  assert(await p.isDisabled('#cnf_tg_add'), '"Add" waits for a tick');
  await p.locator('#cnf_chats tbody tr', { hasText: 'NAS alerts' }).click();
  await p.locator('#cnf_chats tbody tr', { hasText: 'Family' }).focus();
  await p.keyboard.press('Space');
  assert(await p.locator('#cnf_chats tbody tr.cnf_sel').count() === 2, 'row click and Space tick rows');
  await p.locator('#cnf_chats tbody tr', { hasText: 'Family' }).locator('input').uncheck();
  await p.locator('#cnf_chats tbody tr', { hasText: 'Family' }).locator('input').check();
  await p.click('#cnf_chats th[data-key=_sel]'); await p.click('#cnf_chats th[data-key=_sel]');
  const first = await p.locator('#cnf_chats tbody tr').first();
  assert(await first.locator('input').isChecked(), 'tick column sorts ticked first');
  const sb = await p.$eval('#cnf_tg_found .cnf_tablebox', e => getComputedStyle(e).overflowY);
  assert(sb === 'auto', 'list scrolls when long');
  await p.fill('#cnf_tg_chats', '42');
  await p.click('#cnf_tg_add');
  assert((await p.inputValue('#cnf_tg_chats')) === '42, -1001234567890, -4711', 'ticked chats added: ' + await p.inputValue('#cnf_tg_chats'));

  await p.fill('#cnf_tg_token', 'not a token');
  await p.click('#cnf_save'); await waitIdle();
  assert(/token/.test(await msg()) && (await p.getAttribute('#cnf_msg', 'class')).includes('cnf_err'), 'bad token not saved');
  await p.check('input[name=cnf_mode][value=sms]');
  assert(await p.isDisabled('#cnf_test') && !(await p.isVisible('#cnf_fmt_box')), 'SMS: no test button, no format');
  const info = await p.textContent('#cnf_sms_info');
  assert(/is off, provider Clickatell \(api\.clickatell\.com\)/.test(info) && !/SECRET/.test(info), 'NAS SMS state shown, no secrets: ' + info);

  await p.check('input[name=cnf_mode][value=custom]');
  await p.click('#cnf_save'); await waitIdle();
  assert(/now sent to your custom service/.test(await msg()), 'Save');
  await p.waitForFunction(() => /custom web service/.test(document.querySelector('#cnf_status').textContent));
  await p.click('#cnf_sim'); await waitIdle();
  assert(/^Alert sent the way the NAS sends it/.test(await msg()), 'Simulate a NAS alert');
  await p.waitForFunction(() => /simulated NAS alert/.test(document.querySelector('#cnf_log').textContent));
  assert(true, 'log shows it');
  await p.reload();
  await p.waitForFunction(() => /custom web service/.test(document.querySelector('#cnf_status').textContent));
  assert((await p.inputValue('#cnf_cu_body')) === 'UI: {text}', 'saved settings come back after reload');
  assert(!errors.length, 'no script errors ' + errors.join(' | '));
  await b.close();
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
