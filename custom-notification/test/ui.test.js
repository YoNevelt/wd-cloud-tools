// The page in a real browser (Playwright/Chromium), loaded into a fake dashboard like OS 5 does it.
// Usage: node ui.test.js http://127.0.0.1:8099 HOOK_PORT   (run by test_nas.sh, after it saved custom settings)
// Uses cn-dash-wd.html (with stand-ins for the dashboard's switch functions) and cn-dash.html (without them).
// Ends with the NAS back on SMS (built-in) with the Clickatell settings, notification service on.
const { chromium } = require('playwright');
const base = process.argv[2], hookPort = process.argv[3];
let fails = 0;
const assert = (cond, what) => { console.log((cond ? '  ok    ' : '  FAIL  ') + what); if (!cond) fails++; };
(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1280, height: 1000 } });
  await ctx.addCookies([{ name: 'PHPSESSID', value: 'cnadmin1', domain: new URL(base).hostname, path: '/' }]);
  const p = await ctx.newPage();
  const errors = [];
  const dialogs = [];
  p.on('pageerror', e => errors.push(e.message));
  p.on('dialog', d => { dialogs.push(d.message()); d.accept(); });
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
  const note = async () => (await p.textContent('#cnf_note')).trim();
  const sw = async () => (await p.textContent('.wd_switch')).trim();
  const TOKEN = '123456789:AAHabcdefghijklmnopqrstuvwxyz012345';

  await p.goto(base + '/cn-dash-wd.html');
  await p.waitForFunction(() => /In use: Custom/.test(document.querySelector('#cnf_status').textContent));

  // working in the app keeps the dashboard login alive
  {
    const asks = [];
    p.on('request', r => { if (r.method() === 'POST' && /"action":"keepalive"/.test(r.postData() || '')) asks.push(1); });
    await p.evaluate(() => { window.RESTARTS = 0; window.restart_web_timeout = () => { window.RESTARTS++; }; window.disable_click_event = false; CNF.lastTouch = 0; CNF.lastAsk = 0; });
    await p.dispatchEvent('#cnf', 'keydown'); await p.dispatchEvent('#cnf', 'mousedown'); await p.dispatchEvent('#cnf', 'wheel');
    await p.waitForTimeout(800);
    assert(await p.evaluate(() => window.RESTARTS) === 1 && asks.length === 1, 'working in the app restarts the dashboard\'s idle timer and refreshes the login on the NAS (once): ' + asks.length);
    await p.evaluate(() => { CNF.lastTouch = 0; window.disable_click_event = true; });
    await p.dispatchEvent('#cnf', 'keydown');
    assert(await p.evaluate(() => window.RESTARTS) === 1, '... not while the dashboard holds its timer');
    await p.evaluate(() => { window.disable_click_event = false; });
  }
  assert((await p.textContent('#cnf legend')).trim() === 'Send NAS alerts', 'frame title "Send NAS alerts"');
  assert(await p.evaluate(() => INIT_SWITCH_CALLS) === 1 && await sw() === 'ON', 'the dashboard\'s own switch, ON');
  const order = await p.$$eval('.cnf_mainrow > *', els => els.map(e => e.textContent.trim()).filter(Boolean));
  assert(order.join('|') === 'Notification service|ON|SMS (built-in)|Telegram|Custom', 'one row: Notification service, switch, SMS (built-in), Telegram, Custom');
  assert(await p.isChecked('input[name=cnf_mode][value=custom]'), 'saved mode selected');
  assert(await note() === 'Note: do not edit the configuration via the Settings/Notifications/SMS. Its on/off switch rewrites the configuration too - use the switch here.', 'note for Custom');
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
  assert(/Notification service ON/.test(await status()), 'status: Telegram, two chats, silent, ON');

  // SMS (built-in): the dashboard's form, filled in from the copy kept when Custom replaced Clickatell
  await p.check('input[name=cnf_mode][value=sms]');
  assert(await p.isVisible('#cnf_sms_box') && !(await p.isVisible('#cnf_tg_box')), 'SMS (built-in) panel shown');
  assert(await note() === 'Note: using the built-in SMS configuration format, you can use the Settings/Notifications/SMS as well.', 'note for SMS (built-in)');
  assert(/kept when Telegram \/ Custom replaced them/.test(await p.textContent('#cnf_sms_info')), 'says where the values come from');
  assert((await p.inputValue('#cnf_sm_name')) === 'Clickatell' && (await p.inputValue('#cnf_sm_url')) === 'https://api.clickatell.com/http/sendmsg'
    && (await p.inputValue('#cnf_sm_phone1')) === '447700900123' && (await p.inputValue('#cnf_sm_phone_arg')) === 'to', 'provider, URL, phone and its parameter');
  assert((await p.inputValue('#cnf_sm_user_arg')) === 'user' && (await p.inputValue('#cnf_sm_user')) === 'SECRETUSER'
    && (await p.getAttribute('#cnf_sm_pass', 'type')) === 'password' && (await p.inputValue('#cnf_sm_pass')) === 'SECRETPW', 'user name, hidden password');
  assert((await p.inputValue('input.cnf_sm_oarg[data-i="0"]')) === '' && (await p.inputValue('#cnf_sm_text_arg')) === 'text', 'no "Other", text parameter');
  assert((await p.textContent('#cnf_sm_phone_arg2')) === '(to)', 'phone number 2 uses the same parameter');
  const sp = await p.textContent('#cnf_preview');
  assert(sp.startsWith('POST https://api.clickatell.com/http/sendmsg\nuser=SECRETUSER&password=***&to=447700900123&text="Volume_1"+Has+Degraded.'), 'preview, password hidden: ' + JSON.stringify(sp));
  await p.fill('input.cnf_sm_oarg[data-i="0"]', 'api_id');
  await p.fill('input.cnf_sm_oval[data-i="0"]', '123');
  await p.fill('#cnf_sm_phone2', '-100123');
  await p.click('#cnf_save'); await waitIdle();
  assert(/^SMS: the phone number must be digits only/.test(await msg()), 'the dashboard\'s checks: ' + await msg());
  await p.fill('#cnf_sm_phone2', '');
  await p.fill('#cnf_sm_url', 'http://127.0.0.1:' + hookPort + '/sms');
  dialogs.length = 0;
  await p.click('#cnf_test'); await waitIdle();
  assert(/real SMS/.test(dialogs[0] || '') && /^Test sent\. Phone 447700900123: sent/.test(await msg()), 'SMS test (after a warning): ' + await msg());
  await p.fill('#cnf_sm_url', 'https://api.clickatell.com/http/sendmsg');
  await p.click('.wd_switch');
  assert(await sw() === 'OFF', 'switch turned OFF');
  await p.click('#cnf_save'); await waitIdle();
  assert(/by SMS \(built-in\), provider "Clickatell"/.test(await msg()) && /switch it on/.test(await msg()), 'saved SMS (built-in), service off: ' + await msg());
  await p.waitForFunction(() => /Notification service OFF/.test(document.querySelector('#cnf_status').textContent));
  assert(/Clickatell/.test(await status()) && /Nothing is sent/.test(await status()), 'status warns that the service is off');
  await p.click('#cnf_nas'); await waitIdle();
  assert(/switched off/.test(await msg()), 'NAS test refused while off');
  await p.click('.wd_switch');
  await p.click('#cnf_save'); await waitIdle();
  await p.waitForFunction(() => /Notification service ON/.test(document.querySelector('#cnf_status').textContent));
  assert(/The settings in use now/.test(await p.textContent('#cnf_sms_info')), 'SMS form now shows the settings in use');
  await p.reload();
  await p.waitForFunction(() => /Clickatell/.test(document.querySelector('#cnf_status').textContent));
  assert(await p.isChecked('input[name=cnf_mode][value=sms]') && await sw() === 'ON', 'after reload: SMS (built-in), ON');
  assert((await p.inputValue('input.cnf_sm_oarg[data-i="0"]')) === 'api_id' && (await p.inputValue('input.cnf_sm_oval[data-i="0"]')) === '123', 'the added "Other" was saved');
  assert((await p.textContent('#cnf_log')).includes('saved Telegram, 2 chats, silent'), 'log shows the changes');

  // without the dashboard's switch functions: a look-alike switch
  await p.goto(base + '/cn-dash.html');
  await p.waitForFunction(() => /Clickatell/.test(document.querySelector('#cnf_status').textContent));
  assert(await p.isVisible('label.cnf_own_sw') && await p.isChecked('#cnf_enabled'), 'look-alike switch, ON');
  await p.click('label.cnf_own_sw span');
  assert(!(await p.isChecked('#cnf_enabled')), 'it switches');
  assert(!errors.length, 'no script errors ' + errors.join(' | '));
  await b.close();
  process.exit(fails ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
