# Custom Notification

A small app for **WD My Cloud OS 5** NAS devices that sends the NAS's alerts (a degraded or full volume, a
failed disk, a firmware update, UPS changes, ...) to **Telegram** or to **any web service** - ntfy,
Discord, Slack, Gotify, Pushover, or anything that takes an HTTP request - instead of SMS.

It takes over the dashboard's SMS route. Under **Settings → Notifications** you still choose *which*
alerts are sent; this app decides *where* they go:

| Mode | Alerts go to |
|---|---|
| **SMS** | the SMS provider set up in the dashboard, exactly as without this app |
| **Telegram** | one or more Telegram chats, groups or channels, through your own bot |
| **Custom** | any web service: method, URL, body and headers of your choice, with presets |

> Tested on a **My Cloud EX2 Ultra** (OS 5, PHP 7.4). Other OS 5 models should work the same way, but
> have not been tested. Use at your own risk - WD does not support custom apps.


## Install

1. Download `MyCloudEX2Ultra_customnotify_1.00.bin` from the [Releases](../../releases) page (or `dist/`).
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Make sure the app is enabled, then click **Configure**.

The settings are kept in `Nas_Prog/custom/customnotify` and survive updates and uninstalling. To update,
uninstall the old version and install the new one.


## The settings page

**Apps → Custom Notification → Configure**. Only dashboard **administrators** can use it.

**Send NAS alerts with** - choose SMS, Telegram or Custom web service. The line below shows the mode that
is saved and in use (and warns if the app is not connected to the alerts).

### Telegram

1. In Telegram, talk to **@BotFather**, send `/newbot` and follow the steps. It gives you the **bot token**
   (`123456789:AAH...`). Paste it into *Bot token* (**show** reveals what you typed).
2. Send your bot a message - or add it to a group, or make it an administrator of a channel and post
   something there.
3. Press **Find chat IDs**. The chats the bot has seen are listed: click a header to sort, tick rows with a
   click, Space or their tick box, then **Add ticked chats**. Or type the IDs yourself:
   a person's chat (`12345678`), a group (`-4711...`) or a channel (`-100...` or `@channelname`).
   Several IDs: separate them with commas.
4. *Silent* sends the messages without a sound on the phone.

*Find chat IDs* uses Telegram's `getUpdates`, which only shows messages from about the last 24 hours, and
does not work for a bot that has a webhook set.

### Custom web service

**Start from** fills in the request for a known service - then replace the parts in CAPITALS:

| Preset | Request |
|---|---|
| ntfy | `POST https://ntfy.sh/YOUR-TOPIC`, the message as text, `Title: {host}` |
| Discord | `POST` to the channel's webhook URL, JSON `{"content": "{text}"}` |
| Slack | `POST` to the incoming-webhook URL, JSON `{"text": "{text}"}` |
| Gotify | `POST https://YOUR-SERVER/message?token=...`, form `title={host}&message={message}&priority=5` |
| Pushover | `POST https://api.pushover.net/1/messages.json`, form with your app token and user key |
| GET link | `GET https://example.com/notify?key=...&text={text}` - for any service with a "send" link |

You can change everything: method (POST, GET, PUT), URL, body type (plain text, JSON or form) and
headers (one per line, e.g. `Authorization: Bearer ...`). The body is not sent for GET.

Placeholders work in the URL, the body and the headers:

| Placeholder | Becomes |
|---|---|
| `{text}` | the formatted message (see *Message* below) |
| `{message}` | the alert alone, e.g. `"Volume_1" Has Degraded.` |
| `{host}` | the NAS's name |
| `{date}` | date and time, e.g. `2026-12-02 21:15:03` |

They are encoded to suit where they are: URL-encoded in the URL and in form bodies, escaped in JSON
(quotes, backslashes, line breaks), unchanged in plain-text bodies and headers.

### Message, buttons and log

* **Format** - how the alert is written for Telegram and `{text}`; default `{host}: {message}`.
* **Save** stores the settings and connects the app to the alerts.
* **Send test** sends a test message with the settings on the page, even before saving - try things out,
  then save.
* **Simulate a NAS alert** sends a test alert with the saved settings, the same way the NAS sends a real
  one - the end-to-end check.
* **Log** lists every message sent or failed (time, mode, HTTP code, the start of the message). Tokens
  and passwords are never written to it.


## How it works

When an alert is raised, the NAS's `mail_daemon` runs
`send_sms --using_station -m "<alert>"`. The app puts a small wrapper in place of `/usr/sbin/send_sms`
(WD's program is kept as `/usr/sbin/send_sms.wd`):

* `send_sms --using_station ...` (an alert) in Telegram or Custom mode → `bin/cn-send.sh` sends it.
* Everything else → WD's own `send_sms`, unchanged: SMS mode, the dashboard's **Test SMS** button
  (`send_sms -t --url ...`), `--chk_sms_enable`, ...

`mail_daemon` calls `send_sms` for every alert without checking the dashboard's SMS switch, so in Telegram
or Custom mode the alerts arrive whether SMS is on or off there. In SMS mode the dashboard's own SMS
settings and switch apply as usual.

The system disk is a RAM disk rebuilt at every boot, so the app puts the wrapper back each time it starts.
If `/usr/sbin` cannot be written to, the wrapper is bind-mounted over WD's program instead. **Disabling**
or **uninstalling** the app gives `send_sms` back to the NAS straight away; if the app's folder is missing,
the wrapper passes everything to WD's program.

Files:

| File | Purpose |
|---|---|
| `Nas_Prog/custom/customnotify/settings.json` | the page's settings (mode 600) |
| `Nas_Prog/custom/customnotify/notify.conf` | the same, for the sender (mode 600) |
| `Nas_Prog/custom/customnotify/notify.log` | the log (the last 300-400 lines) |
| `Nas_Prog/customnotify/bin/cn-send.sh` | sends one message (`-m "text"`, `--test`) |
| `Nas_Prog/customnotify/bin/cn-hook.sh` | `install`, `remove` or `status` of the wrapper |

The sender uses only the firmware's `sh`, `awk` and `curl`. You can also use it from your own scripts over
SSH: `sh /mnt/HD/HD_a2/Nas_Prog/customnotify/bin/cn-send.sh -m "Backup finished"`.


## Security

* The page and its API only work for logged-in dashboard users in the **administrators** group, and the
  API only accepts requests from the page itself.
* The bot token and any keys in the custom request are stored in files only root can read, are not shown
  on the page unless you press *show*, and are never written to the log.
* The page shows the dashboard's SMS provider by name and host only - not its URL, user name or password.


## Building

```sh
./build.sh
```

builds `dist/MyCloudEX2Ultra_customnotify_<version>.bin` (other models: `./build.sh <model>`, see
[My Cloud Upgrade's README](../my-cloud-upgrade/README.md#building-for-another-model)). WD's packaging
tool is downloaded into `tools/` the first time. No ARM programs are needed - the app is shell and PHP.


## Tests

* `test/test.sh` - the sender (Telegram, text / JSON / form / GET requests, errors), the `send_sms`
  wrapper (routing, SMS mode, missing app, install / remove, read-only `/usr/sbin` as root) and the page's
  functions, against a local HTTP server. Uses BusyBox like the NAS when it is installed.
* `test/test_nas.sh` - the whole app installed into a fake NAS: the install / enable / disable / remove
  scripts, the API with real dashboard sessions, and the page in a browser (`test/ui.test.js`, Playwright).
  It changes the machine it runs on, so use a throwaway container, as root:
  `PW=/path/with/node_modules ./test/test_nas.sh`.
