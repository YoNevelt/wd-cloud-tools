<?php
// Cryptomator Vaults - the page. The dashboard loads this as an HTML fragment into its app pane ("Configure")
// and then calls page_load(). Only dashboard administrators get the controls.
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$cv_user = '';
$cv_denied = cv_check_admin($cv_user);
?>
<style type="text/css">
.cmv_root { color: #333; }
.cmv_root * { box-sizing: border-box; }
.cmv_root button:disabled { opacity: 0.45; cursor: default; }
.cmv_root .cmv_hint { color: #888; font-size: 12px; }
.cmv_root .cmv_ok { color: #2a8a2a; }
.cmv_root .cmv_warn { color: #c07000; }
.cmv_root .cmv_err { color: #c62828; }
.cmv_root .cmv_mono { font-family: monospace; }
.cmv_root .cmv_msg { min-height: 20px; margin: 8px 0; font-weight: bold; white-space: pre-wrap; }
/* main layout: vault list on the left, details on the right (like the desktop app) */
/* the list column is as tall as the details; its buttons stay at the bottom, the list scrolls above them */
.cmv_root .cmv_main { display: flex; align-items: stretch; width: 100%; border: 1px solid #ccc; min-height: 420px; margin-top: 12px; }
.cmv_root .cmv_left { flex: 0 0 250px; width: 250px; border-right: 1px solid #ccc; background: #fff; position: relative;
    display: flex; flex-direction: column; }
.cmv_root .cmv_right { flex: 1 1 auto; min-width: 0; background: #f6f6f6; padding: 22px 26px; }
.cmv_root .cmv_listbox { flex: 1 1 0; min-height: 120px; overflow-y: auto; }
.cmv_root .cmv_bar { flex: 0 0 auto; border-top: 1px solid #ccc; height: 46px; display: table; width: 100%; }
.cmv_root .cmv_bar > div { display: table-cell; vertical-align: middle; padding: 0 6px; }
.cmv_root .cmv_bar button.cmv_sq { width: 40px; height: 34px; font-size: 20px; line-height: 20px; padding: 0; margin-right: 4px; }
.cmv_root .cmv_menu { position: absolute; left: 6px; bottom: 50px; background: #fff; border: 1px solid #bbb; box-shadow: 0 2px 8px rgba(0,0,0,.2);
    z-index: 20; display: none; min-width: 230px; }
.cmv_root .cmv_menu div { padding: 9px 14px; cursor: pointer; }
.cmv_root .cmv_menu div:hover, .cmv_root .cmv_menu div:focus { background: #e3f2fd; outline: none; }
/* tables: sortable headers, tick column, scrolling */
.cmv_root table.cmv_list { width: 100%; border-collapse: collapse; }
.cmv_root table.cmv_list th { position: sticky; top: 0; z-index: 1; background: #eee; text-align: left; padding: 5px 8px; cursor: pointer;
    user-select: none; white-space: nowrap; border-bottom: 1px solid #ddd; font-weight: normal; color: #555; }
.cmv_root table.cmv_list th:hover { background: #e2e2e2; }
.cmv_root table.cmv_list td { padding: 6px 8px; border-bottom: 1px solid #f0f0f0; vertical-align: middle; cursor: pointer; }
.cmv_root table.cmv_list th.cmv_tick, .cmv_root table.cmv_list td.cmv_tick { width: 26px; text-align: center; padding: 4px; }
.cmv_root table.cmv_list tbody tr:focus { outline: 1px dotted #1aa3e8; outline-offset: -1px; }
.cmv_root table.cmv_list tbody tr.cmv_cur td { background: #e8f5e9; }
.cmv_root table.cmv_list tbody tr.cmv_cur td.cmv_vname { color: #2e7d32; }
.cmv_root .cmv_vname { font-size: 15px; }
.cmv_root .cmv_vpath { font-size: 11px; color: #888; word-break: break-all; }
.cmv_root .cmv_icon { font-size: 18px; width: 26px; text-align: center; }
/* details */
.cmv_root .cmv_head { display: table; width: 100%; }
.cmv_root .cmv_head > div { display: table-cell; vertical-align: middle; }
.cmv_root .cmv_bigicon { width: 56px; font-size: 34px; }
.cmv_root .cmv_title { font-size: 22px; }
.cmv_root .cmv_badge { float: right; border-radius: 10px; padding: 3px 10px; font-size: 11px; font-weight: bold; color: #fff; background: #888; }
.cmv_root .cmv_badge.cmv_unlocked { background: #43a047; }
.cmv_root .cmv_badge.cmv_unlocking { background: #c07000; }
.cmv_root .cmv_center { text-align: center; margin-top: 34px; }
.cmv_root .cmv_big { min-width: 220px; height: 48px; font-size: 17px; }
.cmv_root .cmv_center button { margin: 6px; }
.cmv_root .cmv_info { margin-top: 30px; border-top: 1px solid #ddd; padding-top: 12px; line-height: 22px; }
.cmv_root .cmv_info td { padding: 2px 14px 2px 0; vertical-align: top; }
.cmv_root .cmv_info td:first-child { color: #85939c; white-space: nowrap; }
.cmv_root .cmv_access { background: #fff; border: 1px solid #ddd; padding: 12px 16px; margin: 18px auto; text-align: left; line-height: 22px; }
.cmv_root .cmv_paths { overflow-x: auto; border: 1px solid #ddd; margin: 8px 0 4px 0; }
.cmv_root .cmv_paths table.cmv_list td { white-space: nowrap; }
.cmv_root .cmv_paths table.cmv_list td.cmv_src { width: 1%; color: #555; }
.cmv_root .cmv_empty { color: #888; text-align: center; margin-top: 120px; line-height: 24px; }
/* dialogs */
.cmv_root .cmv_overlay { position: fixed; left: 0; top: 0; right: 0; bottom: 0; background: rgba(0,0,0,.35); z-index: 10000; display: none; }
.cmv_root .cmv_dialog { position: absolute; left: 50%; top: 6%; transform: translateX(-50%); width: 640px; max-width: 96%; max-height: 88%;
    overflow-y: auto; background: #fff; border-radius: 4px; box-shadow: 0 6px 30px rgba(0,0,0,.35); }
.cmv_root .cmv_dtitle { font-size: 18px; padding: 16px 22px; border-bottom: 1px solid #e4e4e4; }
.cmv_root .cmv_dbody { padding: 16px 22px; min-height: 160px; }
.cmv_root .cmv_dbuttons { padding: 12px 22px; border-top: 1px solid #e4e4e4; text-align: right; }
.cmv_root .cmv_dbuttons button { margin-left: 8px; min-width: 90px; }
.cmv_root .cmv_dbuttons .cmv_left_btn { float: left; margin-left: 0; }
.cmv_root .cmv_steps { color: #999; font-size: 12px; margin-bottom: 12px; }
.cmv_root .cmv_steps b { color: #2e7d32; }
.cmv_root .cmv_field { margin: 12px 0; }
.cmv_root .cmv_field label.cmv_l { display: block; color: #555; margin-bottom: 4px; }
.cmv_root .cmv_field input[type=text], .cmv_root .cmv_field input[type=password], .cmv_root .cmv_field select, .cmv_root .cmv_field textarea {
    width: 100%; padding: 6px; border: 1px solid #ccc; font-size: 14px; }
.cmv_root .cmv_field textarea { font-family: monospace; height: 110px; resize: vertical; }
.cmv_root label.cmv_radio { display: block; margin: 6px 0; cursor: pointer; }
.cmv_root .cmv_sub { margin-left: 24px; }
.cmv_root .cmv_meter { height: 6px; background: #e6e6e6; margin-top: 6px; }
.cmv_root .cmv_meter div { height: 6px; width: 0; }
.cmv_root .cmv_pick { border: 1px solid #ccc; }
.cmv_root .cmv_pickhead { background: #f4f4f4; padding: 6px 8px; border-bottom: 1px solid #ddd; display: table; width: 100%; }
.cmv_root .cmv_pickhead > div { display: table-cell; vertical-align: middle; }
.cmv_root .cmv_pickhead .cmv_mono { word-break: break-all; font-size: 12px; }
.cmv_root .cmv_pickhead button { margin-left: 6px; white-space: nowrap; }
.cmv_root .cmv_pickbox { height: 220px; overflow-y: auto; }
.cmv_root .cmv_result { background: #f6f6f6; border: 1px solid #e0e0e0; padding: 8px 10px; margin-top: 8px; word-break: break-all; }
.cmv_root .cmv_key { font-family: monospace; font-size: 14px; line-height: 22px; background: #fffde7; border: 1px solid #e6dfa0; padding: 10px 12px; }
.cmv_root .cmv_tabs { border-bottom: 1px solid #ddd; margin: -6px 0 12px 0; }
.cmv_root .cmv_tabs span { display: inline-block; padding: 7px 14px; cursor: pointer; color: #666; }
.cmv_root .cmv_tabs span.cmv_tabon { border-bottom: 2px solid #43a047; color: #2e7d32; }
.cmv_root label.cmv_check, .cmv_root .cmv_check { display: block; margin: 6px 0; line-height: 22px; cursor: pointer; }
.cmv_root .cmv_spin { display: inline-block; width: 14px; height: 14px; border: 2px solid #ccc; border-top-color: #43a047; border-radius: 50%;
    animation: cmvspin 0.9s linear infinite; vertical-align: -2px; margin-right: 6px; }
@keyframes cmvspin { to { transform: rotate(360deg); } }
.cmv_root pre.cmv_log { max-height: 260px; overflow: auto; background: #f6f6f6; border: 1px solid #ddd; padding: 8px; font-size: 12px; white-space: pre-wrap; }
</style>

<div id="cmv" class="cmv_root">
<div class="h1_content header_2"><?php echo CV_NAME; ?> <span class="cmv_hint">version <?php echo CV_VERSION; ?></span></div>
<div class="field_top">Encrypted vaults in your shares, made with Cryptomator. An unlocked vault appears as a folder on the NAS and,
    if you like, as its own network share. Vaults stay fully compatible with the Cryptomator apps on your computers and phones.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($cv_denied !== ''): ?>
<div class="field_top cmv_err"><?php echo htmlspecialchars($cv_denied, ENT_QUOTES, 'UTF-8'); ?></div>
<script type="text/javascript">function page_load() {}</script>
<?php else: ?>

<div class="cmv_msg" id="cmv_msg">&nbsp;</div>
<div class="cmv_main">
    <div class="cmv_left">
        <div class="cmv_listbox">
            <table class="cmv_list" id="cmv_vaults">
                <thead><tr><th class="cmv_tick" data-key="_sel" title="Sort by ticked">&#10003;</th><th data-key="_icon" title="Sort by state"></th>
                    <th data-key="name">Vault</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <div class="cmv_bar"><div>
            <button type="button" class="cmv_sq" id="cmv_add" title="Add a vault">+</button>
            <button type="button" class="cmv_sq" id="cmv_remove" title="Remove the ticked vaults (or the selected one) from the list" disabled>&minus;</button>
            <span class="cmv_hint" id="cmv_count"></span>
        </div><div style="text-align:right;"><button type="button" id="cmv_refresh" title="Reload the states">Refresh</button></div></div>
        <div class="cmv_menu" id="cmv_menu">
            <div tabindex="0" data-do="create">&#43;&nbsp; Create New Vault...</div>
            <div tabindex="0" data-do="open">&#128194;&nbsp; Open Existing Vault...</div>
            <div tabindex="0" data-do="recover">&#8635;&nbsp; Recover Existing Vault...</div>
        </div>
    </div>
    <div class="cmv_right" id="cmv_detail"></div>
</div>
<div class="cmv_hint" style="margin-top:6px;">The &minus; button only takes vaults off this list; their files stay where they are.
    Click a column header to sort, click a row to show it, Space or the tick box to tick it.</div>

<div class="cmv_root cmv_dlgwrap"><div class="cmv_overlay" id="cmv_overlay"><div class="cmv_dialog" role="dialog">
    <div class="cmv_dtitle" id="cmv_dtitle"></div>
    <div class="cmv_dbody" id="cmv_dbody"></div>
    <div class="cmv_dbuttons" id="cmv_dbuttons"></div>
</div></div></div>

<script type="text/javascript">
var CMV = {
    api: '/apps/cryptomator/api.php',
    st: null,            // last status from the NAS
    cur: null,           // id of the vault shown on the right
    tick: {},            // ticked vault ids
    sort: { key: 'name', dir: 1 },
    lastTouch: 0,
    polling: {},

    // --- helpers --------------------------------------------------------------------------------
    // The dashboard logs out after its idle time and only counts its own clicks; activity here restarts its timer.
    touch: function () {
        var now = new Date().getTime();
        if (now - CMV.lastTouch < 15000) return;
        CMV.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    },
    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        if (action !== 'yk_present') CMV.touch();      // the key watch alone keeps no login alive
        $.ajax({
            url: CMV.api, type: 'POST', cache: false, dataType: 'json', timeout: 300000,
            contentType: 'application/json', data: JSON.stringify(data), headers: { 'X-Cryptomator': '1' },
            success: function (r) { done(r || { ok: false, error: 'Empty reply.' }); },
            error: function (x) {
                var r = null;
                try { r = JSON.parse(x.responseText); } catch (e) {}
                done(r || { ok: false, error: 'The NAS did not answer (' + (x.status || x.statusText) + ').' });
            }
        });
    },
    esc: function (s) { return $('<div>').text(s === undefined || s === null ? '' : String(s)).html(); },
    msg: function (text, cls) { $('#cmv_msg').text(text || ' ').attr('class', 'cmv_msg ' + (cls || '')); },
    vault: function (id) {
        var f = null;
        $.each((CMV.st && CMV.st.vaults) || [], function (i, v) { if (v.id === id) f = v; });
        return f;
    },
    unc: function (v) { return '\\\\' + CMV.st.host + '\\' + v.share.name; },
    mountOf: function (v) { return v.mount.mode === 'custom' ? v.mount.path : v.auto_mount; },
    stateText: { locked: 'LOCKED', unlocking: 'UNLOCKING', locking: 'LOCKING', unlocked: 'UNLOCKED', stale: 'NEEDS LOCK' },
    icon: function (state) { return state === 'unlocked' ? '&#128275;' : (state === 'unlocking' || state === 'locking' ? '&#8987;' : '&#128274;'); },
    bytes: function (n) {
        if (n === null || n === undefined) return '';
        var u = ['B', 'KB', 'MB', 'GB', 'TB'], i = 0;
        while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
        return (i ? n.toFixed(1) : n) + ' ' + u[i];
    },

    // --- status and the vault list -------------------------------------------------------------
    reload: function (done) {
        CMV.call('status', {}, function (r) {
            if (!r.ok) { CMV.msg(r.error, 'cmv_err'); return; }
            CMV.st = r.status;
            if (!CMV.st.app_ok) CMV.msg('The app is incomplete (the Cryptomator CLI or cm-run is missing) - please install it again.', 'cmv_err');
            else if (!CMV.st.fuse) CMV.msg('FUSE (/dev/fuse) is not available on this NAS - vaults cannot be unlocked.', 'cmv_err');
            if (CMV.cur && !CMV.vault(CMV.cur)) CMV.cur = null;
            if (!CMV.cur && CMV.st.vaults.length) CMV.cur = CMV.st.vaults[0].id;
            CMV.fill();
            CMV.detail();
            $.each(CMV.st.vaults, function (i, v) { if (v.status.state === 'unlocking' || v.status.state === 'locking') CMV.poll(v.id); });
            if (done) done();
        });
    },

    fill: function () {
        var body = $('#cmv_vaults tbody').empty(), s = CMV.sort, rows = CMV.st.vaults.slice(), keep = {};
        $.each(rows, function (i, v) { if (CMV.tick[v.id]) keep[v.id] = true; });
        CMV.tick = keep;
        rows.sort(function (a, b) {
            var x, y;
            if (s.key === '_sel') { x = CMV.tick[a.id] ? 1 : 0; y = CMV.tick[b.id] ? 1 : 0; }
            else if (s.key === '_icon') { x = a.status.state; y = b.status.state; }
            else { x = a.name.toLowerCase(); y = b.name.toLowerCase(); }
            return (x < y ? -1 : x > y ? 1 : 0) * s.dir;
        });
        $('#cmv_vaults th[data-key]').each(function () {
            var k = $(this).attr('data-key'), base = $(this).attr('data-base');
            if (base === undefined) { base = $(this).html(); $(this).attr('data-base', base); }
            $(this).html(base + (s.key === k ? (s.dir > 0 ? ' &#9650;' : ' &#9660;') : ''));
        });
        $.each(rows, function (i, v) {
            var tr = $('<tr tabindex="0">').attr('data-id', v.id).toggleClass('cmv_cur', v.id === CMV.cur);
            tr.append($('<td class="cmv_tick">').append($('<input type="checkbox" class="cmv_tickbox">').prop('checked', !!CMV.tick[v.id])));
            tr.append($('<td class="cmv_icon">').html(CMV.icon(v.status.state)).attr('title', CMV.stateText[v.status.state] || ''));
            tr.append($('<td>').append($('<div class="cmv_vname">').text(v.name)).append($('<div class="cmv_vpath">').text(v.path)));
            body.append(tr);
        });
        if (!rows.length) body.append('<tr><td colspan="3" class="cmv_hint" style="cursor:default;padding:14px;">No vaults yet. Click + below.</td></tr>');
        $('#cmv_count').text(rows.length ? rows.length + ' vault' + (rows.length > 1 ? 's' : '') : '');
        CMV.updateRemove();
    },

    updateRemove: function () {
        var n = Object.keys(CMV.tick).length;
        $('#cmv_remove').prop('disabled', !n && !CMV.cur).attr('title', n ? 'Remove the ' + n + ' ticked vault(s) from the list'
            : 'Remove the selected vault from the list');
    },

    select: function (id) {
        CMV.cur = id;
        $('#cmv_vaults tbody tr').each(function () { $(this).toggleClass('cmv_cur', $(this).attr('data-id') === id); });
        CMV.updateRemove();
        CMV.detail();
    },

    setTick: function (tr, on) {
        var id = tr.attr('data-id');
        if (!id) return;
        if (on) CMV.tick[id] = true; else delete CMV.tick[id];
        tr.find('input.cmv_tickbox').prop('checked', on);
        CMV.updateRemove();
    },

    removeVaults: function () {
        var ids = Object.keys(CMV.tick);
        if (!ids.length && CMV.cur) ids = [CMV.cur];
        if (!ids.length) return;
        var names = $.map(ids, function (id) { var v = CMV.vault(id); return v ? v.name + '  (' + v.path + ')' : null; });
        if (!window.confirm('Remove from the list?\n\n' + names.join('\n') + '\n\nOnly the list entry is removed - the vault folders and '
            + 'files are not touched, and you can add them again with "Open Existing Vault".')) return;
        CMV.call('remove', { ids: ids }, function (r) {
            CMV.msg(r.ok ? r.message : r.error, r.ok ? 'cmv_ok' : 'cmv_err');
            CMV.tick = {};
            CMV.reload();
        });
    },

    // --- the details on the right --------------------------------------------------------------
    detail: function () {
        var d = $('#cmv_detail').empty(), v = CMV.vault(CMV.cur);
        if (!v) {
            d.append('<div class="cmv_empty">Click <b>+</b> to create a new vault<br>or to add one that already exists.</div>');
            return;
        }
        var s = v.status, state = s.state;
        var head = $('<div class="cmv_head">');
        head.append($('<div class="cmv_bigicon">').html(CMV.icon(state)));
        head.append($('<div>').append($('<span class="cmv_badge">').addClass('cmv_' + state).text(CMV.stateText[state] || state))
            .append($('<div class="cmv_title">').text(v.name)).append($('<div class="cmv_vpath cmv_mono">').text(v.path)));
        d.append(head);
        var c = $('<div class="cmv_center">').appendTo(d);
        if (s.missing) c.append($('<div class="cmv_err">').text('The vault folder is missing or is not a vault anymore. '
            + 'Was it moved or renamed? Remove it from the list and add it again with "Open Existing Vault".'));
        if (state === 'locked' || state === 'stale') {
            if (state === 'stale') c.append('<div class="cmv_warn">The vault\'s program stopped, but its folder is still mounted. Lock it to clean up.</div>');
            if (state === 'locked') c.append($('<button type="button" class="cmv_big">').html('&#128275;&nbsp; Unlock...').prop('disabled', !!s.missing)
                .on('click', function () { CMV.unlockDialog(v); }));
            else c.append($('<button type="button" class="cmv_big">').text('Lock').on('click', function () { CMV.lock(v, true); }));
            c.append($('<br>'));
            c.append($('<button type="button">').html('&#9881;&nbsp; Vault Options').on('click', function () { CMV.options(v, 'general'); }));
            if (s.error) c.append($('<div class="cmv_err" style="margin-top:12px;">').text('Last unlock: ' + s.error))
                .append($('<a href="javascript:void(0)">').text('show log').on('click', function () { CMV.showLog(v); }));
        } else if (state === 'unlocking' || state === 'locking') {
            c.append($('<div><span class="cmv_spin"></span></div>').append(document.createTextNode(state === 'locking'
                ? 'Locking...' : 'Unlocking... this takes about 10 to 30 seconds on the NAS.')));
        } else {
            var box = $('<div class="cmv_access">').appendTo(c);
            box.append($('<div>').text('Your vault\'s contents are accessible here:'));
            var rows = [];
            if (v.share.enabled && s.share_active) {
                rows.push({ source: 'Samba', path: CMV.unc(v) });
                $.each(CMV.st.ips || [], function (i, ip) { rows.push({ source: 'Samba', path: '\\\\' + ip + '\\' + v.share.name }); });
            }
            rows.push({ source: 'NAS folder', path: s.mount });
            box.append(CMV.pathTable(rows));
            box.append($('<div class="cmv_hint">').text('Double-click a row to copy its path.'
                + (v.share.enabled && s.share_active ? ' Share users: ' + v.share.users + (v.share.read_only || v.read_only ? ' (read-only)' : '') : '')));
            if (v.share.enabled && !s.share_active) {
                box.append($('<div class="cmv_warn">').text('The share \\\\' + CMV.st.host + '\\' + v.share.name
                    + ' is missing - the NAS rewrites its share settings when shares are changed in the dashboard.'))
                    .append($('<button type="button">').text('Add the share again').on('click', function () {
                        CMV.call('share_apply', { id: v.id }, function (r) { CMV.msg(r.ok ? r.message : r.error, r.ok ? 'cmv_ok' : 'cmv_err'); CMV.reload(); });
                    }));
            } else if (!v.share.enabled) {
                box.append($('<div class="cmv_hint">').text('Not shared on the network - switch it on in Vault Options > Sharing.'));
            }
            c.append($('<button type="button" class="cmv_big">').html('&#128274;&nbsp; Lock').on('click', function () { CMV.lock(v, false); }));
            c.append($('<br>'));
            c.append($('<button type="button">').text('Test access').on('click', function () { CMV.test(v, null); }));
            c.append($('<button type="button">').html('&#9881;&nbsp; Vault Options').on('click', function () { CMV.options(v, 'sharing'); }));
        }
        var info = $('<table>');
        var row = function (k, val) { info.append($('<tr>').append($('<td>').text(k)).append($('<td>').text(val))); };
        row('Mount point', CMV.mountOf(v) + (v.mount.mode === 'auto' ? '  (automatic, only while unlocked)' : ''));
        row('Network share', v.share.enabled ? CMV.unc(v) + ' - for ' + v.share.users + (v.share.read_only ? ', read-only' : '') : 'off');
        row('Files belong to', v.user + (v.read_only ? ' - vault opens read-only' : ''));
        if (v.yubikey) row('Password', 'YubiKey (slot ' + v.yubikey.slot + (v.yubikey.serial ? ', serial ' + v.yubikey.serial : '') + ') response'
            + (v.yubikey.phrase ? ' + key phrase' : ' only'));
        $('<div class="cmv_info">').append(info).appendTo(d);
    },

    // Source / Path table: sortable by its headers, double-click copies the path, scrolls sideways when too wide
    pathSort: null,     // null = Samba by name, Samba by IP, NAS folder - until a header is clicked
    pathTable: function (rows) {
        var wrap = $('<div class="cmv_paths">');
        var t = $('<table class="cmv_list"><thead><tr><th data-key="source">Source</th><th data-key="path">Path</th></tr></thead><tbody></tbody></table>').appendTo(wrap);
        var draw = function () {
            var s = CMV.pathSort, body = t.find('tbody').empty();
            var sorted = !s ? rows : rows.slice().sort(function (a, b) {
                var x = a[s.key].toLowerCase(), y = b[s.key].toLowerCase();
                var c = x < y ? -1 : x > y ? 1 : 0;
                return c ? c * s.dir : rows.indexOf(a) - rows.indexOf(b);   // equal: original order (name before IP)
            });
            t.find('th').each(function () {
                var k = $(this).attr('data-key');
                $(this).text((k === 'source' ? 'Source' : 'Path') + (s && s.key === k ? (s.dir > 0 ? ' \u25B2' : ' \u25BC') : ''));
            });
            $.each(sorted, function (i, r) {
                $('<tr tabindex="0">').attr('title', 'Double-click to copy')
                    .append($('<td class="cmv_src">').text(r.source)).append($('<td class="cmv_mono">').text(r.path))
                    .on('dblclick', function () { CMV.copy(r.path); })
                    .on('keydown', function (e) { if (e.keyCode === 13) CMV.copy(r.path); })
                    .appendTo(body);
            });
        };
        t.find('th').on('click', function () {
            var k = $(this).attr('data-key');
            CMV.pathSort = { key: k, dir: CMV.pathSort && CMV.pathSort.key === k ? -CMV.pathSort.dir : 1 };
            draw();
        });
        draw();
        return wrap;
    },

    copy: function (text) {
        var ta = $('<textarea>').val(text).css({ position: 'fixed', left: '-1000px' }).appendTo('body');
        ta[0].select();
        try { document.execCommand('copy'); CMV.msg('Copied: ' + text, 'cmv_ok'); } catch (e) { CMV.msg(text, ''); }
        ta.remove();
    },

    showLog: function (v) {
        CMV.call('log', { id: v.id }, function (r) {
            CMV.dialog('Log of "' + v.name + '"', $('<pre class="cmv_log">').text(r.ok ? (r.log || '(empty)') : r.error), [{ text: 'Close', close: true }]);
        });
    },

    // --- unlock / lock / test ---------------------------------------------------------------------
    unlockDialog: function (v) {
        var body = $('<div>');
        body.append($('<div>').text('Enter the password for "' + v.name + '":'));
        var pf = CMV.ykNowForm(v, '');
        body.append(pf.el);
        var out = $('<div class="cmv_msg">').appendTo(body);
        var go = function () {
            var p = pf.get();
            if (p.error) { out.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
            CMV.busy(true, out, 'Unlocking... about 10 to 30 seconds' + (p.yubikey ? ' (touch the YubiKey on the NAS if it blinks)' : ''));
            CMV.unlock(v, p, function (ok, text) {
                CMV.busy(false);
                if (ok) { CMV.closeDialog(); CMV.msg(text, 'cmv_ok'); }
                else { out.text(text).attr('class', 'cmv_msg cmv_err'); pf.focus(); }
            });
        };
        pf.enter(go);
        CMV.dialog('Unlock "' + v.name + '"', body, [{ text: 'Cancel', close: true }, { text: 'Unlock', main: true, click: go }]);
        pf.focus();
    },

    // secret: { password, yubikey } (the typed password, or with the YubiKey the key phrase); done(ok, message)
    unlock: function (v, secret, done) {
        CMV.call('unlock', { id: v.id, password: secret.password, yubikey: !!secret.yubikey }, function (r) {
            if (!r.ok) { CMV.reload(); done(false, r.error); return; }
            var finish = function (st) {
                CMV.reload();
                if (st.state === 'unlocked') {
                    done(true, '"' + v.name + '" is unlocked: ' + st.mount + (st.share_active ? '  -  \\\\' + CMV.st.host + '\\' + v.share.name : '')
                        + (st.error ? '\n' + st.error : ''));
                } else {
                    done(false, st.error || 'Unlocking failed.');
                }
            };
            if (r.state.state !== 'unlocking' && r.state.state !== 'locking') { finish(r.state); return; }
            var again = function (n) {
                CMV.call('wait', { id: v.id, yubikey: !!secret.yubikey }, function (w) {
                    if (!w.ok) { CMV.reload(); done(false, w.error); return; }
                    if ((w.state.state === 'unlocking' || w.state.state === 'locking') && n > 0) again(n - 1); else finish(w.state);
                });
            };
            again(6);
        });
    },

    poll: function (id) {
        if (CMV.polling[id]) return;
        CMV.polling[id] = true;
        CMV.call('wait', { id: id }, function () { CMV.polling[id] = false; CMV.reload(); });
    },

    lock: function (v, force) {
        CMV.msg('Locking "' + v.name + '" ...', '');
        CMV.call('lock', { id: v.id, force: force }, function (r) {
            if (!r.ok && r.busy && !force) {
                CMV.reload();
                if (window.confirm(r.error + '\n\nForce lock now? Programs that still have files open lose access to them.')) CMV.lock(v, true);
                else CMV.msg(r.error, 'cmv_err');
                return;
            }
            CMV.msg(r.ok ? r.message : r.error, r.ok ? 'cmv_ok' : 'cmv_err');
            CMV.reload();
        });
    },

    test: function (v, done) {
        CMV.call('test', { id: v.id }, function (r) {
            var text = r.ok ? 'The vault opens: ' + r.info.entries + ' item(s) at its top level'
                + (r.info.free !== null ? ', ' + CMV.bytes(r.info.free) + ' free' : '') + '.' : r.error;
            if (done) done(r.ok, text); else CMV.msg(text, r.ok ? 'cmv_ok' : 'cmv_err');
        });
    },

    // --- dialog frame ---------------------------------------------------------------------------
    // buttons: [{text, click, main, close, left, id}]
    dialog: function (title, body, buttons) {
        $('#cmv_dtitle').text(title);
        $('#cmv_dbody').empty().append(body);
        var b = $('#cmv_dbuttons').empty();
        $.each(buttons || [], function (i, def) {
            var btn = $('<button type="button">').text(def.text);
            if (def.id) btn.attr('id', def.id);
            if (def.left) btn.addClass('cmv_left_btn');
            if (def.main) btn.css('font-weight', 'bold');
            btn.on('click', function () { if (def.close) CMV.closeDialog(); else if (def.click) def.click(); });
            b.append(btn);
        });
        $('#cmv_overlay').show();
    },
    closeDialog: function () { $('#cmv_overlay').hide(); $('#cmv_dbody').empty(); CMV.busy(false); CMV.ykStop(); },
    busy: function (on, out, text) {
        $('#cmv_dbuttons button').prop('disabled', !!on);
        if (on && out) out.html('<span class="cmv_spin"></span>').append(document.createTextNode(text)).attr('class', 'cmv_msg');
    },

    // --- folder picker ------------------------------------------------------------------------------
    // opts: { start, mode: 'parent'|'vault'|'mount', user, onPick(path, info) }
    picker: function (opts) {
        var box = $('<div class="cmv_pick">');
        var head = $('<div class="cmv_pickhead">').appendTo(box);
        var where = $('<div class="cmv_mono">').appendTo(head);
        var tools = $('<div style="text-align:right;width:1%;white-space:nowrap;">').appendTo(head);
        var up = $('<button type="button">').html('&#8679; Up').appendTo(tools);
        var mk = $('<button type="button">').text('New folder...').appendTo(tools);
        var list = $('<div class="cmv_pickbox">').appendTo(box);
        var table = $('<table class="cmv_list"><thead><tr><th data-key="name">Name</th><th data-key="kind">Type</th></tr></thead><tbody></tbody></table>').appendTo(list);
        var pk = { path: null, parent: null, rows: [], sel: null, sort: { key: 'name', dir: 1 } };
        var kind = function (r) { return r.share ? 'Share' : r.vault ? 'Vault' : r.empty ? 'Empty folder' : 'Folder'; };
        var pickable = function (r) {
            if (!r) return false;
            if (opts.mode === 'vault') return r.vault;
            if (opts.mode === 'mount') return !r.share && r.empty && !r.vault;
            return !r.vault;   // parent folder for a new vault
        };
        var report = function () {
            var r = pk.sel, here = pk.path ? { path: pk.path, share: false, vault: pk.vault, empty: pk.empty } : null;
            if (r && pickable(r)) opts.onPick(r.path, r);
            else if (!r && here && pickable(here)) opts.onPick(here.path, here);
            else opts.onPick('', r || here);
        };
        var draw = function () {
            var body = table.find('tbody').empty(), s = pk.sort;
            var rows = pk.rows.slice().sort(function (a, b) {
                var x = s.key === 'kind' ? kind(a) : a.name.toLowerCase(), y = s.key === 'kind' ? kind(b) : b.name.toLowerCase();
                return (x < y ? -1 : x > y ? 1 : 0) * s.dir;
            });
            table.find('th').each(function () {
                var k = $(this).attr('data-key');
                $(this).text((k === 'name' ? 'Name' : 'Type') + (s.key === k ? (s.dir > 0 ? ' ▲' : ' ▼') : ''));
            });
            $.each(rows, function (i, r) {
                var tr = $('<tr tabindex="0">').toggleClass('cmv_cur', pk.sel === r);
                tr.append($('<td>').text((r.share ? '🗄 ' : r.vault ? '🔒 ' : '📁 ') + r.name));
                tr.append($('<td class="cmv_hint">').text(kind(r)));
                tr.on('click', function () {
                    // no redraw here: that would replace the row between the two clicks of a double-click
                    pk.sel = (pk.sel === r ? null : r);
                    body.find('tr').removeClass('cmv_cur');
                    if (pk.sel) tr.addClass('cmv_cur');
                    report();
                });
                tr.on('dblclick', function () { if (!r.vault || opts.mode !== 'vault') go(r.path); });
                tr.on('keydown', function (e) { if (e.keyCode === 13) { e.preventDefault(); go(r.path); } });
                body.append(tr);
            });
            if (!rows.length) body.append($('<tr>').append($('<td colspan="2" class="cmv_hint" style="cursor:default;">')
                .text(pk.path === '' ? 'No shares found.' : 'No folders here.')));
            where.text(pk.path === '' ? 'Shares on ' + CMV.st.host : pk.path);
            up.prop('disabled', pk.path === '');
            mk.prop('disabled', pk.path === '' || opts.mode === 'vault');
        };
        var go = function (path) {
            CMV.call('browse', { path: path }, function (r) {
                if (!r.ok) { where.text(r.error); return; }
                pk.path = r.path; pk.parent = r.parent; pk.rows = r.rows; pk.sel = null; pk.vault = r.vault; pk.empty = r.empty;
                draw();
                report();
            });
        };
        table.find('th').on('click', function () {
            var k = $(this).attr('data-key');
            pk.sort = { key: k, dir: pk.sort.key === k ? -pk.sort.dir : 1 };
            draw();
        });
        up.on('click', function () { go(pk.parent === null ? '' : pk.parent); });
        mk.on('click', function () {
            var name = window.prompt('Name of the new folder in ' + pk.path + ':', '');
            if (!name) return;
            CMV.call('mkdir', { parent: pk.path, name: name, user: opts.user ? opts.user() : '' }, function (r) {
                if (!r.ok) { window.alert(r.error); return; }
                CMV.call('browse', { path: pk.path }, function (b) {
                    if (!b.ok) return;
                    pk.rows = b.rows; pk.sel = null;
                    $.each(pk.rows, function (i, row) { if (row.path === r.path) pk.sel = row; });
                    draw();
                    report();
                });
            });
        });
        go(opts.start || '');
        return box;
    },

    // --- settings fields shared by the wizards and Vault Options -----------------------------------
    userSelect: function (value) {
        var sel = $('<select>');
        $.each(CMV.st.users, function (i, u) { $('<option>').val(u.name).text(u.name + ' (group ' + u.group + ')').appendTo(sel); });
        var def = value || CMV.st.me;
        if (!sel.find('option').filter(function () { return this.value === def; }).length) def = sel.find('option').first().val();
        return sel.val(def);
    },

    // mount point (+ optional share) form; get() returns {mount, share} or null with an error shown
    mountForm: function (v, withShare) {
        var w = $('<div>'), path = v.mount.mode === 'custom' ? v.mount.path : '', autoName = v.auto_mount || (CMV.st.automount + '/' + v.name);
        w.append('<div class="cmv_hint">Where the unlocked vault appears on the NAS (like the drive letter or folder on your PC).</div>');
        var ra = $('<label class="cmv_radio"><input type="radio" name="cmv_mm" value="auto"> Automatic</label>').appendTo(w);
        $('<div class="cmv_sub cmv_hint cmv_mono">').text(autoName + '  - created when unlocking, removed when locking').appendTo(w);
        var rc = $('<label class="cmv_radio"><input type="radio" name="cmv_mm" value="custom"> Custom folder (an empty folder inside a share - the decrypted files then show up there)</label>').appendTo(w);
        var sub = $('<div class="cmv_sub">').appendTo(w);
        var chosen = $('<div class="cmv_result cmv_mono">').text(path || 'Choose an empty folder below.').appendTo(sub);
        var pickerHolder = $('<div style="margin-top:6px;">').appendTo(sub);
        var picked = path;
        var showPicker = function () {
            if (pickerHolder.children().length) return;
            pickerHolder.append(CMV.picker({ start: path ? path.replace(/\/[^\/]*$/, '') : '', mode: 'mount', user: function () { return v.user || CMV.st.me; },
                onPick: function (p, r) {
                    picked = p;
                    chosen.text(p ? p : (r && !r.empty ? 'This folder is not empty - choose or create an empty one.' : 'Choose an empty folder below.'));
                } }));
        };
        w.find('input[name=cmv_mm][value=' + v.mount.mode + ']').prop('checked', true);
        var upd = function () {
            var custom = w.find('input[name=cmv_mm]:checked').val() === 'custom';
            sub.toggle(custom);
            if (custom) showPicker();
        };
        w.find('input[name=cmv_mm]').on('change', upd);
        upd();

        var share = null;
        if (withShare) share = CMV.shareForm(v).appendTo(w);
        return {
            el: w,
            get: function () {
                var mode = w.find('input[name=cmv_mm]:checked').val() || 'auto';
                if (mode === 'custom' && !picked) return { error: 'Choose an empty folder as mount point, or use "Automatic".' };
                var r = { mount: { mode: mode, path: mode === 'custom' ? picked : '' } };
                if (share) { var s = share.data('get')(); if (s.error) return s; r.share = s; }
                return r;
            }
        };
    },

    shareForm: function (v) {
        var w = $('<div class="cmv_field" style="border-top:1px solid #eee;padding-top:10px;">');
        var on = $('<input type="checkbox">').prop('checked', !!v.share.enabled);
        $('<label class="cmv_check">').append(on).append(' Share the unlocked vault on the network (Samba)').appendTo(w);
        var sub = $('<div class="cmv_sub">').appendTo(w);
        var defName = (v.share.name || v.name || '').replace(/[^A-Za-z0-9 _.-]+/g, '_').replace(/^[^A-Za-z0-9]+/, '').substr(0, 32);
        $('<label class="cmv_l">').text('Share name').appendTo(sub);
        var name = $('<input type="text" maxlength="32">').val(defName).appendTo(sub);
        var unc = $('<div class="cmv_hint cmv_mono">').appendTo(sub);
        $('<label class="cmv_l" style="margin-top:8px;">').text('Users who may open it (NAS users, separated by commas)').appendTo(sub);
        var users = $('<input type="text">').val(v.share.users || v.user || CMV.st.me).appendTo(sub);
        var ro = $('<input type="checkbox">').prop('checked', !!v.share.read_only);
        $('<label class="cmv_check">').append(ro).append(' Read-only share').appendTo(sub);
        var br = $('<input type="checkbox">').prop('checked', v.share.browseable !== false);
        $('<label class="cmv_check">').append(br).append(' Visible when browsing the network').appendTo(sub);
        $('<div class="cmv_hint">').text('The share exists only while the vault is unlocked. Encrypted data never leaves the NAS this way - '
            + 'everyone who can open the share sees the decrypted files.').appendTo(sub);
        var upd = function () { sub.toggle(on.is(':checked')); unc.text('\\\\' + CMV.st.host + '\\' + $.trim(name.val())); };
        on.on('change', upd);
        name.on('input', upd);
        upd();
        w.data('get', function () {
            var s = { enabled: on.is(':checked'), name: $.trim(name.val()), users: $.trim(users.val()), read_only: ro.is(':checked'), browseable: br.is(':checked') };
            if (s.enabled && !/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,31}$/.test(s.name)) return { error: 'Share name: 1 to 32 letters, digits, spaces, "_", "." or "-", starting with a letter or digit.' };
            if (s.enabled && !s.users) return { error: 'Name at least one user who may open the share.' };
            return s;
        });
        return w;
    },

    // password + confirm with a strength bar; get() returns the password or null (error shown in out)
    passwordForm: function (label) {
        var w = $('<div>');
        var f1 = $('<div class="cmv_field">').appendTo(w);
        $('<label class="cmv_l">').text(label || 'Enter a new password').appendTo(f1);
        var p1 = $('<input type="password" autocomplete="new-password">').appendTo(f1);
        var meter = $('<div class="cmv_meter"><div></div></div>').appendTo(f1);
        var mtext = $('<div class="cmv_hint">').appendTo(f1);
        var f2 = $('<div class="cmv_field">').appendTo(w);
        $('<label class="cmv_l">').text('Confirm the new password').appendTo(f2);
        var p2 = $('<input type="password" autocomplete="new-password">').appendTo(f2);
        var same = $('<div class="cmv_hint">').appendTo(f2);
        var upd = function () {
            var s = CMV.strength(p1.val());
            meter.find('div').css({ width: (s.score * 25) + '%', background: ['#c62828', '#c62828', '#f9a825', '#7cb342', '#2e7d32'][s.score] });
            mtext.text(p1.val() ? s.text : 'At least ' + CMV.st.min_password + ' characters. A long passphrase of several words is best.');
            same.html(!p2.val() ? '&nbsp;' : (p1.val() === p2.val() ? '<span class="cmv_ok">The passwords match.</span>' : '<span class="cmv_err">The passwords do not match.</span>'));
        };
        p1.on('input', upd);
        p2.on('input', upd);
        upd();
        return {
            el: w,
            focus: function () { p1.trigger('focus'); },
            get: function () {
                if (p1.val().length < CMV.st.min_password) return { error: 'The password needs at least ' + CMV.st.min_password + ' characters.' };
                if (p1.val() !== p2.val()) return { error: 'The passwords do not match.' };
                return { password: p1.val() };
            }
        };
    },

    strength: function (pw) {
        if (!pw) return { score: 0, text: '' };
        var classes = 0;
        $.each([/[a-z]/, /[A-Z]/, /[0-9]/, /[^A-Za-z0-9]/], function (i, re) { if (re.test(pw)) classes++; });
        var score = pw.length < CMV.st.min_password ? 0 : pw.length < 10 ? 1 : pw.length < 14 ? 2 : pw.length < 20 ? 3 : 4;
        if (classes >= 3 && score < 4 && pw.length >= 10) score++;
        if (/^(.)\1+$/.test(pw) || /^(1234|password|qwert)/i.test(pw)) score = Math.min(score, 1);
        return { score: score, text: ['Too short', 'Weak', 'Fair', 'Good', 'Strong'][score] };
    },

    // shows the recovery key with copy / print and an "I've saved it" tick; onDone when ticked and confirmed
    recoveryBox: function (key, title) {
        var w = $('<div>');
        $('<div>').text(title || 'This is your recovery key. With it you can set a new password if you ever forget yours. '
            + 'Keep it somewhere safe, away from the vault - for example printed out.').appendTo(w);
        $('<div class="cmv_key" style="margin:12px 0;">').text(key).appendTo(w);
        $('<button type="button">').text('Copy').on('click', function () { CMV.copy(key); }).appendTo(w);
        $('<button type="button" style="margin-left:8px;">').text('Print...').on('click', function () {
            var win = window.open('', '_blank', 'width=700,height=500');
            if (!win) { CMV.msg('The browser blocked the print window.', 'cmv_err'); return; }
            win.document.write('<html><head><title>Recovery key</title></head><body style="font-family:sans-serif;padding:30px;">'
                + '<h2>Cryptomator recovery key</h2><p>Vault: ' + CMV.esc(CMV.printName || '') + '</p>'
                + '<p style="font-family:monospace;font-size:16px;line-height:28px;border:1px solid #999;padding:14px;">' + CMV.esc(key) + '</p>'
                + '<p>Anyone with this key can open the vault. Store it safely.</p></body></html>');
            win.document.close();
            win.focus();
            win.print();
        }).appendTo(w);
        $('<div class="cmv_hint" style="margin-top:10px;">').text('It is the same recovery key as in the Cryptomator desktop app; you can use it there too.').appendTo(w);
        return w;
    },

    // --- YubiKey (HMAC-SHA1 challenge-response) -------------------------------------------------
    // Everything YubiKey only shows while a key is plugged into the NAS; open dialogs follow plugging it in or out.
    ykInfo: null,          // last answer of yk_status
    ykTimer: null,
    ykListeners: [],       // { el, cb } of the forms on screen
    ykWatch: function (el, cb) {
        CMV.ykListeners.push({ el: el, cb: cb });
        if (CMV.ykTimer) return;
        var tick = function () {
            CMV.ykListeners = $.grep(CMV.ykListeners, function (l) { return $.contains(document.documentElement, l.el[0]); });
            if (!CMV.ykListeners.length && CMV.ykTimer) { CMV.ykStop(); return; }
            CMV.call('yk_present', {}, function (r) {
                if (!r.ok || !CMV.st || r.present === !!CMV.st.yubikey) return;
                CMV.st.yubikey = r.present;
                CMV.ykInfo = null;
                $.each(CMV.ykListeners.slice(), function (i, l) { if ($.contains(document.documentElement, l.el[0])) l.cb(r.present); });
            });
        };
        CMV.ykTimer = setInterval(tick, 3000);
        setTimeout(tick, 50);
    },
    ykStop: function () { if (CMV.ykTimer) clearInterval(CMV.ykTimer); CMV.ykTimer = null; CMV.ykListeners = []; },
    ykLoad: function (done) {
        CMV.call('yk_status', {}, function (r) {
            CMV.ykInfo = r.ok ? r.key : null;
            if (!r.ok && r.present === false) CMV.st.yubikey = false;
            done(CMV.ykInfo, r.ok ? '' : r.error);
        });
    },
    ykSlotText: function (info, n) {
        var s = info['slot' + n];
        if (!info.slots_known) return 'state unknown';
        if (!s.configured) return 'empty';
        return s.touch_triggered ? 'in use for typing one-time passwords (e.g. Yubico OTP)' : 'set up for challenge-response';
    },

    // The current password: typed, or with the YubiKey (for a vault set up with one) its response + the key phrase.
    // get() returns { password, yubikey } or { error }
    ykNowForm: function (v, label) {
        var w = $('<div class="cmv_yk_now">'), st = { use: true, pw: '' }, input = null, onEnter = null;
        var render = function () {
            w.empty();
            var yk = v.yubikey, key = !!(CMV.st && CMV.st.yubikey);
            if (yk && key) {
                var cb = $('<input type="checkbox" class="cmv_yk_use">').prop('checked', st.use)
                    .on('change', function () { st.use = this.checked; st.pw = ''; render(); if (input) input.trigger('focus'); });
                $('<label class="cmv_check">').append(cb).append(document.createTextNode(' Use YubiKey OTP HMAC-SHA1 challenge-response (slot ' + yk.slot + ')')).appendTo(w);
            }
            var withKey = !!(yk && key && st.use);
            input = null;
            if (withKey && !yk.phrase) {
                $('<div class="cmv_hint" style="margin:6px 0 10px 24px;">').text('No key phrase: the YubiKey\'s response is the whole password. Touch the key on the NAS if it blinks.').appendTo(w);
                return;
            }
            var f = $('<div class="cmv_field">').appendTo(w);
            if (label || withKey) $('<label class="cmv_l">').text(withKey ? 'Key phrase (it follows the YubiKey\'s response)' : label).appendTo(f);
            input = $('<input type="password" autocomplete="off" class="cmv_yk_pw">').val(st.pw).on('input', function () { st.pw = this.value; })
                .on('keydown', function (e) { if (e.keyCode === 13 && onEnter) onEnter(); }).appendTo(f);
            if (yk && !key) $('<div class="cmv_hint">').text('This vault\'s password starts with the response of a YubiKey (slot ' + yk.slot + ') - plug the key into the NAS, or type the whole password.').appendTo(w);
        };
        render();
        CMV.ykWatch(w, render);
        return {
            el: w,
            focus: function () { if (input) input.trigger('focus').trigger('select'); },
            enter: function (fn) { onEnter = fn; },
            clear: function () { st.pw = ''; if (input) input.val(''); },
            get: function () {
                var withKey = !!(v.yubikey && CMV.st.yubikey && st.use);
                if (withKey) {
                    if (v.yubikey.phrase && !st.pw) return { error: 'Enter the key phrase.' };
                    return { password: v.yubikey.phrase ? st.pw : '', yubikey: true };
                }
                if (!st.pw) return { error: 'Please enter the password.' };
                return { password: st.pw, yubikey: false };
            }
        };
    },

    // A new password: typed (with confirmation and strength), or - with a YubiKey plugged in - the key's response to
    // the vault's own challenge, optionally followed by a key phrase. Sets up a slot of the key if needed.
    // get() returns { password, yubikey: { slot } | null } or { error }
    ykNewForm: function (label) {
        var w = $('<div class="cmv_yk_new">');
        var plain = CMV.passwordForm(label);
        var head = $('<div>').appendTo(w), box = $('<div class="cmv_sub cmv_yk_box">').appendTo(w);
        w.append(plain.el);
        var st = { use: false, slot: 2, mode: '', seedMode: 'gen', seed: '', touch: false, replace: false, phrase: false, p1: '', p2: '', loading: false, error: '' };
        var out = function () { return $('<div class="cmv_msg">'); };
        var load = function () {
            st.loading = true; st.error = '';
            CMV.ykLoad(function (info, err) { st.loading = false; st.error = err; render(); });
        };
        var newSeed = function (done) { CMV.call('yk_seed', {}, function (r) { if (r.ok) st.seed = r.seed; done(); }); };
        var render = function () {
            head.empty(); box.empty();
            var key = !!(CMV.st && CMV.st.yubikey);
            if (!key) { st.use = false; plain.el.show(); return; }
            var cb = $('<input type="checkbox" class="cmv_yk_use">').prop('checked', st.use).on('change', function () {
                st.use = this.checked;
                render();
            });
            $('<label class="cmv_check">').append(cb).append(' Use YubiKey OTP HMAC-SHA1 challenge-response').appendTo(head);
            plain.el.toggle(!st.use);
            if (!st.use) return;
            var info = CMV.ykInfo;
            if (!info && !st.loading && !st.error) load();
            if (st.loading) { box.append('<div><span class="cmv_spin"></span>Reading the YubiKey...</div>'); return; }
            if (!info) {
                box.append($('<div class="cmv_err">').text(st.error || 'The YubiKey could not be read.'))
                    .append($('<button type="button">').text('Try again').on('click', load));
                return;
            }
            $('<div class="cmv_hint">').text('YubiKey ' + info.version + (info.serial ? ', serial ' + info.serial : '') + ' (plugged into the NAS)').appendTo(box);
            $('<div class="cmv_hint">').text('The dashboard reports it as an "Unsupported USB Device" (code 1120): that only means the NAS cannot use it '
                + 'as a drive. It does not affect the key - you can delete the notification.').appendTo(box);
            // slot
            var sf = $('<div class="cmv_field">').appendTo(box);
            $('<label class="cmv_l">').text('Slot').appendTo(sf);
            $.each([2, 1], function (i, n) {
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_slot">').val(n).prop('checked', st.slot === n).on('change', function () {
                    st.slot = n; st.mode = ''; st.replace = false; render();
                })).append(document.createTextNode(' Slot ' + n + (n === 2 ? ' (long touch)' : ' (short touch)') + ' - ' + CMV.ykSlotText(info, n))).appendTo(sf);
            });
            var s = info['slot' + st.slot], chal = s.configured && !s.touch_triggered;
            if (!st.mode) st.mode = chal ? 'use' : 'config';
            if (chal) {
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_mode">').val('use').prop('checked', st.mode === 'use')
                    .on('change', function () { st.mode = 'use'; render(); })).append(' Use its current setting').appendTo(box);
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_mode">').val('config').prop('checked', st.mode === 'config')
                    .on('change', function () { st.mode = 'config'; render(); })).append(' Configure it with a new seed').appendTo(box);
            }
            if (st.mode === 'config') {
                var c = $('<div class="cmv_sub cmv_yk_cfg">').appendTo(box);
                if (s.configured) {
                    $('<div class="cmv_warn">').text(chal
                        ? 'This replaces the slot\'s secret: vaults (or other programs) that use this slot now cannot open with it any more - change their password first.'
                        : 'Slot ' + st.slot + ' is used for typing one-time passwords (often Yubico OTP, set at the factory). Configuring it replaces that for good.').appendTo(c);
                    $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_replace">').prop('checked', st.replace)
                        .on('change', function () { st.replace = this.checked; })).append(' Replace what is in slot ' + st.slot).appendTo(c);
                }
                $('<label class="cmv_l" style="margin-top:8px;display:block;">').text('Seed (the 20-byte secret the key keeps)').appendTo(c);
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_seed">').prop('checked', st.seedMode === 'gen').on('change', function () {
                    st.seedMode = 'gen'; st.seed = ''; render();
                })).append(' Generate a seed').appendTo(c);
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_seed">').prop('checked', st.seedMode === 'enter').on('change', function () {
                    st.seedMode = 'enter'; st.seed = ''; render();
                })).append(' Enter a seed (40 hex digits, e.g. to set up a second key the same way)').appendTo(c);
                if (st.seedMode === 'gen') {
                    if (!st.seed) { newSeed(render); c.append('<div><span class="cmv_spin"></span></div>'); }
                    else {
                        $('<div class="cmv_key cmv_yk_seedtext" style="margin:6px 0;">').text(st.seed.replace(/(.{8})/g, '$1 ').trim()).appendTo(c);
                        $('<button type="button">').text('Copy').on('click', function () { CMV.copy(st.seed); }).appendTo(c);
                        $('<button type="button" style="margin-left:8px;">').text('Another seed').on('click', function () { st.seed = ''; render(); }).appendTo(c);
                    }
                } else {
                    $('<input type="text" class="cmv_mono cmv_yk_seedin" maxlength="60" spellcheck="false" style="width:100%;padding:6px;border:1px solid #ccc;margin:6px 0;">')
                        .val(st.seed).on('input', function () { st.seed = this.value; }).appendTo(c);
                }
                $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_touch">').prop('checked', st.touch)
                    .on('change', function () { st.touch = this.checked; }))
                    .append(' Require a touch of the key for every use (someone must be at the NAS to unlock)').appendTo(c);
                $('<div class="cmv_hint">').text('Keep the seed somewhere safe, away from the NAS: with it you can set up a spare YubiKey for the same vaults. '
                    + 'The app does not store it.').appendTo(c);
                var o = out().appendTo(c);
                $('<button type="button" class="cmv_yk_program">').text('Configure slot ' + st.slot).on('click', function () {
                    var seed = st.seed.replace(/\s+/g, '').toLowerCase();
                    if (!/^[0-9a-f]{40}$/.test(seed)) { o.text('The seed must be 40 hex digits (0-9, a-f).').attr('class', 'cmv_msg cmv_err'); return; }
                    if (s.configured && !st.replace) { o.text('Tick "Replace what is in slot ' + st.slot + '" first.').attr('class', 'cmv_msg cmv_err'); return; }
                    var btn = $(this).prop('disabled', true);
                    o.html('<span class="cmv_spin"></span>').append(document.createTextNode('Writing slot ' + st.slot + ' and testing it'
                        + (st.touch ? ' - touch the YubiKey on the NAS when it blinks' : '') + '...')).attr('class', 'cmv_msg');
                    CMV.call('yk_program', { slot: st.slot, seed: seed, touch: st.touch, overwrite: !!s.configured }, function (r) {
                        btn.prop('disabled', false);
                        if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                        st.mode = 'use'; st.seed = ''; st.replace = false;
                        CMV.ykLoad(function () { render(); box.find('.cmv_yk_done').text(r.message).show(); });
                    });
                }).appendTo(c);
                return;     // the password is set up once the slot is ready
            }
            $('<div class="cmv_ok cmv_yk_done" style="display:none;margin:6px 0;">').appendTo(box);
            // how the password is built
            var pf = $('<div class="cmv_field">').appendTo(box);
            $('<label class="cmv_l">').text('The vault\'s password').appendTo(pf);
            $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_phrase">').prop('checked', !st.phrase)
                .on('change', function () { st.phrase = false; render(); })).append(' The YubiKey\'s response only').appendTo(pf);
            $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_phrase" class="cmv_yk_withphrase">').prop('checked', st.phrase)
                .on('change', function () { st.phrase = true; render(); })).append(' The YubiKey\'s response + a key phrase').appendTo(pf);
            if (st.phrase) {
                var f1 = $('<div class="cmv_field cmv_sub">').appendTo(box);
                $('<label class="cmv_l">').text('Key phrase').appendTo(f1);
                $('<input type="password" autocomplete="new-password" class="cmv_yk_p1">').val(st.p1).on('input', function () { st.p1 = this.value; }).appendTo(f1);
                var f2 = $('<div class="cmv_field cmv_sub">').appendTo(box);
                $('<label class="cmv_l">').text('Confirm the key phrase').appendTo(f2);
                $('<input type="password" autocomplete="new-password" class="cmv_yk_p2">').val(st.p2).on('input', function () { st.p2 = this.value; }).appendTo(f2);
            }
            $('<div class="cmv_hint">').text('Password = the response of slot ' + st.slot + ' to this vault\'s own challenge (40 characters)'
                + (st.phrase ? ' followed by the key phrase' : '') + '. To open the vault, the YubiKey must be plugged into the NAS'
                + (st.phrase ? ' and you need the key phrase' : '') + '.').appendTo(box);
        };
        render();
        CMV.ykWatch(w, function () { st.error = ''; render(); });
        return {
            el: w,
            focus: function () { if (st.use) box.find('input:visible').first().trigger('focus'); else plain.focus(); },
            get: function () {
                if (!st.use || !CMV.st.yubikey) { var p = plain.get(); return p.error ? p : { password: p.password, yubikey: null }; }
                var info = CMV.ykInfo;
                if (!info) return { error: 'The YubiKey could not be read.' };
                var s = info['slot' + st.slot];
                if (st.mode !== 'use' || !s.configured || s.touch_triggered) return { error: 'Configure slot ' + st.slot + ' of the YubiKey first (button "Configure slot ' + st.slot + '").' };
                if (st.phrase) {
                    if (!st.p1) return { error: 'Enter a key phrase, or choose "The YubiKey\'s response only".' };
                    if (st.p1 !== st.p2) return { error: 'The key phrases do not match.' };
                }
                return { password: st.phrase ? st.p1 : '', yubikey: { slot: st.slot } };
            }
        };
    },

    // how to open a vault set up with a YubiKey on a computer (Cryptomator desktop has no YubiKey support)
    ykElsewhere: function (v) {
        var yk = v.yubikey, w = $('<div style="margin-top:18px;border-top:1px solid #eee;padding-top:12px;">');
        $('<div>').text('Opening this vault on a computer: plug the YubiKey in there and get its response with Yubico\'s ykman, then type it'
            + (yk.phrase ? ' followed by the key phrase' : '') + ' as the password:').appendTo(w);
        var cmd = 'ykman otp calculate ' + yk.slot + ' ' + yk.challenge;
        $('<div class="cmv_key cmv_mono" style="margin:8px 0;word-break:break-all;font-size:12px;">').text(cmd).appendTo(w);
        $('<button type="button">').text('Copy').on('click', function () { CMV.copy(cmd); }).appendTo(w);
        $('<div class="cmv_hint" style="margin-top:6px;">').text('Without the key: the response is HMAC-SHA1 of this challenge with the seed '
            + '(openssl: echo -n CHALLENGE | xxd -r -p | openssl dgst -sha1 -mac HMAC -macopt hexkey:SEED).').appendTo(w);
        return w;
    },

    // --- Create New Vault wizard ---------------------------------------------------------------
    create: function () {
        var data = { name: '', parent: '', user: CMV.st.me };
        var pv = { id: '', name: '', path: '', user: CMV.st.me, mount: { mode: 'auto', path: '' }, share: { enabled: false, name: '', users: '' } };
        var steps = ['Name', 'Storage location', 'Mount point', 'Password', 'Recovery key', 'Test'];
        var stepline = function (n) {
            return $('<div class="cmv_steps">').html($.map(steps, function (s, i) { return i === n ? '<b>' + s + '</b>' : s; }).join(' &rsaquo; '));
        };
        var out = function () { return $('<div class="cmv_msg">'); };

        var step1 = function () {
            var b = $('<div>').append(stepline(0));
            $('<div class="cmv_field">').append($('<label class="cmv_l">').text('Choose a name for the vault')).append(
                $('<input type="text" maxlength="64" id="cmv_w_name">').val(data.name)).appendTo(b);
            $('<div class="cmv_field">').append($('<label class="cmv_l">').text('The vault\'s files belong to (as if copied over the network by this user)'))
                .append(CMV.userSelect(data.user).attr('id', 'cmv_w_user')).appendTo(b);
            var o = out().appendTo(b);
            var next = function () {
                var n = $.trim($('#cmv_w_name').val());
                if (!n || /[\/\\:*?"<>|]/.test(n) || n === '.' || n === '..' || n.charAt(0) === '.') {
                    o.text('Please enter a name without / \\ : * ? " < > | (and not starting with a dot).').attr('class', 'cmv_msg cmv_err');
                    return;
                }
                data.name = n; pv.name = n;
                data.user = $('#cmv_w_user').val(); pv.user = data.user;
                step2();
            };
            CMV.dialog('Add Vault', b, [{ text: 'Cancel', close: true }, { text: 'Next', main: true, click: next }]);
            $('#cmv_w_name').on('keydown', function (e) { if (e.keyCode === 13) next(); }).trigger('focus');
        };

        var step2 = function () {
            var b = $('<div>').append(stepline(1));
            $('<div>').text('Where should the encrypted files of your vault be stored? Choose a share or a folder in it.').appendTo(b);
            var res = $('<div class="cmv_result cmv_mono">');
            var picked = data.parent;
            b.append($('<div style="margin-top:10px;">').append(CMV.picker({ start: data.parent, mode: 'parent', user: function () { return data.user; },
                onPick: function (p) {
                    picked = p;
                    res.text(p ? 'The vault will be created as: ' + p + '/' + data.name : 'Choose a folder (not a vault) above.');
                } })));
            b.append(res);
            $('<div class="cmv_hint" style="margin-top:6px;">').text('Tip: use a private share. Everyone who can open the share can delete the vault, '
                + 'although they cannot read it.').appendTo(b);
            var o = out().appendTo(b);
            CMV.dialog('Add Vault', b, [{ text: 'Back', left: true, click: step1 }, { text: 'Cancel', close: true }, { text: 'Next', main: true, click: function () {
                if (!picked) { o.text('Choose a folder for the vault.').attr('class', 'cmv_msg cmv_err'); return; }
                data.parent = picked;
                pv.path = picked + '/' + data.name;
                step3();
            } }]);
        };

        var step3 = function () {
            var b = $('<div>').append(stepline(2));
            pv.auto_mount = CMV.st.automount + '/' + data.name.replace(/[^A-Za-z0-9._ -]+/g, '_');
            var form = CMV.mountForm(pv, true);
            b.append(form.el);
            var o = out().appendTo(b);
            CMV.dialog('Add Vault', b, [{ text: 'Back', left: true, click: step2 }, { text: 'Cancel', close: true }, { text: 'Next', main: true, click: function () {
                var r = form.get();
                if (r.error) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                pv.mount = r.mount; pv.share = r.share;
                step4();
            } }]);
        };

        var step4 = function () {
            var b = $('<div>').append(stepline(3));
            var pf = CMV.ykNewForm('Choose a password for "' + data.name + '"');
            b.append(pf.el);
            var f = $('<div class="cmv_field">').appendTo(b);
            $('<div>').text('Create a recovery key? It lets you get back into the vault if you forget the password.').appendTo(f);
            f.append('<label class="cmv_radio"><input type="radio" name="cmv_rk" value="1" checked> Yes please, better safe than sorry (recommended)</label>');
            f.append('<label class="cmv_radio"><input type="radio" name="cmv_rk" value="0"> No thanks, I will not lose my password</label>');
            var o = out().appendTo(b);
            var create = function () {
                var p = pf.get();
                if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
                var withKey = b.find('input[name=cmv_rk]:checked').val() === '1';
                CMV.busy(true, o, 'Creating the vault... this takes about 10 to 20 seconds on the NAS.');
                CMV.call('create', { name: data.name, parent: data.parent, user: data.user, password: p.password, yubikey: p.yubikey || null,
                    recovery_key: withKey, mount: pv.mount, share: pv.share }, function (r) {
                    CMV.busy(false);
                    if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                    pv.id = r.id;
                    CMV.cur = r.id;
                    CMV.reload();
                    var secret = { password: p.password, yubikey: !!p.yubikey };
                    if (withKey && r.recovery_key) step5(r.recovery_key, secret); else step6(secret);
                });
            };
            CMV.dialog('Add Vault', b, [{ text: 'Back', left: true, click: step3 }, { text: 'Cancel', close: true }, { text: 'Create Vault', main: true, click: create }]);
            pf.focus();
        };

        var step5 = function (key, password) {
            var b = $('<div>').append(stepline(4));
            CMV.printName = data.name;
            b.append(CMV.recoveryBox(key));
            var tick = $('<input type="checkbox">');
            $('<label class="cmv_check" style="margin-top:14px;display:block;">').append(tick).append(' I have made a secure backup of this recovery key').appendTo(b);
            CMV.dialog('Add Vault', b, [{ text: 'Next', main: true, id: 'cmv_rk_next', click: function () { step6(password); } }]);
            $('#cmv_rk_next').prop('disabled', true);
            tick.on('change', function () { $('#cmv_rk_next').prop('disabled', !tick.is(':checked')); });
        };

        var step6 = function (password) {
            var b = $('<div>').append(stepline(5));
            $('<div>').html('<b class="cmv_ok">The vault "' + CMV.esc(data.name) + '" was created.</b>').appendTo(b);
            $('<div class="cmv_mono cmv_hint">').text(pv.path).appendTo(b);
            var list = $('<div style="margin-top:14px;line-height:26px;">').appendTo(b);
            var line = function (text) { var d = $('<div>').html('<span class="cmv_spin"></span>').append(document.createTextNode(text)); list.append(d); return d; };
            var done = function (d, ok, text) { d.empty().html(ok ? '<span class="cmv_ok">&#10004;</span> ' : '<span class="cmv_err">&#10008;</span> ').append(document.createTextNode(text)); };
            var o = out().appendTo(b);
            CMV.dialog('Add Vault', b, [{ text: 'Done', id: 'cmv_t_done', close: true }, { text: 'Lock vault', id: 'cmv_t_lock', click: function () {
                CMV.closeDialog(); CMV.lock(CMV.vault(pv.id) || pv, false);
            } }]);
            $('#cmv_t_done, #cmv_t_lock').prop('disabled', true);
            var l1 = line('Unlocking with the new password (about 10 to 30 seconds)' + (password.yubikey ? ' - with the YubiKey' : '') + '...');
            CMV.unlock(pv, password, function (ok, text) {
                $('#cmv_t_done').prop('disabled', false);
                if (!ok) { done(l1, false, 'Unlocking failed: ' + text); return; }
                done(l1, true, 'Unlocked: ' + text.replace(/^"[^"]*" is unlocked: /, ''));
                var l2 = line('Opening the vault...');
                CMV.test(CMV.vault(pv.id) || pv, function (ok2, t2) {
                    done(l2, ok2, t2);
                    $('#cmv_t_lock').prop('disabled', false);
                    o.text('You can keep the vault unlocked (Done) or lock it again.').attr('class', 'cmv_msg');
                });
            });
        };

        step1();
    },

    // --- Open Existing Vault ---------------------------------------------------------------------
    openExisting: function () {
        var picked = '', user = CMV.st.me;
        var b = $('<div>');
        $('<div>').text('Choose the vault folder (the one that holds vault.cryptomator) - vaults are marked with a lock.').appendTo(b);
        var res = $('<div class="cmv_result cmv_mono">').text('No vault chosen yet.');
        b.append($('<div style="margin-top:10px;">').append(CMV.picker({ mode: 'vault', onPick: function (p) {
            picked = p;
            res.text(p ? p : 'This is not a vault folder - open the folder that contains the vault, then click the vault.');
        } }))).append(res);
        var o = $('<div class="cmv_msg">').appendTo(b);
        var settings = function () {
            var pv = { id: '', name: picked.replace(/^.*\//, ''), path: picked, user: user, mount: { mode: 'auto', path: '' }, share: { enabled: false, name: '', users: '' } };
            pv.auto_mount = CMV.st.automount + '/' + pv.name.replace(/[^A-Za-z0-9._ -]+/g, '_');
            var c = $('<div>');
            $('<div class="cmv_field">').append($('<label class="cmv_l">').text('The vault\'s files belong to')).append(CMV.userSelect(user).attr('id', 'cmv_o_user')).appendTo(c);
            var form = CMV.mountForm(pv, true);
            c.append(form.el);
            var o2 = $('<div class="cmv_msg">').appendTo(c);
            CMV.dialog('Open Existing Vault', c, [{ text: 'Back', left: true, click: CMV.openExisting }, { text: 'Cancel', close: true },
                { text: 'Add Vault', main: true, click: function () {
                    var r = form.get();
                    if (r.error) { o2.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.call('add_existing', { path: picked, user: $('#cmv_o_user').val(), mount: r.mount, share: r.share }, function (a) {
                        if (!a.ok) { o2.text(a.error).attr('class', 'cmv_msg cmv_err'); return; }
                        CMV.closeDialog();
                        CMV.cur = a.id;
                        CMV.msg(a.message + ' Click "Unlock..." to open it.', 'cmv_ok');
                        CMV.reload();
                    });
                } }]);
        };
        CMV.dialog('Open Existing Vault', b, [{ text: 'Cancel', close: true }, { text: 'Next', main: true, click: function () {
            if (!picked) { o.text('Choose a vault folder.').attr('class', 'cmv_msg cmv_err'); return; }
            settings();
        } }]);
    },

    // --- Recover Existing Vault (new password with the recovery key) -----------------------------
    recover: function (v) {
        if (!v) {
            // like the desktop app: pick the vault folder first; vaults not in the list are added
            var picked = '';
            var b = $('<div>');
            $('<div>').text('Choose the vault whose password you lost. You need its recovery key (44 words).').appendTo(b);
            var res = $('<div class="cmv_result cmv_mono">').text('No vault chosen yet.');
            b.append($('<div style="margin-top:10px;">').append(CMV.picker({ mode: 'vault', onPick: function (p) { picked = p; res.text(p || 'Not a vault folder.'); } }))).append(res);
            var o = $('<div class="cmv_msg">').appendTo(b);
            CMV.dialog('Recover Existing Vault', b, [{ text: 'Cancel', close: true }, { text: 'Next', main: true, click: function () {
                if (!picked) { o.text('Choose a vault folder.').attr('class', 'cmv_msg cmv_err'); return; }
                var known = null;
                $.each(CMV.st.vaults, function (i, x) { if (x.path === picked) known = x; });
                if (known) { CMV.recover(known); return; }
                CMV.call('add_existing', { path: picked, user: CMV.st.me }, function (a) {
                    if (!a.ok) { o.text(a.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.cur = a.id;
                    CMV.reload(function () { CMV.recover(CMV.vault(a.id)); });
                });
            } }]);
            return;
        }
        var c = $('<div>');
        $('<div>').text('Vault "' + v.name + '" - ' + v.path).appendTo(c);
        var f = $('<div class="cmv_field">').appendTo(c);
        $('<label class="cmv_l">').text('Recovery key (44 words)').appendTo(f);
        var key = $('<textarea spellcheck="false">').appendTo(f);
        var pf = CMV.ykNewForm('New password');
        c.append(pf.el);
        var o = $('<div class="cmv_msg">').appendTo(c);
        CMV.dialog('Recover "' + v.name + '"', c, [{ text: 'Cancel', close: true }, { text: 'Set new password', main: true, click: function () {
            var words = $.trim(key.val()).split(/\s+/);
            if (words.length !== 44) { o.text('A recovery key has 44 words - this has ' + (key.val().trim() ? words.length : 0) + '.').attr('class', 'cmv_msg cmv_err'); return; }
            var p = pf.get();
            if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
            CMV.busy(true, o, 'Checking the recovery key and setting the new password (about 10 to 20 seconds)...');
            CMV.call('recover', { id: v.id, recovery_key: words.join(' '), new: p.password, new_yubikey: p.yubikey || null }, function (r) {
                CMV.busy(false);
                if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                CMV.closeDialog();
                CMV.msg(r.message, 'cmv_ok');
                CMV.reload();
            });
        } }]);
        key.trigger('focus');
    },

    // --- Vault Options ---------------------------------------------------------------------------
    options: function (v, tab) {
        var unlocked = v.status.state !== 'locked';
        var c = $('<div>');
        var tabs = $('<div class="cmv_tabs">').appendTo(c);
        var pane = $('<div>').appendTo(c);
        var o = $('<div class="cmv_msg">').appendTo(c);
        var save = null;
        var names = { general: 'General', mounting: 'Mounting', sharing: 'Sharing', password: 'Password', recovery: 'Recovery Key' };
        var show = function (t) {
            tab = t;
            tabs.find('span').each(function () { $(this).toggleClass('cmv_tabon', $(this).attr('data-t') === t); });
            pane.empty(); o.html('&nbsp;').attr('class', 'cmv_msg'); save = null;
            CMV.ykStop();
            if (t === 'general') {
                $('<div class="cmv_field">').append($('<label class="cmv_l">').text('Vault name (in this list)'))
                    .append($('<input type="text" maxlength="64" id="cmv_op_name">').val(v.name)).appendTo(pane);
                $('<div class="cmv_field">').append($('<label class="cmv_l">').text('The vault\'s files belong to'))
                    .append(CMV.userSelect(v.user).attr('id', 'cmv_op_user')).appendTo(pane);
                var ro = $('<input type="checkbox" id="cmv_op_ro">').prop('checked', !!v.read_only);
                $('<label class="cmv_check">').append(ro).append(' Unlock read-only (nothing in the vault can be changed)').appendTo(pane);
                $('<div class="cmv_hint cmv_mono">').text('Storage location: ' + v.path).appendTo(pane);
                if (unlocked) { pane.find('input,select').prop('disabled', true); o.text('Lock the vault to change these settings.').attr('class', 'cmv_msg cmv_warn'); }
                else save = function () { return { name: $.trim($('#cmv_op_name').val()), user: $('#cmv_op_user').val(), read_only: $('#cmv_op_ro').is(':checked') }; };
            } else if (t === 'mounting') {
                var form = CMV.mountForm(v, false);
                pane.append(form.el);
                if (unlocked) { pane.find('input,button').prop('disabled', true); o.text('Lock the vault to change its mount point.').attr('class', 'cmv_msg cmv_warn'); }
                else save = function () { return form.get(); };
            } else if (t === 'sharing') {
                var sf = CMV.shareForm(v);
                pane.append(sf);
                if (unlocked) $('<div class="cmv_hint">').text('The vault is unlocked: saving changes the share right away.').appendTo(pane);
                save = function () { var s = sf.data('get')(); return s.error ? s : { share: s }; };
            } else if (t === 'password') {
                var cur = CMV.ykNowForm(v, 'Current password');
                pane.append(cur.el);
                var pf = CMV.ykNewForm('New password');
                pane.append(pf.el);
                $('<button type="button">').text('Change Password').on('click', function () {
                    var c0 = cur.get(), p = pf.get();
                    if (c0.error) { o.text(c0.error.replace('the password', 'the current password')).attr('class', 'cmv_msg cmv_err'); return; }
                    if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.busy(true, o, 'Changing the password (about 15 to 30 seconds)' + (c0.yubikey || p.yubikey ? ' - touch the YubiKey on the NAS if it blinks' : '') + '...');
                    CMV.call('change_password', { id: v.id, old: c0.password, old_yubikey: !!c0.yubikey, new: p.password, new_yubikey: p.yubikey || null }, function (r) {
                        CMV.busy(false);
                        if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                        CMV.reload(function () { v = CMV.vault(v.id) || v; show('password'); o.text(r.message).attr('class', 'cmv_msg cmv_ok'); });
                    });
                }).appendTo(pane);
                $('<div class="cmv_hint" style="margin-top:10px;">').text('Unlocked vaults keep working; the new password is needed from the next unlock.').appendTo(pane);
                if (v.yubikey) pane.append(CMV.ykElsewhere(v));
            } else if (t === 'recovery') {
                $('<div>').text('Show the recovery key of this vault (needs the password):').appendTo(pane);
                var pw = CMV.ykNowForm(v, '');
                pane.append(pw.el);
                var keyBox = $('<div style="margin-top:12px;">');
                $('<button type="button">').text('Display Recovery Key').on('click', function () {
                    var p = pw.get();
                    if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.busy(true, o, 'Reading the recovery key...');
                    CMV.call('recovery_key', { id: v.id, password: p.password, yubikey: !!p.yubikey }, function (r) {
                        CMV.busy(false);
                        pw.clear();
                        if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                        o.html('&nbsp;');
                        CMV.printName = v.name;
                        keyBox.empty().append(CMV.recoveryBox(r.recovery_key));
                    });
                }).appendTo(pane);
                keyBox.appendTo(pane);
                pw.enter(function () { pane.find('button').first().trigger('click'); });
                $('<div style="margin-top:22px;border-top:1px solid #eee;padding-top:12px;">').text('Forgot the password? ')
                    .append($('<button type="button">').text('Reset Password with the Recovery Key...').prop('disabled', unlocked)
                        .on('click', function () { CMV.recover(v); })).appendTo(pane);
            }
            var btns = [{ text: 'Close', close: true }];
            if (save) btns.push({ text: 'Save', main: true, click: function () {
                var d = save();
                if (d.error) { o.text(d.error).attr('class', 'cmv_msg cmv_err'); return; }
                d.id = v.id;
                CMV.call('save', d, function (r) {
                    o.text(r.ok ? r.message : r.error).attr('class', 'cmv_msg ' + (r.ok ? 'cmv_ok' : 'cmv_err'));
                    if (r.ok) CMV.reload(function () { v = CMV.vault(v.id) || v; });
                });
            } });
            $('#cmv_dbuttons').empty();
            $.each(btns, function (i, def) {
                $('<button type="button">').text(def.text).css('font-weight', def.main ? 'bold' : '')
                    .on('click', function () { if (def.close) CMV.closeDialog(); else def.click(); }).appendTo('#cmv_dbuttons');
            });
        };
        $.each(names, function (k, label) { $('<span>').attr('data-t', k).text(label).on('click', function () { show(k); }).appendTo(tabs); });
        CMV.dialog('Vault Options - ' + v.name, c, []);
        show(tab || 'general');
    },

    // --- start ------------------------------------------------------------------------------------
    init: function () {
        // the dialog must sit above the dashboard, so it is moved to <body> (a copy from an earlier visit is removed)
        $('body').children('.cmv_dlgwrap').remove();
        $('#cmv .cmv_dlgwrap').appendTo('body');
        CMV.reload();
        $('#cmv, .cmv_dlgwrap').on('click keydown input change', function () { CMV.touch(); });
        $('#cmv_overlay').on('keydown', function (e) { if (e.keyCode === 27 && !$('#cmv_dbuttons button:disabled').length) CMV.closeDialog(); });

        // vault list: click = show, Space / tick box = tick, header = sort
        $('#cmv_vaults').on('click', 'tbody tr[data-id]', function (e) {
            if ($(e.target).is('input')) return;
            CMV.select($(this).attr('data-id'));
        });
        $('#cmv_vaults').on('keydown', 'tbody tr[data-id]', function (e) {
            if ((e.key === ' ' || e.keyCode === 32) && e.target === this) { e.preventDefault(); CMV.setTick($(this), !CMV.tick[$(this).attr('data-id')]); }
            else if (e.keyCode === 13) CMV.select($(this).attr('data-id'));
            else if (e.keyCode === 40) $(this).next('tr').trigger('focus');
            else if (e.keyCode === 38) $(this).prev('tr').trigger('focus');
        });
        $('#cmv_vaults').on('change', 'input.cmv_tickbox', function () { CMV.setTick($(this).closest('tr'), this.checked); });
        $('#cmv_vaults th[data-key]').on('click', function () {
            var k = $(this).attr('data-key');
            CMV.sort = { key: k, dir: CMV.sort.key === k ? -CMV.sort.dir : 1 };
            CMV.fill();
        });

        // + menu and - button
        $('#cmv_add').on('click', function (e) { e.stopPropagation(); $('#cmv_menu').toggle(); $('#cmv_menu div').first().trigger('focus'); });
        $(document).off('click.cmv').on('click.cmv', function () { $('#cmv_menu').hide(); });
        $('#cmv_menu div').on('click keydown', function (e) {
            if (e.type === 'keydown' && e.keyCode !== 13 && e.keyCode !== 32) {
                if (e.keyCode === 27) $('#cmv_menu').hide();
                return;
            }
            e.preventDefault();
            $('#cmv_menu').hide();
            var what = $(this).attr('data-do');
            if (!CMV.st || !CMV.st.users.length) { CMV.msg('No NAS users found - create a user in the dashboard first.', 'cmv_err'); return; }
            if (what === 'create') CMV.create(); else if (what === 'open') CMV.openExisting(); else CMV.recover(null);
        });
        $('#cmv_remove').on('click', CMV.removeVaults);
        $('#cmv_refresh').on('click', function () { CMV.msg('', ''); CMV.reload(); });
    }
};

// called by the dashboard after it has inserted this page
function page_load() { CMV.init(); }
</script>
<?php endif; ?>
</div>
