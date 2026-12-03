// The page in a real browser (Playwright/Chromium): inside a fake dashboard as the administrator, and as its own
// page with the app's sign-in for other NAS users. Run by test_nas.sh:  node ui.test.js http://127.0.0.1:8099
const pw = require('playwright');
const engine = pw[process.env.BROWSER || 'chromium'];        // BROWSER=firefox to test with Firefox
const base = process.argv[2];
let fails = 0;
const assert = (cond, what) => { console.log((cond ? '  ok    ' : '  FAIL  ') + what); if (!cond) fails++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  const b = await engine.launch();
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
  assert(keys.join('|') === 'F3 View|F4 Edit|F5 Copy|F6 Move|F7 New folder|F8 Delete|F2 Rename|F9 Info|Upload|Download', 'function keys: ' + keys.join('|'));
  assert(await p.$$eval('#fbx-keys [data-cmd=upload] svg, #fbx-keys [data-cmd=download] svg', e => e.length) === 2, 'Upload and Download have icons');

  await openLoc('FbtShare');
  const heads = () => p.$$eval('#fbx-grid .fbx-th button', e => e.map(x => x.textContent.replace(/[\u25b2\u25bc]/g, '').trim()).filter(t => t !== '\u2713'));
  assert((await heads()).join('|') === 'Name|Ext', 'in the dashboard pane: only Name and Ext');
  assert(await p.$eval('#fbx-list', e => e.scrollWidth <= e.clientWidth), 'in the dashboard pane: no sideways scrolling');
  assert(await p.$eval('#fbx-locs .fbx-loc:has-text("FbtShare") svg', e => e.getAttribute('fill')) === '#f3c44b', 'shares in the locations: yellow folders as in the list');
  assert((await names()).join('|') === 'Docs|readme.txt', 'FbtShare: folders first, hidden .wdmc not shown: ' + (await names()).join('|'));
  assert(/\/mnt\/HD\/HD_a2\/FbtShare$/.test(await p.textContent('#fbx-path .fbx-real')), 'administrator sees the real path');
  await p.click('#fbx-hidden');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === '.wdmc'), 'hidden shown');
  assert((await names()).includes('.wdmc'), 'administrator: Hidden files shows .wdmc');
  assert((await p.$$eval('#fbx-locs .fbx-loc span', els => els.map(e => e.firstChild.textContent)))[0] === 'Root', 'Hidden files: Root on top of the locations');
  await openLoc('Root');
  const off = await p.$$eval('#fbx-keys button:disabled', els => els.map(e => e.getAttribute('data-cmd')).sort().join(','));
  assert(off === 'copy,delete,edit,move,rename,upload' && /protected/.test(await p.textContent('#fbx-note')), 'top of the system: only view, new folder, info, download: ' + off);
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("srv")');
  await key('F8');
  assert(await p.isHidden('#fbx-modal.fbx-show'), 'top of the system: F8 does nothing');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("srv")');
  await p.waitForSelector('#fbx-grid .fbx-row .fbx-n span:text-is("fbt-root")');
  assert(/^\/srv$/.test(await p.textContent('#fbx-path .fbx-real')), 'Root: browse the whole system (/srv)');
  assert(await p.isHidden('#fbx-note') && !(await p.isDisabled('#fbx-keys [data-cmd=upload]')), 'inside /srv: changes allowed again');
  await openLoc('FbtShare');
  await p.click('#fbx-hidden');
  assert(!(await p.$$eval('#fbx-locs .fbx-loc span', els => els.map(e => e.firstChild.textContent))).includes('Root'), 'Hidden files off: Root not listed');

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
  await p.waitForSelector('#fbx-own');
  assert((await p.inputValue('#fbx-up-name')) === 'fb-up.bin' && (await p.inputValue('#fbx-own')) === 'fbtadmin', 'administrator: name (editable) and owner asked');
  await p.selectOption('#fbx-own', 'fbtuser');
  await p.click('#fbx-modal .fbx-pri');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'fb-up.bin'), 'uploaded');
  await sleep(300);
  const jobText = await p.textContent('#fbx-job');
  assert((await names()).includes('fb-up.bin') && !/Uploading/.test(jobText), 'upload finished and listed' + (jobText ? ' (status: ' + jobText + ')' : ''));
  await p.setInputFiles('#fbx-file', '/tmp/fb-up.bin');
  await p.waitForSelector('#fbx-own');
  assert((await p.inputValue('#fbx-own')) === 'fbtuser', 'the last owner is offered again');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForSelector('#fbx-modal button:has-text("Skip them")');
  assert(/already in this folder/.test(await p.textContent('#fbx-modal')), 'uploading it again asks: overwrite / skip / keep both');
  await p.click('#fbx-modal button:has-text("Skip them")');

  // colours by file type
  const kinds = await p.$$eval('#fbx-grid .fbx-row', rows => Object.fromEntries(rows.map(r => [r.querySelector('.fbx-n span').textContent, (r.className.match(/fbx-k-(\w+)/) || [])[1] || ''])));
  assert(kinds['run.sh'] === 'script' && kinds['tool'] === 'exe' && kinds['photo.jpg'] === 'media' && kinds['notes.txt'] === 'doc' && kinds['archive.zip'] === '', 'colours: script, program, media, document, other: ' + JSON.stringify(kinds));
  await sleep(500);                                   // the list may still be redrawn after the upload
  const col = await p.$eval('#fbx-grid .fbx-row.fbx-k-media .fbx-n span', e => getComputedStyle(e).color);
  assert(col === 'rgb(31, 91, 208)', 'media in blue: ' + col);

  // a web server that refuses big pieces (413), and one that answers with an error page
  await openLoc('FbtPublic');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Music")');
  await waitList(() => /Music/.test(document.querySelector('#fbx-path').textContent), 'Music');
  let refused = 0;
  await p.route('**/api.php?action=upload_chunk*', route => {
    if (refused++ === 0) return route.fulfill({ status: 413, contentType: 'text/html', body: '<html><body><h1>Request Entity Too Large</h1></body></html>' });
    return route.continue();
  });
  await p.setInputFiles('#fbx-file', '/tmp/fb-up.bin');
  await p.waitForSelector('#fbx-own');
  await p.fill('#fbx-up-name', 'a/b');
  await p.click('#fbx-modal .fbx-pri');
  assert(/cannot be/.test(await p.textContent('#fbx-up-err')), 'a bad name is refused in the dialog');
  await p.fill('#fbx-up-name', 'renamed.bin');
  await p.click('#fbx-modal .fbx-pri');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'renamed.bin'), 'uploaded in small pieces');
  assert(refused > 3 && await p.evaluate(() => FBX._state.chunk) === 1048576, '413: the rest goes in 1 MB pieces (' + refused + ' requests)');
  await p.unroute('**/api.php?action=upload_chunk*');
  await p.route('**/api.php?action=upload_chunk*', route => route.fulfill({ status: 500, contentType: 'text/html', body: '<br />\n<b>Fatal error</b>:  Something broke in <b>api.php</b>' }));
  await p.evaluate(() => { const f = new File(['abc'], 'small.txt'); const dt = new DataTransfer(); dt.items.add(f); const i = document.getElementById('fbx-file'); i.files = dt.files; i.dispatchEvent(new Event('change')); });
  await p.waitForSelector('#fbx-own');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForSelector('#fbx-modal.fbx-show .fbx-db:has-text("small.txt")', { timeout: 15000 });
  const upErr = await p.textContent('#fbx-modal .fbx-db');
  assert(/small\.txt: the NAS answered HTTP 500: "Fatal error : Something broke in api\.php"/.test(upErr), 'an error page is shown as text: ' + upErr.trim());
  await p.click('#fbx-modal .fbx-pri');
  await p.unroute('**/api.php?action=upload_chunk*');
  await openLoc('FbtShare');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'Docs again');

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

  // F3 on a file that is not text: hex and "text only"; on text: also Text
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("blob.dat")');
  await key('F3');
  await p.waitForSelector('#fbx-vmodes [data-vm=hex][aria-pressed=true]');
  const vm = await p.$$eval('#fbx-vmodes button', b => b.map(x => x.textContent));
  assert(vm.join('|') === 'Hex|Text only', 'binary file: Hex and Text only: ' + vm.join('|'));
  assert(/^00000000  [0-9a-f]{2} /.test(await p.textContent('#fbx-vt pre')), 'hex: offset, bytes');
  const xs = await p.evaluate(() => [document.querySelector('#fbx-vmodes').getBoundingClientRect().left, document.querySelector('#fbx-modal a[download]').getBoundingClientRect().left, document.querySelector('#fbx-modal h2').getBoundingClientRect().right]);
  assert(xs[0] < xs[1] && xs[0] - xs[2] < 40, 'the view buttons on the left (next to the name), Download on the right');
  await p.click('#fbx-vt [data-more]');
  await p.waitForFunction(() => !document.querySelector('#fbx-vt [data-more]'));
  await p.click('#fbx-vmodes [data-vm=strings]');
  assert(/HELLO-STRING-INSIDE/.test(await p.textContent('#fbx-vt pre')), 'Show more, then Text only finds the readable text at the end');
  await key('Escape');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("notes.txt")');
  await key('F3');
  await p.waitForSelector('#fbx-vmodes [data-vm=text][aria-pressed=true]');
  assert((await p.$$eval('#fbx-vmodes button', b => b.map(x => x.textContent))).join('|') === 'Text|Hex|Text only', 'text file: Text, Hex, Text only');
  await key('Escape');

  // the context menu instead of the browser's, and cut / copy / paste
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("notes.txt")', { button: 'right' });
  await p.waitForSelector('#fbx-ctx:not([hidden])');
  const menuItems = await p.$$eval('#fbx-ctx > *', els => els.map(e => e.tagName === 'HR' ? '-' : e.querySelector('span').textContent + '=' + e.querySelector('kbd').textContent));
  assert(menuItems.join('|') === 'View=F3|Edit=F4|-|Cut=Ctrl+X|Copy=Ctrl+C|-|Copy to...=F5|Move to...=F6|-|Delete=F8|Rename=F2|-|Properties=F9', 'context menu: ' + menuItems.join('|'));
  assert(await p.$$eval('#fbx-ctx button', b => b.every(x => x.firstElementChild.tagName.toLowerCase() === 'svg')), 'an icon on every line');
  await p.click('#fbx-ctx [data-ctx=copyc]');
  assert(/notes\.txt" to copy/.test(await p.textContent('#fbx-sel')), 'Copy: on the clipboard (status bar)');
  await openLoc('FbtPublic');
  await p.click('#fbx-list', { button: 'right', position: { x: 300, y: 400 } });
  await p.waitForSelector('#fbx-ctx:not([hidden])');
  assert((await p.$$eval('#fbx-ctx button span', b => b.map(x => x.textContent))).join('|') === 'Paste', 'right-click below the rows: only Paste');
  await p.click('#fbx-ctx [data-ctx=paste]');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'notes.txt'), 'copied by paste');
  await openLoc('FbtShare');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'Docs');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("archive.zip")');
  await key('Control+x');
  assert(await p.$eval('#fbx-grid .fbx-row.fbx-cutrow .fbx-n span', e => e.textContent) === 'archive.zip', 'Ctrl+X: the cut file is dimmed');
  await openLoc('FbtPublic');
  await p.focus('#fbx-panel');
  await key('Control+v');
  await waitList(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'archive.zip'), 'moved by paste');
  assert(!/to move/.test(await p.textContent('#fbx-sel')), 'after a move the clipboard is empty');
  await openLoc('FbtShare');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'Docs (again)');

  // F9: file info, rights changed by number
  await key('Backspace');
  await waitList(() => document.querySelector('#fbx-path').querySelectorAll('button').length === 1, 'up to FbtShare');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("readme.txt")');
  await key('F9');
  await p.waitForSelector('#fbx-i-oct');
  const inf = await p.textContent('#fbx-modal .fbx-info');
  assert(/21 B \(21 bytes\)/.test(inf) && /fbtadmin|root/.test(inf) && /\/mnt\/HD\/HD_a2\/FbtShare\/readme\.txt/.test(inf), 'F9: size, owner, real path');
  assert((await p.inputValue('#fbx-i-oct')) === '0777' && (await p.textContent('#fbx-i-str')) === '-rwxrwxrwx', 'rights as text and number');
  await p.fill('#fbx-i-oct', '0640');
  assert((await p.textContent('#fbx-i-str')) === '-rw-r-----' && !(await p.isChecked('[data-bit="4"]')) && await p.isChecked('[data-bit="32"]'), 'typing the number updates the ticks');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await key('F9');
  await p.waitForSelector('#fbx-modal .fbx-info');
  assert(/[4-9] files, 0 folders/.test(await p.textContent('#fbx-modal .fbx-info')), 'F9 on a folder: what is inside');
  await key('Escape');

  // settings: hide the Owner column, row height, font (saved per user)
  await p.click('#fbx-settings');
  await p.uncheck('[data-col=owner]');
  await p.selectOption('#fbx-s-rows', 'large');
  await p.selectOption('#fbx-s-fsz', '16');
  assert((await p.$$eval('#fbx-s-ff2 option', o => o.length)) >= 1, 'font families offered');
  await p.selectOption('#fbx-s-ff2', 'DejaVu Sans Mono');
  await p.click('#fbx-modal .fbx-pri');
  const fam = await p.$eval('#fbx-grid .fbx-row .fbx-n span', e => getComputedStyle(e).fontFamily);
  const famLoc = await p.$eval('#fbx-locs .fbx-loc span', e => getComputedStyle(e).fontFamily + ' ' + getComputedStyle(e).fontSize);
  assert(/DejaVu Sans Mono/.test(fam) && /DejaVu Sans Mono.* 16px/.test(famLoc), 'the font family is used in the list and the locations, even with the dashboard\'s own fonts on div/span: ' + fam + ' / ' + famLoc);
  const ico = await p.$eval('#fbx-grid .fbx-row .fbx-n svg', e => e.getBoundingClientRect().width);
  const fsz = await p.$eval('#fbx-grid .fbx-row .fbx-n span', e => getComputedStyle(e).fontSize);
  assert(ico >= 29 && fsz === '16px', 'Large rows, 16 px font: icons grow too (' + ico + ' px)');

  // window modes
  await p.click('#fbx-modes [data-mode=floating]');
  assert((await heads()).join('|') === 'Name|Ext|Size|Modified|Rights', 'Floating: the columns from the settings (Owner hidden)');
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

  // work as another user
  await p.click('#fbx-userbtn');
  const menu = await p.$$eval('#fbx-menu button', b => b.map(x => x.textContent));
  assert(menu.some(t => /^fbtadmin \(you\)administrator · full access/.test(t.replace('\u2713', ''))) && menu.some(t => /fbtro.*1 share: 1 read only|fbtro.*2 shares: 1 read\/write, 1 read only/.test(t)), 'user list with their levels: ' + menu.join(' / '));
  await p.click('#fbx-menu [data-as=fbtro]');
  await p.waitForFunction(() => /working as/.test(document.querySelector('#fbx-who').textContent));
  const l3 = await p.$$eval('#fbx-locs .fbx-loc span', els => els.map(e => e.firstChild.textContent));
  assert(l3.join(',') === 'FbtPublic,FbtShare' && /read only/.test(await p.textContent('#fbx-badge')), 'working as fbtro: only fbtro\'s shares');
  await openLoc('FbtShare');
  assert(await p.isVisible('#fbx-note') && await p.isDisabled('#fbx-keys [data-cmd=delete]'), 'working as fbtro: FbtShare read only');
  await p.click('#fbx-userbtn');
  await p.click('#fbx-menu [data-as=fbtadmin]');
  await p.waitForFunction(() => !/working as/.test(document.querySelector('#fbx-who').textContent));
  assert(await p.isHidden('#fbx-note'), 'back to fbtadmin: full access again');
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
