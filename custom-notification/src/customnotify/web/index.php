<?php
// Custom Notification - the page. The dashboard loads it into its app pane ("Configure") and calls page_load().
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
$cn_user = '';
$cn_denied = cn_check_admin($cn_user);
?>
<style type="text/css">
#cnf fieldset.cnf_box { width: auto; height: auto; min-width: 0; box-sizing: border-box; color: inherit;
    border: 2px solid #c8c8c8; border-radius: 3px; margin: 0 0 22px 0; padding: 10px 18px 16px 18px; }
#cnf fieldset.cnf_box legend { color: #777; font-size: 15px; padding: 0 6px; }
#cnf .cnf_row { display: table; table-layout: fixed; width: 100%; margin-top: 12px; }
#cnf .cnf_row > div { display: table-cell; vertical-align: top; }
#cnf .cnf_label { width: 150px; color: #85939c; padding-top: 6px; }
#cnf input[type=text], #cnf input[type=password], #cnf select, #cnf textarea { box-sizing: border-box; font-size: 13px; }
#cnf input.cnf_wide, #cnf textarea.cnf_wide { width: 100%; padding: 5px; border: 1px solid #ccc; }
#cnf textarea.cnf_wide { font-family: monospace; height: 70px; resize: vertical; background: #f7f7f7; }
#cnf select { height: 28px; min-width: 160px; }
#cnf label.cnf_radio { display: inline-block; margin: 4px 22px 4px 0; cursor: pointer; font-size: 15px; }
#cnf .cnf_hint { color: #888; font-size: 12px; line-height: 17px; margin-top: 4px; }
#cnf .cnf_mono { font-family: monospace; }
#cnf .cnf_ok { color: #2a8a2a; }
#cnf .cnf_warn { color: #c07000; }
#cnf .cnf_err { color: #c62828; }
#cnf .cnf_msg { min-height: 20px; margin: 4px 0 12px 0; font-weight: bold; white-space: pre-wrap; word-break: break-word; }
#cnf .cnf_status { line-height: 22px; }
#cnf .cnf_buttons button, #cnf .cnf_inline button { margin-right: 10px; }
#cnf button:disabled { opacity: 0.45; cursor: default; }
#cnf .cnf_tablebox { max-height: 200px; overflow: auto; border: 1px solid #ddd; margin: 8px 0 4px 0; }
#cnf table.cnf_list { width: 100%; border-collapse: collapse; }
#cnf table.cnf_list th { position: sticky; top: 0; background: #eee; text-align: left; padding: 5px 8px; cursor: pointer; user-select: none;
    white-space: nowrap; border-bottom: 1px solid #ddd; }
#cnf table.cnf_list td { padding: 4px 8px; border-bottom: 1px solid #f0f0f0; cursor: pointer; white-space: nowrap; }
#cnf table.cnf_list th.cnf_tick, #cnf table.cnf_list td.cnf_tick { width: 24px; text-align: center; }
#cnf table.cnf_list tbody tr:focus { outline: 1px dotted #1aa3e8; outline-offset: -1px; }
#cnf table.cnf_list tbody tr.cnf_sel td { background: #e3f2fd; }
#cnf pre.cnf_log { max-height: 240px; overflow: auto; background: #f6f6f6; border: 1px solid #ddd; padding: 8px; font-size: 12px; white-space: pre-wrap; margin: 8px 0 0 0; }
#cnf .cnf_spin { display: inline-block; width: 12px; height: 12px; border: 2px solid #ccc; border-top-color: #1aa3e8; border-radius: 50%;
    animation: cnfspin 0.9s linear infinite; vertical-align: -2px; margin-right: 6px; }
#cnf pre.cnf_preview { background: #f6f6f6; border: 1px solid #ddd; padding: 8px; font-size: 12px; white-space: pre-wrap; word-break: break-all; margin: 6px 0 0 0; }
@keyframes cnfspin { to { transform: rotate(360deg); } }
</style>

<div id="cnf">
<div class="h1_content header_2"><?php echo CN_NAME; ?> <span class="cnf_hint">version <?php echo CN_VERSION; ?></span></div>
<div class="field_top">Sends the NAS's alerts to Telegram or a web service by setting up the NAS's own SMS sender
    (<b>Settings &gt; Notifications &gt; SMS</b>) for it. Only the SMS settings are changed - the NAS sends the alerts itself.
    Which alerts are sent still follows <b>Settings &gt; Notifications</b>.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($cn_denied !== ''): ?>
<div class="field_top cnf_err"><?php echo htmlspecialchars($cn_denied, ENT_QUOTES, 'UTF-8'); ?></div>
<script type="text/javascript">function page_load() {}</script>
<?php else: ?>

<fieldset class="cnf_box field_top">
    <legend>Send NAS alerts with</legend>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="telegram"> Telegram</label>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="custom"> Custom web service</label>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="sms"> SMS provider</label>
    <div style="margin-top:8px;"><label style="cursor:pointer;"><input type="checkbox" id="cnf_enabled"> Send alerts</label>
        <span class="cnf_hint">(the SMS switch under Settings &gt; Notifications - nothing is sent while it is off)</span></div>
    <div class="cnf_status" id="cnf_status" style="margin-top:8px;">&nbsp;</div>
</fieldset>

<fieldset class="cnf_box" id="cnf_sms_box">
    <legend>SMS provider</legend>
    <div class="cnf_status" id="cnf_sms_info"></div>
</fieldset>

<fieldset class="cnf_box" id="cnf_tg_box">
    <legend>Telegram</legend>
    <div class="cnf_row">
        <div class="cnf_label">Bot token</div>
        <div><input type="password" id="cnf_tg_token" class="cnf_wide cnf_mono" autocomplete="off" placeholder="123456789:AAH...">
            <label class="cnf_hint" style="cursor:pointer;"><input type="checkbox" id="cnf_tg_show"> show</label>
            <div class="cnf_hint">From @BotFather in Telegram (/newbot). Keep it private: anyone with it can send messages as your bot.</div></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Chat ID</div>
        <div><input type="text" id="cnf_tg_chat1" class="cnf_wide cnf_mono" placeholder="-1001234567890">
            <div class="cnf_hint">Your own chat (12345678), a group (-...) or a channel (-100... or @name; the bot must be its admin).</div></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Second chat ID</div>
        <div><input type="text" id="cnf_tg_chat2" class="cnf_wide cnf_mono" placeholder="optional">
            <div class="cnf_hint">The NAS's sender has room for two recipients.</div>
            <div class="cnf_inline" style="margin-top:6px;"><button type="button" id="cnf_tg_find">Find chat IDs</button>
                <span class="cnf_hint">Send your bot a message (or post in the group / channel) first.</span></div>
            <div id="cnf_tg_found" style="display:none;">
                <div class="cnf_tablebox"><table class="cnf_list" id="cnf_chats"><thead><tr><th class="cnf_tick" data-key="_sel" title="Sort by ticked">&#10003;</th>
                    <th data-key="id">Chat ID</th><th data-key="type">Type</th><th data-key="name">Name</th></tr></thead><tbody></tbody></table></div>
                <div class="cnf_hint">Click a header to sort; click a row or press Space to tick it (up to two).</div>
                <button type="button" id="cnf_tg_add" disabled>Use ticked chats</button>
            </div>
        </div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Options</div>
        <div><label style="cursor:pointer;"><input type="checkbox" id="cnf_tg_silent"> Silent (no sound on the phone)</label></div>
    </div>
</fieldset>

<fieldset class="cnf_box" id="cnf_cu_box">
    <legend>Custom web service</legend>
    <div class="cnf_hint">The NAS sends the alert as a form POST to the URL, with the parameters below followed by the alert text
        (as with an SMS provider). Services that take such a request work: Gotify, Pushover, ntfy and many SMS / push gateways.</div>
    <div class="cnf_row">
        <div class="cnf_label">Start from</div>
        <div><select id="cnf_cu_preset"></select> <span class="cnf_hint">fills in the fields below - then replace the parts in CAPITALS</span></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">URL</div>
        <div><input type="text" id="cnf_cu_url" class="cnf_wide cnf_mono" placeholder="https://..."></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Parameters</div>
        <div><input type="text" id="cnf_cu_args1" class="cnf_wide cnf_mono" placeholder="token=...&amp;message=">
            <div class="cnf_hint">Everything before the alert text, usually ending with the name of the message field and = ,
                e.g. <span class="cnf_mono">user=me&amp;message=</span>. Encode special characters in values (space = %20).</div></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Second recipient</div>
        <div><input type="text" id="cnf_cu_args2" class="cnf_wide cnf_mono" placeholder="optional - parameters for a second copy">
            <div class="cnf_hint">When filled in, the NAS sends a second copy of each alert with these parameters.</div></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Spaces in the alert</div>
        <div><select id="cnf_cu_space"><option value="%20">%20 (form or URL encoded)</option><option value="+">+ (form encoded)</option>
            <option value=" ">space (plain text)</option></select></div>
    </div>
</fieldset>

<fieldset class="cnf_box" id="cnf_preview_box">
    <legend>What the NAS sends for an alert</legend>
    <pre class="cnf_preview" id="cnf_preview"></pre>
    <div class="cnf_hint">The NAS's sender adds "Your &lt;NAS name&gt;" on a second line, replaces spaces in the alert
        and encodes nothing else.</div>
</fieldset>

<div class="cnf_msg" id="cnf_msg">&nbsp;</div>
<div class="cnf_buttons">
    <button type="button" id="cnf_save">Save</button>
    <button type="button" id="cnf_test">Send test</button>
    <button type="button" id="cnf_nas">Send a test through the NAS</button>
    <div class="cnf_hint" style="margin-top:6px;">"Send test" sends the same request as the NAS, with the settings on the page
        (even unsaved), and shows the service's answer. "Send a test through the NAS" makes the NAS's own sender send its test
        message with the saved settings, exactly like an alert - it does not report the answer, so check that it arrived.</div>
    <div class="cnf_hint cnf_warn" id="cnf_formnote" style="margin-top:6px;">After saving Telegram or Custom here, don't press Save in
        the dashboard's SMS settings - it would rebuild the settings from its own fields. Its Test SMS button refuses these
        settings; use the test buttons here.</div>
</div>

<fieldset class="cnf_box" style="margin-top:22px;">
    <legend>Log</legend>
    <button type="button" id="cnf_refresh">Refresh</button>
    <pre class="cnf_log" id="cnf_log"></pre>
</fieldset>

<script type="text/javascript">
var CNF = {
    api: '/apps/customnotify/api.php',
    st: null,
    chats: [],
    sel: {},
    selOrder: [],
    sort: null,
    lastTouch: 0,
    presets: {
        gotify: { label: 'Gotify', url: 'https://YOUR-GOTIFY-SERVER/message?token=YOUR-APP-TOKEN', args1: 'title=NAS%20alert&priority=5&message=', space: '%20' },
        pushover: { label: 'Pushover', url: 'https://api.pushover.net/1/messages.json', args1: 'token=YOUR-APP-TOKEN&user=YOUR-USER-KEY&message=', space: '%20' },
        ntfy: { label: 'ntfy (ntfy.sh or your own)', url: 'https://ntfy.sh/YOUR-TOPIC', args1: 'NAS alert: ', space: ' ' },
        form: { label: 'Any service taking a form POST', url: 'https://example.com/send', args1: 'key=YOUR-KEY&to=RECIPIENT&message=', space: '%20' }
    },

    touch: function () {
        var now = new Date().getTime();
        if (now - CNF.lastTouch < 15000) return;
        CNF.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    },
    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        CNF.touch();
        $.ajax({ url: CNF.api, type: 'POST', cache: false, dataType: 'json', timeout: 150000, contentType: 'application/json',
            data: JSON.stringify(data), headers: { 'X-CustomNotify': '1' },
            success: function (r) { done(r || { ok: false, error: 'Empty reply.' }); },
            error: function (x) {
                var r = null;
                try { r = JSON.parse(x.responseText); } catch (e) {}
                done(r || { ok: false, error: 'The NAS did not answer (' + (x.status || x.statusText) + ').' });
            } });
    },
    esc: function (s) { return $('<div>').text(s).html(); },
    msg: function (text, cls) { $('#cnf_msg').text(text || ' ').attr('class', 'cnf_msg ' + (cls || '')); },
    busy: function (on, text) {
        $('#cnf_save, #cnf_test, #cnf_nas').prop('disabled', on);
        if (on) $('#cnf_msg').attr('class', 'cnf_msg').html('<span class="cnf_spin"></span>').append(document.createTextNode(text));
        else CNF.showMode();
    },
    mode: function () { return $('input[name=cnf_mode]:checked').val() || 'sms'; },

    form: function () {
        return {
            mode: CNF.mode(),
            enabled: $('#cnf_enabled').is(':checked'),
            telegram: { token: $.trim($('#cnf_tg_token').val()), chat1: $.trim($('#cnf_tg_chat1').val()), chat2: $.trim($('#cnf_tg_chat2').val()),
                silent: $('#cnf_tg_silent').is(':checked') },
            custom: { url: $.trim($('#cnf_cu_url').val()), args1: $('#cnf_cu_args1').val(), args2: $('#cnf_cu_args2').val(), space: $('#cnf_cu_space').val() }
        };
    },
    fillForm: function (s) {
        $('input[name=cnf_mode][value=' + s.mode + ']').prop('checked', true);
        $('#cnf_enabled').prop('checked', !!s.enabled);
        $('#cnf_tg_token').val(s.telegram.token);
        $('#cnf_tg_chat1').val(s.telegram.chat1);
        $('#cnf_tg_chat2').val(s.telegram.chat2);
        $('#cnf_tg_silent').prop('checked', !!s.telegram.silent);
        if (s.custom.url) {
            $('#cnf_cu_preset').val('');
            $('#cnf_cu_url').val(s.custom.url); $('#cnf_cu_args1').val(s.custom.args1); $('#cnf_cu_args2').val(s.custom.args2);
            $('#cnf_cu_space').val(s.custom.space === '+' || s.custom.space === ' ' ? s.custom.space : '%20');
        } else {
            $('#cnf_cu_preset').val('gotify');
            CNF.applyPreset();
        }
        CNF.showMode();
    },
    applyPreset: function () {
        var p = CNF.presets[$('#cnf_cu_preset').val()];
        if (!p) return;
        $('#cnf_cu_url').val(p.url); $('#cnf_cu_args1').val(p.args1); $('#cnf_cu_args2').val(''); $('#cnf_cu_space').val(p.space);
        CNF.showMode();
    },
    // the request the NAS's sender makes, as text (token hidden)
    preview: function () {
        var f = CNF.form(), url, args = [], space, host = CNF.st ? CNF.st.host : 'MyCloud';
        if (f.mode === 'telegram') {
            var tok = f.telegram.token ? f.telegram.token.replace(/:.*/, ':***') : 'TOKEN';
            url = 'https://api.telegram.org/bot' + tok + '/sendMessage';
            var extra = f.telegram.silent ? 'disable_notification=true&' : '';
            args.push('chat_id=' + (f.telegram.chat1 || 'CHAT-ID') + '&' + extra + 'text=');
            if (f.telegram.chat2) args.push('chat_id=' + f.telegram.chat2 + '&' + extra + 'text=');
            space = '%20';
        } else if (f.mode === 'custom') {
            url = f.custom.url || 'https://...';
            args.push(f.custom.args1);
            if (f.custom.args2) args.push(f.custom.args2);
            space = f.custom.space;
        } else {
            return '';
        }
        var alert = ('"Volume_1" Has Degraded.\nYour ' + host).split(/ +/).join(space);
        var out = '';
        $.each(args, function (i, a) {
            out += (i ? '\n\n' : '') + 'POST ' + url + '\n' + a + alert;
        });
        return out;
    },
    showMode: function () {
        var m = CNF.mode();
        $('#cnf_sms_box').toggle(m === 'sms');
        $('#cnf_tg_box').toggle(m === 'telegram');
        $('#cnf_cu_box').toggle(m === 'custom');
        $('#cnf_preview_box, #cnf_formnote').toggle(m !== 'sms');
        $('#cnf_test').prop('disabled', m === 'sms');
        $('#cnf_preview').text(CNF.preview());
    },

    showStatus: function (st) {
        CNF.st = st;
        var s = st.settings, now;
        if (!st.file) now = '<span class="cnf_warn">The NAS has no SMS settings yet.</span> Saving here creates them.';
        else if (s.mode === 'telegram') now = 'In use: <b>Telegram</b>, ' + (s.telegram.chat2 ? 'two chats' : 'one chat') + (s.telegram.silent ? ', silent' : '') + '.';
        else if (s.mode === 'custom') now = 'In use: <b>your custom web service</b>.';
        else if (st.provider) now = 'In use: the SMS provider <b>' + CNF.esc(st.provider) + '</b>' + (st.provider_host ? ' (' + CNF.esc(st.provider_host) + ')' : '') + '.';
        else now = 'No SMS provider is set up.';
        if (st.file) now += ' Alerts are <b>' + (s.enabled ? 'on' : 'off') + '</b>.';
        if (st.file && !s.enabled) now += ' <span class="cnf_warn">Nothing is sent while alerts are off.</span>';
        if (st.file && st.config_file && !st.in_sync) now += '<br><span class="cnf_warn">The settings kept across restarts (/usr/local/config) differ from the ones in use - press Save to write both.</span>';
        if (st.file && !st.config_file) now += '<br><span class="cnf_warn">/usr/local/config/sms_conf.xml was not found: the settings may not survive a restart.</span>';
        $('#cnf_status').html(now);
        var info;
        if (s.mode === 'sms') info = st.provider ? 'The SMS provider <b>' + CNF.esc(st.provider) + '</b> is set up in the dashboard (Settings &gt; Notifications &gt; SMS). Save here only switches alerts on or off.'
            : 'No SMS provider is set up. Set one up in the dashboard under Settings &gt; Notifications &gt; SMS.';
        else if (st.backup) info = 'Saving goes back to the SMS provider <b>' + CNF.esc(st.backup.provider || '(unnamed)') + '</b> - its settings as they were on '
            + CNF.esc(st.backup.date) + ', before this app changed them.';
        else info = '<span class="cnf_warn">There are no SMS provider settings to go back to.</span> Set up a provider in the dashboard under Settings &gt; Notifications &gt; SMS (it replaces the settings made here).';
        $('#cnf_sms_info').html(info);
        $('#cnf_log').text(st.log || '(empty)');
        var log = document.getElementById('cnf_log');
        log.scrollTop = log.scrollHeight;
        CNF.showMode();
    },
    reload: function (fill) {
        CNF.call('status', {}, function (r) {
            if (!r.ok) { CNF.msg(r.error, 'cnf_err'); return; }
            CNF.st = r.status;
            if (fill) CNF.fillForm(r.status.settings);
            CNF.showStatus(r.status);
        });
    },

    // --- chats found by the bot: sortable, rows ticked by click / Space / tick box (up to two) -----------
    drawChats: function () {
        var body = $('#cnf_chats tbody').empty(), s = CNF.sort, rows = CNF.chats.slice();
        if (s) rows.sort(function (a, b) {
            var x = s.key === '_sel' ? (CNF.sel[a.id] ? 1 : 0) : String(a[s.key]).toLowerCase();
            var y = s.key === '_sel' ? (CNF.sel[b.id] ? 1 : 0) : String(b[s.key]).toLowerCase();
            return (x < y ? -1 : x > y ? 1 : 0) * s.dir;
        });
        $('#cnf_chats th[data-key]').each(function () {
            var k = $(this).attr('data-key'), base = $(this).attr('data-base');
            if (base === undefined) { base = $(this).html(); $(this).attr('data-base', base); }
            $(this).html(base + (s && s.key === k ? (s.dir > 0 ? ' &#9650;' : ' &#9660;') : ''));
        });
        $.each(rows, function (i, c) {
            var tr = $('<tr tabindex="0">').attr('data-id', c.id).toggleClass('cnf_sel', !!CNF.sel[c.id]);
            tr.append($('<td class="cnf_tick">').append($('<input type="checkbox" class="cnf_pick">').prop('checked', !!CNF.sel[c.id])));
            tr.append($('<td class="cnf_mono">').text(c.id)).append($('<td>').text(c.type)).append($('<td>').text(c.name));
            body.append(tr);
        });
        if (!rows.length) body.append('<tr><td colspan="4" class="cnf_hint" style="cursor:default;">No chats yet - send your bot a message (or post in the group / channel), then try again.</td></tr>');
        $('#cnf_tg_add').prop('disabled', !CNF.selOrder.length);
    },
    tick: function (tr, on) {
        var id = tr.attr('data-id');
        if (id === undefined) return;
        if (on && !CNF.sel[id]) {
            if (CNF.selOrder.length >= 2) {      // two recipients at most: drop the oldest tick
                var old = CNF.selOrder.shift();
                delete CNF.sel[old];
                $('#cnf_chats tbody tr').filter(function () { return $(this).attr('data-id') === old; })
                    .removeClass('cnf_sel').find('input.cnf_pick').prop('checked', false);
            }
            CNF.sel[id] = true; CNF.selOrder.push(id);
        } else if (!on && CNF.sel[id]) {
            delete CNF.sel[id]; CNF.selOrder = $.grep(CNF.selOrder, function (x) { return x !== id; });
        }
        tr.toggleClass('cnf_sel', on).find('input.cnf_pick').prop('checked', on);
        $('#cnf_tg_add').prop('disabled', !CNF.selOrder.length);
    },

    init: function () {
        $.each(CNF.presets, function (k, p) { $('<option>').val(k).text(p.label).appendTo('#cnf_cu_preset'); });
        $('<option value="">(your own)</option>').appendTo('#cnf_cu_preset');
        CNF.reload(true);
        $('#cnf').on('click keydown input change', function () { CNF.touch(); });
        $('input[name=cnf_mode]').on('change', CNF.showMode);
        $('#cnf_tg_box input, #cnf_cu_box input, #cnf_cu_space').on('input change', function () { $('#cnf_preview').text(CNF.preview()); });
        $('#cnf_cu_url, #cnf_cu_args1, #cnf_cu_args2').on('input', function () { $('#cnf_cu_preset').val(''); });
        $('#cnf_cu_preset').on('change', function () {
            if (!this.value) return;
            if ($.trim($('#cnf_cu_url').val()) && !window.confirm('Replace the fields with the "' + CNF.presets[this.value].label + '" example?')) { this.value = ''; return; }
            CNF.applyPreset();
        });
        $('#cnf_tg_show').on('change', function () { $('#cnf_tg_token').attr('type', this.checked ? 'text' : 'password'); });

        $('#cnf_save').on('click', function () {
            CNF.busy(true, 'Saving...');
            CNF.call('save', { settings: CNF.form() }, function (r) {
                CNF.busy(false);
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                if (r.ok) CNF.reload(true);
            });
        });
        $('#cnf_test').on('click', function () {
            CNF.busy(true, 'Sending a test...');
            CNF.call('test', { settings: CNF.form() }, function (r) {
                CNF.busy(false);
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                CNF.reload(false);
            });
        });
        $('#cnf_nas').on('click', function () {
            CNF.busy(true, 'The NAS is sending its test message...');
            CNF.call('nas_test', {}, function (r) {
                CNF.busy(false);
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                CNF.reload(false);
            });
        });
        $('#cnf_refresh').on('click', function () { CNF.reload(false); });

        $('#cnf_tg_find').on('click', function () {
            CNF.msg('Asking Telegram...', '');
            CNF.call('chats', { token: $.trim($('#cnf_tg_token').val()) }, function (r) {
                if (!r.ok) { CNF.msg(r.error, 'cnf_err'); return; }
                CNF.msg(r.chats.length + ' chat(s) found.', 'cnf_ok');
                CNF.chats = r.chats; CNF.sel = {}; CNF.selOrder = [];
                $('#cnf_tg_found').show();
                CNF.drawChats();
            });
        });
        $('#cnf_chats th[data-key]').on('click', function () {
            var k = $(this).attr('data-key');
            CNF.sort = { key: k, dir: CNF.sort && CNF.sort.key === k ? -CNF.sort.dir : 1 };
            CNF.drawChats();
        });
        $('#cnf_chats').on('click', 'tbody tr[data-id]', function (e) {
            if ($(e.target).is('input')) return;
            CNF.tick($(this), !CNF.sel[$(this).attr('data-id')]);
        });
        $('#cnf_chats').on('keydown', 'tbody tr[data-id]', function (e) {
            if ((e.key === ' ' || e.keyCode === 32) && e.target === this) { e.preventDefault(); CNF.tick($(this), !CNF.sel[$(this).attr('data-id')]); }
        });
        $('#cnf_chats').on('change', 'input.cnf_pick', function () { CNF.tick($(this).closest('tr'), this.checked); });
        $('#cnf_tg_add').on('click', function () {
            $('#cnf_tg_chat1').val(CNF.selOrder[0] || '');
            $('#cnf_tg_chat2').val(CNF.selOrder[1] || '');
            $('#cnf_preview').text(CNF.preview());
            CNF.msg('Chat IDs filled in - press Save to keep them.', '');
        });
    }
};

function page_load() { CNF.init(); }
</script>
<?php endif; ?>
</div>
