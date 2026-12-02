# Boot Restore

A tiny app for **WD My Cloud OS 5** NAS devices that keeps your custom settings alive across reboots.

On these devices the system disk (`/`) is a RAM disk that the firmware rebuilds at every boot. Anything
you change there over SSH - root's `.profile`, the SSH keys allowed to log in, links in `/usr/bin` - is
gone after a restart. Only the data volume (`/mnt/HD/...`) keeps its contents.

Boot Restore keeps your settings in **fixed folders in `Nas_Prog` on the data volume** and copies them
back into place at every boot. It can also run your own commands at boot.

> Tested on a **My Cloud EX2 Ultra** (OS 5). Other OS 5 models should work the same way (see
> [Building for another model](#building-for-another-model)), but have not been tested.
> Use at your own risk - WD does not support custom apps or SSH changes.


## Where everything lives

Boot Restore only reads from these fixed paths. Nothing is configurable, and it never touches your
shares.

```
/mnt/HD/HD_a2/Nas_Prog/
├── bootrestore/              the app itself (installed by the dashboard - don't put files here)
└── custom/                   YOUR files - kept when the app is updated or removed
    ├── persist/              mirror of "/" : restored to the same path at every boot
    │   └── home/root/
    │       ├── .profile               -> becomes /home/root/.profile
    │       └── .ssh/authorized_keys   -> becomes /home/root/.ssh/authorized_keys
    ├── boot.d/               your scripts (*.sh), run at every boot after the restore
    ├── bootrestore.log       what was restored or skipped, plus your scripts' output
    ├── profile               (recommended) your login settings - linked from persist/
    └── bin/                  (recommended) your own programs and scripts
```

`persist/`, `boot.d/` and `bootrestore.log` are created on first run. `Nas_Prog` is hidden from SMB on
OS 5 (Samba's `veto files`), so all of this is only reachable over SSH - nobody on the network can
change what runs at boot.


## What to put where

| You want to keep ... | Put it here | Notes |
|---|---|---|
| **Login settings** for root (PATH, aliases, EDITOR) | `custom/profile`, linked as `persist/home/root/.profile` | [Recipe 1](#recipe-1-login-settings-profile) |
| **SSH key login** for root | `persist/home/root/.ssh/authorized_keys` | [Recipe 2](#recipe-2-ssh-key-login-authorized_keys) |
| Your own programs / scripts | `custom/bin/` | Already permanent - add it to the PATH in `custom/profile`; nothing to restore |
| Another file on the system disk | `persist/<same path>` | e.g. `persist/etc/motd` -> `/etc/motd` |
| A command that must run at boot | `boot.d/NN-name.sh` | [Boot scripts](#boot-scripts) |

**Don't** put these in `persist/`:

* Files under `/mnt`, `/proc`, `/sys`, `/dev` or `/shares` - they are always skipped, so a mistake can't
  overwrite your data.
* Private SSH keys (`id_rsa`, `id_ed25519`, ...). The NAS only needs `authorized_keys` (the *public*
  keys allowed to log in).
* Files the firmware manages itself, such as Samba or network settings - change those in the
  dashboard, otherwise the firmware and Boot Restore keep overwriting each other.


## Install

1. Download the package for your model from the [Releases](../../releases) page
   (or `dist/` in this repository), e.g. `MyCloudEX2Ultra_bootrestore_1.00.bin`.
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Make sure the app is enabled. It runs once right away and creates the `custom/` folders.
4. Set up the recipes below over SSH.

`examples/setup-persist.sh` does recipes 1 and 2 in one go: copy `setup-persist.sh` and `profile` from
`examples/` to the NAS (into the same folder) and run `sh setup-persist.sh` as root.


## Recipe 1: login settings (`.profile`)

Keep one editable file on the data volume and let Boot Restore link it into place:

```sh
C=/mnt/HD/HD_a2/Nas_Prog/custom
mkdir -p $C/bin $C/persist/home/root
nano $C/profile          # or vi; see examples/profile for a starting point
ln -s $C/profile $C/persist/home/root/.profile
```

From then on, edit `custom/profile` - changes apply at your next login, no restore needed.
A typical `custom/profile`:

```sh
export PATH="/mnt/HD/HD_a2/Nas_Prog/custom/bin:$PATH"
export EDITOR=nano VISUAL=nano
```


## Recipe 2: SSH key login (`authorized_keys`)

Set up key login as usual first, so `/home/root/.ssh/authorized_keys` contains your public key(s). Then
keep a copy - sshd only accepts it with these permissions:

```sh
P=/mnt/HD/HD_a2/Nas_Prog/custom/persist
mkdir -p $P/home/root/.ssh
chmod 700 $P/home/root/.ssh
cp /home/root/.ssh/authorized_keys $P/home/root/.ssh/
chmod 600 $P/home/root/.ssh/authorized_keys
```

To add or remove a key later, edit `persist/home/root/.ssh/authorized_keys` and apply it with
`bootrestore.sh --force` (below).

Keep password login working until a reboot has shown that key login survives.


## Applying changes and checking

Boot Restore runs once per boot. After adding or changing files in `persist/` or `boot.d/`, apply them
right away:

```sh
/mnt/HD/HD_a2/Nas_Prog/bootrestore/bootrestore.sh --force
```

See what was done:

```sh
cat /mnt/HD/HD_a2/Nas_Prog/custom/bootrestore.log
```

```
2026-12-02 15:09:41 restore started
2026-12-02 15:09:41   dir   /home/root/.ssh
2026-12-02 15:09:41   file  /home/root/.profile
2026-12-02 15:09:41   file  /home/root/.ssh/authorized_keys
2026-12-02 15:09:41 restore finished
```

The log is trimmed automatically when it grows past about 200 KB.


## How files are restored

* **Files** replace whatever is at the destination. Owner, group, permissions and timestamps are kept
  (`cp -a`), so set the permissions in `persist/` the way the system needs them.
* **Symlinks** are restored as symlinks - link to a file on the data volume to have a single copy to
  edit (as in recipe 1).
* **Folders** missing at the destination are created with the owner and permissions of the folder in
  `persist/` (that is how `.ssh` gets its `700`). Existing folders are left unchanged.
* **Protected paths** (`/mnt`, `/proc`, `/sys`, `/dev`, `/shares`) are never written; they are listed
  as "skipped" in the log.


## Boot scripts

For anything that isn't a file - e.g. linking your programs into `/usr/bin` for all users - put a shell
script into `custom/boot.d/` (see `examples/boot.d/20-usr-bin-links.sh`):

* Scripts run with `sh` in name order (`10-...`, `20-...`), so they don't need to be executable.
* They run **in the background** after the files are restored, so a slow or stuck script never holds
  up the NAS's start-up.
* Their output, errors and exit codes are written to `bootrestore.log`.
* They run as root - only put scripts there that you have read.


## Uninstall

Remove the app in the dashboard (**Apps → Boot Restore → Remove**). This deletes only
`Nas_Prog/bootrestore`; your `Nas_Prog/custom` folder stays. Files that were already restored stay until
the next reboot.


## How it works

WD's App Server calls the app's scripts at fixed points (WD My Cloud OS 5 App SDK):

| Script | Called when | What it does here |
|---|---|---|
| `install.sh` | app is installed | moves the app into `Nas_Prog/bootrestore` |
| `init.sh` | after install and when the App Server starts (at boot) | runs `bootrestore.sh` |
| `start.sh` | app is enabled (also at boot) | runs `bootrestore.sh` |
| `stop.sh` | app is disabled | nothing (no daemon) |
| `clean.sh` | before removal | deletes the once-per-boot marker |
| `preinst.sh` | before a reinstall | nothing (your files live outside the app folder) |
| `remove.sh` | app is removed | deletes `Nas_Prog/bootrestore` - and only that folder |

`bootrestore.sh` is called from both `init.sh` and `start.sh`, whichever comes first at boot. A marker
file in `/tmp` (cleared at every reboot) makes sure it only runs once per boot. The `custom/` folder is
found next to the app's own folder, in the same `Nas_Prog`.

The environment variables `BOOTRESTORE_ROOT`, `BOOTRESTORE_CUSTOM` and `BOOTRESTORE_MARKER` exist only
for the test script; they are never set on the NAS.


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
./test/test.sh
```

Runs `bootrestore.sh` against a fake root folder in a temporary directory - nothing on the machine is
changed. It uses BusyBox's `sh` when installed (`sudo apt install busybox`), like the NAS does.

### Releasing a new version

1. Change the code in `src/bootrestore/`, then raise `Version:` in `src/bootrestore/apkg.rc`.
2. `./test/test.sh && ./build.sh`
3. Commit `src/` and the new file in `dist/`, and attach the `.bin` to a GitHub release.


## Files in this folder

```
bootrestore/
├── src/bootrestore/       the app (the folder name must match "Package:" in apkg.rc)
│   ├── apkg.rc            app description read by the packaging tool
│   ├── bootrestore.sh     the restore logic
│   ├── init.sh start.sh stop.sh clean.sh install.sh preinst.sh remove.sh
│   └── bootrestore.png    icon shown in the dashboard
├── build.sh               builds dist/<model>_bootrestore_<version>.bin
├── test/test.sh           tests against a fake root folder
├── examples/              profile, setup-persist.sh, boot.d/20-usr-bin-links.sh
└── dist/                  ready-built packages
```


## Credits

* App lifecycle and package format: *WD My Cloud OS 5 App SDK* (Add-On SDK v2.0.18), as published in
  [goldstar611/WesternDigital-MyCloud-Apps](https://github.com/goldstar611/WesternDigital-MyCloud-Apps),
  which also provides the packaging tool.
