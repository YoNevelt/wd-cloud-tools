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
.cmv_root #cmv_count { white-space: nowrap; }
.cmv_root .cmv_dis { color: #999; cursor: default; }
.cmv_root button.cmv_danger { background: #fdecea; border: 1px solid #e0938c; color: #b3261e; }
.cmv_root button.cmv_danger:hover:not(:disabled) { background: #f9d6d2; }
.cmv_root button.cmv_danger:disabled { background: #f6f6f6; border-color: #ddd; color: #aaa; }
.cmv_root .cmv_keywarn { display: flex; gap: 10px; align-items: flex-start; margin: 2px 0 6px 0; line-height: 20px; }
.cmv_root .cmv_keywarn svg { flex: 0 0 auto; margin-top: 2px; }
.cmv_root .cmv_keywarn p { margin: 0 0 6px 0; }
.cmv_root .cmv_ykinfo .cmv_keywarn { margin-top: 4px; }
.cmv_root .cmv_field select.cmv_yk_keysel { max-width: 100%; }
.cmv_root .cmv_note { position: relative; background: #f7f7f7; border: 1px solid #e4e4e4; padding: 6px 28px 6px 10px; margin: 6px 0; }
.cmv_root .cmv_note .cmv_x { position: absolute; right: 4px; top: 2px; border: 0; background: none; font-size: 16px; line-height: 18px; padding: 2px 6px; cursor: pointer; color: #777; min-width: 0; }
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
.cmv_root .cmv_dtitle { font-size: 18px; padding: 16px 22px; border-bottom: 1px solid #e4e4e4; cursor: move; user-select: none; }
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
.cmv_root .cmv_frame { position: relative; border: 1px solid #ccc; border-radius: 3px; padding: 14px 14px 4px 14px; margin: 18px 0 12px 0; }
.cmv_root .cmv_frame_t { position: absolute; top: -11px; left: 10px; padding: 0 6px; background: #fff; color: #555; line-height: 20px; }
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

    // Working in this app keeps the dashboard login alive, as working in the dashboard does: the dashboard's idle
    // timer is restarted (at most every 15 s; not while the dashboard holds it, e.g. during a firmware update),
    // and after a minute without a request to the NAS a short one refreshes the login there too - the dashboard
    // checks that every 4 minutes and logs out when it has expired.
    lastAsk: 0,
    touch: function () {
        var now = new Date().getTime();
        if (now - CMV.lastTouch < 15000) return;
        CMV.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    },
    activity: function () {
        CMV.touch();
        if (new Date().getTime() - CMV.lastAsk >= 60000) CMV.call('keepalive', {}, function () {});
    },
    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        CMV.lastAsk = new Date().getTime();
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
        body.append(CMV.ykInfoBox()).append($('<div>').text('Provide the multi component vault key for "' + v.name + '":'));
        var pf = CMV.ykNowForm(v, 'Key');
        body.append(pf.el);
        var out = $('<div class="cmv_msg">').appendTo(body);
        var go = function () {
            var p = pf.get();
            if (p.error) { out.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
            CMV.busy(true, out, 'Unlocking... about 10 to 30 seconds' + (p.slot ? ' (touch the YubiKey on the NAS if it blinks)' : ''));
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

    // secret: { password, slot } (the typed part; slot 1/2: the YubiKey's response comes first); done(ok, message)
    unlock: function (v, secret, done) {
        CMV.call('unlock', { id: v.id, password: secret.password, yubikey_slot: secret.slot || 0, yubikey_key: secret.key || '' }, function (r) {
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
                CMV.call('wait', { id: v.id }, function (w) {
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
        if (!$('#cmv_overlay').is(':visible')) $('.cmv_dialog').css({ left: '', top: '', transform: '' });   // a new dialog opens in the middle
        $('#cmv_overlay').show();
    },
    // dialogs move with their title bar, and stay on the screen
    dragInit: function () {
        $('#cmv_dtitle').on('mousedown', function (e) {
            if (e.which !== 1) return;
            var d = $('.cmv_dialog'), r = d[0].getBoundingClientRect(), dx = e.clientX - r.left, dy = e.clientY - r.top;
            d.css({ left: r.left + 'px', top: r.top + 'px', transform: 'none' });
            var move = function (ev) {
                var w = window.innerWidth, h = window.innerHeight;
                d.css({ left: Math.max(0, Math.min(w - r.width, ev.clientX - dx)) + 'px', top: Math.max(0, Math.min(h - 40, ev.clientY - dy)) + 'px' });
            };
            $(document).on('mousemove.cmvdrag', move).on('mouseup.cmvdrag', function () { $(document).off('.cmvdrag'); });
            e.preventDefault();
        });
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
            values: function () { return { p1: p1.val(), p2: p2.val() }; },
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
    ykKeys: null,          // last answer of yk_status: every key plugged in, with its status
    ykTimer: null,
    ykListeners: [],       // { el, cb } of the forms on screen
    ykWatch: function (el, cb) {
        CMV.ykListeners.push({ el: el, cb: cb });
        if (CMV.ykTimer) return;
        var tick = function () {
            CMV.ykListeners = $.grep(CMV.ykListeners, function (l) { return $.contains(document.documentElement, l.el[0]); });
            if (!CMV.ykListeners.length && CMV.ykTimer) { CMV.ykStop(); return; }
            CMV.call('yk_present', {}, function (r) {
                if (!r.ok || !CMV.st || r.present === (CMV.st.yubikey || 0)) return;
                CMV.st.yubikey = r.present;
                CMV.ykKeys = null;
                $.each(CMV.ykListeners.slice(), function (i, l) { if ($.contains(document.documentElement, l.el[0])) l.cb(r.present); });
            });
        };
        CMV.ykTimer = setInterval(tick, 3000);
        setTimeout(tick, 50);
    },
    ykStop: function () { if (CMV.ykTimer) clearInterval(CMV.ykTimer); CMV.ykTimer = null; CMV.ykListeners = []; },
    ykLoad: function (done) {
        if (CMV.ykLoading) { CMV.ykLoading.push(done); return; }
        CMV.ykLoading = [done];
        CMV.call('yk_status', {}, function (r) {
            CMV.ykKeys = r.ok ? r.keys : null;
            if (CMV.st) CMV.st.yubikey = r.present || 0;
            var w = CMV.ykLoading;
            CMV.ykLoading = null;
            $.each(w, function (i, f) { f(CMV.ykKeys, r.ok ? '' : r.error); });
        });
    },
    ykKeyLabel: function (k) {
        return k.product + (k.serial ? ' · serial ' + k.serial : '') + (k.version ? ' · firmware ' + k.version : '');
    },
    ykKey: function (id) {
        var f = null;
        $.each(CMV.ykKeys || [], function (i, k) { if (k.id === id) f = k; });
        return f || (CMV.ykKeys && CMV.ykKeys[0]) || null;
    },
    // a drop-down of the keys plugged in (shown with two or more); st.key: the chosen key's id
    ykKeySelect: function (st, onChange) {
        var sel = $('<select class="cmv_yk_keysel">');
        $.each(CMV.ykKeys || [], function (i, k) { $('<option>').val(k.id).text(CMV.ykKeyLabel(k) + (k.ok === false ? ' - cannot be read' : '')).appendTo(sel); });
        if (!CMV.ykKey(st.key) || CMV.ykKey(st.key).id !== st.key) st.key = CMV.ykKeys && CMV.ykKeys.length ? CMV.ykKeys[0].id : '';
        sel.val(st.key).on('change', function () { st.key = this.value; onChange(); });
        return $('<div class="cmv_field cmv_yk_keyfield">').append($('<label class="cmv_l">').text('YubiKey')).append(sel);
    },
    // under the warning at the top: which YubiKey is plugged in, or that there are several
    ykInfoBox: function () {
        var w = $('<div class="cmv_ykinfo">');
        var icon = '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" style="flex:0 0 auto;margin-top:2px;color:#1a6fb5">'
            + '<circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 11v6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>'
            + '<circle cx="12" cy="7.3" r="1.4" fill="currentColor"/></svg>';
        var render = function () {
            w.empty();
            var n = (CMV.st && CMV.st.yubikey) || 0;
            if (!n) return;
            if (!CMV.ykKeys) { CMV.ykLoad(function () { if ($.contains(document.documentElement, w[0])) render(); }); return; }
            var row = $('<div class="cmv_keywarn">').append(icon).appendTo(w), t = $('<div>').appendTo(row);
            if (CMV.ykKeys.length > 1) {
                $('<p>').text('Multiple YubiKeys detected (' + CMV.ykKeys.length + '). Please make sure you choose the correct one for each task: '
                    + 'overwriting the settings of the wrong key could lose the access to the vaults it is used with.').appendTo(t);
            } else if (CMV.ykKeys.length === 1) {
                $('<p>').text('Detected YubiKey: ' + CMV.ykKeyLabel(CMV.ykKeys[0]) + (CMV.ykKeys[0].ok === false ? ' - it cannot be read: ' + CMV.ykKeys[0].error : '')).appendTo(t);
            }
            if (!CMV.noteHidden('yk')) {
                var note = $('<p class="cmv_hint cmv_yk_note" style="position:relative;padding-right:22px;">').text('The dashboard reports YubiKeys as "Unsupported USB Device" '
                    + '(code 1120): that only means the NAS cannot use them as drives. It does not affect the keys - you can delete the notification.').appendTo(t);
                $('<button type="button" class="cmv_x" title="Do not show this again" style="position:absolute;right:0;top:-2px;">').html('&times;')
                    .on('click', function () { CMV.noteHide('yk'); note.remove(); }).appendTo(note);
            }
        };
        render();
        CMV.ykWatch(w, render);
        return w;
    },
    ykSlotText: function (info, n) {
        var s = info['slot' + n];
        if (!info.slots_known) return 'state unknown';
        if (!s.configured) return 'empty';
        return s.touch_triggered ? 'in use for typing one-time passwords (e.g. Yubico OTP)' : 'set up for challenge-response';
    },

    // The current password, in a frame: with a key plugged in, a tick box for slot 1 and one for slot 2 (one at most),
    // for every vault - the app does not know which vaults use a key. A ticked slot's response comes first, then the
    // typed text (which may then be empty). get() returns { password, slot } or { error }
    ykNowForm: function (v, legend) {
        var w = $('<div class="cmv_frame cmv_yk_now">').append($('<div class="cmv_frame_t">').text(legend || 'Key'));
        var ykBox = $('<div>').appendTo(w);
        var f = $('<div class="cmv_field">').appendTo(w);
        $('<label class="cmv_l">').text('Password').appendTo(f);
        var input = $('<input type="password" autocomplete="off" class="cmv_yk_pw">').appendTo(f);
        var st = { slot: 0, key: '' }, onEnter = null;
        input.on('keydown', function (e) { if (e.keyCode === 13 && onEnter) onEnter(); });
        var render = function () {
            ykBox.empty();
            if (!(CMV.st && CMV.st.yubikey)) { st.slot = 0; return; }
            if (CMV.st.yubikey > 1) {
                if (!CMV.ykKeys) { CMV.ykLoad(function () { if ($.contains(document.documentElement, w[0])) render(); }); return; }
                ykBox.append(CMV.ykKeySelect(st, function () {}));
            }
            $.each([1, 2], function (i, n) {
                $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_slot">').attr('data-slot', n).prop('checked', st.slot === n)
                    .on('change', function () { st.slot = this.checked ? n : 0; render(); }))
                    .append(document.createTextNode(' YubiKey OTP HMAC-SHA1 challenge-response (slot ' + n + ')')).appendTo(ykBox);
            });
        };
        render();
        CMV.ykWatch(w, render);
        return {
            el: w,
            focus: function () { input.trigger('focus').trigger('select'); },
            enter: function (fn) { onEnter = fn; },
            clear: function () { input.val(''); },
            get: function () {
                var slot = CMV.st.yubikey ? st.slot : 0;
                if (!slot && !input.val()) return { error: 'Enter the password' + (CMV.st.yubikey ? ', or tick a YubiKey slot.' : '.') };
                if (slot && CMV.st.yubikey > 1 && !st.key) return { error: 'Choose the YubiKey.' };
                return { password: input.val(), slot: slot, key: slot && CMV.st.yubikey > 1 ? st.key : '' };
            }
        };
    },

    // A new password, in a frame: "Use YubiKey OTP HMAC-SHA1 challenge-response" (only with a key plugged in: a slot,
    // its current setup or a new configuration) and/or "Use password" (password + confirmation). Both: the response,
    // then the password. get() returns { password, slot } or { error }
    ykNewForm: function (legend) {
        var w = $('<div class="cmv_frame cmv_yk_new">').append($('<div class="cmv_frame_t">').text(legend || 'New key'));
        var head = $('<div>').appendTo(w), box = $('<div class="cmv_sub cmv_yk_box">').appendTo(w);
        var pwHead = $('<div>').appendTo(w);
        var plain = CMV.passwordForm('New password');
        var pwBox = $('<div class="cmv_sub">').append(plain.el).appendTo(w);
        var st = { use: false, usePw: true, key: '', slot: 2, mode: '', seedMode: 'gen', seed: '', touch: false, replace: false, loading: false, error: '' };
        var out = function () { return $('<div class="cmv_msg">'); };
        var load = function () {
            st.loading = true; st.error = '';
            CMV.ykLoad(function (info, err) { st.loading = false; st.error = err; render(); });
        };
        var newSeed = function (done) { CMV.call('yk_seed', {}, function (r) { if (r.ok) st.seed = r.seed; done(); }); };
        var render = function () {
            head.empty(); box.empty(); pwHead.empty();
            var key = !!(CMV.st && CMV.st.yubikey);
            if (!key) { st.use = false; st.usePw = true; pwBox.removeClass('cmv_sub').show(); return; }
            pwBox.addClass('cmv_sub').toggle(st.usePw);
            $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_use">').prop('checked', st.use).on('change', function () {
                st.use = this.checked; render();
            })).append(' Use YubiKey OTP HMAC-SHA1 challenge-response').appendTo(head);
            $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_usepw">').prop('checked', st.usePw).on('change', function () {
                st.usePw = this.checked; render();
            })).append(' Use password').appendTo(pwHead);
            if (!st.use) return;
            if (!CMV.ykKeys && !st.loading && !st.error) load();
            if (st.loading) { box.append('<div><span class="cmv_spin"></span>Reading the YubiKey...</div>'); return; }
            if (!CMV.ykKeys || !CMV.ykKeys.length) {
                box.append($('<div class="cmv_err">').text(st.error || 'The YubiKey could not be read.'))
                    .append($('<button type="button">').text('Try again').on('click', load));
                return;
            }
            if (CMV.ykKeys.length > 1) box.append(CMV.ykKeySelect(st, function () { st.mode = ''; st.replace = false; render(); }));
            var info = CMV.ykKey(st.key);
            st.key = info.id;
            if (info.ok === false) { box.append($('<div class="cmv_err">').text('This YubiKey cannot be read: ' + info.error)); return; }
            var sf = $('<div class="cmv_field">').appendTo(box);
            $('<label class="cmv_l">').text('Slot').appendTo(sf);
            $.each([1, 2], function (i, n) {
                $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_slot">').val(n).prop('checked', st.slot === n).on('change', function () {
                    st.slot = n; st.mode = ''; st.replace = false; render();
                })).append(document.createTextNode(' Slot ' + n + (n === 2 ? ' (long touch)' : ' (short touch)') + ': ' + CMV.ykSlotText(info, n))).appendTo(sf);
            });
            var s = info['slot' + st.slot], ready = s.configured && !s.touch_triggered;
            if (!ready) st.mode = 'config';
            else if (!st.mode) st.mode = 'use';
            $('<label class="cmv_radio">').toggleClass('cmv_dis', !ready).append($('<input type="radio" name="cmv_yk_mode" class="cmv_yk_usecur">').prop('checked', st.mode === 'use')
                .prop('disabled', !ready).on('change', function () { st.mode = 'use'; render(); })).append(' Use the current setup').appendTo(box);
            $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_mode" class="cmv_yk_newcfg">').prop('checked', st.mode === 'config')
                .on('change', function () { st.mode = 'config'; render(); })).append(' New configuration').appendTo(box);
            if (st.mode !== 'config') return;
            var c = $('<div class="cmv_sub cmv_yk_cfg">').appendTo(box);
            if (s.configured) {
                $('<div class="cmv_warn">').text(ready
                    ? 'This replaces the slot\'s secret: every vault whose multi component vault key uses this slot no longer opens with it - change their key first.'
                    : 'Slot ' + st.slot + ' is used for typing one-time passwords (often Yubico OTP, set at the factory). Configuring it replaces that for good.').appendTo(c);
                $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_replace">').prop('checked', st.replace)
                    .on('change', function () { st.replace = this.checked; })).append(' Replace what is in slot ' + st.slot).appendTo(c);
            }
            $('<label class="cmv_l" style="margin-top:8px;display:block;">').text('Secret (20 bytes the YubiKey keeps)').appendTo(c);
            var o = out(), btn = $('<button type="button" class="cmv_yk_program cmv_danger">');
            var valid = function () {
                var ok = /^[0-9a-f]{40}$/.test(st.seed.replace(/\s+/g, '').toLowerCase()) && (!s.configured || st.replace);
                btn.prop('disabled', !ok);
                return ok;
            };
            $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_seed">').prop('checked', st.seedMode === 'gen').on('change', function () {
                st.seedMode = 'gen'; st.seed = ''; render();
            })).append(' Generate a secret').appendTo(c);
            $('<label class="cmv_radio">').append($('<input type="radio" name="cmv_yk_seed">').prop('checked', st.seedMode === 'enter').on('change', function () {
                st.seedMode = 'enter'; st.seed = ''; render();
            })).append(' Enter a secret (40 hex digits, e.g. to set up a second YubiKey the same way)').appendTo(c);
            if (st.seedMode === 'gen') {
                if (!st.seed) { newSeed(render); c.append('<div><span class="cmv_spin"></span></div>'); }
                else {
                    $('<div class="cmv_key cmv_yk_seedtext" style="margin:6px 0;">').text(st.seed.replace(/(.{8})/g, '$1 ').trim()).appendTo(c);
                    $('<button type="button">').text('Copy').on('click', function () { CMV.copy(st.seed); }).appendTo(c);
                    $('<button type="button" style="margin-left:8px;">').text('Another secret').on('click', function () { st.seed = ''; render(); }).appendTo(c);
                }
            } else {
                $('<input type="text" class="cmv_mono cmv_yk_seedin" maxlength="60" spellcheck="false" style="width:100%;padding:6px;border:1px solid #ccc;margin:6px 0;">')
                    .val(st.seed).on('input', function () { st.seed = this.value; valid(); }).appendTo(c);
            }
            $('<label class="cmv_check">').append($('<input type="checkbox" class="cmv_yk_touch">').prop('checked', st.touch)
                .on('change', function () { st.touch = this.checked; }))
                .append(' Require a touch of the hardware key for every use (someone must be at the NAS to unlock)').appendTo(c);
            btn.text('Configure slot ' + st.slot).on('click', function () {
                if (!valid()) return;
                var seed = st.seed.replace(/\s+/g, '').toLowerCase();
                btn.prop('disabled', true);
                o.html('<span class="cmv_spin"></span>').append(document.createTextNode('Writing slot ' + st.slot + ' and testing it'
                    + (st.touch ? ' - touch the YubiKey on the NAS when it blinks' : '') + '...')).attr('class', 'cmv_msg');
                CMV.call('yk_program', { slot: st.slot, key: st.key, seed: seed, touch: st.touch, overwrite: !!s.configured }, function (r) {
                    if (!r.ok) { valid(); o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                    st.mode = 'use'; st.seed = ''; st.replace = false;
                    CMV.ykLoad(function () { render(); box.append($('<div class="cmv_ok cmv_yk_done">').text(r.message)); });
                });
            });
            $('<div style="margin:6px 0;">').append(btn).appendTo(c);
            o.appendTo(c);
            $('<div class="cmv_hint">').text('Keep the secret somewhere safe, away from the NAS: with it you can set up a spare YubiKey. The app does not store it.').appendTo(c);
            c.find('.cmv_yk_replace').on('change', valid);
            valid();
        };
        render();
        CMV.ykWatch(w, function () { st.error = ''; render(); });
        return {
            el: w,
            focus: function () { if (!st.use) plain.focus(); },
            get: function () {
                var key = !!CMV.st.yubikey, useKey = key && st.use, usePw = !key || st.usePw;
                if (!useKey && !usePw) return { error: 'Tick "Use YubiKey OTP HMAC-SHA1 challenge-response" and/or "Use password".' };
                var slot = 0;
                if (useKey) {
                    var info = CMV.ykKeys && CMV.ykKey(st.key);
                    if (!info || info.ok === false) return { error: 'The YubiKey could not be read.' };
                    var s = info['slot' + st.slot];
                    if (st.mode !== 'use' || !s.configured || s.touch_triggered) return { error: 'Configure slot ' + st.slot + ' of the YubiKey first (button "Configure slot ' + st.slot + '"), or choose its current setup.' };
                    slot = st.slot;
                }
                var pw = '';
                if (usePw) {
                    var p = plain.values();
                    if (!p.p1) return { error: 'Enter the ' + (legend || 'new password').toLowerCase() + '.' };
                    if (!useKey && p.p1.length < CMV.st.min_password) return { error: 'The password needs at least ' + CMV.st.min_password + ' characters.' };
                    if (p.p1 !== p.p2) return { error: 'The passwords do not match.' };
                    pw = p.p1;
                }
                return { password: pw, slot: slot, key: slot && CMV.ykKeys && CMV.ykKeys.length > 1 ? st.key : '' };
            }
        };
    },

    // "Delete now" for the copies of older masterkey files (they still open the vault with the old key): asks first
    keyBackups: function (v, n) {
        var w = $('<div class="cmv_bkups" style="margin-top:8px;">');
        var ask = function () {
            w.empty();
            var q = $('<div class="cmv_keywarn cmv_bkq">').appendTo(w);
            q.append(CMV.keyWarning().find('svg').clone());
            var t = $('<div>').appendTo(q);
            $('<p>').text('Delete ' + (n > 1 ? 'the ' + n + ' old masterkey backups' : 'the old masterkey backup') + ' of "' + v.name + '"? '
                + 'After this, the old key cannot open the vault any more - only the current key and the recovery key can. This cannot be undone.').appendTo(t);
            $('<button type="button" class="cmv_danger cmv_bkdel">').text('Delete').on('click', function () {
                var b = $(this).prop('disabled', true);
                CMV.call('delete_key_backups', { id: v.id }, function (r) {
                    w.empty();
                    $('<div>').attr('class', 'cmv_msg ' + (r.ok ? 'cmv_ok' : 'cmv_err')).text(r.ok ? r.message : r.error).appendTo(w);
                    if (!r.ok) b.prop('disabled', false);
                });
            }).appendTo(t);
            $('<button type="button" style="margin-left:8px;">').text('Cancel').on('click', start).appendTo(t);
        };
        var start = function () {
            w.empty();
            $('<button type="button" class="cmv_danger cmv_bknow">').text('Delete now').on('click', ask).appendTo(w);
        };
        start();
        return w;
    },

    // the warning above a new key
    keyWarning: function () {
        var w = $('<div class="cmv_keywarn">');
        w.append('<svg width="22" height="20" viewBox="0 0 24 22" aria-hidden="true"><path d="M12 1.5 23 20.5H1z" fill="#ffd400" stroke="#111" stroke-width="1.8" stroke-linejoin="round"/>'
            + '<path d="M12 8v6.2" stroke="#111" stroke-width="2.4" stroke-linecap="round"/><circle cx="12" cy="17.3" r="1.3" fill="#111"/></svg>');
        $('<div>').append($('<p>').text('Specify a new multi component vault key, which will be used to encrypt the vault.'))
            .append($('<p>').text('A key consists of one or more of the following components. All components that you specify will be required to open '
                + 'the vault. If you lose one component, you will not be able to open the vault anymore.')).appendTo(w);
        return w;
    },
    // notes the user closed for good (this browser)
    noteHidden: function (k) { try { return window.localStorage.getItem('cmv_note_' + k) === '1'; } catch (e) { return false; } },
    noteHide: function (k) { try { window.localStorage.setItem('cmv_note_' + k, '1'); } catch (e) { /* not kept */ } },

    // opening a vault on a computer with a YubiKey (Cryptomator's desktop app has no YubiKey support) - shown for every
    // vault: the app does not know which use a key
    ykElsewhere: function (v) {
        var outer = $('<div style="margin-top:18px;border-top:1px solid #eee;padding-top:12px;">');
        var w = $('<div class="cmv_yk_info" style="display:none;margin-top:10px;">');
        $('<button type="button" class="cmv_yk_infobtn">').html('<svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" style="vertical-align:-2px;margin-right:6px;">'
            + '<circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 11v6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/>'
            + '<circle cx="12" cy="7.3" r="1.4" fill="currentColor"/></svg>Info').on('click', function () { w.toggle(); }).appendTo(outer);
        w.appendTo(outer);
        $('<div>').text('If this vault\'s multi component vault key uses a YubiKey, open it on a computer like this: plug the key in there, get its response '
            + 'with Yubico\'s ykman (SLOT = the slot you use, 1 or 2), and type the response, then the password if the key has one:').appendTo(w);
        var cmd = 'ykman otp calculate SLOT ' + v.challenge;
        $('<div class="cmv_key cmv_mono cmv_yk_cmd" style="margin:8px 0;word-break:break-all;font-size:12px;">').text(cmd).appendTo(w);
        $('<button type="button">').text('Copy').on('click', function () { CMV.copy(cmd); }).appendTo(w);
        $('<div class="cmv_hint" style="margin-top:6px;">').text('The same: ykchalresp -SLOT -x CHALLENGE. Without the key: HMAC-SHA1 of the challenge with the seed '
            + '(echo -n CHALLENGE | xxd -r -p | openssl dgst -sha1 -mac HMAC -macopt hexkey:SECRET). A new key gets a new challenge.').appendTo(w);
        return outer;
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
            b.append(CMV.keyWarning()).append(CMV.ykInfoBox());
            var pf = CMV.ykNewForm('Set up the key for "' + data.name + '"');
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
                CMV.call('create', { name: data.name, parent: data.parent, user: data.user, password: p.password, yubikey_slot: p.slot, yubikey_key: p.key,
                    recovery_key: withKey, mount: pv.mount, share: pv.share }, function (r) {
                    CMV.busy(false);
                    if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                    pv.id = r.id;
                    CMV.cur = r.id;
                    CMV.reload();
                    var secret = { password: p.password, slot: p.slot, key: p.key };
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
            var l1 = line('Unlocking with the new password (about 10 to 30 seconds)' + (password.slot ? ' - with the YubiKey' : '') + '...');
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
        c.append(CMV.keyWarning()).append(CMV.ykInfoBox());
        var pf = CMV.ykNewForm('New key');
        c.append(pf.el);
        var o = $('<div class="cmv_msg">').appendTo(c);
        CMV.dialog('Recover "' + v.name + '"', c, [{ text: 'Cancel', close: true }, { text: 'Set new password', main: true, click: function () {
            var words = $.trim(key.val()).split(/\s+/);
            if (words.length !== 44) { o.text('A recovery key has 44 words - this has ' + (key.val().trim() ? words.length : 0) + '.').attr('class', 'cmv_msg cmv_err'); return; }
            var p = pf.get();
            if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
            CMV.busy(true, o, 'Checking the recovery key and setting the new password (about 10 to 20 seconds)...');
            CMV.call('recover', { id: v.id, recovery_key: words.join(' '), new: p.password, new_yubikey_slot: p.slot, new_yubikey_key: p.key }, function (r) {
                CMV.busy(false);
                if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                CMV.closeDialog();
                CMV.msg(r.message, 'cmv_ok');
                if (r.backups) $('#cmv_msg').append(CMV.keyBackups(v, r.backups));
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
        var names = { general: 'General', mounting: 'Mounting', sharing: 'Sharing', password: 'Unlock key', recovery: 'Recovery Key' };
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
                pane.append(CMV.keyWarning()).append(CMV.ykInfoBox());
                var cur = CMV.ykNowForm(v, 'Current key');
                pane.append(cur.el);
                var pf = CMV.ykNewForm('New key');
                pane.append(pf.el);
                $('<button type="button">').text('Change Key').on('click', function () {
                    var c0 = cur.get(), p = pf.get();
                    if (c0.error) { o.text(c0.error).attr('class', 'cmv_msg cmv_err'); return; }
                    if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.busy(true, o, 'Changing the key (about 15 to 30 seconds)' + (c0.slot || p.slot ? ' - touch the YubiKey on the NAS if it blinks' : '') + '...');
                    CMV.call('change_password', { id: v.id, old: c0.password, old_yubikey_slot: c0.slot, old_yubikey_key: c0.key, new: p.password, new_yubikey_slot: p.slot, new_yubikey_key: p.key }, function (r) {
                        CMV.busy(false);
                        if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                        CMV.reload(function () {
                            v = CMV.vault(v.id) || v; show('password'); o.text(r.message).attr('class', 'cmv_msg cmv_ok');
                            if (r.backups) o.after(CMV.keyBackups(v, r.backups));
                        });
                    });
                }).appendTo(pane);
                $('<div class="cmv_hint" style="margin-top:10px;">').text('Unlocked vaults keep working; the new key is needed from the next unlock.').appendTo(pane);
                pane.append(CMV.ykElsewhere(v));
            } else if (t === 'recovery') {
                pane.append(CMV.ykInfoBox());
                $('<div>').text('Show the recovery key of this vault (needs the vault\'s key):').appendTo(pane);
                var pw = CMV.ykNowForm(v, 'Key');
                pane.append(pw.el);
                var keyBox = $('<div style="margin-top:12px;">');
                $('<button type="button" class="cmv_danger cmv_showrk">').text('Display Recovery Key').on('click', function () {
                    var p = pw.get();
                    if (p.error) { o.text(p.error).attr('class', 'cmv_msg cmv_err'); return; }
                    CMV.busy(true, o, 'Reading the recovery key...');
                    CMV.call('recovery_key', { id: v.id, password: p.password, yubikey_slot: p.slot, yubikey_key: p.key }, function (r) {
                        CMV.busy(false);
                        pw.clear();
                        if (!r.ok) { o.text(r.error).attr('class', 'cmv_msg cmv_err'); return; }
                        o.html('&nbsp;');
                        CMV.printName = v.name;
                        keyBox.empty().append(CMV.recoveryBox(r.recovery_key));
                    });
                }).appendTo(pane);
                keyBox.appendTo(pane);
                pw.enter(function () { pane.find('.cmv_showrk').trigger('click'); });
                $('<div style="margin-top:22px;border-top:1px solid #eee;padding-top:12px;">').text('Forgot the password? ')
                    .append($('<button type="button">').text('Reset password').prop('disabled', unlocked)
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
        // the dialogs live outside the app's page: when the dashboard takes the page away (another page, logging
        // out), they go with it
        clearInterval(CMV.gone);
        CMV.gone = setInterval(function () {
            if (document.getElementById('cmv')) return;
            clearInterval(CMV.gone);
            CMV.ykStop();
            $('body').children('.cmv_dlgwrap').remove();
        }, 500);
        CMV.reload();
        $('#cmv, .cmv_dlgwrap').on('mousedown keydown wheel input change touchstart', function () { CMV.activity(); });
        CMV.dragInit();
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
