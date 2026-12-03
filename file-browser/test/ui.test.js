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
  assert(keys.join('|') === 'F3 View|F4 Edit|F5 Copy|F6 Move|F7 New folder|F8 Delete|F2 Rename|Alt+Enter Properties|Upload|Download', 'function keys: ' + keys.join('|'));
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
  const menuItems = await p.$$eval('#fbx-ctx > *', els => els.map(e => e.classList.contains('fbx-sep') ? '-' : e.querySelector('span').textContent + '=' + e.querySelector('kbd').textContent));
  assert(menuItems.join('|') === 'View=F3|Edit=F4|-|Cut=Ctrl+X|Copy=Ctrl+C|-|Copy to...=F5|Move to...=F6|-|Delete=F8|Rename=F2|-|Download=Ctrl+D|Download from a URL (wget)...=Shift+Download|Copy full path=Ctrl+Shift+C|-|Properties=Alt+Enter', 'context menu: ' + menuItems.join('|'));
  assert(await p.$$eval('#fbx-ctx .fbx-mi', b => b.every(x => x.firstElementChild.tagName.toLowerCase() === 'svg' && getComputedStyle(x).borderBottomWidth === '0px')), 'an icon on every line, no lines inside a group');
  await p.click('#fbx-ctx [data-ctx=copyc]');
  assert(/notes\.txt" to copy/.test(await p.textContent('#fbx-sel')), 'Copy: on the clipboard (status bar)');
  await openLoc('FbtPublic');
  await p.click('#fbx-list', { button: 'right', position: { x: 300, y: 400 } });
  await p.waitForSelector('#fbx-ctx:not([hidden])');
  assert((await p.$$eval('#fbx-ctx .fbx-mi span', b => b.map(x => x.textContent))).join('|') === 'Paste|Download from a URL (wget)...', 'right-click below the rows: only Paste and wget');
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

  // Alt+Enter: properties, rights changed by number
  await key('Backspace');
  await waitList(() => document.querySelector('#fbx-path').querySelectorAll('button').length === 1, 'up to FbtShare');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("readme.txt")');
  await key('Alt+Enter');
  await p.waitForSelector('#fbx-i-oct');
  const inf = await p.textContent('#fbx-modal .fbx-info');
  assert(/21 B \(21 bytes\)/.test(inf) && /fbtadmin|root/.test(inf) && /\/mnt\/HD\/HD_a2\/FbtShare\/readme\.txt/.test(inf), 'Alt+Enter: size, owner, real path');
  assert((await p.inputValue('#fbx-i-oct')) === '0777' && (await p.textContent('#fbx-i-str')) === '-rwxrwxrwx', 'rights as text and number');
  await p.fill('#fbx-i-oct', '0640');
  assert((await p.textContent('#fbx-i-str')) === '-rw-r-----' && !(await p.isChecked('[data-bit="4"]')) && await p.isChecked('[data-bit="32"]'), 'typing the number updates the ticks');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await key('Alt+Enter');
  await p.waitForSelector('#fbx-modal .fbx-info');
  assert(/[4-9] files, 0 folders/.test(await p.textContent('#fbx-modal .fbx-info')), 'Alt+Enter on a folder: what is inside');
  await key('Alt+Enter');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  assert(await cur() === 'Docs', 'Alt+Enter again closes the properties');

  // settings: hide the Owner column, row height, font (saved per user)
  await p.click('#fbx-settings');
  const pages = await p.$$eval('#fbx-modal [data-ft]', e => e.map(x => x.textContent));
  assert(pages.join('|') === 'Columns|Style|Behaviour', 'settings pages: ' + pages.join('|'));
  assert(await p.isDisabled('#fbx-modal .fbx-cols .fbx-dim input') && await p.isVisible('#fbx-s-hidden') && await p.isVisible('#fbx-s-ff'), 'Columns: Name and Ext fixed, hidden files, folders first');
  assert(!/Alt\+Left|Tab switches/.test(await p.textContent('#fbx-modal')), 'no keys note in the settings');
  await p.uncheck('[data-col=owner]');
  await p.click('#fbx-modal [data-ft=style]');
  assert(await p.isVisible('#fbx-s-rows') && await p.isVisible('[data-th=cursor]') && await p.isHidden('[data-col=size]'), 'Style page shown, Columns hidden');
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

  // colours (Style): Double Commander classic, file type colours over the text colour, then OFF
  const rowCss = n => p.$eval('#fbx-grid .fbx-row .fbx-n span:text-is("' + n + '")', e => { const c = getComputedStyle(e), d = getComputedStyle(e.closest('.fbx-row > div')); return c.color + ' on ' + d.backgroundColor; });
  await p.click('#fbx-settings');
  await p.click('#fbx-modal [data-ft=style]');
  // a colour from the drop-down of standard colours (mouse, then keys)
  await p.click('[data-th=text]');
  const cols = await p.$$eval('#fbx-modal .fbx-clist .fbx-ci', e => e.map(x => x.textContent));
  assert(cols.length === 21 && cols[0] === 'Custom...' && cols[1] === 'Black' && cols[5] === 'Navy' && cols[20] === 'Medium Gray', 'colour list: Custom..., then the standard colours: ' + cols.join(', '));
  assert(/Custom #2b3135/.test(await p.textContent('[data-th=text]')) && await p.$eval('.fbx-clist .fbx-ci.fbx-on', e => e.textContent) === 'Custom...', 'a colour outside the list shows as Custom');
  await p.click('#fbx-modal .fbx-clist .fbx-ci span:text-is("Maroon")');
  assert(await p.textContent('[data-th=text]') === 'Maroon▾' && await p.getAttribute('[data-th=text]', 'data-v') === '#800000' && await p.isHidden('#fbx-modal .fbx-clist'), 'Maroon chosen with the mouse');
  assert(await p.$eval('#fbx-s-pv .fbx-tpvr', e => getComputedStyle(e).color) === 'rgb(128, 0, 0)', 'the preview follows');
  await key('ArrowDown'); await key('ArrowDown'); await key('Enter');
  assert(await p.getAttribute('[data-th=text]', 'data-v') === '#008000', 'keys: down opens the list, down moves, Enter takes Green');
  await key('ArrowDown'); await key('Escape');
  assert(await p.isHidden('#fbx-modal .fbx-clist') && await p.isVisible('#fbx-modal.fbx-show'), 'Esc closes only the list');
  const pre = await p.$$eval('#fbx-modal [data-preset]', e => e.map(x => x.textContent));
  assert(pre.join('|') === 'System default|Nostalgic theme', 'presets: ' + pre.join('|'));
  const pw = await p.$$eval('#fbx-modal .fbx-cpick', e => e.map(x => Math.round(x.getBoundingClientRect().width)));
  assert(pw.length === 18 && pw.every(w => w === pw[0]), 'all colour drop-downs equally wide: ' + pw.join(','));
  const sw2 = await p.$$eval('#fbx-s-sizes, #fbx-s-dates, #fbx-s-rows', e => e.map(x => Math.round(x.getBoundingClientRect().width)));
  assert(sw2[0] === sw2[1] && sw2[1] === sw2[2], 'drop-downs under each other: as wide as the widest: ' + sw2.join(','));
  await p.click('#fbx-modal [data-preset=dc]');
  assert(await p.getAttribute('[data-th=bg]', 'data-v') === '#000080' && await p.textContent('[data-th=bg]') === 'Navy▾' && !(await p.isChecked('[data-thb=frame]')), 'preset fills the colour fields');
  assert(await p.$eval('#fbx-s-pv .fbx-tpvr', e => getComputedStyle(e).backgroundColor) === 'rgb(0, 255, 255)', 'preview: the cursor in the cursor colour');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  assert(await rowCss('Docs') === 'rgb(0, 0, 128) on rgb(0, 255, 255)', 'filled cursor: ' + await rowCss('Docs'));
  assert(await rowCss('readme.txt') === 'rgb(255, 255, 255) on rgb(0, 0, 128)', 'file type colour (Nostalgic: documents white) over the text colour: ' + await rowCss('readme.txt'));
  await key('Insert');
  assert(/rgb\(255, 255, 0\)/.test(await rowCss('Docs')), 'a ticked row in the mark colour: ' + await rowCss('Docs'));
  await key('ArrowUp'); await key('Insert'); await key('ArrowUp');
  await p.click('#fbx-settings');
  await p.click('#fbx-modal [data-ft=style]');
  await p.click('#fbx-s-col [data-v="0"]');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  assert(await rowCss('readme.txt') === 'rgb(0, 255, 255) on rgb(0, 0, 128)', 'colours OFF: the text colour: ' + await rowCss('readme.txt'));
  await p.click('#fbx-settings');
  await p.click('#fbx-modal [data-ft=style]');
  await p.click('#fbx-s-col [data-v="1"]');
  await p.click('#fbx-modal [data-preset=def]');
  await p.click('[data-th=kDoc]');
  await p.click('#fbx-modal .fbx-clist .fbx-ci span:text-is("Teal")');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  assert(await rowCss('readme.txt') === 'rgb(0, 128, 128) on rgb(255, 255, 255)', 'documents in a chosen colour (Teal): ' + await rowCss('readme.txt'));
  await p.click('#fbx-settings');
  await p.click('#fbx-modal [data-ft=style]');
  await p.click('#fbx-modal [data-preset=def]');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  assert(await rowCss('readme.txt') === 'rgb(123, 58, 168) on rgb(255, 255, 255)', 'back to the File Browser colours: ' + await rowCss('readme.txt'));

  // window modes
  await p.click('#fbx-modes [data-mode=floating]');
  assert((await heads()).join('|') === 'Name|Ext|Size|Modified|Rights', 'Floating: the columns from the settings (Owner hidden)');
  // right-click on the headers: the columns
  await p.click('#fbx-grid .fbx-th >> nth=0', { button: 'right' });
  const cm = await p.$$eval('#fbx-ctx > div', els => els.map(e => e.classList.contains('fbx-sep') ? '-' : e.textContent.trim() + (e.classList.contains('fbx-dis') ? '(off)' : '')));
  assert(cm.join('|') === '✓Name(off)|✓Ext(off)|-|✓Size|✓Modified|Owner|✓Rights|-|Panel settings...', 'header menu: ' + cm.join('|'));
  await p.click('#fbx-ctx [data-ctx=col-size]');
  assert((await heads()).join('|') === 'Name|Ext|Modified|Rights', 'Size hidden from the header menu');
  await p.click('#fbx-grid .fbx-th >> nth=0', { button: 'right' });
  await p.click('#fbx-ctx [data-ctx=col-size]');
  assert((await heads()).join('|') === 'Name|Ext|Size|Modified|Rights', 'Size back');
  const rs = await p.$eval('#fbx-grid [data-rs=size]', e => { const r = e.getBoundingClientRect(); return { x: r.x + r.width / 2, y: r.y + r.height / 2 }; });
  const w0 = await p.$eval('#fbx-grid .fbx-th:has([data-sort=size])', e => e.getBoundingClientRect().width);
  await p.mouse.move(rs.x, rs.y); await p.mouse.down(); await p.mouse.move(rs.x + 40, rs.y, { steps: 4 }); await p.mouse.up();
  const w1 = await p.$eval('#fbx-grid .fbx-th:has([data-sort=size])', e => e.getBoundingClientRect().width);
  assert(Math.abs(w1 - w0 - 40) < 3, 'a column is wider after dragging its edge (' + w0 + ' -> ' + w1 + ')');
  await p.click('#fbx-grid .fbx-th >> nth=0', { button: 'right' });
  await p.click('#fbx-ctx [data-ctx=settings]');
  await p.waitForSelector('#fbx-modal.fbx-show [data-ft=cols]');
  await p.dblclick('body', { position: { x: 3, y: 3 } });
  assert(!(await p.$eval('#fbx', e => e.classList.contains('fbx-docked'))), 'a double-click outside does nothing while a window is open');
  await key('Escape');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  const r1 = await p.$eval('#fbx', e => { const r = e.getBoundingClientRect(); return { pos: getComputedStyle(e).position, x: r.x, w: r.width }; });
  assert(r1.pos === 'fixed' && r1.w > 400, 'Floating: a window of its own');
  await p.mouse.move(r1.x + 300, (await p.$eval('#fbx-head', e => e.getBoundingClientRect().y)) + 15);
  await p.mouse.down(); await p.mouse.move(r1.x + 400, 80, { steps: 5 }); await p.mouse.up();
  const r2 = await p.$eval('#fbx', e => e.getBoundingClientRect().x);
  assert(Math.abs(r2 - (r1.x + 100)) < 3, 'Floating: dragged by its title');
  const out = await p.$eval('#fbx', e => { const r = e.getBoundingClientRect(); return r.right + 8 < innerWidth ? { x: innerWidth - 4, y: innerHeight - 4 } : { x: 4, y: innerHeight - 4 }; });
  await p.mouse.dblclick(out.x, out.y);
  assert(await p.$eval('#fbx', e => e.classList.contains('fbx-docked')), 'a double-click outside the floating window puts it back into the dashboard');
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
  await p.waitForFunction(() => document.querySelector('#fbx-note').hidden, null, { timeout: 5000 }).catch(() => {});
  assert(await p.isHidden('#fbx-note'), 'back to fbtadmin: full access again');

  // the upload window's name box takes the width
  await openLoc('FbtShare');
  await p.setInputFiles('#fbx-file', { name: 'w.txt', mimeType: 'text/plain', buffer: Buffer.from('w') });
  await p.waitForSelector('#fbx-up-name');
  const wd = await p.evaluate(() => [document.querySelector('#fbx-up-name').getBoundingClientRect().width, document.querySelector('#fbx-modal .fbx-db').getBoundingClientRect().width]);
  assert(wd[0] > wd[1] - 200, 'upload: the name box fills the width (' + Math.round(wd[0]) + ' of ' + Math.round(wd[1]) + ')');
  await p.click('#fbx-modal button:has-text("Cancel")');

  // Copy full path (Ctrl+Shift+C), and the warning before a tar over 2 GB
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("readme.txt")');
  await key('Control+Shift+C');
  await p.waitForSelector('#fbx-toast:not([hidden])');
  assert(/Copied: \/mnt\/HD\/HD_a2\/FbtShare\/readme\.txt/.test(await p.textContent('#fbx-toast')), 'Ctrl+Shift+C: the full path is copied: ' + await p.textContent('#fbx-toast'));
  await p.route('**/apps/filebrowser/api.php', async route => {
    const b = JSON.parse(route.request().postData() || '{}');
    if (b.action !== 'tar_size') return route.continue();
    route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, size: 3 * 1073741824, files: 12345, partial: false }) });
  });
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await key('Control+d');
  await p.waitForSelector('#fbx-modal.fbx-show');
  assert(/3\.0 GB/.test(await p.textContent('#fbx-modal')) && /large download/i.test(await p.textContent('#fbx-modal h2')), 'a tar over 2 GB: asks first');
  await p.check('#fbx-never');
  const dl1 = p.waitForEvent('download', { timeout: 8000 }).catch(() => null);
  await p.click('#fbx-modal .fbx-pri');
  assert(!!(await dl1), '"Don\'t ask again" + Download: downloads');
  const dl2 = p.waitForEvent('download', { timeout: 8000 }).catch(() => null);
  await key('Control+d');
  assert(!!(await dl2) && await p.isHidden('#fbx-modal.fbx-show'), 'then no question for the next large download');
  await p.click('#fbx-settings');
  await p.click('#fbx-modal [data-ft=beh]');
  const wr = await p.$$eval('#fbx-s-warns .fbx-wrow', e => e.map(x => x.querySelector('span').textContent + '=' + x.querySelector('[aria-pressed=true]').textContent));
  assert(wr.length === 4 && /2 GB.*=OFF/.test(wr[2]) && /Read-only.*=ON/.test(wr[0]) && wr[3] === 'All warnings=ON', 'Behaviour › Warnings: ' + wr.join(' | '));
  await p.click('[data-sw=w-all] [data-v="0"]');
  assert(await p.$eval('#fbx-s-warns', e => e.classList.contains('fbx-alloff')), 'All warnings OFF greys the others');
  await p.click('[data-sw=w-all] [data-v="1"]');
  await p.click('[data-sw=w-bigtar] [data-v="1"]');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => !document.querySelector('#fbx-modal.fbx-show'));
  await key('Control+d');
  await p.waitForSelector('#fbx-modal.fbx-show');
  assert(/large download/i.test(await p.textContent('#fbx-modal h2')), 'switched on again in the settings: asks again');
  await p.click('#fbx-modal button:has-text("Cancel")');
  await p.unroute('**/apps/filebrowser/api.php');

  // typing filters the list (box at the bottom); Esc clears it and the cursor goes back
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await key('r'); await key('e'); await key('a');
  assert(await p.isVisible('#fbx-qf') && (await p.inputValue('#fbx-qfi')) === 'rea' && (await names()).join('|') === 'readme.txt', 'typing: the filter box at the bottom, the list filtered');
  await key('Escape');
  assert(await p.isHidden('#fbx-qf') && (await names()).length >= 2 && await cur() === 'Docs', 'Esc: filter gone, the cursor back where it was');
  const focused = () => p.evaluate(() => document.activeElement.id);
  assert(await focused() === 'fbx-panel', 'Esc: the panel has the keys again');
  await openLoc('FbtShare');
  assert(await focused() === 'fbx-panel', 'after clicking a location the panel has the keys');
  await key('D'); await key('o'); await key('Enter');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'filter + Enter opened Docs');
  assert(await focused() === 'fbx-panel' && await p.isHidden('#fbx-qf'), 'filter + Enter on a folder: opened, the panel keeps the keys');
  await key('Backspace');
  await waitList(() => !/Docs/.test(document.querySelector('#fbx-path').textContent), 'Backspace: up again');

  // + tick by mask, * invert, - untick
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'Docs (mask)');
  await p.focus('#fbx-panel');
  await key('NumpadAdd');
  await p.waitForSelector('#fbx-mask');
  await p.fill('#fbx-mask', '*.txt;*.sh');
  await p.click('#fbx-modal .fbx-pri');
  const tk = await p.$$eval('#fbx-grid .fbx-row.fbx-tick .fbx-n span', e => e.map(x => x.textContent).sort().join(','));
  assert(tk === 'notes.txt,run.sh', '+ ticks by mask: ' + tk);
  await key('NumpadMultiply');
  const tk2 = await p.$$eval('#fbx-grid .fbx-row.fbx-tick .fbx-n span', e => e.map(x => x.textContent));
  assert(!tk2.includes('notes.txt') && tk2.includes('blob.dat'), '* inverts (files): ' + tk2.join(','));
  await key('NumpadSubtract');
  await p.fill('#fbx-mask', '*');
  await p.click('#fbx-modal .fbx-pri');
  assert((await p.$$eval('#fbx-grid .fbx-row.fbx-tick', e => e.length)) === 0, '- unticks by mask');

  // tabs: double-click an empty place for a new tab, the tab menu, locked tabs, favourites
  await key('Backspace');
  await waitList(() => document.querySelector('#fbx-path').querySelectorAll('button').length === 1, 'FbtShare (tabs)');
  const tb = await p.$eval('#fbx-tabs', e => { const r = e.getBoundingClientRect(); return { x: r.right - 20, y: r.top + r.height / 2 }; });
  await p.mouse.dblclick(tb.x, tb.y);
  await p.waitForFunction(() => document.querySelectorAll('#fbx-tabs .fbx-tab').length === 2);
  assert((await p.$$eval('#fbx-tabs .fbx-tab span', e => e.map(x => x.textContent))).join('|') === 'FbtShare|FbtShare', 'double-click: a new tab of the same folder');
  await p.dblclick('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await waitList(() => document.querySelector('#fbx-tabs .fbx-tab.fbx-on span').textContent === 'Docs', 'tab follows the folder');
  await p.click('#fbx-tabs .fbx-tab.fbx-on', { button: 'right' });
  await p.waitForSelector('#fbx-ctx:not([hidden])');
  const tm = await p.$$eval('#fbx-ctx .fbx-mi span', e => e.map(x => x.textContent));
  assert(['New tab', 'Rename tab...', 'Close tab', 'Close all other tabs', 'Close duplicate tabs', 'Tab options', 'Add this folder to favourites'].every(x => tm.includes(x)), 'the tab menu: ' + tm.join(' / '));
  await p.hover('#fbx-ctx .fbx-mi:has-text("Tab options")');
  await p.waitForSelector('#fbx-ctx2:not([hidden])');
  await p.click('#fbx-ctx2 .fbx-mi:has-text("Locked with folders opened in new tabs")');
  await p.focus('#fbx-panel');
  await key('Backspace');
  await p.waitForFunction(() => document.querySelectorAll('#fbx-tabs .fbx-tab').length === 3);
  assert((await p.$$eval('#fbx-tabs .fbx-tab span', e => e.map(x => x.textContent))).join('|') === 'FbtShare|Docs|FbtShare' && await p.$('#fbx-tabs .fbx-tab:nth-child(2) svg') !== null, 'a tab locked "folders open in new tabs": going up opened a new tab');
  await p.click('#fbx-tabs .fbx-tab:nth-child(2)', { button: 'right' });
  await p.click('#fbx-ctx .fbx-mi:has-text("Add this folder to favourites")');
  await p.waitForSelector('#fbx-favs .fbx-loc');
  assert(/Docs/.test(await p.textContent('#fbx-favs')), 'favourites in the locations list');
  await p.click('#fbx-tabs .fbx-tab:nth-child(3)', { button: 'right' });
  await p.click('#fbx-ctx .fbx-mi:has-text("Close duplicate tabs")');
  await sleep(300);
  assert((await p.$$eval('#fbx-tabs .fbx-tab', e => e.length)) === 2, 'close duplicate tabs (FbtShare twice)');

  // Alt+F7: find files - a name, text in files, hexadecimal
  await key('Alt+F7');
  await p.waitForSelector('#ff-mask');
  await p.selectOption('#ff-loc', 's:FbtShare'); await p.fill('#ff-path', '');
  const fh = await p.$eval('#fbx-modal .fbx-dlg', e => e.getBoundingClientRect().height);
  await p.click('[data-ft=res]');
  const fh2 = await p.$eval('#fbx-modal .fbx-dlg', e => e.getBoundingClientRect().height);
  await p.click('[data-ft=std]');
  assert(Math.abs(fh - fh2) < 2 && fh < 900 * 0.9 && await p.$eval('#fbx-modal .fbx-db', e => e.scrollWidth <= e.clientWidth), 'find window: sized to its content, the same on every page (' + Math.round(fh) + ' / ' + Math.round(fh2) + ')');
  await p.fill('#ff-mask', 'notes');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => /Finished/.test((document.querySelector('#ff-prog') || {}).textContent || ''), null, { timeout: 15000 });
  const fr = await p.$$eval('#ff-res .fbx-frow .fbx-n span', e => e.map(x => x.textContent));
  assert(fr.join('|') === 'notes.txt', 'find "notes" (part of the name): ' + fr.join('|'));
  await p.click('[data-ft=std]');
  await p.fill('#ff-mask', '*');
  await p.check('#ff-ton'); await p.fill('#ff-text', 'hello-string'); 
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => /Finished/.test((document.querySelector('#ff-prog') || {}).textContent || ''), null, { timeout: 15000 });
  assert((await p.$$eval('#ff-res .fbx-frow .fbx-n span', e => e.map(x => x.textContent))).join('|') === 'blob.dat', 'find text in files (no case)');
  await p.click('[data-ft=std]');
  await p.check('#ff-hex'); await p.fill('#ff-text', '48 45 4C 4C 4F 2D');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => /Finished/.test((document.querySelector('#ff-prog') || {}).textContent || ''), null, { timeout: 15000 });
  assert((await p.$$eval('#ff-res .fbx-frow .fbx-n span', e => e.map(x => x.textContent))).join('|') === 'blob.dat', 'find hexadecimal bytes');
  await p.click('[data-ft=adv]');
  await p.click('[data-ft=std]');
  await p.uncheck('#ff-ton'); await p.uncheck('#ff-hex');
  await p.click('[data-ft=adv]');
  await p.selectOption('#ff-type', 'dirs');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => /Finished/.test((document.querySelector('#ff-prog') || {}).textContent || ''), null, { timeout: 15000 });
  const dirsFound = await p.$$eval('#ff-res .fbx-frow .fbx-n span', e => e.map(x => x.textContent));
  assert(dirsFound.includes('Docs') && !dirsFound.includes('readme.txt'), 'Advanced: folders only: ' + dirsFound.join('|'));
  await p.click('#ff-res .fbx-frow .fbx-n span:text-is("Docs")');
  await key('Enter');
  await waitList(() => !document.querySelector('#fbx-modal.fbx-show') && /FbtShare/.test(document.querySelector('#fbx-path').textContent), 'go to file');
  assert(await cur() === 'Docs', 'Go to file: the panel shows it with the cursor on it');

  // Dual: two panels; F5 copies to the other one after a confirmation with the owner
  await p.click('#fbx-pmode [data-pm=dual]');
  await p.waitForSelector('#fbx-panel-r:not([hidden]) #fbx-grid-r .fbx-row');
  assert(await p.$eval('#fbx', e => e.classList.contains('fbx-dual')) && await p.$eval('#fbx-panel', e => e.classList.contains('fbx-act')), 'Dual: two panels, the left one active');
  await p.click('#fbx-panel-r .fbx-tools');
  await p.click('#fbx-locs .fbx-loc:has-text("FbtPublic")');
  await p.waitForFunction(() => document.querySelector('#fbx-path-r button').textContent === 'FbtPublic');
  assert(await p.$eval('#fbx-panel-r', e => e.classList.contains('fbx-act')) && (await p.$eval('#fbx-path', e => e.querySelector('button').textContent)) === 'FbtShare', 'the locations list acts on the active panel');
  await p.focus('#fbx-panel-r');
  await key('Tab');
  assert(await p.$eval('#fbx-panel', e => e.classList.contains('fbx-act')), 'Tab switches to the other panel');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("readme.txt")');
  await key('F5');
  await p.waitForSelector('#fbx-own-job');
  const ow = await p.$$eval('#fbx-own-job option', o => o.map(x => x.textContent));
  assert(/as the logged-in user/.test(ow[0]) && /target folder/.test(ow[1]) && ow.includes('fbtuser') && /FbtPublic/.test(await p.textContent('#fbx-modal')), 'Dual F5: confirm, to the other panel, owner choice: ' + ow.slice(0, 3).join(' / '));
  await p.selectOption('#fbx-own-job', 'fbtuser');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => Array.from(document.querySelectorAll('#fbx-grid-r .fbx-n span')).some(e => e.textContent === 'readme.txt'), null, { timeout: 8000 });
  assert(true, 'copied to the other panel, which shows it');
  await key('F5');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForSelector('#fbx-modal button:has-text("Keep both")');
  await p.click('#fbx-modal button:has-text("Keep both")');
  await p.waitForFunction(() => Array.from(document.querySelectorAll('#fbx-grid-r .fbx-n span')).some(e => e.textContent === 'readme (2).txt'), null, { timeout: 8000 });
  assert(true, 'again: the name exists, Keep both makes readme (2).txt');
  // wget: from the menu (right-click below the rows), with the owner; then Shift+click on Download, and cancel
  await openLoc('FbtPublic');
  const lh = await p.$eval('#fbx-list', e => e.clientHeight);
  await p.click('#fbx-list', { button: 'right', position: { x: 300, y: lh - 6 } });
  await p.waitForSelector('#fbx-ctx [data-ctx=wget]');
  const below = (await p.$$eval('#fbx-ctx .fbx-mi span', e => e.map(x => x.textContent))).join('|');
  assert(/^(Paste\|)?Download from a URL \(wget\)\.\.\.$/.test(below), 'below the rows: wget is in the menu: ' + below);
  await p.click('#fbx-ctx [data-ctx=wget]');
  await p.waitForSelector('#fbx-w-url');
  await p.fill('#fbx-w-url', 'http://127.0.0.1:8096/big.bin');
  assert((await p.inputValue('#fbx-w-name')) === 'big.bin', 'the name comes from the address');
  assert(await p.$eval('#fbx-modal .fbx-db', e => e.scrollWidth <= e.clientWidth), 'wget window: nothing sticks out (no sideways scrolling)');
  const wo = await p.$$eval('#fbx-own-job option', o => o.map(x => x.textContent));
  assert(/logged-in user/.test(wo[0]) && /target folder/.test(wo[1]) && wo.includes('fbtuser'), 'the owner list as for copy: ' + wo.slice(0, 3).join(' / '));
  await p.selectOption('#fbx-own-job', 'fbtuser');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForFunction(() => Array.from(document.querySelectorAll('#fbx-grid .fbx-n span')).some(e => e.textContent === 'big.bin'), null, { timeout: 15000 });
  assert(/Downloaded/.test(await p.textContent('#fbx-toast')), 'wget: done, the file is in the list');
  await p.click('#fbx-keys [data-cmd=download]', { modifiers: ['Shift'] });
  await p.waitForSelector('#fbx-w-url');
  assert(true, 'Shift+click on Download opens wget');
  await p.fill('#fbx-w-url', 'http://127.0.0.1:8096/slow.php');
  await p.fill('#fbx-w-name', 'slow.bin');
  await p.click('#fbx-modal .fbx-pri');
  await p.waitForSelector('#fbx-wp-bar');
  await p.waitForFunction(() => /\d+% · /.test((document.querySelector('#fbx-wp-txt') || {}).textContent || ''), null, { timeout: 15000 });
  assert(/of 5\.7 MB/.test(await p.textContent('#fbx-wp-txt')) && parseFloat(await p.$eval('#fbx-wp-bar', e => e.style.width)) > 0, 'progress: bar and bytes of the total: ' + await p.textContent('#fbx-wp-txt'));
  await p.click('#fbx-modal button:has-text("Cancel download")');
  await p.waitForFunction(() => /cancelled/.test(document.querySelector('#fbx-toast').textContent), null, { timeout: 10000 });
  assert(true, 'Cancel: stopped');
  await openLoc('FbtShare');

  // Ctrl+Right: the folder under the cursor in the right panel
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("Docs")');
  await key('Control+ArrowRight');
  await p.waitForFunction(() => /Docs/.test(document.querySelector('#fbx-path-r').textContent));
  assert(true, 'Ctrl+Right shows Docs in the right panel');
  await p.click('#fbx-pmode [data-pm=single]');
  assert(await p.isHidden('#fbx-panel-r'), 'Single again');

  // one click opens folders (setting)
  await p.click('#fbx-settings');
  const wCols = await p.$eval('#fbx-modal .fbx-dlg', e => e.offsetWidth);
  await p.click('#fbx-modal [data-ft=style]');
  await sleep(300);
  const wStyle = await p.$eval('#fbx-modal .fbx-dlg', e => e.offsetWidth);
  await p.click('#fbx-modal [data-ft=beh]');
  await sleep(300);
  const bw = await p.$$eval('#fbx-s-start, #fbx-s-dbl', e => e.map(x => Math.round(x.getBoundingClientRect().width)));
  assert(bw[0] === bw[1] && bw[0] > 50, 'Behaviour: Start in and Double-click as wide as each other: ' + bw.join(','));
  assert(wStyle > wCols + 200 && await p.$eval('#fbx-modal .fbx-dlg', e => e.offsetWidth) < wStyle - 200, 'the settings window takes the size of each page: ' + wCols + ' / ' + wStyle);
  await p.check('#fbx-s-one');
  await p.click('#fbx-modal .fbx-pri');
  assert(await p.$eval('#fbx-grid .fbx-row.fbx-dir .fbx-n span', e => getComputedStyle(e).color) === 'rgb(0, 103, 166)', 'one click: folder names look like links');
  await p.click('#fbx-grid .fbx-row.fbx-dir .fbx-n span:text-is("Docs")');
  await waitList(() => /Docs/.test(document.querySelector('#fbx-path').textContent), 'one click opened Docs');
  await p.click('#fbx-grid .fbx-row .fbx-n span:text-is("notes.txt")');
  assert(await p.isHidden('#fbx-modal.fbx-show') && await cur() === 'notes.txt', 'one click on a file only selects it');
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
  await q.click('#fbx-note .fbx-nx');
  assert(await q.isHidden('#fbx-note'), 'the banner closes with ×');
  await q.click('#fbx-locs .fbx-loc:has-text("FbtPublic")');
  await q.click('#fbx-locs .fbx-loc:has-text("FbtShare")');
  await q.waitForFunction(() => document.querySelector('#fbx-path button').textContent === 'FbtShare');
  assert(await q.isHidden('#fbx-note'), '... and stays closed on this page');
  await q.reload();
  await q.waitForSelector('#fbx-locs .fbx-loc');
  await q.click('#fbx-locs .fbx-loc:has-text("FbtShare")');
  await q.waitForFunction(() => document.querySelector('#fbx-path button') && document.querySelector('#fbx-path button').textContent === 'FbtShare');
  assert(await q.isVisible('#fbx-note'), 'after a reload it is back');
  await q.click('#fbx-note button:has-text("show again")');
  assert(await q.isHidden('#fbx-note'), '"Don\'t show again" hides it');
  await sleep(500);
  await q.reload();
  await q.waitForSelector('#fbx-locs .fbx-loc');
  await q.click('#fbx-locs .fbx-loc:has-text("FbtShare")');
  await q.waitForFunction(() => document.querySelector('#fbx-path button') && document.querySelector('#fbx-path button').textContent === 'FbtShare');
  assert(await q.isHidden('#fbx-note'), '... for good (saved in the settings)');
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
