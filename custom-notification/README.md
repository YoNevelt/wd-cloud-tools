# Custom Notification

A small app for **WD My Cloud OS 5** NAS devices that sends the NAS's alerts (a degraded or full volume, a
failed disk, a firmware update, UPS changes, ...) to **Telegram** or to a **web service** such as Gotify,
Pushover or ntfy - using the NAS's own SMS sender.

The dashboard's SMS feature (**Settings → Notifications → SMS**) sends each alert as a web request to an
SMS provider. Its form only accepts settings that look like an SMS provider, but the sender itself works
with any service that takes a similar request. This app writes those settings for you:

| Choice | The NAS's SMS settings are set up for |
|---|---|
| **SMS (built-in)** | an SMS provider, in exactly the format the dashboard's own SMS form uses |
| **Telegram** | your Telegram bot, sending to one or two chats, groups or channels |
| **Custom** | any service that takes a form POST: URL, parameters, a second recipient |

The app only edits the NAS's SMS settings file, in both places the NAS keeps it:
`/etc/sms_conf.xml` (used by the sender) and `/usr/local/config/sms_conf.xml` (kept across restarts).
Nothing else on the NAS is changed, and the alerts are sent by the NAS itself - with or without the app
installed. Under **Settings → Notifications** you still choose *which* alerts are sent.

> Tested on a **My Cloud EX2 Ultra** (OS 5). The settings were checked with WD's own `send_sms` program
> from that NAS. Other OS 5 models should work the same way, but have not been tested. Use at your own
> risk - WD does not support custom apps.


## Install

1. Download `MyCloudEX2Ultra_customnotify_1.00.bin` from the [Releases](../../releases) page (or `dist/`).
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Click **Configure**.


## The settings page

**Apps → Custom Notification → Configure**. Only dashboard **administrators** can use it. The page reads
the NAS's current SMS settings, so it also shows settings made in the dashboard or by hand.

The **Send NAS alerts** frame:

* **Notification service ON | OFF** - the same switch as SMS under Settings → Notifications (the page
  uses the dashboard's own switch). The NAS sends nothing while it is off. Applied with **Save**.
* **SMS (built-in)**, **Telegram** or **Custom**.
* What is in use now, and a warning if the two copies of the settings differ.
* A note: with **SMS (built-in)** you can also use Settings → Notifications → SMS. With **Telegram** or
  **Custom**, don't - neither its form nor its on/off switch: both rebuild the settings from the
  form's fields.

### SMS (built-in)

The same fields as the dashboard's SMS form: SMS service provider, URL, *Replace space character with*,
phone number 1 and 2, user name, password, and *Other* parameters - each with the **parameter name** the
provider expects (e.g. `to`, `user`, `password`, `api_id`, `text`). Unlike the dashboard's form, the
parameter names can be changed here; a field with no parameter name is not used and not shown in the
dashboard's form (e.g. give an *Other* field a name to make it appear there).

Save writes the whole file in the dashboard's own format - including the order of the elements, which
matters: the dashboard's own Save writes its values into them by position, so a file in another order
gets its values mixed up the next time the dashboard's form is saved. The request is built the way the
dashboard does it: `user=...&password=...&<others>&to=<phone>&text=` for each phone number. The dashboard's checks
apply too: phone numbers are digits only (country code included), the user name and password are needed
when they have a parameter name, and the password can't contain `< > % & . *`.

The form shows the settings in use; when Telegram or Custom is in use, the SMS settings the app kept when
it first replaced them (`Nas_Prog/custom/customnotify/sms_conf.before.xml`, readable only by root), or an
example. **Send test** sends a real SMS (it asks first).

### Telegram

1. In Telegram, talk to **@BotFather**, send `/newbot` and follow the steps. It gives you the **bot token**
   (`123456789:AAH...`). Paste it into *Bot token* (**show** reveals what you typed).
2. Send your bot a message - or add it to a group, or make it an administrator of a channel and post
   something there.
3. Press **Find chat IDs**. The chats the bot has seen are listed: click a header to sort, tick up to two
   rows with a click, Space or their tick box, then **Use ticked chats**. Or type the IDs yourself:
   a person's chat (`12345678`), a group (`-4711...`) or a channel (`-100...` or `@channelname`).
4. *Second chat ID* is optional - the NAS's sender has room for two recipients.
5. *Silent* sends the messages without a sound on the phone.

*Find chat IDs* uses Telegram's `getUpdates`, which only shows messages from about the last 24 hours, and
does not work for a bot that has a webhook set.

### Custom

The NAS sends each alert as a form POST to the **URL**, with the **parameters** followed by the alert text
as the body - e.g. `title=NAS&message=` + the alert. **Start from** fills in an example; then replace the
parts in CAPITALS:

| Example | URL | Parameters | Spaces |
|---|---|---|---|
| Gotify | `https://YOUR-GOTIFY-SERVER/message?token=YOUR-APP-TOKEN` | `title=NAS%20alert&priority=5&message=` | `%20` |
| Pushover | `https://api.pushover.net/1/messages.json` | `token=YOUR-APP-TOKEN&user=YOUR-USER-KEY&message=` | `%20` |
| ntfy | `https://ntfy.sh/YOUR-TOPIC` | `NAS alert: ` (the whole body is the message) | space |
| Form POST | `https://example.com/send` | `key=YOUR-KEY&to=RECIPIENT&message=` | `%20` |

* **Second recipient** - optional parameters for a second copy of each alert (e.g. another user key).
* **Spaces in the alert** - what the NAS puts in place of spaces: `%20` or `+` for form fields, a plain space
  when the body is the message itself (ntfy).
* Encode special characters in your own values (a space is `%20`, `&` is `%26`).

Services that need JSON or extra headers (Discord, Slack, ...) can't be reached this way: the NAS's
sender only sends a form POST.

### What the NAS sends, testing and the log

* **What the NAS sends for an alert** shows the request for an example alert, as the settings on the page
  are now (the bot token and the SMS password are hidden).
* **Save** writes the settings (both files).
* **Send test** sends the same request as the NAS, with the settings on the page (even unsaved), and shows
  the service's answer - e.g. Telegram's "chat not found".
* **Send a test through the NAS** makes the NAS's own sender send its test message (`This is a SMS test.`)
  with the saved settings, exactly like an alert. It doesn't report whether the message arrived, so check
  your phone.
* **Log** lists the changes and tests (never the token).

### How the alerts look

The NAS adds the name of the NAS on a second line:

```
"Volume_1" Has Degraded.
Your MyCloudEX2Ultra
```

### Things to know

* With Telegram or Custom, **leave Settings → Notifications → SMS alone**: its Save and its on/off switch
  rebuild the settings from the form's fields. Its **Test SMS** button refuses these settings (e.g. a
  negative chat ID); use the test buttons in this app instead.
* The NAS's sender doesn't check the answer of the service: wrong settings fail silently. Use **Send test**
  after changing them.
* It only replaces spaces in the alert text; an alert containing `&`, `%` or `+` could arrive shortened
  or changed. WD's alert texts rarely have these.
* Disabling or uninstalling the app leaves the saved settings in place - the alerts keep going where you
  set them. To go back to SMS, choose **SMS (built-in)** and **Save** before uninstalling, or set up the
  provider in the dashboard again.


## The settings, by hand

What the app writes for Telegram (both files; `&` is written `&amp;` in XML):

```xml
<common>
  <sms_enable>1</sms_enable>
  <using_station>Telegram</using_station>
  <url_arg1>chat_id=-1000000000000&amp;text=</url_arg1>
  <url_arg2></url_arg2>
  ...
</common>
<station>
  <item item_name="Telegram">
    <url>https://api.telegram.org/bot0000000000:xxxxxxxxxxxxx/sendMessage</url>
    <special_char>%20</special_char>
    <country_code1></country_code1>
    <phone_number1 arg_name="chat_id">-1000000000000</phone_number1>
    <country_code2></country_code2>
    <phone_number2 arg_name="chat_id"></phone_number2>
    <text arg_name="text"></text>
    <username></username>
    <password></password>
    <other1></other1>
  </item>
</station>
```

For an alert, the NAS's `send_sms --using_station -m "<alert>"` sends `POST <url>` with the body
`<url_arg1><alert>`, and the same again with `<url_arg2>` when it is set. The phone number fields are only
used by the dashboard's form. Test over SSH with `send_sms --using_station -t`.


## Security

* The page and its API only work for logged-in dashboard users in the **administrators** group, and the
  API only accepts requests from the page itself.
* The bot token is stored where the NAS keeps it (in the SMS settings), is not shown on the page unless you
  press *show*, is hidden in the preview and never written to the log.
* The SMS provider's password is shown only in a password field (like the dashboard's form), hidden in
  the preview, and never written to the log.


## Building

```sh
./build.sh
```

builds `dist/MyCloudEX2Ultra_customnotify_<version>.bin` (other models: `./build.sh <model>`, see
[My Cloud Upgrade's README](../my-cloud-upgrade/README.md#building-for-another-model)). WD's packaging
tool is downloaded into `tools/` the first time. The app is PHP only - no programs for the NAS.


## Tests

* `test/test.sh` - the page's functions against a fake NAS folder: reading and writing the SMS settings
  (the dashboard's format and checks, Telegram, custom, unusual file layouts), test sends and chat IDs against a
  local HTTP server. With `WD_SEND_SMS` pointing at WD's own `send_sms` (e.g. run with qemu and the NAS's
  `libsmsconf.so`), that program reads the settings the app wrote, and its requests are compared with
  what the app expects.
* `test/test_nas.sh` - the app installed into a fake NAS: the install / enable / disable / remove scripts,
  the API with real dashboard sessions, and the page in a browser (`test/ui.test.js`, Playwright; with and
  without stand-ins for the dashboard's switch functions). It
  changes the machine it runs on, so use a throwaway container, as root:
  `PW=/path/with/node_modules [WD_SEND_SMS=...] ./test/test_nas.sh`.
