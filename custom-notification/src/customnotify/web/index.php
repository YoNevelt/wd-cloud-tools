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
#cnf .cnf_mainrow { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 0; }
#cnf .cnf_mainrow .cnf_swlabel { color: #85939c; font-size: 15px; margin-right: 14px; }
#cnf .cnf_mainrow .cnf_swbox { min-width: 70px; height: 30px; position: relative; display: inline-flex; align-items: center; margin-right: 26px; }
#cnf .cnf_note { margin-top: 10px; padding-top: 8px; border-top: 1px solid #e3e3e3; }
#cnf label.cnf_own_sw { display: inline-flex; align-items: center; cursor: pointer; user-select: none; }
#cnf label.cnf_own_sw input { position: absolute; opacity: 0; width: 1px; height: 1px; }
#cnf label.cnf_own_sw span { display: inline-block; width: 58px; height: 24px; border-radius: 12px; background: #b9c2c8; color: #fff;
    font-size: 11px; font-weight: bold; line-height: 24px; text-align: right; padding: 0 8px; box-sizing: border-box; position: relative; transition: background .15s; }
#cnf label.cnf_own_sw span:before { content: ''; position: absolute; left: 3px; top: 3px; width: 18px; height: 18px; border-radius: 50%; background: #fff; transition: left .15s; }
#cnf label.cnf_own_sw span:after { content: 'OFF'; }
#cnf label.cnf_own_sw input:checked + span { background: #1aa3e8; text-align: left; }
#cnf label.cnf_own_sw input:checked + span:before { left: 37px; }
#cnf label.cnf_own_sw input:checked + span:after { content: 'ON'; }
#cnf table.cnf_smsform { width: 100%; border-collapse: collapse; margin-top: 6px; }
#cnf table.cnf_smsform td { padding: 5px 8px 5px 0; vertical-align: middle; }
#cnf table.cnf_smsform td.cnf_l { width: 200px; color: #85939c; }
#cnf table.cnf_smsform td.cnf_a { width: 130px; }
#cnf table.cnf_smsform td.cnf_a input { width: 120px; padding: 4px; border: 1px solid #ccc; }
#cnf table.cnf_smsform th { text-align: left; color: #999; font-weight: normal; font-size: 12px; padding: 0 8px 2px 0; }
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
    <legend>Send NAS alerts</legend>
    <div class="cnf_mainrow">
        <span class="cnf_swlabel">Notification service</span>
        <span class="cnf_swbox"><input id="cnf_enabled" name="cnf_enabled" class="onoffswitch" type="checkbox" value="true"
            style="position: absolute; z-index: -1; visibility: hidden;"></span>
        <label class="cnf_radio"><input type="radio" name="cnf_mode" value="sms"> SMS (built-in)</label>
        <label class="cnf_radio"><input type="radio" name="cnf_mode" value="telegram"> Telegram</label>
        <label class="cnf_radio"><input type="radio" name="cnf_mode" value="custom"> Custom</label>
    </div>
    <div class="cnf_status" id="cnf_status" style="margin-top:8px;">&nbsp;</div>
    <div class="cnf_hint cnf_note" id="cnf_note"></div>
</fieldset>

<fieldset class="cnf_box" id="cnf_sms_box">
    <legend>SMS (built-in)</legend>
    <div class="cnf_hint" id="cnf_sms_info"></div>
    <table class="cnf_smsform">
        <tr><th></th><th>Parameter name</th><th>Value</th></tr>
        <tr><td class="cnf_l">SMS service provider*</td><td class="cnf_a"></td><td><input type="text" id="cnf_sm_name" class="cnf_wide" maxlength="64"></td></tr>
        <tr><td class="cnf_l">URL*</td><td class="cnf_a"></td><td><input type="text" id="cnf_sm_url" class="cnf_wide cnf_mono" maxlength="480"></td></tr>
        <tr><td class="cnf_l">Replace space character with</td><td class="cnf_a"></td><td><input type="text" id="cnf_sm_space" class="cnf_mono" maxlength="8" style="width:80px;padding:5px;border:1px solid #ccc;"></td></tr>
        <tr><td class="cnf_l">Phone number1*</td><td class="cnf_a"><input type="text" id="cnf_sm_phone_arg" class="cnf_mono"></td><td><input type="text" id="cnf_sm_phone1" class="cnf_wide cnf_mono" placeholder="with country code, digits only: 447700900123"></td></tr>
        <tr><td class="cnf_l">Phone number2</td><td class="cnf_a"><span class="cnf_hint" id="cnf_sm_phone_arg2"></span></td><td><input type="text" id="cnf_sm_phone2" class="cnf_wide cnf_mono"></td></tr>
        <tr><td class="cnf_l">User Name</td><td class="cnf_a"><input type="text" id="cnf_sm_user_arg" class="cnf_mono"></td><td><input type="text" id="cnf_sm_user" class="cnf_wide" maxlength="256" autocomplete="off"></td></tr>
        <tr><td class="cnf_l">Password</td><td class="cnf_a"><input type="text" id="cnf_sm_pass_arg" class="cnf_mono"></td><td><input type="password" id="cnf_sm_pass" class="cnf_wide" maxlength="256" autocomplete="new-password" style="width:calc(100% - 60px);">
            <label class="cnf_hint" style="cursor:pointer;"><input type="checkbox" id="cnf_sm_show"> show</label></td></tr>
        <tr><td class="cnf_l">Other</td><td class="cnf_a"><input type="text" class="cnf_mono cnf_sm_oarg" data-i="0"></td><td><input type="text" class="cnf_wide cnf_sm_oval" data-i="0" maxlength="256"></td></tr>
        <tr><td class="cnf_l">Other</td><td class="cnf_a"><input type="text" class="cnf_mono cnf_sm_oarg" data-i="1"></td><td><input type="text" class="cnf_wide cnf_sm_oval" data-i="1" maxlength="256"></td></tr>
        <tr><td class="cnf_l">Other</td><td class="cnf_a"><input type="text" class="cnf_mono cnf_sm_oarg" data-i="2"></td><td><input type="text" class="cnf_wide cnf_sm_oval" data-i="2" maxlength="256"></td></tr>
        <tr><td class="cnf_l">Message text*</td><td class="cnf_a"><input type="text" id="cnf_sm_text_arg" class="cnf_mono"></td><td class="cnf_hint">the alert</td></tr>
    </table>
    <div class="cnf_hint" style="margin-top:6px;">The same fields as the dashboard's SMS form (Settings &gt; Notifications &gt; SMS), with the
        parameter names the provider expects. A field with no parameter name is not used and not shown in the dashboard's form.
        "Send test" sends a real SMS.</div>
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

    // Working in this app keeps the dashboard login alive, as working in the dashboard does: the dashboard's idle
    // timer is restarted (at most every 15 s; not while the dashboard holds it, e.g. during a firmware update),
    // and after a minute without a request to the NAS a short one refreshes the login there too - the dashboard
    // checks that every 4 minutes and logs out when it has expired.
    lastAsk: 0,
    touch: function () {
        var now = new Date().getTime();
        if (now - CNF.lastTouch < 15000) return;
        CNF.lastTouch = now;
        try { if (typeof restart_web_timeout === 'function' && !window.disable_click_event) restart_web_timeout(); } catch (e) {}
    },
    activity: function () {
        CNF.touch();
        if (new Date().getTime() - CNF.lastAsk >= 60000) CNF.call('keepalive', {}, function () {});
    },
    call: function (action, data, done) {
        data = data || {};
        data.action = action;
        CNF.lastAsk = new Date().getTime();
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

    // the ON/OFF switch: the dashboard's own one when the page runs inside it, else a look-alike
    sw: {
        nas: false,
        init: function () {
            if (typeof init_switch === 'function' && typeof getSwitch === 'function' && typeof setSwitch === 'function') {
                init_switch();
                CNF.sw.nas = true;
            } else {
                var i = $('#cnf_enabled').removeAttr('style');
                i.wrap('<label class="cnf_own_sw"></label>').after('<span></span>');
            }
        },
        get: function () { return CNF.sw.nas ? getSwitch('#cnf_enabled') == 1 : $('#cnf_enabled').is(':checked'); },
        set: function (on) { if (CNF.sw.nas) setSwitch('#cnf_enabled', on ? 1 : 0); else $('#cnf_enabled').prop('checked', on); }
    },

    form: function () {
        return {
            mode: CNF.mode(),
            enabled: CNF.sw.get(),
            sms: { name: $.trim($('#cnf_sm_name').val()), url: $.trim($('#cnf_sm_url').val()), space: $('#cnf_sm_space').val(),
                phone_arg: $.trim($('#cnf_sm_phone_arg').val()), phone1: $.trim($('#cnf_sm_phone1').val()), phone2: $.trim($('#cnf_sm_phone2').val()),
                user_arg: $.trim($('#cnf_sm_user_arg').val()), user: $('#cnf_sm_user').val(),
                pass_arg: $.trim($('#cnf_sm_pass_arg').val()), pass: $('#cnf_sm_pass').val(),
                others: $('input.cnf_sm_oarg').map(function () {
                    return { arg: $.trim(this.value), val: $('input.cnf_sm_oval[data-i=' + $(this).attr('data-i') + ']').val() };
                }).get(),
                text_arg: $.trim($('#cnf_sm_text_arg').val()) },
            telegram: { token: $.trim($('#cnf_tg_token').val()), chat1: $.trim($('#cnf_tg_chat1').val()), chat2: $.trim($('#cnf_tg_chat2').val()),
                silent: $('#cnf_tg_silent').is(':checked') },
            custom: { url: $.trim($('#cnf_cu_url').val()), args1: $('#cnf_cu_args1').val(), args2: $('#cnf_cu_args2').val(), space: $('#cnf_cu_space').val() }
        };
    },
    fillForm: function (s) {
        $('input[name=cnf_mode][value=' + s.mode + ']').prop('checked', true);
        CNF.sw.set(!!s.enabled);
        var m = s.sms;
        $('#cnf_sm_name').val(m.name); $('#cnf_sm_url').val(m.url); $('#cnf_sm_space').val(m.space);
        $('#cnf_sm_phone_arg').val(m.phone_arg); $('#cnf_sm_phone1').val(m.phone1); $('#cnf_sm_phone2').val(m.phone2);
        $('#cnf_sm_user_arg').val(m.user_arg); $('#cnf_sm_user').val(m.user);
        $('#cnf_sm_pass_arg').val(m.pass_arg); $('#cnf_sm_pass').val(m.pass);
        $('input.cnf_sm_oarg').each(function () {
            var o = m.others[+$(this).attr('data-i')] || { arg: '', val: '' };
            this.value = o.arg; $('input.cnf_sm_oval[data-i=' + $(this).attr('data-i') + ']').val(o.val);
        });
        $('#cnf_sm_text_arg').val(m.text_arg);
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
            var m = f.sms;
            url = m.url || 'https://...';
            $.each([m.phone1, m.phone2], function (i, phone) {
                if (!phone) return;
                var a = [];
                if (m.user_arg) a.push(m.user_arg + '=' + m.user);
                if (m.pass_arg) a.push(m.pass_arg + '=' + (m.pass ? '***' : ''));
                $.each(m.others, function (j, o) { if (o.arg) a.push(o.arg + '=' + o.val); });
                a.push(m.phone_arg + '=' + phone);
                a.push(m.text_arg + '=');
                args.push(a.join('&'));
            });
            if (!args.length) args.push('(enter a phone number)');
            space = m.space === '' ? ' ' : m.space;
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
        $('#cnf_note').text(m === 'sms'
            ? 'Note: using the built-in SMS configuration format, you can use the Settings/Notifications/SMS as well.'
            : 'Note: do not edit the configuration via the Settings/Notifications/SMS. Its on/off switch rewrites the configuration too - use the switch here.');
        $('#cnf_sm_phone_arg2').text($('#cnf_sm_phone_arg').val() ? '(' + $('#cnf_sm_phone_arg').val() + ')' : '');
        $('#cnf_preview').text(CNF.preview());
    },

    showStatus: function (st) {
        CNF.st = st;
        var s = st.settings, now;
        if (!st.file) now = '<span class="cnf_warn">The NAS has no SMS settings yet.</span> Saving here creates them.';
        else if (s.mode === 'telegram') now = 'In use: <b>Telegram</b>, ' + (s.telegram.chat2 ? 'two chats' : 'one chat') + (s.telegram.silent ? ', silent' : '') + '.';
        else if (s.mode === 'custom') now = 'In use: <b>Custom</b>.';
        else if (st.provider) now = 'In use: <b>SMS (built-in)</b>, provider <b>' + CNF.esc(st.provider) + '</b>' + (st.provider_host ? ' (' + CNF.esc(st.provider_host) + ')' : '') + '.';
        else now = 'In use: <b>SMS (built-in)</b>, no provider set up yet.';
        if (st.file) now += ' Notification service <b>' + (s.enabled ? 'ON' : 'OFF') + '</b>.';
        if (st.file && !s.enabled) now += ' <span class="cnf_warn">Nothing is sent while it is off.</span>';
        if (st.file && st.config_file && !st.in_sync) now += '<br><span class="cnf_warn">The settings kept across restarts (/usr/local/config) differ from the ones in use - press Save to write both.</span>';
        if (st.file && !st.config_file) now += '<br><span class="cnf_warn">/usr/local/config/sms_conf.xml was not found: the settings may not survive a restart.</span>';
        $('#cnf_status').html(now);
        var from = { current: 'The settings in use now.', copy: 'Filled in from the SMS settings kept when Telegram / Custom replaced them. Save to use them again.',
            example: 'An example - enter your SMS provider\'s details.' };
        $('#cnf_sms_info').text(s.mode === 'sms' && st.sms_from === 'current' ? from.current : from[st.sms_from]);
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
        CNF.sw.init();
        CNF.reload(true);
        $('#cnf').on('mousedown keydown wheel input change touchstart', function () { CNF.activity(); });
        $('#cnf_sms_box input').on('input change', function () { CNF.showMode(); });
        $('#cnf_sm_show').on('change', function () { $('#cnf_sm_pass').attr('type', this.checked ? 'text' : 'password'); });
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
            if (CNF.mode() === 'sms' && !window.confirm('This sends a real SMS through your provider (it may cost). Send it?')) return;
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
