# Boot Restore

A small app for **WD My Cloud OS 5** NAS devices that keeps your custom settings and commands alive
across reboots - with a settings page in the dashboard.

On these devices the system disk (`/`) is a RAM disk that the firmware rebuilds at every boot. Anything
you change there over SSH - root's `.profile`, the SSH keys allowed to log in, commands you added - is
gone after a restart. Only the data volume (`/mnt/HD/...`) keeps its contents.

Boot Restore keeps your settings in **fixed folders in `Nas_Prog` on the data volume** and puts them
back into place at every boot:

| Setting | Stored in (under `/mnt/HD/HD_a2/Nas_Prog/`) | Restored at boot as |
|---|---|---|
| **SSH authentication keys** | `custom/persist/settings/authorized_keys` | copy: `/home/root/.ssh/authorized_keys` |
| **Custom profile settings** | `custom/persist/settings/profile` | link: `/home/root/.profile` |
| **Commands** (programs, scripts, app folders) | `custom/persist/sbin/` (changeable) | links in `/usr/local/bin` (changeable) |
| **Scripts to run after the restore** | `custom/persist.d/*.sh` | run in alphabetical order |

> Tested on a **My Cloud EX2 Ultra** (OS 5). Other OS 5 models should work the same way (see
> [Building for another model](#building-for-another-model)), but have not been tested.
> Use at your own risk - WD does not support custom apps or SSH changes.


## Install

1. Download the package for your model from the [Releases](../../releases) page
   (or `dist/` in this repository), e.g. `MyCloudEX2Ultra_bootrestore_2.00.bin`.
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Make sure the app is enabled. It runs once right away and creates its folders.
4. Click **Configure** to open the settings page.

Updating from version 1.x: install the new `.bin` over the old one. Your files are moved into the new
layout automatically on the first run (see [Updating from 1.x](#updating-from-1x)).


## The settings page

**Apps → BootRestore → Configure** opens the page inside the dashboard. Only dashboard
**administrators** can use it (see [Security](#security)).

**Settings to preserve**

* **SSH authentication keys** - on: the saved keys are copied to `/home/root/.ssh/authorized_keys` at
  boot. The page shows how many keys are saved and whether they match the keys in use.
  **Save current keys** copies the keys in use into the store.
* **Custom profile settings** - on: `/home/root/.profile` is linked to the saved profile at boot.
  **Save current .profile** appears when `/home/root/.profile` is a separate file and copies it into
  the store.

**Commands to preserve**

* **Link commands at boot** - on: every command found in the source folder is linked into the target
  folder at boot, so you can run it by name in any SSH session.
* **Source folder** - always below `/mnt/HD/HD_a2/Nas_Prog/`; only the rest of the path can be changed
  (default `custom/persist/sbin`).
  * **Test** checks the folder. If it doesn't exist, **Create folder** creates it.
  * **List contents** shows each entry with its type (script, ARM program, app folder, ...), the command
    name it gets, and whether it is already linked. Click a column header to sort.
* **Target folder** - one of `/usr/local/bin` (default), `/usr/local/sbin`, `/usr/sbin`, `/sbin`.
  The page says whether it is on root's PATH (on OS 5 `/usr/local/sbin` is not).

**Save settings** stores your choices in `custom/bootrestore.conf`; they apply at the next boot.
**Run restore now** applies them straight away. The **Log** at the bottom shows what was done.

Turning a setting off only stops it being restored - the saved copy stays, so turning it on again
brings it back unchanged.


## What to put where

| You want to keep ... | Put it here | Notes |
|---|---|---|
| SSH key login for root | `custom/persist/settings/authorized_keys` | or **Save current keys** on the page |
| Login settings (aliases, EDITOR, ...) | `custom/persist/settings/profile` | or **Save current .profile**; edit the saved file afterwards |
| A program or script you run by name | `custom/persist/sbin/<name>` | must be executable (`chmod +x`) |
| A program that comes with its own folder | `custom/persist/sbin/<name>/` | linked when it holds `<name>/<name>` or `<name>/bin/<name>` |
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
* Their output, errors and exit codes go to `bootrestore.log`.
* They run as root - only put scripts there that you have read. The page lists them, but scripts can
  only be added over SSH.


## Where everything lives

```
/mnt/HD/HD_a2/Nas_Prog/
├── bootrestore/                 the app (installed by the dashboard - don't put files here)
│   └── web/                     the settings page, served as /apps/bootrestore/
└── custom/                      YOUR files - kept when the app is updated or removed
    ├── persist/
    │   ├── settings/
    │   │   ├── authorized_keys
    │   │   └── profile
    │   └── sbin/                default source folder for commands
    ├── persist.d/               scripts run after the restore
    ├── bootrestore.conf         settings (written by the page; can be edited by hand)
    └── bootrestore.log
```

`Nas_Prog` is hidden from SMB on OS 5 (Samba's `veto files`), so all of this is only reachable over SSH
and through the settings page.

`bootrestore.conf`, if you prefer to edit it by hand:

```
restore_ssh_keys=yes
restore_profile=yes
link_commands=yes
commands_source=custom/persist/sbin
commands_target=/usr/local/bin
```

Invalid values (a source path with `..`, a target that isn't one of the four folders) are ignored and
the default is used; the log says so.


## Without the settings page

Everything also works over SSH:

```sh
# save the current profile and keys (same as the "Save current" buttons)
sh examples/setup-persist.sh

# apply changes right away (same as "Run restore now")
/mnt/HD/HD_a2/Nas_Prog/bootrestore/bootrestore.sh --force

# see what happened
cat /mnt/HD/HD_a2/Nas_Prog/custom/bootrestore.log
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
2. **By Boot Restore itself:**
   * It reads the dashboard's login session on the NAS (it cannot be faked in the browser) and only
     accepts users in the NAS's `administrators` group. Other users get an explanation instead of the
     controls.
   * Every change must come from the page itself: a `POST` with a special header from the same origin.
     Requests sent from other web sites while you are logged in are refused.
   * Folder paths are restricted to letters, digits, `.`, `_`, `-` and `/`, below `Nas_Prog`, without
     `..`. Target folders come from a fixed list.
   * The page cannot add or edit scripts in `persist.d` - only list them.

The app is also marked admin-only in the dashboard (`UserControl: 1`).

To check the first layer yourself: with the dashboard open and logged in, run this in the browser's
developer console (F12) - it prints `200`; in a private window, or with `referrerPolicy: 'no-referrer'`
added, it prints `403`:

```js
fetch('/apps/bootrestore/index.php').then(r => console.log(r.status))
```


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

Remove the app in the dashboard (**Apps → BootRestore → Uninstall**). This deletes only
`Nas_Prog/bootrestore`; your `Nas_Prog/custom` folder stays. Restored files and links stay until the
next reboot.


## How it works

WD's App Server calls the app's scripts at fixed points (WD My Cloud OS 5 App SDK):

| Script | Called when | What it does here |
|---|---|---|
| `install.sh` | app is installed | moves the app into `Nas_Prog/bootrestore` |
| `init.sh` | after install and when the App Server starts (at boot) | links the page into `/var/www/apps`, runs `bootrestore.sh` |
| `start.sh` | app is enabled (also at boot) | same as `init.sh` |
| `stop.sh` | app is disabled | nothing (no daemon) |
| `clean.sh` | before removal | removes the page link and the once-per-boot marker |
| `preinst.sh` | before a reinstall | nothing (your files live outside the app folder) |
| `remove.sh` | app is removed | deletes `Nas_Prog/bootrestore` - and only that folder |

`bootrestore.sh` runs once per boot (a marker file in `/tmp`, which is cleared at every reboot), or
again with `--force`.

The settings page (`CenterType: 1`, `AddonIndexPage: index.php`) is loaded by the dashboard from
`/apps/bootrestore/index.php` - i.e. `/var/www/apps/bootrestore/`, which `init.sh` links to the app's
`web/` folder - and inserted into the dashboard's app pane. The dashboard then calls the page's
`page_load()` function. The icon is loaded from `/apps/bootrestore/bootrestore.png`.

The environment variables `BOOTRESTORE_ROOT`, `BOOTRESTORE_CUSTOM`, `BOOTRESTORE_MARKER` and the
`BOOTRESTORE_*` test hooks in `web/lib.php` exist only for the tests; the PHP hooks are ignored unless
PHP runs on the command line.


## Building

The `.bin` package is a 204-byte header followed by a `tar.gz` of `src/bootrestore/`, made with WD's
packaging tool `MyCloudOS5_mksapkg`. `build.sh` does everything:

```sh
git clone https://github.com/YoNevelt/wd-cloud-tools
cd wd-cloud-tools/bootrestore
./build.sh                 # -> dist/MyCloudEX2Ultra_bootrestore_<version>.bin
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
openssl bf-cbc -d -md sha256 -k Lidho.mdk3K3h -in bootrestore/apkg.sign -provider legacy -provider default
# must print the package name: bootrestore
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
```

Nothing on the machine is changed outside temporary folders. `test.sh` uses BusyBox's `sh` when
installed (`sudo apt install busybox`), like the NAS does. `test_web_server.sh` needs two local test
accounts - see the top of that file.

### Releasing a new version

1. Change the code in `src/bootrestore/`, then raise `Version:` in `src/bootrestore/apkg.rc` and
   `BR_VERSION` in `src/bootrestore/web/lib.php`.
2. Run the three tests, then `./build.sh`.
3. Commit `src/` and the new file in `dist/`, and attach the `.bin` to a GitHub release.


## Files in this folder

```
bootrestore/
├── src/bootrestore/       the app (the folder name must match "Package:" in apkg.rc)
│   ├── apkg.rc            app description read by the packaging tool
│   ├── bootrestore.sh     the restore logic
│   ├── init.sh start.sh stop.sh clean.sh install.sh preinst.sh remove.sh
│   ├── bootrestore.png    icon
│   └── web/               settings page: index.php (page), api.php (actions), lib.php, icon
├── build.sh               builds dist/<model>_bootrestore_<version>.bin
├── test/                  test.sh, test_web.php, test_web_server.sh
├── examples/              profile, setup-persist.sh, persist.d/50-example.sh
└── dist/                  ready-built packages
```


## Credits

* App lifecycle and package format: *WD My Cloud OS 5 App SDK* (Add-On SDK v2.0.18), as published in
  [goldstar611/WesternDigital-MyCloud-Apps](https://github.com/goldstar611/WesternDigital-MyCloud-Apps),
  which also provides the packaging tool.
* Settings-page integration (`/var/www/apps`, `page_load()`, `CenterType`) as found in the OS 5
  dashboard.
