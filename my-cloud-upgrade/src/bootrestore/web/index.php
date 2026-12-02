<?php
// My Cloud Upgrade - settings page. The dashboard loads this as an HTML fragment into its app pane
// ("Configure" button) and then calls page_load(). Only dashboard administrators get the controls.
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$br_user = '';
$br_denied = br_check_admin($br_user);
$br_np = htmlspecialchars(br_nas_prog() . '/', ENT_QUOTES, 'UTF-8');
?>
<style type="text/css">
/* the dashboard styles every fieldset as a 350x35 px box (style.css) - undo that for ours */
#mcu fieldset.mcu_box { width: auto; height: auto; min-width: 0; box-sizing: border-box; color: inherit;
    border: 2px solid #4a5563; border-radius: 3px; margin: 0 0 22px 0; padding: 10px 18px 16px 18px; }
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
#mcu .mcu_tablebox { max-height: 260px; overflow-y: auto; border: 1px solid #ddd; margin: 10px 0 4px 0; }
#mcu table.mcu_list { width: 100%; border-collapse: collapse; }
#mcu table.mcu_list th { position: sticky; top: 0; background: #eee; text-align: left; padding: 5px 8px; cursor: pointer;
    user-select: none; white-space: nowrap; border-bottom: 1px solid #ddd; }
#mcu table.mcu_list th:hover { background: #e2e2e2; }
#mcu table.mcu_list th.mcu_nosort { cursor: default; }
#mcu table.mcu_list td { padding: 4px 8px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; }
#mcu table.mcu_list td.mcu_mono { font-family: monospace; }
#mcu table.mcu_list td button { padding: 2px 10px; }
#mcu .mcu_progress { height: 8px; background: #e6e6e6; margin-top: 8px; display: none; }
#mcu .mcu_progress div { height: 8px; width: 0; background: #1aa3e8; }
#mcu pre.mcu_log { max-height: 240px; overflow: auto; background: #f6f6f6; border: 1px solid #ddd; padding: 8px;
    font-size: 12px; white-space: pre-wrap; margin: 8px 0 0 0; }
#mcu .mcu_hint { color: #888; font-size: 12px; }
#mcu .mcu_buttons button { margin-right: 10px; }
#mcu .mcu_inline button { margin-left: 8px; }
</style>

<div id="mcu">
<div class="h1_content header_2"><?php echo BR_NAME; ?> <span class="mcu_hint">version <?php echo BR_VERSION; ?></span></div>
<div class="field_top">Keeps your SSH keys, login settings and own commands after a reboot. Everything is stored in
    <span class="mcu_prefix"><?php echo $br_np; ?>custom/</span>, which survives reboots, and put back into place at every boot.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($br_denied !== ''): ?>
<div class="field_top mcu_err"><?php echo htmlspecialchars($br_denied, ENT_QUOTES, 'UTF-8'); ?></div>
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
            <button type="button" id="mcu_keys_store">Store</button>
            <button type="button" id="mcu_keys_upload">Upload...</button>
            <button type="button" id="mcu_keys_download">Download keyfile</button>
            <input type="file" id="mcu_keys_file" accept=".pub,.txt,text/plain" style="display:none;">
        </div>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">Login method</div>
        <div>
            <label class="mcu_radio"><input type="radio" name="mcu_login" value="key"> Key only</label>
            <label class="mcu_radio"><input type="radio" name="mcu_login" value="key+password"> Key + password</label>
            <span class="mcu_inline"><button type="button" id="mcu_login_apply">Apply</button></span>
            <div class="mcu_status" id="mcu_login_status">&nbsp;</div>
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
            <button type="button" id="mcu_profile_store">Store</button>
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
            <div class="mcu_prefixline"><?php echo $br_np; ?></div>
            <input type="text" id="mcu_source" class="mcu_path" maxlength="200">
            <div class="mcu_status" id="mcu_test_result">&nbsp;</div>
        </div>
        <div class="mcu_side">
            <button type="button" id="mcu_test">Test</button>
            <button type="button" id="mcu_create" style="display:none;">Create folder</button>
            <button type="button" id="mcu_list" style="display:none;">List contents</button>
            <button type="button" id="mcu_upload" style="display:none;">Upload files...</button>
            <input type="file" id="mcu_upload_file" multiple style="display:none;">
        </div>
    </div>
    <div class="mcu_progress" id="mcu_progress"><div></div></div>
    <div class="mcu_status" id="mcu_upload_status"></div>
    <div class="mcu_tablebox" id="mcu_listbox" style="display:none;">
        <table class="mcu_list" id="mcu_listing">
            <thead><tr><th data-key="name">Name</th><th data-key="type">Type</th><th data-key="command">Command</th>
                <th data-key="state">In target folder</th><th data-key="note">Note</th><th class="mcu_nosort">Action</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <div class="mcu_hint" id="mcu_listhint" style="display:none;">
        Click a column header to sort. A folder counts as an app when it holds a program of the same name, directly or in its bin/ folder.
        <label style="margin-left:12px;"><input type="checkbox" id="mcu_remove_archive"> delete archives after installing</label>
    </div>
    <div class="mcu_row">
        <div class="mcu_label">Target folder</div>
        <div>
            <select id="mcu_target"></select>
            <div class="mcu_status" id="mcu_target_hint">&nbsp;</div>
        </div>
    </div>
</fieldset>

<!-- Scripts -------------------------------------------------------------------------------->
<fieldset class="mcu_box">
    <legend>Scripts run after the restore</legend>
    <div class="mcu_status">Shell scripts (<span class="mcu_prefix">*.sh</span>) in
        <span class="mcu_prefix"><?php echo $br_np; ?>custom/persist.d/</span> run at every boot after the restore,
        in alphabetical order. Add them over SSH.</div>
    <div class="mcu_tablebox" id="mcu_scriptbox" style="display:none;">
        <table class="mcu_list" id="mcu_scripts">
            <thead><tr><th data-key="name">Name</th><th data-key="runs">Runs</th><th data-key="size">Size</th><th data-key="modified">Modified</th></tr></thead>
            <tbody></tbody>
        </table>
    </div>
    <div class="mcu_status" id="mcu_noscripts" style="display:none;">No scripts yet.</div>
</fieldset>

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
    api: '/apps/bootrestore/api.php',
    chunk: 2 * 1024 * 1024,
    status: null,
    sort: {},

    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        $.ajax({
            url: MCU.api, type: 'POST', cache: false, dataType: 'json',
            contentType: 'application/json', data: JSON.stringify(data),
            headers: { 'X-Bootrestore': '1' },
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
        $('#mcu_msg').text(text || ' ').attr('class', 'mcu_msg ' + (cls || ''));
    },

    report: function (r, after) {
        if (r.ok) { MCU.msg(r.message || 'Done.', 'mcu_ok'); } else { MCU.msg(r.error, 'mcu_err'); }
        if (after) after(r);
    },

    source: function () { return $.trim($('#mcu_source').val()).replace(/^\/+|\/+$/g, ''); },

    download: function (name, text) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([text], { type: 'text/plain' }));
        a.download = name;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); $(a).remove(); }, 1000);
    },

    readText: function (input, done) {
        var f = input.files && input.files[0];
        if (!f) return;
        if (f.size > 65536) { MCU.msg('That file is too large for a text file.', 'mcu_err'); input.value = ''; return; }
        var rd = new FileReader();
        rd.onload = function () { done(String(rd.result), f.name); input.value = ''; };
        rd.readAsText(f);
    },

    // sortable table: rows are objects, cols the keys shown, fmt optional formatters,
    // act(row) optional function returning a cell element for the last column
    fill: function (tableId, rows, cols, fmt, act) {
        var t = $('#' + tableId), body = t.find('tbody').empty(), s = MCU.sort[tableId];
        if (s) {
            rows = rows.slice().sort(function (a, b) {
                var x = a[s.key], y = b[s.key];
                if (typeof x === 'number' && typeof y === 'number') return (x - y) * s.dir;
                return String(x === null ? '' : x).localeCompare(String(y === null ? '' : y), undefined, { numeric: true }) * s.dir;
            });
        }
        t.find('th[data-key]').each(function () {
            var k = $(this).data('key'), base = $(this).text().replace(/ [▲▼]$/, '');
            $(this).text(base + (s && s.key === k ? (s.dir > 0 ? ' ▲' : ' ▼') : ''));
        });
        $.each(rows, function (i, row) {
            var tr = $('<tr>');
            $.each(cols, function (j, k) {
                var v = fmt && fmt[k] ? fmt[k](row[k], row) : row[k];
                $('<td>').text(v === undefined || v === null ? '' : v).addClass(k === 'name' ? 'mcu_mono' : '').appendTo(tr);
            });
            if (act) tr.append($('<td>').append(act(row)));
            body.append(tr);
        });
        t.data('rows', rows).data('cols', cols).data('fmt', fmt).data('act', act);
    },

    sortable: function (tableId) {
        $('#' + tableId + ' th[data-key]').off('click').on('click', function () {
            var k = $(this).data('key'), s = MCU.sort[tableId];
            MCU.sort[tableId] = { key: k, dir: (s && s.key === k) ? -s.dir : 1 };
            var t = $('#' + tableId);
            MCU.fill(tableId, t.data('rows') || [], t.data('cols'), t.data('fmt'), t.data('act'));
        });
    },

    // --- SSH ----------------------------------------------------------------------------------
    show_ssh: function (st) {
        var on = st.ssh.running, k = st.keys;
        $('#mcu_ssh_info').toggleClass('mcu_off', !on).text(on
            ? 'You can edit the authorized_keys file here, if the SSH is enabled in the Network settings.'
            : 'SSH is disabled. Enable it in the dashboard under Settings > Network to use key login.');
        $('#mcu_keys, #mcu_keys_store, #mcu_keys_upload, #mcu_login_apply, input[name=mcu_login]').prop('disabled', !on);
        var s;
        if (k.from === 'saved') {
            s = k.saved + ' key(s) stored.';
            if (k.live === null) s += ' <span class="mcu_warn">Not in use yet - Store or "Run restore now" puts them in place.</span>';
            else if (k.same) s += ' <span class="mcu_ok">In use.</span>';
            else s += ' <span class="mcu_warn">The keys in use differ - Store keeps what you see here.</span>';
        } else if (k.from === 'live') {
            s = '<span class="mcu_warn">Showing the keys currently in use (' + k.live + ') - Store keeps them after a reboot.</span>';
        } else {
            s = 'No keys yet. Paste a public key (e.g. id_ed25519.pub) or use Upload.';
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

    // --- status / init ------------------------------------------------------------------------
    show_status: function (st, editors) {
        MCU.status = st;
        if (editors) {
            $('#mcu_keys').val(st.keys.text);
            $('#mcu_profile').val(st.profile.text);
        }
        MCU.show_ssh(st);
        var p = st.profile;
        $('#mcu_profile_status').html(p.from === 'saved'
            ? (p.linked ? '<span class="mcu_ok">Stored and in use.</span>' : '<span class="mcu_warn">Stored, not in use yet - Store or "Run restore now" links it.</span>')
            : (p.from === 'live' ? '<span class="mcu_warn">Showing the .profile currently in use - Store keeps it after a reboot.</span>' : 'No profile yet.'));
        MCU.fill('mcu_scripts', st.scripts, ['name', 'runs', 'size', 'modified'],
            { runs: function (v) { return v ? 'yes' : 'no (not *.sh)'; }, size: function (v) { return v + ' B'; } });
        $('#mcu_scriptbox').toggle(st.scripts.length > 0);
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
    test: function (thenList) {
        $('#mcu_create, #mcu_list, #mcu_upload, #mcu_listbox, #mcu_listhint').hide();
        MCU.call('test_path', { path: MCU.source() }, function (r) {
            if (!r.ok) { $('#mcu_test_result').html('<span class="mcu_err"></span>').find('span').text(r.error); return; }
            if (r.exists) {
                $('#mcu_test_result').html('<span class="mcu_ok">The folder exists.</span>');
                $('#mcu_list, #mcu_upload').show();
                if (thenList) MCU.list();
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
            $('#mcu_listbox, #mcu_listhint').show();
            if (r.rows.length === 0) {
                $('#mcu_listing tbody').append($('<tr>').append($('<td colspan="6">').text('The folder is empty - use "Upload files...".')));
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
    upload_files: function (files) {
        var i = 0, path = MCU.source();
        var next = function () {
            if (i >= files.length) {
                $('#mcu_progress').hide();
                MCU.list();
                return;
            }
            var f = files[i++];
            MCU.upload_one(path, f, false, next);
        };
        next();
    },

    upload_one: function (path, file, overwrite, done) {
        var off = 0, total = file.size;
        $('#mcu_progress').show().find('div').css('width', '0');
        var send = function () {
            var end = Math.min(off + MCU.chunk, total);
            $.ajax({
                url: MCU.api + '?action=upload&path=' + encodeURIComponent(path) + '&name=' + encodeURIComponent(file.name)
                    + '&offset=' + off + '&total=' + total + (overwrite ? '&overwrite=1' : ''),
                type: 'POST', cache: false, dataType: 'json', processData: false,
                contentType: 'application/octet-stream', data: file.slice(off, end),
                headers: { 'X-Bootrestore': '1' },
                success: function (r) {
                    if (!r.ok) {
                        if (r.exists && off === 0 && window.confirm(file.name + ' already exists. Replace it?')) {
                            MCU.upload_one(path, file, true, done);
                            return;
                        }
                        MCU.msg(r.exists ? file.name + ' was not replaced.' : file.name + ': ' + r.error, r.exists ? '' : 'mcu_err');
                        done();
                        return;
                    }
                    off = end;
                    $('#mcu_progress div').css('width', (total ? Math.round(off * 100 / total) : 100) + '%');
                    $('#mcu_upload_status').text(file.name + ': ' + Math.round(off / 1024) + ' of ' + Math.round(total / 1024) + ' KB');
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
            MCU.test(false);
        });

        // SSH keys
        $('#mcu_keys_store').on('click', function () {
            MCU.call('save_keys', { text: $('#mcu_keys').val() }, function (r) { MCU.report(r, function (r) { if (r.ok) MCU.reload(true); }); });
        });
        $('#mcu_keys_upload').on('click', function () { $('#mcu_keys_file').trigger('click'); });
        $('#mcu_keys_file').on('change', function () {
            MCU.readText(this, function (text, name) {
                var cur = $.trim($('#mcu_keys').val());
                $('#mcu_keys').val((cur ? cur + '\n' : '') + $.trim(text) + '\n');
                MCU.msg('Added ' + name + ' - press Store to keep it.', '');
            });
        });
        $('#mcu_keys_download').on('click', function () { MCU.download('authorized_keys', $('#mcu_keys').val()); });
        $('#mcu_login_apply').on('click', function () {
            var mode = $('input[name=mcu_login]:checked').val();
            if (!mode) { MCU.msg('Choose a login method first.', 'mcu_err'); return; }
            if (mode === 'key' && !window.confirm('Key only: passwords will no longer work for SSH. Make sure your key works '
                + '(keep this SSH session open and test a new login). Continue?')) return;
            MCU.call('ssh_mode', { mode: mode }, function (r) { MCU.report(r, function () { MCU.reload(false); }); });
        });

        // profile
        $('#mcu_profile_store').on('click', function () {
            MCU.call('save_profile', { text: $('#mcu_profile').val() }, function (r) { MCU.report(r, function (r) { if (r.ok) MCU.reload(true); }); });
        });
        $('#mcu_profile_upload').on('click', function () { $('#mcu_profile_file').trigger('click'); });
        $('#mcu_profile_file').on('change', function () {
            MCU.readText(this, function (text, name) {
                $('#mcu_profile').val(text);
                MCU.msg('Loaded ' + name + ' - press Store to keep it.', '');
            });
        });
        $('#mcu_profile_download').on('click', function () { MCU.download('profile', $('#mcu_profile').val()); });

        // commands
        $('#mcu_target').on('change', function () { MCU.target_hint(); if ($('#mcu_listbox').is(':visible')) MCU.list(); });
        $('#mcu_source').on('keydown', function (e) { if (e.keyCode === 13) MCU.test(true); })
            .on('input', function () { $('#mcu_create, #mcu_list, #mcu_upload, #mcu_listbox, #mcu_listhint').hide(); $('#mcu_test_result').html('&nbsp;'); });
        $('#mcu_test').on('click', function () { MCU.test(false); });
        $('#mcu_list').on('click', MCU.list);
        $('#mcu_create').on('click', function () {
            MCU.call('create_path', { path: MCU.source() }, function (r) { MCU.report(r, function (r) { if (r.ok) MCU.test(true); }); });
        });
        $('#mcu_upload').on('click', function () { $('#mcu_upload_file').trigger('click'); });
        $('#mcu_upload_file').on('change', function () {
            var files = Array.prototype.slice.call(this.files || []);
            this.value = '';
            if (files.length) MCU.upload_files(files);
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
