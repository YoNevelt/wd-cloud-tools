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
@keyframes cnfspin { to { transform: rotate(360deg); } }
</style>

<div id="cnf">
<div class="h1_content header_2"><?php echo CN_NAME; ?> <span class="cnf_hint">version <?php echo CN_VERSION; ?></span></div>
<div class="field_top">Sends the NAS's alerts (disk problems, a full volume, firmware updates, UPS changes ...) to Telegram or any web service,
    instead of - or as well as - SMS. Which alerts are sent still follows <b>Settings &gt; Notifications</b>.</div>
<div class="hr_0_content"><div class="hr_1"></div></div>

<?php if ($cn_denied !== ''): ?>
<div class="field_top cnf_err"><?php echo htmlspecialchars($cn_denied, ENT_QUOTES, 'UTF-8'); ?></div>
<script type="text/javascript">function page_load() {}</script>
<?php else: ?>

<fieldset class="cnf_box field_top">
    <legend>Send NAS alerts with</legend>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="sms"> SMS (the NAS's own settings)</label>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="telegram"> Telegram</label>
    <label class="cnf_radio"><input type="radio" name="cnf_mode" value="custom"> Custom web service</label>
    <div class="cnf_status" id="cnf_status" style="margin-top:8px;">&nbsp;</div>
</fieldset>

<fieldset class="cnf_box" id="cnf_sms_box">
    <legend>SMS</legend>
    <div class="cnf_status" id="cnf_sms_info"></div>
    <div class="cnf_hint">SMS uses the provider set up under Settings &gt; Notifications &gt; SMS (Configure). Alerts go there exactly as without this app.</div>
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
        <div class="cnf_label">Chat IDs</div>
        <div><input type="text" id="cnf_tg_chats" class="cnf_wide cnf_mono" placeholder="12345678, -1001234567890">
            <div class="cnf_hint">Your own chat, a group (-...) or a channel (-100... or @name; the bot must be its admin). Several: separate with commas.</div>
            <div class="cnf_inline" style="margin-top:6px;"><button type="button" id="cnf_tg_find">Find chat IDs</button>
                <span class="cnf_hint">Send your bot a message (or post in the group / channel) first.</span></div>
            <div id="cnf_tg_found" style="display:none;">
                <div class="cnf_tablebox"><table class="cnf_list" id="cnf_chats"><thead><tr><th class="cnf_tick" data-key="_sel" title="Sort by ticked">&#10003;</th>
                    <th data-key="id">Chat ID</th><th data-key="type">Type</th><th data-key="name">Name</th></tr></thead><tbody></tbody></table></div>
                <div class="cnf_hint">Click a header to sort; click a row or press Space to tick it.</div>
                <button type="button" id="cnf_tg_add" disabled>Add ticked chats</button>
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
    <div class="cnf_row">
        <div class="cnf_label">Start from</div>
        <div><select id="cnf_cu_preset"></select> <span class="cnf_hint">fills in the fields below - then replace the parts in CAPITALS</span></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Request</div>
        <div><select id="cnf_cu_method" style="min-width:90px;"><option>POST</option><option>GET</option><option>PUT</option></select>
            <input type="text" id="cnf_cu_url" class="cnf_mono" style="width:calc(100% - 100px);padding:5px;border:1px solid #ccc;" placeholder="https://..."></div>
    </div>
    <div class="cnf_row" id="cnf_cu_bodyrow">
        <div class="cnf_label">Body</div>
        <div><select id="cnf_cu_type"><option value="text">Plain text</option><option value="json">JSON</option><option value="form">Form (a=1&amp;b=2)</option></select>
            <textarea id="cnf_cu_body" class="cnf_wide" spellcheck="false" style="margin-top:6px;"></textarea></div>
    </div>
    <div class="cnf_row">
        <div class="cnf_label">Headers</div>
        <div><textarea id="cnf_cu_headers" class="cnf_wide" spellcheck="false" placeholder="Authorization: Bearer YOUR-TOKEN"></textarea>
            <div class="cnf_hint">One per line, e.g. <span class="cnf_mono">Title: {host}</span>.</div></div>
    </div>
    <div class="cnf_hint" style="margin-top:8px;">Placeholders anywhere above: <span class="cnf_mono">{text}</span> the formatted message (see below),
        <span class="cnf_mono">{message}</span> the alert alone, <span class="cnf_mono">{host}</span> the NAS name, <span class="cnf_mono">{date}</span>.
        They are encoded to suit where they are: in the URL and in form bodies URL-encoded, in JSON escaped.</div>
</fieldset>

<fieldset class="cnf_box" id="cnf_fmt_box">
    <legend>Message</legend>
    <div class="cnf_row">
        <div class="cnf_label">Format</div>
        <div><input type="text" id="cnf_format" class="cnf_wide cnf_mono" maxlength="500">
            <div class="cnf_hint"><span class="cnf_mono">{message}</span> is the alert, e.g. <span class="cnf_mono">"Volume_1" Has Degraded.</span> -
                <span class="cnf_mono">{host}</span> the NAS name, <span class="cnf_mono">{date}</span> date and time.</div></div>
    </div>
</fieldset>

<div class="cnf_msg" id="cnf_msg">&nbsp;</div>
<div class="cnf_buttons">
    <button type="button" id="cnf_save">Save</button>
    <button type="button" id="cnf_test">Send test</button>
    <button type="button" id="cnf_sim">Simulate a NAS alert</button>
    <div class="cnf_hint" style="margin-top:6px;">"Send test" uses the settings on the page (even unsaved). "Simulate a NAS alert" uses the saved
        settings and goes the same way as a real alert.</div>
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
    sort: null,
    lastTouch: 0,
    presets: {
        ntfy: { label: 'ntfy (ntfy.sh or your own)', method: 'POST', url: 'https://ntfy.sh/YOUR-TOPIC', type: 'text', body: '{text}', headers: 'Title: {host}\nTags: warning' },
        discord: { label: 'Discord webhook', method: 'POST', url: 'https://discord.com/api/webhooks/YOUR-WEBHOOK-ID/YOUR-WEBHOOK-TOKEN', type: 'json', body: '{"content": "{text}"}', headers: '' },
        slack: { label: 'Slack webhook', method: 'POST', url: 'https://hooks.slack.com/services/YOUR/WEBHOOK/PATH', type: 'json', body: '{"text": "{text}"}', headers: '' },
        gotify: { label: 'Gotify', method: 'POST', url: 'https://YOUR-GOTIFY-SERVER/message?token=YOUR-APP-TOKEN', type: 'form', body: 'title={host}&message={message}&priority=5', headers: '' },
        pushover: { label: 'Pushover', method: 'POST', url: 'https://api.pushover.net/1/messages.json', type: 'form', body: 'token=YOUR-APP-TOKEN&user=YOUR-USER-KEY&title={host}&message={message}', headers: '' },
        get: { label: 'Any service with a GET link', method: 'GET', url: 'https://example.com/notify?key=YOUR-KEY&text={text}', type: 'text', body: '', headers: '' }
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
    msg: function (text, cls) { $('#cnf_msg').text(text || ' ').attr('class', 'cnf_msg ' + (cls || '')); },
    busy: function (on, text) {
        $('#cnf_save, #cnf_test, #cnf_sim').prop('disabled', on);
        if (on) $('#cnf_msg').attr('class', 'cnf_msg').html('<span class="cnf_spin"></span>').append(document.createTextNode(text));
    },
    mode: function () { return $('input[name=cnf_mode]:checked').val() || 'sms'; },

    // settings as on the page
    form: function () {
        return {
            mode: CNF.mode(),
            format: $('#cnf_format').val(),
            telegram: { token: $.trim($('#cnf_tg_token').val()), chats: $('#cnf_tg_chats').val(), silent: $('#cnf_tg_silent').is(':checked') },
            custom: { preset: $('#cnf_cu_preset').val(), method: $('#cnf_cu_method').val(), url: $.trim($('#cnf_cu_url').val()),
                type: $('#cnf_cu_type').val(), body: $('#cnf_cu_body').val(), headers: $('#cnf_cu_headers').val() }
        };
    },
    fillForm: function (s) {
        $('input[name=cnf_mode][value=' + s.mode + ']').prop('checked', true);
        $('#cnf_format').val(s.format);
        $('#cnf_tg_token').val(s.telegram.token);
        $('#cnf_tg_chats').val(s.telegram.chats);
        $('#cnf_tg_silent').prop('checked', !!s.telegram.silent);
        $('#cnf_cu_preset').val(CNF.presets[s.custom.preset] ? s.custom.preset : 'get');
        if (s.custom.url) {
            $('#cnf_cu_method').val(s.custom.method); $('#cnf_cu_url').val(s.custom.url); $('#cnf_cu_type').val(s.custom.type);
            $('#cnf_cu_body').val(s.custom.body); $('#cnf_cu_headers').val(s.custom.headers);
        } else {
            CNF.applyPreset();
        }
        CNF.showMode();
    },
    applyPreset: function () {
        var p = CNF.presets[$('#cnf_cu_preset').val()];
        if (!p) return;
        $('#cnf_cu_method').val(p.method); $('#cnf_cu_url').val(p.url); $('#cnf_cu_type').val(p.type);
        $('#cnf_cu_body').val(p.body); $('#cnf_cu_headers').val(p.headers);
        CNF.showMode();
    },
    showMode: function () {
        var m = CNF.mode();
        $('#cnf_sms_box').toggle(m === 'sms');
        $('#cnf_tg_box').toggle(m === 'telegram');
        $('#cnf_cu_box').toggle(m === 'custom');
        $('#cnf_fmt_box').toggle(m !== 'sms');
        $('#cnf_test').prop('disabled', m === 'sms');
        $('#cnf_cu_bodyrow').toggle($('#cnf_cu_method').val() !== 'GET');
    },

    showStatus: function (st) {
        CNF.st = st;
        var names = { sms: 'the NAS\'s own SMS settings', telegram: 'Telegram', custom: 'your custom web service' };
        var s = 'Saved: NAS alerts are sent by <b>' + names[st.settings.mode] + '</b>.';
        if (!st.hook) s += '<br><span class="cnf_err">The app is not connected to the NAS\'s alerts (send_sms) - press Save, or disable and enable the app.</span>';
        $('#cnf_status').html(s);
        var w = st.wd_sms, info;
        if (w.enabled === null) info = '<span class="cnf_warn">No SMS settings found on the NAS.</span>';
        else info = 'SMS under Settings &gt; Notifications is <b>' + (w.enabled ? 'on' : 'off') + '</b>'
            + (w.station ? ', provider <b>' + $('<div>').text(w.station).html() + '</b>' + (w.host ? ' (' + $('<div>').text(w.host).html() + ')' : '') : ', no provider set up') + '.';
        $('#cnf_sms_info').html(info);
        $('#cnf_log').text(st.log || '(empty)');
        var log = document.getElementById('cnf_log');
        log.scrollTop = log.scrollHeight;
    },
    reload: function (fill) {
        CNF.call('status', {}, function (r) {
            if (!r.ok) { CNF.msg(r.error, 'cnf_err'); return; }
            if (fill) CNF.fillForm(r.status.settings);
            CNF.showStatus(r.status);
        });
    },

    // --- chats found by the bot: sortable, rows ticked by click / Space / tick box --------------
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
        $('#cnf_tg_add').prop('disabled', !Object.keys(CNF.sel).length);
    },
    tick: function (tr, on) {
        var id = tr.attr('data-id');
        if (id === undefined) return;
        if (on) CNF.sel[id] = true; else delete CNF.sel[id];
        tr.toggleClass('cnf_sel', on).find('input.cnf_pick').prop('checked', on);
        $('#cnf_tg_add').prop('disabled', !Object.keys(CNF.sel).length);
    },

    init: function () {
        $.each(CNF.presets, function (k, p) { $('<option>').val(k).text(p.label).appendTo('#cnf_cu_preset'); });
        CNF.reload(true);
        $('#cnf').on('click keydown input change', function () { CNF.touch(); });
        $('input[name=cnf_mode], #cnf_cu_method').on('change', CNF.showMode);
        $('#cnf_cu_preset').on('change', function () {
            if ($.trim($('#cnf_cu_url').val()) && !window.confirm('Replace the request fields with the "' + CNF.presets[this.value].label + '" example?')) return;
            CNF.applyPreset();
        });
        $('#cnf_tg_show').on('change', function () { $('#cnf_tg_token').attr('type', this.checked ? 'text' : 'password'); });

        $('#cnf_save').on('click', function () {
            CNF.busy(true, 'Saving...');
            CNF.call('save', { settings: CNF.form() }, function (r) {
                CNF.busy(false); CNF.showMode();
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                if (r.ok) CNF.reload(false);
            });
        });
        $('#cnf_test').on('click', function () {
            CNF.busy(true, 'Sending a test...');
            CNF.call('test', { settings: CNF.form() }, function (r) {
                CNF.busy(false); CNF.showMode();
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                CNF.reload(false);
            });
        });
        $('#cnf_sim').on('click', function () {
            CNF.busy(true, 'Sending a simulated NAS alert...');
            CNF.call('simulate', {}, function (r) {
                CNF.busy(false); CNF.showMode();
                CNF.msg(r.ok ? r.message : r.error, r.ok ? 'cnf_ok' : 'cnf_err');
                CNF.reload(false);
            });
        });
        $('#cnf_refresh').on('click', function () { CNF.reload(false); });

        // Telegram: chats the bot has seen
        $('#cnf_tg_find').on('click', function () {
            CNF.msg('Asking Telegram...', '');
            CNF.call('chats', { token: $.trim($('#cnf_tg_token').val()) }, function (r) {
                if (!r.ok) { CNF.msg(r.error, 'cnf_err'); return; }
                CNF.msg(r.chats.length + ' chat(s) found.', 'cnf_ok');
                CNF.chats = r.chats; CNF.sel = {};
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
            var have = $.grep($('#cnf_tg_chats').val().split(/[\s,;]+/), function (x) { return x !== ''; });
            $.each(Object.keys(CNF.sel), function (i, id) { if ($.inArray(id, have) < 0) have.push(id); });
            $('#cnf_tg_chats').val(have.join(', '));
            CNF.msg('Chat IDs added - press Save to keep them.', '');
        });
    }
};

function page_load() { CNF.init(); }
</script>
<?php endif; ?>
</div>
