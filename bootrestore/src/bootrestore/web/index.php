<?php
// Boot Restore - settings page. The dashboard loads this as an HTML fragment into its app pane
// ("Configure" button) and then calls page_load(). Only dashboard administrators get the controls.
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$br_user = '';
$br_denied = br_check_admin($br_user);
$br_np = htmlspecialchars(br_nas_prog() . '/', ENT_QUOTES, 'UTF-8');
?>
<style type="text/css">
#bootrestore .br_status { color: #666; margin: 4px 0 8px 0; line-height: 18px; }
#bootrestore .br_ok { color: #2a8a2a; }
#bootrestore .br_warn { color: #c07000; }
#bootrestore .br_err { color: #c62828; }
#bootrestore .br_prefix { font-family: monospace; color: #555; }
#bootrestore input.br_path { width: 230px; font-family: monospace; }
#bootrestore select { height: 26px; min-width: 180px; }
#bootrestore .br_msg { min-height: 20px; margin: 10px 0; font-weight: bold; }
#bootrestore .br_tablebox { max-height: 260px; overflow-y: auto; border: 1px solid #ddd; margin: 8px 0 4px 0; }
#bootrestore table.br_list { width: 100%; border-collapse: collapse; }
#bootrestore table.br_list th { position: sticky; top: 0; background: #eee; text-align: left; padding: 5px 8px;
    cursor: pointer; user-select: none; white-space: nowrap; border-bottom: 1px solid #ddd; }
#bootrestore table.br_list th:hover { background: #e2e2e2; }
#bootrestore table.br_list td { padding: 4px 8px; border-bottom: 1px solid #f0f0f0; vertical-align: top; }
#bootrestore table.br_list td.br_mono { font-family: monospace; }
#bootrestore pre.br_log { max-height: 240px; overflow: auto; background: #f6f6f6; border: 1px solid #ddd;
    padding: 8px; font-size: 12px; white-space: pre-wrap; margin: 8px 0; }
#bootrestore .br_hint { color: #888; font-size: 12px; }
#bootrestore td.tdfield { width: 210px; vertical-align: top; padding-top: 6px; }
#bootrestore .br_btnrow button { margin-right: 10px; }
</style>

<div id="bootrestore">
<div class="h1_content header_2">Boot Restore <span class="br_hint">version <?php echo BR_VERSION; ?></span></div>
<div class="field_top">Keeps your custom settings and commands after a reboot. Everything is stored in
    <span class="br_prefix"><?php echo $br_np; ?>custom/</span>, which survives reboots, and put back into place at every boot.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($br_denied !== ''): ?>
<div class="field_top br_err"><?php echo htmlspecialchars($br_denied, ENT_QUOTES, 'UTF-8'); ?></div>
<script type="text/javascript">function page_load() {}</script>
<?php else: ?>

<div class="h1_content header_2">Settings to preserve</div>
<table border="0" cellpadding="0" cellspacing="0" width="100%" class="field_top">
    <tr>
        <td class="tdfield">SSH authentication keys</td>
        <td class="tdfield_padding">
            <input id="br_keys" class="onoffswitch" type="checkbox" value="true">
            <div class="br_status" id="br_keys_status">&nbsp;</div>
            <button type="button" id="br_keys_save">Save current keys</button>
        </td>
    </tr>
    <tr>
        <td class="tdfield">Custom profile settings</td>
        <td class="tdfield_padding">
            <input id="br_profile" class="onoffswitch" type="checkbox" value="true">
            <div class="br_status" id="br_profile_status">&nbsp;</div>
            <button type="button" id="br_profile_save">Save current .profile</button>
        </td>
    </tr>
</table>

<div class="hr_0_content"><div class="hr_1"></div></div>
<div class="h1_content header_2">Commands to preserve</div>
<table border="0" cellpadding="0" cellspacing="0" width="100%" class="field_top">
    <tr>
        <td class="tdfield">Link commands at boot</td>
        <td class="tdfield_padding">
            <input id="br_link" class="onoffswitch" type="checkbox" value="true">
            <div class="br_status">Programs and scripts in the source folder become commands you can run by name.</div>
        </td>
    </tr>
    <tr>
        <td class="tdfield">Source folder</td>
        <td class="tdfield_padding">
            <span class="br_prefix"><?php echo $br_np; ?></span><input type="text" id="br_source" class="br_path" maxlength="200">
            <button type="button" id="br_test">Test</button>
            <div class="br_status" id="br_test_result">&nbsp;</div>
            <button type="button" id="br_create" style="display:none;">Create folder</button>
            <button type="button" id="br_list" style="display:none;">List contents</button>
            <div class="br_tablebox" id="br_listbox" style="display:none;">
                <table class="br_list" id="br_listing">
                    <thead><tr><th data-key="name">Name</th><th data-key="type">Type</th><th data-key="command">Command</th>
                        <th data-key="state">In target folder</th><th data-key="note">Note</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="br_hint" id="br_listhint" style="display:none;">Click a column header to sort.
                A folder counts as an app when it holds a program of the same name, directly or in its bin/ folder.</div>
        </td>
    </tr>
    <tr>
        <td class="tdfield">Target folder</td>
        <td class="tdfield_padding">
            <select id="br_target"></select>
            <div class="br_status" id="br_target_hint">&nbsp;</div>
        </td>
    </tr>
</table>

<div class="hr_0_content"><div class="hr_1"></div></div>
<div class="h1_content header_2">Scripts run after the restore</div>
<div class="field_top br_status">Shell scripts (<span class="br_prefix">*.sh</span>) in
    <span class="br_prefix"><?php echo $br_np; ?>custom/persist.d/</span> run at every boot after the restore,
    in alphabetical order. Add them over SSH.</div>
<div class="br_tablebox" id="br_scriptbox" style="display:none;">
    <table class="br_list" id="br_scripts">
        <thead><tr><th data-key="name">Name</th><th data-key="runs">Runs</th><th data-key="size">Size</th><th data-key="modified">Modified</th></tr></thead>
        <tbody></tbody>
    </table>
</div>
<div class="br_status" id="br_noscripts" style="display:none;">No scripts yet.</div>

<div class="hr_0_content"><div class="hr_1"></div></div>
<div class="br_msg" id="br_msg">&nbsp;</div>
<div class="br_btnrow">
    <button type="button" id="br_save">Save settings</button>
    <button type="button" id="br_run">Run restore now</button>
</div>

<div class="hr_0_content"><div class="hr_1"></div></div>
<div class="h1_content header_2">Log <button type="button" id="br_refresh" style="margin-left:10px;">Refresh</button></div>
<pre class="br_log" id="br_log"></pre>

<script type="text/javascript">
var BR = {
    api: '/apps/bootrestore/api.php',
    status: null,
    sort: {},

    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        $.ajax({
            url: BR.api, type: 'POST', cache: false, dataType: 'json',
            contentType: 'application/json', data: JSON.stringify(data),
            headers: { 'X-Bootrestore': '1' },
            success: function (r) { done(r || { ok: false, error: 'Empty reply.' }); },
            error: function (x) {
                var r = null;
                try { r = JSON.parse(x.responseText); } catch (e) {}
                done(r || { ok: false, error: 'The NAS did not answer (' + x.status + ').' });
            }
        });
    },

    msg: function (text, cls) {
        $('#br_msg').text(text || ' ').attr('class', 'br_msg ' + (cls || ''));
    },

    report: function (r, after) {
        if (r.ok) { BR.msg(r.message || 'Done.', 'br_ok'); } else { BR.msg(r.error, 'br_err'); }
        if (after) after(r);
    },

    source: function () { return $.trim($('#br_source').val()).replace(/^\/+|\/+$/g, ''); },

    // fills a sortable table; rows are objects, cols the keys shown in order
    fill: function (tableId, rows, cols, fmt) {
        var t = $('#' + tableId), body = t.find('tbody').empty(), s = BR.sort[tableId];
        if (s) {
            rows = rows.slice().sort(function (a, b) {
                var x = a[s.key], y = b[s.key];
                if (typeof x === 'number' && typeof y === 'number') return (x - y) * s.dir;
                return String(x).localeCompare(String(y), undefined, { numeric: true }) * s.dir;
            });
        }
        t.find('th').each(function () {
            var k = $(this).data('key'), base = $(this).text().replace(/ [▲▼]$/, '');
            $(this).text(base + (s && s.key === k ? (s.dir > 0 ? ' ▲' : ' ▼') : ''));
        });
        $.each(rows, function (i, row) {
            var tr = $('<tr>');
            $.each(cols, function (j, k) {
                var v = fmt && fmt[k] ? fmt[k](row[k], row) : row[k];
                $('<td>').text(v === undefined || v === null ? '' : v).addClass(k === 'name' ? 'br_mono' : '').appendTo(tr);
            });
            body.append(tr);
        });
        t.data('rows', rows).data('cols', cols).data('fmt', fmt);
    },

    sortable: function (tableId) {
        $('#' + tableId + ' th').off('click').on('click', function () {
            var k = $(this).data('key'), s = BR.sort[tableId];
            BR.sort[tableId] = { key: k, dir: (s && s.key === k) ? -s.dir : 1 };
            var t = $('#' + tableId);
            BR.fill(tableId, t.data('rows') || [], t.data('cols'), t.data('fmt'));
        });
    },

    show_status: function (st) {
        BR.status = st;
        var k = st.keys, p = st.profile;
        var kt;
        if (k.saved === null) {
            kt = '<span class="br_warn">Nothing saved yet.</span>';
        } else {
            kt = k.saved + ' key(s) saved (' + k.saved_date + ').';
        }
        if (k.live === null) {
            kt += ' No keys in /home/root/.ssh/authorized_keys right now.';
        } else if (k.same) {
            kt += ' <span class="br_ok">Same as the keys in use.</span>';
        } else {
            kt += ' <span class="br_warn">The keys in use (' + k.live + ') differ - "Save current keys" keeps them.</span>';
        }
        $('#br_keys_status').html(kt);

        var pt = p.saved ? 'Saved (' + p.saved_date + ').' : '<span class="br_warn">Nothing saved yet.</span>';
        if (p.linked) {
            pt += ' <span class="br_ok">/home/root/.profile is linked to it - edit persist/settings/profile to change it.</span>';
        } else if (p.live === 'file') {
            pt += ' <span class="br_warn">/home/root/.profile is a separate file - "Save current .profile" keeps it.</span>';
        } else if (p.live === 'none') {
            pt += ' No /home/root/.profile right now.';
        }
        $('#br_profile_status').html(pt);
        $('#br_profile_save').toggle(p.live === 'file');

        BR.fill('br_scripts', st.scripts, ['name', 'runs', 'size', 'modified'],
            { runs: function (v) { return v ? 'yes' : 'no (not *.sh)'; }, size: function (v) { return v + ' B'; } });
        $('#br_scriptbox').toggle(st.scripts.length > 0);
        $('#br_noscripts').toggle(st.scripts.length === 0);
        $('#br_log').text(st.log || '(empty)');
        var log = document.getElementById('br_log');
        log.scrollTop = log.scrollHeight;
        $('#br_run').prop('disabled', !st.can_run);
    },

    target_hint: function () {
        var t = $('#br_target').val();
        var onPath = { '/usr/local/bin': 1, '/usr/sbin': 1, '/sbin': 1 };
        $('#br_target_hint').html(onPath[t]
            ? 'On root\'s PATH - linked commands can be run by name.'
            : '<span class="br_warn">Not on root\'s PATH on this NAS - you would need the full path or a PATH change.</span>');
    },

    test: function (thenList) {
        var rel = BR.source();
        $('#br_create, #br_list').hide();
        $('#br_listbox, #br_listhint').hide();
        BR.call('test_path', { path: rel }, function (r) {
            if (!r.ok) { $('#br_test_result').html('<span class="br_err"></span>').find('span').text(r.error); return; }
            if (r.exists) {
                $('#br_test_result').html('<span class="br_ok">The folder exists.</span>');
                $('#br_list').show();
                if (thenList) BR.list();
            } else if (r.is_file) {
                $('#br_test_result').html('<span class="br_err">That is a file, not a folder.</span>');
            } else {
                $('#br_test_result').html('<span class="br_warn">The folder does not exist yet.</span>');
                $('#br_create').show();
            }
        });
    },

    list: function () {
        BR.call('list_path', { path: BR.source(), target: $('#br_target').val() }, function (r) {
            if (!r.ok) { BR.msg(r.error, 'br_err'); return; }
            BR.fill('br_listing', r.rows, ['name', 'type', 'command', 'state', 'note']);
            $('#br_listbox, #br_listhint').show();
            if (r.rows.length === 0) {
                $('#br_listing tbody').append($('<tr>').append($('<td colspan="5">').text('The folder is empty.')));
            }
        });
    },

    reload: function (done) {
        BR.call('status', {}, function (r) {
            if (!r.ok) { BR.msg(r.error, 'br_err'); return; }
            BR.show_status(r.status);
            if (done) done(r.status);
        });
    },

    init: function () {
        BR.sortable('br_listing');
        BR.sortable('br_scripts');
        BR.reload(function (st) {
            $('#br_keys').prop('checked', st.conf.restore_ssh_keys);
            $('#br_profile').prop('checked', st.conf.restore_profile);
            $('#br_link').prop('checked', st.conf.link_commands);
            $('#br_source').val(st.conf.commands_source);
            var sel = $('#br_target').empty();
            $.each(st.targets, function (i, t) { $('<option>').val(t).text(t).appendTo(sel); });
            sel.val(st.conf.commands_target);
            BR.target_hint();
            if (typeof init_switch === 'function') init_switch();
            BR.test(false);
        });

        $('#br_target').on('change', function () { BR.target_hint(); if ($('#br_listbox').is(':visible')) BR.list(); });
        $('#br_source').on('keydown', function (e) { if (e.keyCode === 13) BR.test(true); })
            .on('input', function () { $('#br_create, #br_list, #br_listbox, #br_listhint').hide(); $('#br_test_result').html('&nbsp;'); });
        $('#br_test').on('click', function () { BR.test(false); });
        $('#br_list').on('click', BR.list);
        $('#br_create').on('click', function () {
            BR.call('create_path', { path: BR.source() }, function (r) { BR.report(r, function (r) { if (r.ok) BR.test(true); }); });
        });
        $('#br_keys_save').on('click', function () {
            BR.call('save_keys', {}, function (r) { BR.report(r, function () { BR.reload(); }); });
        });
        $('#br_profile_save').on('click', function () {
            BR.call('save_profile', {}, function (r) { BR.report(r, function () { BR.reload(); }); });
        });
        $('#br_save').on('click', function () {
            BR.call('save_settings', {
                restore_ssh_keys: $('#br_keys').is(':checked'),
                restore_profile: $('#br_profile').is(':checked'),
                link_commands: $('#br_link').is(':checked'),
                commands_source: BR.source(),
                commands_target: $('#br_target').val()
            }, function (r) { BR.report(r, function () { BR.reload(); }); });
        });
        $('#br_run').on('click', function () {
            BR.msg('Running ...', '');
            BR.call('run_now', {}, function (r) {
                BR.report(r, function () { BR.reload(); if ($('#br_listbox').is(':visible')) BR.list(); });
            });
        });
        $('#br_refresh').on('click', function () { BR.reload(); });
    }
};

// called by the dashboard after it has inserted this page
function page_load() { BR.init(); }
</script>
<?php endif; ?>
</div>
