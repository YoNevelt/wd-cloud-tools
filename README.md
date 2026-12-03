# wd-cloud-tools

Small tools for **WD My Cloud OS 5** NAS devices (tested on a My Cloud EX2 Ultra).

| Tool | What it does |
|---|---|
| [My Cloud Upgrade](my-cloud-upgrade/) | Dashboard app for the usual "after SSH" jobs: SSH key login (edit/import keys, key-only or key + password), root's `.profile`, uploading and installing your own tools as commands, and boot scripts - all kept alive across reboots in fixed folders in `Nas_Prog`. Settings page under **Apps → My Cloud Upgrade → Configure**. |
| [Cryptomator Vaults](cryptomator-nas/) | Dashboard app for Cryptomator vaults on the NAS, laid out like the desktop app: create (wizard with recovery key and test unlock), open existing, recover, unlock and lock. An unlocked vault is mounted as a folder owned by your share user and can be shared on the network while it is unlocked. ARM models (EX2 Ultra); uses the Cryptomator CLI fork with its own FUSE support. |
| [Custom Notification](custom-notification/) | Dashboard app that sends the NAS's alerts to **Telegram** or a web service (Gotify, Pushover, ntfy, or any form POST) by setting up the NAS's own SMS sender for it - it only edits the SMS settings file. Also a full SMS (built-in) form in the dashboard's own format, Telegram chat-ID finder, request preview and tests. |
| [File Browser](file-browser/) | Double Commander style file manager in the browser: administrators see the whole system, every volume and share and can work as any user with that user's rights; other NAS users sign in on the app's own page and see only the shares they may use, read only or read/write as set under **Shares**. Single or Dual panels with tabs and favourites, keyboard and function keys, quick filter, tick by mask, find files (Alt+F7), cut / copy / paste, background copy / move / delete, properties with rights and owners (Alt+Enter), view (text, hex) and edit, uploads of any size, downloads as files or one `.tar`, wget and local AI models (Hugging Face, Ollama) into a folder, fonts, Double Commander style colours and file type colours; docked, floating or full screen. |

Ready-built packages are on the [Releases](../../releases) page and in each tool's `dist/` folder.
Each tool's README explains how to install, use and build it.

These tools are not made or supported by Western Digital. Changing the NAS over SSH or installing
custom apps is at your own risk.

## License

The code in this repository is under the [MIT License](LICENSE).

The Cryptomator Vaults package (`.bin`) also contains third-party software under its own licence: the
Cryptomator CLI (AGPL-3.0; the source of the version used is the fork
[YoNevelt/cryptomator-cli](https://github.com/YoNevelt/cryptomator-cli)) and the Java runtime it runs on
(GPL-2.0 with the Classpath Exception).
