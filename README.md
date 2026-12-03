# wd-cloud-tools

Small tools for **WD My Cloud OS 5** NAS devices (tested on a My Cloud EX2 Ultra).

| Tool | What it does |
|---|---|
| [My Cloud Upgrade](my-cloud-upgrade/) | Dashboard app for the usual "after SSH" jobs: SSH key login (edit/import keys, key-only or key + password), root's `.profile`, uploading and installing your own tools as commands, and boot scripts - all kept alive across reboots in fixed folders in `Nas_Prog`. Settings page under **Apps → My Cloud Upgrade → Configure**. |
| [Cryptomator Vaults](cryptomator-nas/) | Dashboard app for Cryptomator vaults on the NAS, laid out like the desktop app: create (wizard with recovery key and test unlock), open existing, recover, unlock and lock. An unlocked vault is mounted as a folder owned by your share user and can be shared on the network while it is unlocked. ARM models (EX2 Ultra); uses the Cryptomator CLI fork with its own FUSE support. |
| [Custom Notification](custom-notification/) | Dashboard app that sends the NAS's alerts to **Telegram** or a web service (Gotify, Pushover, ntfy, or any form POST) by setting up the NAS's own SMS sender for it - it only edits the SMS settings file. Also a full SMS (built-in) form in the dashboard's own format, Telegram chat-ID finder, request preview and tests. |

Ready-built packages are on the [Releases](../../releases) page and in each tool's `dist/` folder.
Each tool's README explains how to install, use and build it.

These tools are not made or supported by Western Digital. Changing the NAS over SSH or installing
custom apps is at your own risk.
