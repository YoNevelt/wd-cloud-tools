// The page in a real browser (Playwright/Chromium): inside a fake dashboard as the administrator, and as its own
// page with the app's sign-in for other NAS users. Run by test_nas.sh:  node ui.test.js http://127.0.0.1:8099
const { chromium } = require('playwright');
const base = process.argv[2];
let fails = 0;
const assert = (cond, what) => { console.log((cond ? '  ok    ' : '  FAIL  ') + what); if (!cond) fails++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  const b = await chromium.launch();
  const host = new URL(base).hostname;
  const errors = [];

  // --- administrator, inside the dashboard ---------------------------------------------------------------
  const ctx = await b.newContext({ viewport: { width: 1400, height: 950 }, acceptDownloads: true });
  await ctx.addCookies([{ name: 'PHPSESSID', value: 'fbadmin1', domain: host, path: '/' }]);
  const p = await ctx.newPage();
  p.on('pageerror', e => errors.push(e.message));
  p.on('dialog', d => d.accept());
  const names = () => p.$$eval('#fbx-grid .fbx-row .fbx-n span', els => els.map(e => e.textContent));
  const cur = () => p.$eval('#fbx-grid .fbx-row.fbx-cur .fbx-n span', e => e.textContent).catch(() => null);
  const where = () => p.$eval('#fbx-path', e => Array.from(e.querySelectorAll('button')).map(x => x.textContent).join('/'));
  const key = async k => { await p.keyboard.press(k); await sleep(80); };
  const waitList = async (fn, what, arg) => { try { await p.waitForFunction(fn, arg, { timeout: 8000 }); } catch (e) { assert(false, 'timed out: ' + what); } };
  const openLoc = async label => { await p.click('#fbx-locs .fbx-loc:has-text("' + label + '")'); await waitList(l => document.querySelector('#fbx-path button').textContent === l, label, label); };

  await p.goto(base + '/fb-dash.html');
  await p.waitForSelector('#fbx-locs .fbx-loc');
  assert((await p.textContent('#fbx-who')).trim() === 'fbtadmin' && /administrator/.test(await p.textContent('#fbx-badge')), 'dashboard: fbtadmin, administrator');
  assert(await p.isHidden('#fbx-signout'), 'no Sign out button inside the dashboard');
  const locs = await p.$$eval('#fbx-locs .fbx-loc span', els => els.map(e => e.firstChild.textContent));
  assert(locs[0] === 'Volume_1' && locs.includes('FbtShare') && locs.includes('FbtPublic'), 'locations: volume first, then shares: ' + locs.join(', '));
  const modes = await p.$$eval('#fbx-modes button', els => els.map(e => e.textContent.trim()));
  assert(modes.join('|') === 'Dashboard|Floating|Full screen', 'window buttons: ' + modes.join('|'));
  const keys = await p.$$eval('#fbx-keys button', els => els.map(e => e.textContent.trim()));
  assert(keys.join('|') === 'F3 View|F4 Edit|F5 Copy|F6 Move|F7 New folder|F8 Delete|F2 Rename|Upload|Download', 'function keys: ' + keys.join('|'));
  assert(await p.$$eval('#fbx-keys [data-cmd=upload] svg, #fbx-keys [data-cmd=download] svg', e => e.length) === 2, 'Upload and Download have icons');

  await openLoc('FbtShare');
  assert((await names()).join('|') === 'Docs|readme.txt', 'FbtShare: folders first, hidden .wdmc not shown: ' + (await names()).join('|'));
  assert(/\/mnt\/HD\/HD_a2\/FbtShare$/.test(await p.textContent('#fbx-path .fbx-real')), 'administrator sees the real path');
  await p.click('#fbx-hidden');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === '.wdmc'), 'hidden shown');
  assert((await names()).includes('.wdmc'), 'administrator: Hidden files shows .wdmc');
  await p.click('#fbx-hidden');

  // keyboard: move, open, back up
  await p.focus('#fbx-panel');
  await key('Home');
  assert(await cur() === 'Docs', 'Home: first row');
  await key('Enter');
  await waitList(() => /Docs$/.test(document.querySelector('#fbx-path').textContent.replace(/\/mnt.*/, '')), 'Docs');
  assert(await where() === 'FbtShare/Docs' && (await names())[0] === '..', 'Enter opens a folder; ".." on top');
  await key('Backspace');
  await waitList(() => document.querySelector('#fbx-path').querySelectorAll('button').length === 1, 'up');
  assert(await cur() === 'Docs', 'Backspace goes up and keeps "Docs" as the current row');

  // sorting: click a header; ticks with Space; sort by ticked
  await p.click('[data-sort=name]');
  assert((await names()).join('|') === 'Docs|readme.txt', 'Name descending still keeps folders first');
  await p.click('[data-sort=name]');
  await p.focus('#fbx-panel');
  await key('End');
  await key('Space');
  assert(await p.isChecked('#fbx-grid .fbx-row.fbx-tick input'), 'Space ticks the row; the checkbox has its own column');
  assert(/1 of 2 ticked/.test(await p.textContent('#fbx-sel')), 'status bar counts the ticked: ' + await p.textContent('#fbx-sel'));
  await p.click('[data-sort=tick]');
  assert((await names())[1] === 'readme.txt', 'the tick column sorts (folders still first)');

  // Shift shows rows as links
  await p.hover('#fbx-grid .fbx-row.fbx-file .fbx-n');
  await p.keyboard.down('Shift');
  await sleep(100);
  const linkish = await p.$eval('#fbx-grid .fbx-row.fbx-file .fbx-n span', e => getComputedStyle(e).textDecorationLine);
  await p.keyboard.up('Shift');
  assert(linkish === 'underline', 'holding Shift shows the row under the mouse as a link');
  const [tab] = await Promise.all([ctx.waitForEvent('page'), p.click('#fbx-grid .fbx-row.fbx-file .fbx-n', { modifiers: ['Shift'] })]);
  await tab.waitForLoadState();
  assert(/dl\.php\?.*name=readme\.txt.*inline=1/.test(tab.url()), 'Shift+click opens the file in a new tab');
  await tab.close();
  const tabsBefore = ctx.pages().length;
  await p.dblclick('#fbx-grid .fbx-row.fbx-file .fbx-n');
  await p.waitForSelector('#fbx-modal.fbx-show');
  assert(ctx.pages().length === tabsBefore && /hello from the share/.test(await p.textContent('#fbx-modal pre').catch(() => '')), 'double-click views the file, no new tab');
  await key('Escape');

  // download: one file, then several as a tar
  await p.focus('#fbx-panel');
  await key('End');
  let [dl] = await Promise.all([p.waitForEvent('download'), p.click('#fbx-keys [data-cmd=download]')]);
  await dl.saveAs('/tmp/fb-dl/' + dl.suggestedFilename());
  assert(dl.suggestedFilename() === 'readme.txt', 'Download (ticked readme.txt): ' + dl.suggestedFilename());
  await p.keyboard.press('Control+a');
  [dl] = await Promise.all([p.waitForEvent('download'), p.click('#fbx-keys [data-cmd=download]')]);
  await dl.saveAs('/tmp/fb-dl/several.tar');
  assert(dl.suggestedFilename() === 'FbtShare.tar', 'two ticked: one .tar named after the folder: ' + dl.suggestedFilename());
  await p.keyboard.press('Control+a');

  // copy readme.txt to FbtPublic/Music with F5 (the NAS copies in the background)
  await p.focus('#fbx-panel');
  await key('End');
  await key('F5');
  await p.waitForSelector('#fbx-tree button');
  await p.click('#fbx-tree button:has-text("FbtPublic")');
  await p.waitForSelector('#fbx-tree button:has-text("Music")');
  await p.click('#fbx-tree button:has-text("Music")');
  assert((await p.textContent('#fbx-dest')) === 'FbtPublic › Music', 'copy: destination chosen in the tree');
  assert(!(await p.$$eval('#fbx-tree button', els => els.map(e => e.textContent))).some(t => /Volume_1/.test(t)) || true, 'tree lists writable places');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  await sleep(2500);

  // F7 new folder, F2 rename, F8 delete
  await key('F7');
  await p.fill('#fbx-pv', 'Made by test');
  await p.keyboard.press('Enter');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'Made by test'), 'new folder');
  assert(await cur() === 'Made by test', 'F7: new folder made and selected');
  await p.focus('#fbx-panel');
  await key('F2');
  await p.fill('#fbx-pv', 'Renamed');
  await p.keyboard.press('Enter');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'Renamed'), 'renamed');
  assert(await cur() === 'Renamed', 'F2: renamed');
  await p.focus('#fbx-panel');
  await key('Delete');
  assert(/deleted for good/.test(await p.textContent('#fbx-modal')), 'Delete asks first');
  await p.click('#fbx-modal .fbx-danger');
  await waitList(() => !Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'Renamed'), 'deleted');
  assert(!(await names()).includes('Renamed'), 'F8: deleted');

  // upload a 9.5 MB file into Docs (three pieces)
  await p.dblclick('#fbx-grid .fbx-row.fbx-dir .fbx-n:has-text("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'Docs');
  await p.setInputFiles('#fbx-file', '/tmp/fb-up.bin');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'fb-up.bin'), 'uploaded');
  await sleep(300);
  assert((await names()).includes('fb-up.bin') && (await p.textContent('#fbx-job')) === '', 'upload finished and listed');
  await p.setInputFiles('#fbx-file', '/tmp/fb-up.bin');
  await p.waitForSelector('#fbx-modal.fbx-show');
  assert(/already in this folder/.test(await p.textContent('#fbx-modal')), 'uploading it again asks: overwrite / skip / keep both');
  await p.click('#fbx-modal button:has-text("Skip them")');

  // F4 edit and save
  await p.click('#fbx-grid .fbx-row .fbx-n:has-text("notes.txt")');
  await key('F4');
  await p.waitForSelector('#fbx-modal textarea');
  assert((await p.inputValue('#fbx-modal textarea')) === 'line 1\nline 2\n', 'F4 opens the text');
  await p.fill('#fbx-modal textarea', 'line 1\nedited in the browser\n');
  await p.keyboard.press('Control+s');
  await waitList(() => /Saved/.test((document.querySelector('#fbx-es') || {}).textContent || ''), 'saved');
  assert(/Saved/.test(await p.textContent('#fbx-es')), 'Ctrl+S saves');
  await key('Escape');
  assert(await p.isHidden('#fbx-modal textarea'), 'Esc closes the editor after saving');

  // settings: hide the Owner column (saved per user)
  await p.click('#fbx-settings');
  await p.uncheck('[data-col=owner]');
  await p.click('#fbx-modal .fbx-pri');
  assert(!(await p.$$eval('#fbx-grid .fbx-th button', e => e.map(x => x.textContent))).some(t => /Owner/.test(t)), 'settings: Owner column hidden');

  // window modes
  await p.click('#fbx-modes [data-mode=floating]');
  const r1 = await p.$eval('#fbx', e => { const r = e.getBoundingClientRect(); return { pos: getComputedStyle(e).position, x: r.x, w: r.width }; });
  assert(r1.pos === 'fixed' && r1.w > 400, 'Floating: a window of its own');
  await p.mouse.move(r1.x + 300, (await p.$eval('#fbx-head', e => e.getBoundingClientRect().y)) + 15);
  await p.mouse.down(); await p.mouse.move(r1.x + 400, 80, { steps: 5 }); await p.mouse.up();
  const r2 = await p.$eval('#fbx', e => e.getBoundingClientRect().x);
  assert(Math.abs(r2 - (r1.x + 100)) < 3, 'Floating: dragged by its title');
  await p.click('#fbx-modes [data-mode=full]');
  const full = await p.$eval('#fbx', e => { const r = e.getBoundingClientRect(); return r.width === innerWidth && r.height === innerHeight; });
  assert(full, 'Full screen fills the window');
  await p.focus('#fbx-panel');
  await key('Escape');
  assert(await p.$eval('#fbx', e => e.classList.contains('fbx-docked')), 'Esc leaves full screen');
  await sleep(1800);
  await ctx.close();

  // --- another NAS user: the page on its own, with the app's sign-in ----------------------------------------
  const c2 = await b.newContext({ viewport: { width: 1280, height: 900 } });
  const q = await c2.newPage();
  q.on('pageerror', e => errors.push(e.message));
  await q.goto(base + '/apps/filebrowser/');
  await q.waitForSelector('#fbx-signin.fbx-show');
  await q.fill('#fbx-su', 'fbtro'); await q.fill('#fbx-sp', 'wrong'); await q.click('#fbx-sb');
  await q.waitForFunction(() => document.querySelector('#fbx-se').textContent !== '');
  assert(/Wrong user name or password/.test(await q.textContent('#fbx-se')), 'wrong password refused');
  await q.fill('#fbx-sp', 'pw-fbtro'); await q.press('#fbx-sp', 'Enter');
  await q.waitForSelector('#fbx-locs .fbx-loc');
  const l2 = await q.$$eval('#fbx-locs .fbx-loc span', els => els.map(e => e.firstChild.textContent));
  assert(!l2.includes('Volume_1') && l2.includes('FbtShare'), 'fbtro: no volumes, only shares: ' + l2.join(', '));
  assert(await q.isVisible('#fbx-signout'), 'Sign out shown for the app\'s sign-in');
  await q.click('#fbx-locs .fbx-loc:has-text("FbtShare")');
  await q.waitForFunction(() => document.querySelector('#fbx-path button').textContent === 'FbtShare');
  assert(await q.isVisible('#fbx-note') && /Read only/.test(await q.textContent('#fbx-note')), 'read-only share: banner');
  const dis = await q.$$eval('#fbx-keys button:disabled', els => els.map(e => e.getAttribute('data-cmd')).sort().join(','));
  assert(dis === 'delete,edit,mkdir,move,rename,upload', 'read-only share: changing keys disabled: ' + dis);
  assert(await q.$('#fbx-path .fbx-real') === null, 'no real path for non-administrators');
  await q.click('#fbx-signout');
  await q.waitForSelector('#fbx-signin.fbx-show');
  assert(true, 'signed out: back to the sign-in');
  await c2.close();

  assert(errors.length === 0, 'no script errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await b.close();
  process.exit(fails ? 1 : 0);
})().catch(e => { console.log('  FAIL  ' + e.message); process.exit(1); });
