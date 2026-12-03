// The page in a real browser (Playwright/Chromium), loaded into a fake dashboard like OS 5 does it.
// Usage: node ui.test.js http://127.0.0.1:8099 HOOK_PORT   (run by test_nas.sh, after it saved custom settings)
// Ends with the NAS back on its SMS provider, alerts on.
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
  const status = async () => (await p.textContent('#cnf_status')).trim();
  const TOKEN = '123456789:AAHabcdefghijklmnopqrstuvwxyz012345';

  await p.goto(base + '/cn-dash.html');
  await p.waitForFunction(() => /custom web service/.test(document.querySelector('#cnf_status').textContent));
  assert(await p.isChecked('input[name=cnf_mode][value=custom]') && await p.isChecked('#cnf_enabled'), 'saved mode and "Send alerts" shown');
  assert(await p.isVisible('#cnf_cu_box') && !(await p.isVisible('#cnf_tg_box')) && !(await p.isVisible('#cnf_sms_box')), 'only the custom panel shown');
  assert((await p.inputValue('#cnf_cu_url')).endsWith('/alerts') && (await p.inputValue('#cnf_cu_args1')) === 'title=NAS&message=', 'saved settings read from the NAS');
  const pv = await p.textContent('#cnf_preview');
  assert(/^POST http:\/\/127\.0\.0\.1:\d+\/alerts\ntitle=NAS&message="Volume_1"%20Has%20Degraded\.\nYour%20\S+$/.test(pv), 'preview of the request: ' + JSON.stringify(pv));

  await p.selectOption('#cnf_cu_preset', 'gotify');
  assert((await p.inputValue('#cnf_cu_url')).includes('YOUR-GOTIFY-SERVER') && (await p.inputValue('#cnf_cu_args1')).endsWith('message='), 'preset fills the fields (after asking)');
  await p.selectOption('#cnf_cu_preset', 'ntfy');
  assert((await p.inputValue('#cnf_cu_space')) === ' ' && /NAS alert: "Volume_1" Has Degraded\./.test(await p.textContent('#cnf_preview')), 'ntfy: plain-text spaces in the preview');
  await p.fill('#cnf_cu_url', 'http://127.0.0.1:' + hookPort + '/ui');
  assert((await p.inputValue('#cnf_cu_preset')) === '', 'typing switches the preset to "your own"');
  await p.fill('#cnf_cu_args1', 'm=');
  await p.selectOption('#cnf_cu_space', '+');
  await p.click('#cnf_test'); await waitIdle();
  assert(/^Test sent\. Recipient 1: sent \(HTTP 200\)/.test(await msg()), 'Send test with unsaved settings: ' + await msg());

  await p.check('input[name=cnf_mode][value=telegram]');
  assert(await p.isVisible('#cnf_tg_box') && !(await p.isVisible('#cnf_cu_box')), 'Telegram panel shown');
  await p.fill('#cnf_tg_token', TOKEN);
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
  assert(await p.isDisabled('#cnf_tg_add'), '"Use ticked chats" waits for a tick');
  await p.locator('#cnf_chats tbody tr', { hasText: 'NAS alerts' }).click();
  await p.locator('#cnf_chats tbody tr', { hasText: 'Family' }).focus();
  await p.keyboard.press('Space');
  await p.locator('#cnf_chats tbody tr', { hasText: 'Zed' }).locator('input').check();
  const ticked = await p.locator('#cnf_chats tbody tr.cnf_sel td:nth-child(4)').allTextContents();
  assert(ticked.sort().join() === 'Family,Zed', 'click, Space and tick box tick rows; at most two (' + ticked + ')');
  await p.click('#cnf_chats th[data-key=_sel]'); await p.click('#cnf_chats th[data-key=_sel]');
  assert(await p.locator('#cnf_chats tbody tr').first().locator('input').isChecked(), 'tick column sorts ticked first');
  assert((await p.$eval('#cnf_tg_found .cnf_tablebox', e => getComputedStyle(e).overflowY)) === 'auto', 'list scrolls when long');
  await p.click('#cnf_tg_add');
  assert((await p.inputValue('#cnf_tg_chat1')) === '-4711' && (await p.inputValue('#cnf_tg_chat2')) === '555', 'ticked chats fill the two chat IDs');
  await p.check('#cnf_tg_silent');
  const tp = await p.textContent('#cnf_preview');
  assert(tp.includes('POST https://api.telegram.org/bot123456789:***/sendMessage\nchat_id=-4711&disable_notification=true&text="Volume_1"%20Has%20Degraded.')
    && tp.includes('chat_id=555&disable_notification=true&text=') && !tp.includes(TOKEN), 'preview: two chats, silent, token hidden');

  await p.fill('#cnf_tg_token', 'not a token');
  await p.click('#cnf_save'); await waitIdle();
  assert(/token/.test(await msg()) && (await p.getAttribute('#cnf_msg', 'class')).includes('cnf_err'), 'bad token not saved');
  await p.fill('#cnf_tg_token', TOKEN);
  await p.click('#cnf_save'); await waitIdle();
  assert(/sent to Telegram/.test(await msg()), 'Telegram saved: ' + await msg());
  await p.waitForFunction(() => /Telegram, two chats, silent/.test(document.querySelector('#cnf_status').textContent));
  assert(/Alerts are on/.test(await status()), 'status: Telegram, two chats, silent, on');

  await p.check('input[name=cnf_mode][value=sms]');
  assert(await p.isDisabled('#cnf_test') && !(await p.isVisible('#cnf_preview_box')), 'SMS provider: no "Send test", no preview');
  assert(/goes back to the SMS provider Clickatell/.test(await p.textContent('#cnf_sms_info')), 'offers to go back to Clickatell');
  await p.uncheck('#cnf_enabled');
  await p.click('#cnf_save'); await waitIdle();
  assert(/by the SMS provider \(Clickatell\)/.test(await msg()) && /switched off/.test(await msg()), 'back to the SMS provider, alerts off: ' + await msg());
  await p.waitForFunction(() => /Clickatell/.test(document.querySelector('#cnf_status').textContent));
  assert(/Alerts are off/.test(await status()) && /Nothing is sent/.test(await status()), 'status warns that alerts are off');
  await p.click('#cnf_nas'); await waitIdle();
  assert(/switched off/.test(await msg()), 'NAS test refused while off');
  await p.check('#cnf_enabled');
  await p.click('#cnf_save'); await waitIdle();
  await p.waitForFunction(() => /Alerts are on/.test(document.querySelector('#cnf_status').textContent));
  assert(/Save here only switches alerts on or off/.test(await p.textContent('#cnf_sms_info')), 'SMS mode: Save only switches alerts');
  await p.reload();
  await p.waitForFunction(() => /Clickatell/.test(document.querySelector('#cnf_status').textContent));
  assert(await p.isChecked('input[name=cnf_mode][value=sms]'), 'after reload: the SMS provider');
  assert((await p.textContent('#cnf_log')).includes('saved Telegram, 2 chats, silent'), 'log shows the changes');
  assert(!errors.length, 'no script errors ' + errors.join(' | '));
  await b.close();
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
