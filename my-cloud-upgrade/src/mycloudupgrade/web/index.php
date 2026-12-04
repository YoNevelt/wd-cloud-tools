<?php
// My Cloud Upgrade - settings page. The dashboard loads this as an HTML fragment into its app pane
// ("Configure" button) and then calls page_load(). Only dashboard administrators get the controls.
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$mcu_user = '';
$mcu_denied = mcu_check_admin($mcu_user);
$mcu_np = htmlspecialchars(mcu_nas_prog() . '/', ENT_QUOTES, 'UTF-8');
?>
<style type="text/css">
/* the dashboard styles every fieldset as a 350x35 px box (style.css) - undo that for ours */
#mcu fieldset.mcu_box { width: auto; height: auto; min-width: 0; box-sizing: border-box; color: inherit;
    border: 2px solid #c8c8c8; border-radius: 3px; margin: 0 0 22px 0; padding: 10px 18px 16px 18px; }
#mcu fieldset.mcu_box legend { color: #777; font-size: 15px; padding: 0 6px; }
/* every row is a fixed-layout table, so label, middle and button columns line up across rows */
#mcu .mcu_row { display: table; table-layout: fixed; width: 100%; margin-top: 12px; }
#mcu .mcu_row > div { display: table-cell; vertical-align: top; }
#mcu .mcu_label { width: 140px; color: #85939c; padding-top: 6px; }
#mcu .mcu_side { width: 160px; padding-left: 12px; }
#mcu .mcu_side button { display: block; width: 100%; margin: 0 0 10px 0; }
#mcu .mcu_row.mcu_head { margin-top: 4px; }
#mcu .mcu_row.mcu_head > div { vertical-align: middle; }
#mcu .mcu_row.mcu_head > .mcu_label { padding-top: 0; white-space: nowrap; } /* keeps the switch on one line */
#mcu .mcu_info { color: #4b5a68; font-size: 15px; line-height: 20px; }
#mcu .mcu_info.mcu_off { color: #c62828; }
#mcu textarea.mcu_text { width: 100%; box-sizing: border-box; height: 140px; font-family: monospace; font-size: 12px;
    background: #f2f2f2; border: 1px solid #ccc; padding: 6px; resize: vertical; }
#mcu textarea.mcu_text:disabled { color: #999; }
#mcu button:disabled { opacity: 0.45; cursor: default; }
#mcu .mcu_status { color: #666; margin-top: 6px; line-height: 18px; }
#mcu .mcu_ok { color: #2a8a2a; }
#mcu .mcu_warn { color: #c07000; }
#mcu .mcu_err { color: #c62828; }
#mcu .mcu_prefix { font-family: monospace; color: #555; }
#mcu .mcu_prefixline { font-family: monospace; color: #555; padding: 6px 0 4px 0; }
#mcu input.mcu_path { width: 100%; box-sizing: border-box; font-family: monospace; }
#mcu select { height: 26px; min-width: 180px; }
#mcu label.mcu_radio { margin-right: 18px; cursor: pointer; }
#mcu .mcu_msg { min-height: 20px; margin: 4px 0 12px 0; font-weight: bold; }
#mcu .mcu_inline button { margin-left: 8px; }
#mcu .mcu_toolbar { margin-top: 12px; }
#mcu .mcu_toolbar button { margin-right: 10px; }
#mcu .mcu_tablebox { max-height: 260px; overflow-y: auto; border: 1px solid #ddd; margin: 10px 0 4px 0; }
#mcu table.mcu_list { width: 100%; border-collapse: collapse; }
#mcu table.mcu_list th { position: sticky; top: 0; z-index: 1; background: #eee; text-align: left; padding: 5px 8px; cursor: pointer;
    user-select: none; white-space: nowrap; border-bottom: 1px solid #ddd; }
#mcu table.mcu_list th:hover { background: #e2e2e2; }
#mcu table.mcu_list th.mcu_nosort { cursor: default; }
#mcu table.mcu_list td { padding: 4px 8px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
#mcu table.mcu_list td.mcu_mono { font-family: monospace; }
#mcu table.mcu_list th.mcu_pickcol, #mcu table.mcu_list td.mcu_pick { width: 22px; text-align: center; }
#mcu table.mcu_sel tbody tr { cursor: pointer; }
#mcu table.mcu_sel tbody tr:focus { outline: 1px dotted #1aa3e8; outline-offset: -1px; }
#mcu table.mcu_sel tbody tr.mcu_selrow td { background: #e3f2fd; }
#mcu table.mcu_list td button { height: 26px; padding: 0 10px; }
#mcu .mcu_progress { height: 8px; background: #e6e6e6; margin-top: 8px; display: none; }
#mcu .mcu_progress div { height: 8px; width: 0; background: #1aa3e8; }
#mcu pre.mcu_log { max-height: 240px; overflow: auto; background: #f6f6f6; border: 1px solid #ddd; padding: 8px;
    font-size: 12px; white-space: pre-wrap; margin: 8px 0 0 0; }
#mcu .mcu_hint { color: #888; font-size: 12px; }
#mcu .mcu_buttons button { margin-right: 10px; }
</style>

<div id="mcu">
<div class="h1_content header_2"><?php echo MCU_NAME; ?> <span class="mcu_hint">version <?php echo MCU_VERSION; ?></span></div>
<div class="field_top">Keeps your SSH keys, login settings and own commands after a reboot. Everything is stored in
    <span class="mcu_prefix"><?php echo $mcu_np; ?>custom/</span>, which survives reboots, and put back into place at every boot.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($mcu_denied !== ''): ?>
<div class="field_top mcu_err"><?php echo htmlspecialchars($mcu_denied, ENT_QUOTES, 'UTF-8'); ?></div>
<script type="text/javascript">function page_load() {}</script>
<?php else: ?>

<!-- SSH ------------------------------------------------------------------------------------>
<fieldset class="mcu_box field_top">
    <legend>SSH authentication keys</legend>
    <div class="mcu_row mcu_head">
        <div class="mcu_label"><input id="mcu_keys_on" class="onoffswitch" type="checkbox" value="true"></div>
        <div class="mcu_info" id="mcu_ssh_info">&nbsp;</div>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">SSH key file</div>
        <div>
            <textarea id="mcu_keys" class="mcu_text" spellcheck="false" placeholder="ssh-ed25519 AAAA... you@your-pc"></textarea>
            <div class="mcu_status" id="mcu_keys_status">&nbsp;</div>
        </div>
        <div class="mcu_side">
            <button type="button" id="mcu_keys_upload">Upload...</button>
            <button type="button" id="mcu_keys_download">Download keyfile</button>
            <input type="file" id="mcu_keys_file" style="display:none;">
        </div>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">Login method</div>
        <div>
            <label class="mcu_radio"><input type="radio" name="mcu_login" value="key"> Key only</label>
            <label class="mcu_radio"><input type="radio" name="mcu_login" value="key+password"> Key + password</label>
            <span class="mcu_inline"><button type="button" id="mcu_login_apply">Apply</button></span>
            <div class="mcu_status" id="mcu_login_status">&nbsp;</div>
            <div class="mcu_hint">Apply saves the key file and sets the login method.</div>
        </div>
    </div>
</fieldset>

<!-- Profile -------------------------------------------------------------------------------->
<fieldset class="mcu_box">
    <legend>Custom profile settings</legend>
    <div class="mcu_row mcu_head">
        <div class="mcu_label"><input id="mcu_profile_on" class="onoffswitch" type="checkbox" value="true"></div>
        <div class="mcu_info">Root's login settings (.profile): commands run at every SSH login, e.g. aliases or EDITOR.</div>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">Profile file</div>
        <div>
            <textarea id="mcu_profile" class="mcu_text" spellcheck="false" placeholder="export EDITOR=nano"></textarea>
            <div class="mcu_status" id="mcu_profile_status">&nbsp;</div>
        </div>
        <div class="mcu_side">
            <button type="button" id="mcu_profile_save">Save</button>
            <button type="button" id="mcu_profile_upload">Upload...</button>
            <button type="button" id="mcu_profile_download">Download profile</button>
            <input type="file" id="mcu_profile_file" style="display:none;">
        </div>
    </div>
</fieldset>

<!-- Commands ------------------------------------------------------------------------------->
<fieldset class="mcu_box">
    <legend>Commands and apps</legend>
    <div class="mcu_row mcu_head">
        <div class="mcu_label"><input id="mcu_link_on" class="onoffswitch" type="checkbox" value="true"></div>
        <div class="mcu_info">Programs, scripts and app folders in the source folder become commands you can run by name.</div>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">Source folder</div>
        <div>
            <div class="mcu_prefixline"><?php echo $mcu_np; ?></div>
            <input type="text" id="mcu_source" class="mcu_path" maxlength="200">
            <div class="mcu_status" id="mcu_test_result">&nbsp;</div>
        </div>
        <div class="mcu_side">
            <button type="button" id="mcu_test">Test</button>
            <button type="button" id="mcu_create" style="display:none;">Create folder</button>
            <button type="button" id="mcu_upload" style="display:none;">Upload files...</button>
            <input type="file" id="mcu_upload_file" multiple style="display:none;">
        </div>
    </div>
    <div class="mcu_progress" id="mcu_progress"><div></div></div>
    <div class="mcu_status" id="mcu_upload_status"></div>
    <div class="mcu_row">
        <div class="mcu_label">Target folder</div>
        <div>
            <select id="mcu_target"></select>
            <span class="mcu_inline"><button type="button" id="mcu_refresh_list" style="display:none;">Refresh content</button></span>
            <div class="mcu_status" id="mcu_target_hint">&nbsp;</div>
        </div>
    </div>
    <div class="mcu_tablebox" id="mcu_listbox" style="display:none;">
        <table class="mcu_list mcu_sel" id="mcu_listing">
            <thead><tr><th class="mcu_pickcol" data-key="_sel" title="Sort by selection">&#10003;</th><th data-key="name">Name</th>
                <th data-key="type">Type</th><th data-key="command">Command</th><th data-key="state">In target folder</th>
                <th data-key="note">Note</th><th class="mcu_nosort">Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <div id="mcu_listtools" style="display:none;">
        <div class="mcu_hint">Click a column header to sort, click a row or press Space to select it.
            A folder counts as an app when it holds a program of the same name, directly or in its bin/ folder.
            <label style="margin-left:12px;"><input type="checkbox" id="mcu_remove_archive"> delete archives after installing</label>
        </div>
        <div class="mcu_toolbar"><button type="button" id="mcu_listing_delete" disabled>Delete selected</button></div>
    </div>
</fieldset>

<!-- Scripts -------------------------------------------------------------------------------->
<fieldset class="mcu_box">
    <legend>Scripts run after the restore</legend>
    <div class="mcu_status">Shell scripts (<span class="mcu_prefix">*.sh</span>) in
        <span class="mcu_prefix"><?php echo $mcu_np; ?>custom/persist.d/</span> run at every boot after the restore,
        in alphabetical order. Other files there are kept but not run.</div>
    <div class="mcu_toolbar">
        <button type="button" id="mcu_scripts_refresh">Refresh content</button>
        <button type="button" id="mcu_scripts_upload">Upload...</button>
        <input type="file" id="mcu_scripts_file" multiple style="display:none;">
    </div>
    <div class="mcu_progress" id="mcu_sprogress"><div></div></div>
    <div class="mcu_status" id="mcu_supload_status"></div>
    <div class="mcu_tablebox" id="mcu_scriptbox" style="display:none;">
        <table class="mcu_list mcu_sel" id="mcu_scripts">
            <thead><tr><th class="mcu_pickcol" data-key="_sel" title="Sort by selection">&#10003;</th><th data-key="name">Name</th>
                <th data-key="runs">Runs</th><th data-key="size">Size</th><th data-key="modified">Modified</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <div class="mcu_status" id="mcu_noscripts" style="display:none;">No scripts yet.</div>
    <div class="mcu_toolbar" id="mcu_scripttools" style="display:none;"><button type="button" id="mcu_scripts_delete" disabled>Delete selected</button></div>
</fieldset>

<div class="mcu_msg mcu_err" id="mcu_oldapp" style="display:none;">The old version of this app (package "bootrestore",
    up to 3.x) is still installed. Uninstall it under Apps, otherwise both restore your settings at every boot.
    Your settings were taken over and are kept.</div>
<div class="mcu_msg" id="mcu_msg">&nbsp;</div>
<div class="mcu_buttons">
    <button type="button" id="mcu_save">Save settings</button>
    <button type="button" id="mcu_run">Run restore now</button>
    <span class="mcu_hint">"Save settings" stores the three switches, the source and the target folder.</span>
</div>

<fieldset class="mcu_box" style="margin-top:22px;">
    <legend>Log</legend>
    <button type="button" id="mcu_refresh">Refresh</button>
    <pre class="mcu_log" id="mcu_log"></pre>
</fieldset>

<script type="text/javascript">
var MCU = {
    api: '/apps/mycloudupgrade/api.php',
    dl: '/apps/mycloudupgrade/download.php',
    chunk: 2 * 1024 * 1024,
    status: null,
    loadedKeys: '',
    sort: {},
    sel: { mcu_listing: {}, mcu_scripts: {} },
    lastTouch: 0,

    // Working in this app keeps the dashboard login alive, as working in the dashboard does: the dashboard's idle
    // timer is restarted (at most every 15 s; not while the dashboard holds it, e.g. during a firmware update),
    // and after a minute without a request to the NAS a short one refreshes the login there too - the dashboard
    // checks that every 4 minutes and logs out when it has expired.
    lastAsk: 0,
    touch: function () {
        var now = new Date().getTime();
        if (now - MCU.lastTouch < 15000) return;
        MCU.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    },
    activity: function () {
        MCU.touch();
        if (new Date().getTime() - MCU.lastAsk >= 60000) MCU.call('keepalive', {}, function () {});
    },

    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        MCU.lastAsk = new Date().getTime();
        MCU.touch();
        $.ajax({
            url: MCU.api, type: 'POST', cache: false, dataType: 'json',
            contentType: 'application/json', data: JSON.stringify(data),
            headers: { 'X-MyCloudUpgrade': '1' },
            success: function (r) { done(r || { ok: false, error: 'Empty reply.' }); },
            error: function (x) { done(MCU.fail(x)); }
        });
    },

    fail: function (x) {
        var r = null;
        try { r = JSON.parse(x.responseText); } catch (e) {}
        return r || { ok: false, error: 'The NAS did not answer (' + x.status + ').' };
    },

    msg: function (text, cls) {
        $('#mcu_msg').text(text || ' ').attr('class', 'mcu_msg ' + (cls || ''));
    },

    report: function (r, after) {
        if (r.ok) { MCU.msg(r.message || 'Done.', 'mcu_ok'); } else { MCU.msg(r.error, 'mcu_err'); }
        if (after) after(r);
    },

    source: function () { return $.trim($('#mcu_source').val()).replace(/^\/+|\/+$/g, ''); },

    // the stored file (or else the one in use), sent by the NAS as a real download
    download: function (what) {
        var st = MCU.status && MCU.status[what === 'keys' ? 'keys' : 'profile'];
        if (!st || st.from === 'none') { MCU.msg('There is nothing to download yet.', 'mcu_err'); return; }
        var a = document.createElement('a');
        a.href = MCU.dl + '?what=' + what + '&t=' + new Date().getTime();
        document.body.appendChild(a);
        a.click();
        $(a).remove();
        var edited = what === 'keys' ? $('#mcu_keys').val() !== MCU.loadedKeys : $('#mcu_profile').val() !== st.text;
        MCU.msg(edited ? 'Downloading the saved file - your unsaved changes are not in it.' : 'Downloading.', edited ? 'mcu_warn' : '');
    },

    readText: function (input, done) {
        var f = input.files && input.files[0];
        input.value = '';
        if (!f) return;
        if (f.size > 65536) { MCU.msg(f.name + ' is too large for a text file.', 'mcu_err'); return; }
        var rd = new FileReader();
        rd.onload = function () { done(String(rd.result), f.name); };
        rd.onerror = function () { MCU.msg('Could not read ' + f.name + '.', 'mcu_err'); };
        rd.readAsText(f);
    },

    // --- public keys from any file: OpenSSH (.pub, authorized_keys), PuTTY .ppk, RFC 4716 -----
    keyTypes: /^(ssh-ed25519|ssh-rsa|ssh-dss|ecdsa-sha2-nistp(256|384|521)|sk-ssh-ed25519@openssh\.com|sk-ecdsa-sha2-nistp256@openssh\.com)$/,

    blobType: function (b64) {
        try {
            var s = atob(b64), n = ((s.charCodeAt(0) << 24) | (s.charCodeAt(1) << 16) | (s.charCodeAt(2) << 8) | s.charCodeAt(3)) >>> 0;
            return n > 0 && n < 64 ? s.substr(4, n) : '';
        } catch (e) { return ''; }
    },

    parseKeys: function (text) {
        var keys = [], seen = {}, lines, i, m;
        text = String(text).replace(/^﻿/, '').replace(/\r\n?/g, '\n');
        lines = text.split('\n');
        var add = function (type, b64, comment, opts) {
            b64 = b64.replace(/\s+/g, '');
            if (!MCU.keyTypes.test(type) || !/^[A-Za-z0-9+\/]+=*$/.test(b64) || MCU.blobType(b64) !== type || seen[b64]) return;
            seen[b64] = true;
            keys.push((opts ? opts + ' ' : '') + type + ' ' + b64 + (comment ? ' ' + comment : ''));
        };
        // PuTTY .ppk (KeeAgent, Pageant): only the public part is read, the private part never leaves the PC
        m = text.match(/^PuTTY-User-Key-File-\d+:\s*(\S+)\s*$/m);
        if (m) {
            var c = text.match(/^Comment:\s*(.*?)\s*$/m), b = '';
            for (i = 0; i < lines.length; i++) {
                var pl = lines[i].match(/^Public-Lines:\s*(\d+)\s*$/);
                if (pl) { b = lines.slice(i + 1, i + 1 + parseInt(pl[1], 10)).join(''); break; }
            }
            add(m[1], b, c ? c[1] : '', '');
        }
        // RFC 4716 "---- BEGIN SSH2 PUBLIC KEY ----" blocks (PuTTYgen's public key export)
        var re = /---- BEGIN SSH2 PUBLIC KEY ----\n([\s\S]*?)---- END SSH2 PUBLIC KEY ----/g;
        while ((m = re.exec(text)) !== null) {
            var body = m[1].replace(/\\\n/g, ''), comment = '', b64 = '';
            $.each(body.split('\n'), function (j, l) {
                var h = l.match(/^([A-Za-z-]+):\s*(.*)$/);
                if (h) { if (/^comment$/i.test(h[1])) comment = h[2].replace(/^"(.*)"$/, '$1'); }
                else b64 += $.trim(l);
            });
            add(MCU.blobType(b64), b64, comment, '');
        }
        // OpenSSH lines, with or without options in front
        for (i = 0; i < lines.length; i++) {
            var l = $.trim(lines[i]);
            if (l === '' || l.charAt(0) === '#') continue;
            m = l.match(/^(.*?\s)?(ssh-ed25519|ssh-rsa|ssh-dss|ecdsa-sha2-nistp\d+|sk-[a-z0-9-]+@openssh\.com)\s+([A-Za-z0-9+\/]+=*)(\s+(.*))?$/);
            if (m) add(m[2], m[3], m[5] || '', $.trim(m[1] || ''));
        }
        return { keys: keys, isPrivate: /PRIVATE KEY-----/.test(text) || /^Private-Lines:/m.test(text) };
    },

    addKeysFrom: function (text, name) {
        var found = MCU.parseKeys(text);
        if (!found.keys.length) {
            MCU.msg(found.isPrivate ? name + ' is a private key without its public part - choose the .pub file instead.'
                : 'No public keys found in ' + name + '.', 'mcu_err');
            return;
        }
        var cur = $('#mcu_keys').val(), have = MCU.parseKeys(cur).keys, added = 0, blobs = {};
        $.each(have, function (i, k) { blobs[k.split(/\s+/).filter(function (p) { return /^AAAA/.test(p); })[0]] = true; });
        $.each(found.keys, function (i, k) {
            var b = k.split(/\s+/).filter(function (p) { return /^AAAA/.test(p); })[0];
            if (blobs[b]) return;
            blobs[b] = true;
            cur = $.trim(cur) ? cur.replace(/\s*$/, '\n') + k + '\n' : k + '\n';
            added++;
        });
        $('#mcu_keys').val(cur);
        MCU.msg(added ? 'Added ' + added + ' key(s) from ' + name + ' - press Apply to save them.'
            : 'The key(s) in ' + name + ' are already in the list.', added ? 'mcu_ok' : '');
    },

    // --- tables: sortable by any column, rows selectable (click, Space or the tick box) ----------
    fill: function (tableId, rows, cols, fmt, act) {
        var t = $('#' + tableId), body = t.find('tbody').empty(), s = MCU.sort[tableId], sel = MCU.sel[tableId];
        if (sel) {
            var keep = {};
            $.each(rows, function (i, r) { if (sel[r.name]) keep[r.name] = true; r._sel = sel[r.name] ? 1 : 0; });
            sel = MCU.sel[tableId] = keep;
        }
        if (s) {
            rows = rows.slice().sort(function (a, b) {
                var x = a[s.key], y = b[s.key];
                if (typeof x === 'number' && typeof y === 'number') return (x - y) * s.dir;
                return String(x === null || x === undefined ? '' : x).localeCompare(String(y === null || y === undefined ? '' : y), undefined, { numeric: true }) * s.dir;
            });
        }
        t.find('th[data-key]').each(function () {
            var k = $(this).attr('data-key'), base = $(this).text().replace(/ [▲▼]$/, '');
            $(this).text(base + (s && s.key === k ? (s.dir > 0 ? ' ▲' : ' ▼') : ''));
        });
        $.each(rows, function (i, row) {
            var tr = $('<tr>');
            if (sel) {
                tr.attr({ tabindex: 0, 'data-name': row.name }).toggleClass('mcu_selrow', !!sel[row.name]);
                tr.append($('<td class="mcu_pick">').append($('<input type="checkbox" class="mcu_pick">').prop('checked', !!sel[row.name])));
            }
            $.each(cols, function (j, k) {
                var v = fmt && fmt[k] ? fmt[k](row[k], row) : row[k];
                $('<td>').text(v === undefined || v === null ? '' : v).addClass(k === 'name' ? 'mcu_mono' : '').appendTo(tr);
            });
            if (act) tr.append($('<td>').append(act(row)));
            body.append(tr);
        });
        t.data('rows', rows).data('cols', cols).data('fmt', fmt).data('act', act);
        MCU.update_delete(tableId);
    },

    sortable: function (tableId) {
        $('#' + tableId + ' th[data-key]').off('click').on('click', function () {
            var k = $(this).attr('data-key'), s = MCU.sort[tableId];
            MCU.sort[tableId] = { key: k, dir: (s && s.key === k) ? -s.dir : 1 };
            var t = $('#' + tableId);
            MCU.fill(tableId, t.data('rows') || [], t.data('cols'), t.data('fmt'), t.data('act'));
        });
    },

    set_sel: function (tr, on) {
        var tableId = tr.closest('table').attr('id'), name = tr.attr('data-name');
        if (name === undefined || !MCU.sel[tableId]) return;
        if (on) MCU.sel[tableId][name] = true; else delete MCU.sel[tableId][name];
        tr.toggleClass('mcu_selrow', on).find('input.mcu_pick').prop('checked', on);
        MCU.update_delete(tableId);
    },

    update_delete: function (tableId) {
        var n = MCU.sel[tableId] ? Object.keys(MCU.sel[tableId]).length : 0;
        $('#' + tableId + '_delete').prop('disabled', n === 0).text(n ? 'Delete selected (' + n + ')' : 'Delete selected');
    },

    delete_selected: function (tableId, path, after) {
        var names = Object.keys(MCU.sel[tableId] || {});
        if (!names.length) return;
        if (!window.confirm('Delete ' + names.length + ' item(s) from ' + MCU.status.nas_prog + path + '?\n\n' + names.join('\n')
            + '\n\nFolders are deleted with everything in them, and their command links are removed. This cannot be undone.')) return;
        MCU.call('delete', { path: path, names: names }, function (r) {
            MCU.report(r);
            MCU.sel[tableId] = {};
            after();
        });
    },

    // --- SSH ----------------------------------------------------------------------------------
    show_ssh: function (st) {
        var on = st.ssh.running, k = st.keys;
        $('#mcu_ssh_info').toggleClass('mcu_off', !on).text(on
            ? 'You can edit the authorized_keys file here, if the SSH is enabled in the Network settings.'
            : 'SSH is disabled. Enable it in the dashboard under Settings > Network to use key login.');
        $('#mcu_keys, #mcu_keys_upload, #mcu_login_apply, input[name=mcu_login]').prop('disabled', !on);
        var s;
        if (k.from === 'saved') {
            s = k.saved + ' key(s) stored.';
            if (k.live === null) s += ' <span class="mcu_warn">Not in use yet - press Apply or "Run restore now".</span>';
            else if (k.same) s += ' <span class="mcu_ok">In use.</span>';
            else s += ' <span class="mcu_warn">The keys in use differ - Apply keeps what you see here.</span>';
        } else if (k.from === 'live') {
            s = '<span class="mcu_warn">Showing the keys currently in use (' + k.live + ') - Apply keeps them after a reboot.</span>';
        } else {
            s = 'No keys yet. Paste a public key or use Upload... (.pub, authorized_keys or PuTTY .ppk).';
        }
        $('#mcu_keys_status').html(s);
        var cur = st.ssh.running ? (st.ssh.password === 'no' ? 'key only' : 'key + password') : '';
        $('input[name=mcu_login]').prop('checked', false);
        var chosen = st.conf.ssh_login || (st.ssh.running ? (st.ssh.password === 'no' ? 'key' : 'key+password') : '');
        if (chosen) $('input[name=mcu_login][value="' + chosen + '"]').prop('checked', true);
        $('#mcu_login_status').html(!on ? '&nbsp;'
            : 'sshd now: <b>' + cur + '</b>.' + (st.conf.ssh_login
                ? ' Re-applied at every boot.'
                : ' <span class="mcu_warn">Not managed yet - press Apply to keep it after a reboot.</span>'));
    },

    // Apply = save the key file and set the login method. The order avoids a lock-out: keys first
    // when going to "key only", the login method first when going back to passwords.
    apply_ssh: function () {
        var mode = $('input[name=mcu_login]:checked').val(), st = MCU.status;
        if (!mode) { MCU.msg('Choose a login method first.', 'mcu_err'); return; }
        var text = $('#mcu_keys').val(), cur = st.ssh.password === 'no' ? 'key' : 'key+password';
        if (mode === 'key' && (cur !== 'key' || text !== MCU.loadedKeys) && !window.confirm(
            'Key only: SSH passwords will not work, only the keys in this list. Keep your current SSH session open '
            + 'and test a new login (with the key loaded in KeeAgent / Pageant) before closing it. Continue?')) return;
        var said = [];
        var save_keys = function (next) {
            MCU.call('save_keys', { text: text }, function (r) {
                if (!r.ok) { MCU.msg(said.concat(r.error).join(' '), 'mcu_err'); MCU.reload(false); return; }
                said.push(r.message);
                next();
            });
        };
        var set_mode = function (next) {
            if (st.conf.ssh_login === mode && cur === mode) { next(); return; }   // already so, and managed
            MCU.call('ssh_mode', { mode: mode }, function (r) {
                if (!r.ok) { MCU.msg(said.concat(r.error).join(' '), 'mcu_err'); MCU.reload(false); return; }
                said.push(r.message);
                next();
            });
        };
        var finish = function () { MCU.msg(said.join(' '), 'mcu_ok'); MCU.reload(true); };
        if (mode === 'key') save_keys(function () { set_mode(finish); });
        else set_mode(function () { save_keys(finish); });
    },

    // --- status / init ------------------------------------------------------------------------
    show_status: function (st, editors) {
        MCU.status = st;
        $('#mcu_oldapp').toggle(!!st.old_app);
        if (editors) {
            $('#mcu_keys').val(st.keys.text);
            $('#mcu_profile').val(st.profile.text);
            MCU.loadedKeys = st.keys.text;
        }
        MCU.show_ssh(st);
        var p = st.profile;
        $('#mcu_profile_status').html(p.from === 'saved'
            ? (p.linked ? '<span class="mcu_ok">Stored and in use.</span>' : '<span class="mcu_warn">Stored, not in use yet - Save or "Run restore now" links it.</span>')
            : (p.from === 'live' ? '<span class="mcu_warn">Showing the .profile currently in use - Save keeps it after a reboot.</span>' : 'No profile yet.'));
        MCU.fill('mcu_scripts', st.scripts, ['name', 'runs', 'size', 'modified'],
            { runs: function (v) { return v ? 'yes' : 'no (not *.sh)'; }, size: function (v) { return v + ' B'; } });
        $('#mcu_scriptbox, #mcu_scripttools').toggle(st.scripts.length > 0);
        $('#mcu_noscripts').toggle(st.scripts.length === 0);
        $('#mcu_log').text(st.log || '(empty)');
        var log = document.getElementById('mcu_log');
        log.scrollTop = log.scrollHeight;
        $('#mcu_run').prop('disabled', !st.can_run);
    },

    reload: function (editors, done) {
        MCU.call('status', {}, function (r) {
            if (!r.ok) { MCU.msg(r.error, 'mcu_err'); return; }
            MCU.show_status(r.status, editors);
            if (done) done(r.status);
        });
    },

    target_hint: function () {
        var onPath = { '/usr/local/bin': 1, '/usr/sbin': 1, '/sbin': 1 };
        $('#mcu_target_hint').html(onPath[$('#mcu_target').val()]
            ? 'On root\'s PATH - linked commands can be run by name.'
            : '<span class="mcu_warn">Not on root\'s PATH on this NAS - you would need the full path.</span>');
    },

    // --- source folder ------------------------------------------------------------------------
    hide_folder: function () {
        $('#mcu_create, #mcu_upload, #mcu_refresh_list, #mcu_listbox, #mcu_listtools').hide();
    },

    test: function () {
        MCU.hide_folder();
        MCU.call('test_path', { path: MCU.source() }, function (r) {
            if (!r.ok) { $('#mcu_test_result').html('<span class="mcu_err"></span>').find('span').text(r.error); return; }
            if (r.exists) {
                $('#mcu_test_result').html('<span class="mcu_ok">The folder exists.</span>');
                $('#mcu_upload, #mcu_refresh_list').show();
                MCU.list();
            } else if (r.is_file) {
                $('#mcu_test_result').html('<span class="mcu_err">That is a file, not a folder.</span>');
            } else {
                $('#mcu_test_result').html('<span class="mcu_warn">The folder does not exist yet.</span>');
                $('#mcu_create').show();
            }
        });
    },

    list: function () {
        MCU.call('list_path', { path: MCU.source(), target: $('#mcu_target').val() }, function (r) {
            if (!r.ok) { MCU.msg(r.error, 'mcu_err'); return; }
            MCU.fill('mcu_listing', r.rows, ['name', 'type', 'command', 'state', 'note'], null, MCU.row_action);
            $('#mcu_listbox, #mcu_listtools').show();
            if (r.rows.length === 0) {
                $('#mcu_listing tbody').append($('<tr>').append($('<td colspan="7">').text('The folder is empty - use "Upload files...".')));
            }
        });
    },

    row_action: function (row) {
        if (row.action === 'install') {
            return $('<button type="button">').text('Install').on('click', function () {
                MCU.msg('Installing ' + row.name + ' ...', '');
                MCU.call('install', { path: MCU.source(), name: row.name, remove: $('#mcu_remove_archive').is(':checked') },
                    function (r) { MCU.report(r, function () { MCU.list(); }); });
            });
        }
        if (row.action === 'chmod') {
            return $('<button type="button">').text('Make executable').on('click', function () {
                MCU.call('chmod', { path: MCU.source(), name: row.name }, function (r) { MCU.report(r, function () { MCU.list(); }); });
            });
        }
        return $('<span>');
    },

    // --- uploads (in 2 MB pieces) -------------------------------------------------------------
    upload_files: function (path, files, ui, done) {
        var i = 0;
        var next = function () {
            if (i >= files.length) {
                $(ui.bar).hide();
                done();
                return;
            }
            MCU.upload_one(path, files[i++], false, ui, next);
        };
        next();
    },

    upload_one: function (path, file, overwrite, ui, done) {
        var off = 0, total = file.size;
        $(ui.bar).show().find('div').css('width', '0');
        var send = function () {
            var end = Math.min(off + MCU.chunk, total);
            MCU.lastTouch = 0;
            MCU.lastAsk = new Date().getTime();
            MCU.touch();
            $.ajax({
                url: MCU.api + '?action=upload&path=' + encodeURIComponent(path) + '&name=' + encodeURIComponent(file.name)
                    + '&offset=' + off + '&total=' + total + (overwrite ? '&overwrite=1' : ''),
                type: 'POST', cache: false, dataType: 'json', processData: false,
                contentType: 'application/octet-stream', data: file.slice(off, end),
                headers: { 'X-MyCloudUpgrade': '1' },
                success: function (r) {
                    if (!r.ok) {
                        if (r.exists && off === 0 && window.confirm(file.name + ' already exists. Replace it?')) {
                            MCU.upload_one(path, file, true, ui, done);
                            return;
                        }
                        MCU.msg(r.exists ? file.name + ' was not replaced.' : file.name + ': ' + r.error, r.exists ? '' : 'mcu_err');
                        done();
                        return;
                    }
                    off = end;
                    $(ui.bar).find('div').css('width', (total ? Math.round(off * 100 / total) : 100) + '%');
                    $(ui.text).text(file.name + ': ' + Math.round(off / 1024) + ' of ' + Math.round(total / 1024) + ' KB');
                    if (r.done) {
                        MCU.msg('Uploaded ' + file.name + (/\.(tar\.gz|tgz|tar)$/i.test(file.name) ? ' - press Install next to it.' : '.'), 'mcu_ok');
                        done();
                    } else {
                        send();
                    }
                },
                error: function (x) { MCU.msg(file.name + ': ' + MCU.fail(x).error, 'mcu_err'); done(); }
            });
        };
        send();
    },

    picked: function (input) {
        var files = Array.prototype.slice.call(input.files || []);
        input.value = '';
        return files;
    },

    init: function () {
        MCU.sortable('mcu_listing');
        MCU.sortable('mcu_scripts');
        MCU.reload(true, function (st) {
            $('#mcu_keys_on').prop('checked', st.conf.restore_ssh_keys);
            $('#mcu_profile_on').prop('checked', st.conf.restore_profile);
            $('#mcu_link_on').prop('checked', st.conf.link_commands);
            $('#mcu_source').val(st.conf.commands_source);
            var sel = $('#mcu_target').empty();
            $.each(st.targets, function (i, t) { $('<option>').val(t).text(t).appendTo(sel); });
            sel.val(st.conf.commands_target);
            MCU.target_hint();
            if (typeof init_switch === 'function') init_switch();
            MCU.test();
        });

        // activity here keeps the dashboard login alive
        $('#mcu').on('mousedown keydown wheel input change touchstart', function () { MCU.activity(); });

        // selectable rows
        $('#mcu').on('click', 'table.mcu_sel tbody tr', function (e) {
            if ($(e.target).closest('button, input, a, label').length) return;
            MCU.set_sel($(this), !$(this).hasClass('mcu_selrow'));
        });
        $('#mcu').on('keydown', 'table.mcu_sel tbody tr', function (e) {
            if ((e.key === ' ' || e.keyCode === 32) && e.target === this) {
                e.preventDefault();
                MCU.set_sel($(this), !$(this).hasClass('mcu_selrow'));
            }
        });
        $('#mcu').on('change', 'table.mcu_sel input.mcu_pick', function () { MCU.set_sel($(this).closest('tr'), this.checked); });

        // SSH keys
        $('#mcu_keys_upload').on('click', function () { $('#mcu_keys_file').trigger('click'); });
        $('#mcu_keys_file').on('change', function () { MCU.readText(this, MCU.addKeysFrom); });
        $('#mcu_keys_download').on('click', function () { MCU.download('keys'); });
        $('#mcu_login_apply').on('click', MCU.apply_ssh);

        // profile
        $('#mcu_profile_save').on('click', function () {
            MCU.call('save_profile', { text: $('#mcu_profile').val() }, function (r) { MCU.report(r, function (r) { if (r.ok) MCU.reload(true); }); });
        });
        $('#mcu_profile_upload').on('click', function () { $('#mcu_profile_file').trigger('click'); });
        $('#mcu_profile_file').on('change', function () {
            MCU.readText(this, function (text, name) {
                $('#mcu_profile').val(text.replace(/\r\n?/g, '\n'));
                MCU.msg('Loaded ' + name + ' - press Save to keep it.', '');
            });
        });
        $('#mcu_profile_download').on('click', function () { MCU.download('profile'); });

        // commands
        $('#mcu_target').on('change', function () { MCU.target_hint(); if ($('#mcu_listbox').is(':visible')) MCU.list(); });
        $('#mcu_source').on('keydown', function (e) { if (e.keyCode === 13) MCU.test(); })
            .on('input', function () { MCU.hide_folder(); $('#mcu_test_result').html('&nbsp;'); });
        $('#mcu_test').on('click', MCU.test);
        $('#mcu_refresh_list').on('click', MCU.list);
        $('#mcu_create').on('click', function () {
            MCU.call('create_path', { path: MCU.source() }, function (r) { MCU.report(r, function (r) { if (r.ok) MCU.test(); }); });
        });
        $('#mcu_upload').on('click', function () { $('#mcu_upload_file').trigger('click'); });
        $('#mcu_upload_file').on('change', function () {
            var files = MCU.picked(this);
            if (files.length) MCU.upload_files(MCU.source(), files, { bar: '#mcu_progress', text: '#mcu_upload_status' }, MCU.list);
        });
        $('#mcu_listing_delete').on('click', function () { MCU.delete_selected('mcu_listing', MCU.source(), MCU.list); });

        // scripts
        $('#mcu_scripts_refresh').on('click', function () { MCU.reload(false); });
        $('#mcu_scripts_upload').on('click', function () { $('#mcu_scripts_file').trigger('click'); });
        $('#mcu_scripts_file').on('change', function () {
            var files = MCU.picked(this);
            if (files.length) MCU.upload_files('custom/persist.d', files, { bar: '#mcu_sprogress', text: '#mcu_supload_status' },
                function () { MCU.reload(false); });
        });
        $('#mcu_scripts_delete').on('click', function () {
            MCU.delete_selected('mcu_scripts', 'custom/persist.d', function () { MCU.reload(false); });
        });

        // settings / run / log
        $('#mcu_save').on('click', function () {
            MCU.call('save_settings', {
                restore_ssh_keys: $('#mcu_keys_on').is(':checked'),
                restore_profile: $('#mcu_profile_on').is(':checked'),
                link_commands: $('#mcu_link_on').is(':checked'),
                commands_source: MCU.source(),
                commands_target: $('#mcu_target').val()
            }, function (r) { MCU.report(r, function () { MCU.reload(false); }); });
        });
        $('#mcu_run').on('click', function () {
            MCU.msg('Running ...', '');
            MCU.call('run_now', {}, function (r) {
                MCU.report(r, function () { MCU.reload(false); if ($('#mcu_listbox').is(':visible')) MCU.list(); });
            });
        });
        $('#mcu_refresh').on('click', function () { MCU.reload(false); });
    }
};

// called by the dashboard after it has inserted this page
function page_load() { MCU.init(); }
</script>
<?php endif; ?>
</div>
