# My Cloud Upgrade

A small app for **WD My Cloud OS 5** NAS devices that does the usual "after SSH" setup jobs from a
settings page in the dashboard - and keeps them alive across reboots:

* **SSH key login** - edit or import the public keys allowed to log in, and choose *key only* or
  *key + password* login (`sshd_config` is changed for you).
* **Login settings** - edit root's `.profile` (aliases, `EDITOR`, ...).
* **Your own tools** - upload programs, scripts or `.tar.gz` / `.tar` archives, install archives with one
  click, and have every program linked as a command you can run by name.
* **Your own boot scripts** - run after everything else at every boot.

On these devices the system disk (`/`) is a RAM disk that the firmware rebuilds at every boot. Anything
changed there over SSH is gone after a restart; only the data volume (`/mnt/HD/...`) keeps its contents.
My Cloud Upgrade keeps everything in **fixed folders in `Nas_Prog` on the data volume** and puts it back
into place at every boot:

| What | Stored in (under `/mnt/HD/HD_a2/Nas_Prog/`) | At boot |
|---|---|---|
| SSH public keys | `custom/persist/settings/authorized_keys` | copied to `/home/root/.ssh/authorized_keys` |
| SSH login method | `custom/mycloudupgrade.conf` (`ssh_login`) | applied to `sshd_config` once sshd runs |
| Login settings | `custom/persist/settings/profile` | linked as `/home/root/.profile` |
| Commands (programs, scripts, app folders) | `custom/persist/sbin/` (changeable) | linked into `/usr/local/bin` (changeable) |
| Your boot scripts | `custom/persist.d/*.sh` | run in alphabetical order |

The app's package name is `mycloudupgrade`, so it lives in
`Nas_Prog/mycloudupgrade`, its page is served from `/apps/mycloudupgrade/`, and its source in this repository is
`src/mycloudupgrade/` - WD's packaging tool needs that folder to carry the package name.

> Tested on a **My Cloud EX2 Ultra** (OS 5, PHP 7.4). Other OS 5 models should work the same way (see
> [Building for another model](#building-for-another-model)), but have not been tested.
> Use at your own risk - WD does not support custom apps or SSH changes.


## Install

1. Download the package for your model from the [Releases](../../releases) page
   (or `dist/` in this repository), e.g. `MyCloudEX2Ultra_mycloudupgrade_4.01.bin`.
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Make sure the app is enabled. It runs once right away and creates its folders.
4. Click **Configure** to open the settings page.

Updating: remove the old version (**Apps → Uninstall**), then install the new one. Your files in
`Nas_Prog/custom` are kept. Coming from version 3.x or older, see
[Updating from 3.x](#updating-from-3x-package-bootrestore) - the app had a different package name then.
Files from version 1.x are moved into the new layout automatically (see [Updating from 1.x](#updating-from-1x)).


## The settings page

**Apps → My Cloud Upgrade → Configure** opens the page inside the dashboard. Only dashboard
**administrators** can use it (see [Security](#security)). It has one box per job:

### SSH authentication keys

* The switch decides whether the stored keys are put in place at every boot.
* The text box holds `authorized_keys` - one **public** key per line (e.g. the contents of
  `id_ed25519.pub`).
* **Upload...** picks a file on your computer and adds the public keys found in it to the box:
  OpenSSH `.pub` and `authorized_keys` files, PuTTY / KeeAgent / Pageant `.ppk` files and PuTTYgen's
  "SSH2 public key" export. For a `.ppk` only the public part is read, in the browser - the private part
  never leaves your computer. Keys already in the box are not added twice; a private key on its own is
  refused.
* **Download keyfile** downloads the stored `authorized_keys` (or the one in use, when nothing is stored).
* **Login method**: *Key only* or *Key + password*, then **Apply**. Apply does both jobs: it stores the
  keys in the box (and puts them in use right away) and sets the login method. The change is checked
  with `sshd -t` first and sshd reloads its settings; open SSH sessions stay connected.
  *Key only* is only accepted when at least one stored key is also in use, and storing an empty key
  list is refused while *key only* is set - so you can't lock yourself out by accident.
* This box only works while SSH is enabled in the dashboard (**Settings → Network**); otherwise it says
  so and its controls are disabled.

The firmware may rewrite `sshd_config` at boot or when SSH is switched off and on. The app applies your
login method again at every boot, as soon as sshd runs. After switching SSH off and on in the dashboard,
open the page and press **Apply** (or reboot).

### Custom profile settings

* The switch decides whether `/home/root/.profile` is linked to the stored profile at every boot.
* Edit the profile in the text box; **Upload...** loads a file into it, **Download profile** downloads
  the stored profile, **Save** stores it and links it right away. It applies at your next SSH login.
* When nothing is stored yet, the box shows the `.profile` currently in use, so Save keeps it.

### Commands and apps

* The switch decides whether commands are linked at every boot.
* **Source folder** - always below `/mnt/HD/HD_a2/Nas_Prog/`; only the rest of the path can be changed
  (default `custom/persist/sbin`). **Test** checks it; if it doesn't exist, **Create folder** creates it.
* **Upload files...** uploads one or more files into the source folder (in 2 MB pieces, with a progress
  bar; large files such as a 40 MB tool bundle work). An existing file is only replaced after asking.
* **Target folder** - one of `/usr/local/bin` (default), `/usr/local/sbin`, `/usr/sbin`, `/sbin`.
  The page says whether it is on root's PATH (on OS 5 `/usr/local/sbin` is not).
* Below it, the folder's content is listed (**Refresh content** reloads it): each entry with its type
  (script, ARM program, app folder, archive, ...), the command name it gets and whether it is linked in
  the target folder. Click a column header to sort. Per entry:
  * **Install** (archives) extracts a `.tar.gz`, `.tgz` or `.tar` into the source folder, keeping
    execute permissions. Tick *delete archives after installing* to remove the archive afterwards.
  * **Make executable** (files without execute permission) runs `chmod 755`, e.g. for an uploaded script.
* Select rows by clicking them, with Space, or with their tick box (the tick column sorts too), then
  **Delete selected**. Folders are deleted with everything in them, and command links pointing at a
  deleted entry are removed. The button stays grey while nothing is selected.

New commands are linked at the next boot, or straight away with **Run restore now**.

### Scripts, saving and the log

* **Scripts run after the restore** lists `custom/persist.d/` in the same kind of table:
  **Refresh content**, **Upload...** and **Delete selected**. Only `*.sh` files are run (with `sh`, as
  root, at every boot) - upload only scripts you trust.
* **Save settings** stores the three switches, the source and the target folder in
  `custom/mycloudupgrade.conf`; **Run restore now** applies everything immediately.
* **Log** shows what was done at the last runs.

Working on the page keeps your dashboard login alive: the dashboard's idle logout otherwise only counts
clicks on its own links.

Turning a switch off only stops that item being restored - the stored copy stays, so turning it on again
brings it back unchanged.


## What to put where

| You want to keep ... | Put it here | Notes |
|---|---|---|
| SSH key login for root | `custom/persist/settings/authorized_keys` | edit on the page (SSH box) |
| Login settings (aliases, EDITOR, ...) | `custom/persist/settings/profile` | edit on the page (profile box) |
| A program or script you run by name | `custom/persist/sbin/<name>` | upload on the page; must be executable |
| A program that comes with its own folder | `custom/persist/sbin/<name>/` | upload its `.tar.gz` and press Install; linked when it holds `<name>/<name>` or `<name>/bin/<name>` |
| Anything else that must happen at boot | `custom/persist.d/NN-name.sh` | e.g. writing a file into `/etc` |

How commands are found in the source folder:

* An **executable file** (or a link to one) becomes a command of the same name -
  `persist/sbin/cmcli` → `/usr/local/bin/cmcli`.
* A **folder** is an app when it contains a program of the same name, directly or in `bin/` -
  `persist/sbin/nano/bin/nano` → `/usr/local/bin/nano`,
  `persist/sbin/cryptomator-cli/cryptomator-cli` → `/usr/local/bin/cryptomator-cli`.
* Hidden entries (`.name`), non-executable files and folders without such a program are ignored.

Commands are **linked, not copied**: the RAM disk is small (about 50 MB), and a link means a changed
program is used right away. A file that already exists in the target folder - which after a reboot can
only be the firmware's own - is **never replaced**; it is listed as "name taken by firmware". Links to
programs that you removed from the source folder are cleaned up.

The SSH keys are **copied, not linked**, because sshd refuses key files below folders that others can
write to, and `Nas_Prog` is writable by everyone.

**Don't** put these in the store:

* Private SSH keys (`id_rsa`, `id_ed25519`, ...). The NAS only needs `authorized_keys` - the *public*
  keys that may log in.
* Files the firmware manages itself, such as Samba or network settings - change those in the dashboard.


## Scripts after the restore (`persist.d`)

For anything that isn't covered above, put a shell script into `custom/persist.d/` (see
`examples/persist.d/`):

* Only `*.sh` files run, with `sh`, in alphabetical order (`10-...`, `20-...`) - they don't need to be
  executable. Other files are ignored.
* They run **in the background** after the restore, so a slow or stuck script never holds up the NAS's
  start-up.
* Their output, errors and exit codes go to `mycloudupgrade.log`.
* They run as root - only put scripts there that you have read. The page lists them, but scripts can
  only be added over SSH.


## Where everything lives

```
/mnt/HD/HD_a2/Nas_Prog/
├── mycloudupgrade/              the app (installed by the dashboard - don't put files here)
│   └── web/                     the settings page, served as /apps/mycloudupgrade/
└── custom/                      YOUR files - kept when the app is updated or removed
    ├── persist/
    │   ├── settings/
    │   │   ├── authorized_keys
    │   │   └── profile
    │   └── sbin/                default source folder for commands
    ├── persist.d/               scripts run after the restore
    ├── mycloudupgrade.conf      settings (written by the page; can be edited by hand)
    └── mycloudupgrade.log
```

`Nas_Prog` is hidden from SMB on OS 5 (Samba's `veto files`), so all of this is only reachable over SSH
and through the settings page.

`mycloudupgrade.conf`, if you prefer to edit it by hand:

```
restore_ssh_keys=yes
restore_profile=yes
link_commands=yes
commands_source=custom/persist/sbin
commands_target=/usr/local/bin
ssh_login=key            # key | key+password | empty = sshd_config is not changed
```

Invalid values (a source path with `..`, a target that isn't one of the four folders) are ignored and
the default is used; the log says so.


## Without the settings page

Everything also works over SSH:

```sh
# store the current profile and keys (same as Save / Apply on the page)
sh examples/setup-persist.sh

# apply changes right away (same as "Run restore now")
/mnt/HD/HD_a2/Nas_Prog/mycloudupgrade/mycloudupgrade.sh --force

# see what happened
cat /mnt/HD/HD_a2/Nas_Prog/custom/mycloudupgrade.log
```

Example log:

```
2026-12-02 16:20:11 restore started
2026-12-02 16:20:11   link  /home/root/.profile -> persist/settings/profile
2026-12-02 16:20:11   file  /home/root/.ssh/authorized_keys (1 key(s))
2026-12-02 16:20:11   link  /usr/local/bin/cmcli -> custom/persist/sbin/cmcli
2026-12-02 16:20:11   link  /usr/local/bin/nano -> custom/persist/sbin/nano/bin/nano
2026-12-02 16:20:11 restore finished
```


## Security

The settings page is protected twice:

1. **By the dashboard:** WD's front-end server (`nasAdmin`) only passes requests for `/apps/...` on
   when they carry a dashboard login **and** come from the dashboard's own pages (a `Referer` from the
   NAS); anything else gets `403 Forbidden`. That is why the page has no address of its own: the
   dashboard loads it in the background, and typing its address into a browser is refused even when
   you are logged in.
2. **By My Cloud Upgrade itself:**
   * It reads the dashboard's login session on the NAS (it cannot be faked in the browser) and only
     accepts users in the NAS's `administrators` group. Other users get an explanation instead of the
     controls.
   * Every change must come from the page itself: a `POST` with a special header from the same origin.
     Requests sent from other web sites while you are logged in are refused.
   * Folder paths are restricted to letters, digits, `.`, `_`, `-` and `/`, below `Nas_Prog`, without
     `..`. Target folders come from a fixed list. Uploaded file names are restricted the same way.
   * Archives are listed before they are installed and refused if any entry or link would point
     outside the source folder (absolute paths, `..`).
   * Only public SSH keys are accepted; text containing a private key is refused.
   * `sshd_config` changes are checked with `sshd -t` before they are used, and *key only* needs a
     working key.
   * Deleting never touches the app's own folder or the stored settings (`custom/persist`,
     `custom/persist/settings`, `custom/persist.d`, `mycloudupgrade.conf`, `mycloudupgrade.log`), and links
     are removed, never followed.
   * **Download** is a plain link (`download.php`), so it is only answered for a logged-in administrator,
     from the NAS's own pages, and only for the key file or the profile.

The app is also marked admin-only in the dashboard (`UserControl: 1`).

To check the first layer yourself: with the dashboard open and logged in, run this in the browser's
developer console (F12) - it prints `200`; in a private window, or with `referrerPolicy: 'no-referrer'`
added, it prints `403`:

```js
fetch('/apps/mycloudupgrade/index.php').then(r => console.log(r.status))
```


## Updating from 3.x (package "bootrestore")

Up to version 3.x the app's package name was `bootrestore`, which the dashboard showed in some messages
("The bootrestore app is already installed..."). Since 4.00 it is `mycloudupgrade`, so the dashboard treats
it as a different app:

1. **Apps → My Cloud Upgrade → Uninstall** the old version first (it removes only `Nas_Prog/bootrestore`).
2. Install the new `.bin`.

On its first run the new version renames `custom/bootrestore.conf` and `custom/bootrestore.log` to
`custom/mycloudupgrade.conf` / `.log`; everything else in `Nas_Prog/custom` is used as it is. If the old
version is still installed, the settings page says so - both would otherwise run at every boot.


## Updating from 1.x

Version 1 restored everything in `custom/persist/` as a mirror of `/` and ran scripts from
`custom/boot.d/`. On the first run, version 2:

* moves `persist/home/root/.profile` to `persist/settings/profile` (if it was a link to another file,
  that file is moved and its old path becomes a link, so nothing that points at it breaks),
* moves `persist/home/root/.ssh/authorized_keys` to `persist/settings/authorized_keys`,
* renames `boot.d/` to `persist.d/`,
* logs a note for anything else left in `persist/`, which is no longer restored - use a `persist.d`
  script for it.


## Uninstall

Remove the app in the dashboard (**Apps → My Cloud Upgrade → Uninstall**). This deletes only
`Nas_Prog/mycloudupgrade`; your `Nas_Prog/custom` folder stays. Restored files and links stay until the
next reboot.


## How it works

WD's App Server calls the app's scripts at fixed points (WD My Cloud OS 5 App SDK):

| Script | Called when | What it does here |
|---|---|---|
| `install.sh` | app is installed | moves the app into `Nas_Prog/mycloudupgrade` |
| `init.sh` | after install and when the App Server starts (at boot) | links the page into `/var/www/apps`, runs `mycloudupgrade.sh` |
| `start.sh` | app is enabled (also at boot) | same as `init.sh` |
| `stop.sh` | app is disabled | nothing (no daemon) |
| `clean.sh` | before removal | removes the page link and the once-per-boot marker |
| `preinst.sh` | before a reinstall | nothing (your files live outside the app folder) |
| `remove.sh` | app is removed | deletes `Nas_Prog/mycloudupgrade` - and only that folder |

`mycloudupgrade.sh` runs once per boot (a marker file in `/tmp`, which is cleared at every reboot), or
again with `--force`. The SSH login method is applied in the background: after a boot sshd may start
later than the app, so it waits up to 3 minutes for the running sshd, writes the two settings
(`PubkeyAuthentication`, `PasswordAuthentication`) to the top of its `sshd_config` (sshd uses the first
value it finds; `Match` blocks are left alone), checks the file with `sshd -t` and sends sshd `HUP`.

The settings page (`CenterType: 1`, `AddonIndexPage: index.php`) is loaded by the dashboard from
`/apps/mycloudupgrade/index.php` - i.e. `/var/www/apps/mycloudupgrade/`, which `init.sh` links to the app's
`web/` folder - and inserted into the dashboard's app pane. The dashboard then calls the page's
`page_load()` function. The icon is loaded from `/apps/mycloudupgrade/mycloudupgrade.png`.

The environment variables `MCU_ROOT`, `MCU_CUSTOM`, `MCU_MARKER` and the
`MCU_*` test hooks in `web/lib.php` exist only for the tests; the PHP hooks are ignored unless
PHP runs on the command line.


## Building

The `.bin` package is a 204-byte header followed by a `tar.gz` of `src/mycloudupgrade/`, made with WD's
packaging tool `MyCloudOS5_mksapkg`. `build.sh` does everything:

```sh
git clone https://github.com/YoNevelt/wd-cloud-tools
cd wd-cloud-tools/my-cloud-upgrade
./build.sh                 # -> dist/MyCloudEX2Ultra_mycloudupgrade_<version>.bin
```

Requirements:

* **64-bit x86 Linux** - WD's tool only exists for that. On Windows, WSL works.
* `bash`, `curl`, `tar`, `libxml2`, and `openssl` with the **legacy provider** (Debian/Ubuntu:
  `sudo apt install curl libxml2 openssl`).

What `build.sh` does:

1. Downloads `MyCloudOS5_mksapkg` once into `tools/` from a fixed commit of
   [goldstar611/WesternDigital-MyCloud-Apps](https://github.com/goldstar611/WesternDigital-MyCloud-Apps)
   and checks its SHA-256. WD's tool is not stored in this repository. To use your own copy:
   `MKSAPKG=/path/to/MyCloudOS5_mksapkg ./build.sh`.
2. Checks the scripts for syntax errors and Windows line endings (CRLF), which would break them on the
   NAS.
3. Turns on OpenSSL's legacy provider for the build only (see the pitfall below).
4. Builds the package in a scratch copy, so `src/` stays clean.
5. Unpacks the result and verifies its signature before copying it to `dist/`.

### Pitfall: "Unable to upload app package ... check your network connection"

The packaging tool signs a package by running `echo "<package>" | openssl bf-cbc -md sha256 ...` and
storing the result as `apkg.sign` inside it. OpenSSL 3 only offers Blowfish (`bf-cbc`) through its
*legacy* provider, which is off by default. Without it the tool still reports success, but writes an
`apkg.sign` with nothing encrypted in it - and the NAS rejects the upload with the misleading message
above. `build.sh` enables the legacy provider and refuses to finish if the signature is not valid.

To check any package by hand:

```sh
tail -c +205 package.bin > app.tar.gz && tar -xzf app.tar.gz
openssl bf-cbc -d -md sha256 -k Lidho.mdk3K3h -in mycloudupgrade/apkg.sign -provider legacy -provider default
# must print the package name: mycloudupgrade
```

### Building for another model

The scripts don't depend on the CPU, so the same sources work for every OS 5 model; only the package
header differs. Pass the model name:

```sh
./build.sh WDMyCloudEX4100
```

Model names accepted by WD's tool: `WDMyCloud`, `WDMyCloudEX4100`, `WDMyCloudDL4100`, `WDMyCloudEX2100`,
`WDMyCloudDL2100`, `WDMyCloudMirror`, `MyCloudEX2Ultra`, `MyCloudPR4100`, `MyCloudPR2100`, `WDCloud`.
Only `MyCloudEX2Ultra` has been tested on real hardware.

### Testing

```sh
./test/test.sh               # restore script and lifecycle scripts, against a fake root folder
php test/test_web.php        # settings page functions, against a fake NAS folder
./test/test_web_server.sh    # settings page protection, with PHP's web server and real sessions
./test/test_page.sh          # the page itself in a simulated browser (jsdom): buttons, tables, key files
```

Nothing on the machine is changed outside temporary folders. `test.sh` uses BusyBox's `sh` when
installed (`sudo apt install busybox`), like the NAS does. `test_web_server.sh` needs two local test
accounts - see the top of that file. `test_page.sh` needs Node.js, `ssh-keygen` and `puttygen`
(`sudo apt install nodejs npm openssh-client putty-tools`); it installs jsdom and jQuery into a temporary
folder the first time.

### Releasing a new version

1. Change the code in `src/mycloudupgrade/`, then raise `Version:` in `src/mycloudupgrade/apkg.rc` and
   `MCU_VERSION` in `src/mycloudupgrade/web/lib.php`.
2. Run the tests, then `./build.sh`.
3. Commit `src/` and the new file in `dist/`, and attach the `.bin` to a GitHub release.


## Files in this folder

```
my-cloud-upgrade/
├── src/mycloudupgrade/      the app (the folder name must match "Package:" in apkg.rc)
│   ├── apkg.rc              app description read by the packaging tool
│   ├── mycloudupgrade.sh    the restore logic
│   ├── init.sh start.sh stop.sh clean.sh install.sh preinst.sh remove.sh
│   ├── mycloudupgrade.png   icon
│   └── web/                 settings page: index.php (page), api.php (actions), download.php, lib.php, icon
├── build.sh                 builds dist/<model>_mycloudupgrade_<version>.bin
├── test/                    test.sh, test_web.php, test_web_server.sh, test_page.sh + page.test.js
├── examples/                profile, setup-persist.sh, persist.d/50-example.sh
└── dist/                    ready-built packages
```


## Credits

* App lifecycle and package format: *WD My Cloud OS 5 App SDK* (Add-On SDK v2.0.18), as published in
  [goldstar611/WesternDigital-MyCloud-Apps](https://github.com/goldstar611/WesternDigital-MyCloud-Apps),
  which also provides the packaging tool.
* Settings-page integration (`/var/www/apps`, `page_load()`, `CenterType`, the `Referer` check) as found
  in the OS 5 dashboard.
