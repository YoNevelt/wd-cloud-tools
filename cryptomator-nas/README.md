# Cryptomator Vaults

A dashboard app for **WD My Cloud OS 5** NAS devices with an ARM CPU (tested setup: My Cloud EX2 Ultra) that manages
[Cryptomator](https://cryptomator.org) vaults on the NAS - laid out like the Cryptomator desktop app:

* a **vault list** with **+** (Create New Vault / Open Existing Vault / Recover Existing Vault) and **−** (take a
  vault off the list - its files stay where they are),
* a **Create New Vault** wizard: name → storage location → mount point (and share) → password with recovery key →
  test unlock,
* **Unlock / Lock**: an unlocked vault is mounted as a normal folder on the NAS, owned by the share user you choose,
* optionally a **network share (Samba)** of the unlocked vault, only while it is unlocked,
* **Vault Options**: name, user, read-only, mount point, sharing, change password, show the recovery key, reset the
  password with the recovery key.
* optionally a **YubiKey** plugged into the NAS as part of the password (HMAC-SHA1 challenge-response, see below).

Vaults stay fully compatible with the Cryptomator apps on your computers and phones (vault format 8; the recovery
key is the same 44-word key as in the desktop app). The encrypted files stay where they are, so you can keep using
the vault from your PC over SMB as before - but don't open the same vault on the NAS and on a PC at the same time.

> This app is not made or supported by Skymatic (Cryptomator) or Western Digital. It uses the open-source
> Cryptomator CLI (fork [YoNevelt/cryptomator-cli](https://github.com/YoNevelt/cryptomator-cli)). Use at your own risk,
> and keep backups of your vaults.


## Install

1. Download `MyCloudEX2Ultra_cryptomator_<version>.bin` from `dist/` or the Releases page.
2. Dashboard: **Apps → Install an app manually** → choose the `.bin` file (about 40 MB).
3. **Apps → Cryptomator Vaults → Configure** opens the page. Only dashboard administrators can use it.

Updating: uninstall the old version, install the new one. The vault list (`Nas_Prog/custom/cryptomator`) and the
vaults are kept.


## How it works

```
 browser ──► dashboard ──► /apps/cryptomator/api.php (PHP, root)
                               │  passwords only through pipes, never stored
                               ▼
                         bin/cm-run (root helper, ~400 KB)
                           1. opens /dev/fuse and mounts it on the mount point (allow_other, so Samba can use it)
                           2. switches to the vault's user (e.g. yonevelt:admins) and umask 000
                           3. starts the CLI; a small watcher unmounts when it ends
                               ▼
                         cryptomator-cli nas-mount  (Java 25 for ARM, bundled)
                           answers the kernel's FUSE requests itself - no libfuse needed,
                           works with the NAS's FUSE 2 kernel on 32-bit ARM;
                           encryption by Cryptomator's own cryptofs library
```

* Cryptomator's normal FUSE layer (jfuse) needs libfuse 3 and a 64-bit CPU, so it cannot run on this NAS.
  `nas-mount` (added in the CLI fork) talks to the kernel's FUSE protocol directly.
* Files written into an unlocked vault belong to the vault's user with SMB-like permissions (`rw-rw-rw-`,
  folders `rwxrwxrwx`) - the same as files you copy over the network.
* Unlocking takes 10-30 seconds on the NAS's CPU (Java start plus Cryptomator's deliberately slow key derivation).
  Each unlocked vault uses about 100-150 MB of RAM; the EX2 Ultra has about 330 MB free, so keep only one or two
  vaults unlocked at a time.

### Mount point

* **Automatic** (default): `/mnt/cryptomator/<vault name>`, created when unlocking and removed when locking. It is on
  the NAS's RAM disk, so it holds nothing - the files are in the vault.
* **Custom folder**: an empty folder inside a share, e.g. `Private/Decrypted`. The decrypted files then appear in
  that share while the vault is unlocked, without a separate share.

### Network share

When sharing is on, unlocking adds a share (e.g. `\\YN-Cloud-20TB\Family Photos`) for the users you name, and locking
removes it. It is a marked block at the end of `/etc/samba/smb.conf`:

```
# --- cryptomator-vaults begin <id> ---
[Family Photos]
	path = /mnt/cryptomator/Family Photos
	valid users = yonevelt
	...
# --- cryptomator-vaults end <id> ---
```

The firmware rewrites `smb.conf` when you change shares in the dashboard. If that happens while a vault is unlocked,
its page says the share is missing and offers **Add the share again**.

### Locking

**Lock** removes the share, then unmounts; Samba gets a few seconds to let go of the folder. If files are still open
(a PC with a file open on the share, an SSH session inside the folder) the page asks; **Force lock** then disconnects
them. Disabling or removing the app locks every vault (`lockall.sh`). After a reboot all vaults are locked - unlocking
always needs the password. If a vault's program ever ends by itself while unlocked, the page says so ("locked
unexpectedly") and its log shows why.

### YubiKey (HMAC-SHA1 challenge-response)

A vault's password can include the response of a YubiKey plugged into the NAS. Which vaults use a key, and which
slot, only you know - the app keeps nothing that tells. Without a key plugged in, nothing YubiKey is shown; open
windows follow plugging the key in or out within a few seconds.

* **Password windows** (unlock, current password, showing the recovery key): with a key plugged in they offer
  **YubiKey OTP HMAC-SHA1 challenge-response (slot 1)** and **(slot 2)** for every vault, above the password box.
  With a slot ticked, the password is the key's response followed by what you type (which may be nothing).
  A wrong combination is just "Wrong password."
* **New password** (create, change, reset with the recovery key): **Use YubiKey OTP HMAC-SHA1 challenge-response**
  and/or **Use password**. With the key: choose the slot, then **Use the current setup** (when the slot already does
  challenge-response) or **New configuration** - a **generated secret** or a **secret you enter** (20 bytes, 40 hex
  digits), optionally requiring a touch for every use. A slot in use is only replaced after you confirm it. The app
  does not store the secret: keep it somewhere safe - with it you can set up a spare YubiKey (`ykman otp chalresp 2 <secret>`).
* **More than one YubiKey** plugged in: the top of the key windows says so (with one key, it shows its name,
  serial number and firmware), and every YubiKey step gets a drop-down of the keys with those details - choose the
  right one: overwriting the wrong key's slot can lose the access to the vaults it is used with. Nothing is ever
  done to a key that was not chosen.
* **The password** = the key's response to the vault's challenge (40 hex characters), then the password, if you use
  one. Every vault has a random challenge of its own (in `vaults.json`, not secret) - whether it uses a key or not -
  and every new password gets a new one. The vault and the list can never disagree about it: a new vault is listed
  (with its challenge) before it is made, and a new challenge is saved as *pending* before the vault's key changes;
  if the list cannot be saved afterwards (or the NAS loses power then), the app finishes it the next time it reads
  the list - the vault's masterkey file changed, so the new challenge is the one.
* **On a computer** (Cryptomator's desktop app has no YubiKey support), Vault Options › Unlock key › Info shows the command:
  `ykman otp calculate SLOT <challenge>` (or `ykchalresp -SLOT -x <challenge>`) gives the response; type it, then
  the rest of the password, as the password. Without the key, the response is HMAC-SHA1 of the challenge with the
  secret. The recovery key works as always.
* `bin/cm-yk` talks to the key: through its keyboard interface as a `hidraw` device (as Yubico's ykman does on
  Linux), or, if the NAS has no hidraw, through `usbfs` (the keyboard driver is detached for that moment).
  Secrets go to it through a pipe; the response is used for the vault's password and never stored.
* The dashboard shows **"Unsupported USB Device" (code 1120)** when a YubiKey is plugged in. The firmware's USB
  handler only looks for drives (mass storage, cameras) and raises this alert for anything else; it does not
  switch the device off, so the key keeps working for the app. The notification can be deleted.

### Where to find an unlocked vault

The vault's page lists where its decrypted files can be reached, as a table (click a header to sort, double-click a
row to copy the path):

| Source | Path |
|---|---|
| Samba | `\\YN-Cloud-20TB\Family Photos` |
| Samba | `\\192.168.182.105\Family Photos` (one row per IP address of the NAS) |
| NAS folder | `/mnt/cryptomator/Family Photos` |


## Where everything lives

```
/mnt/HD/HD_a2/Nas_Prog/
├── cryptomator/                    the app (installed by the dashboard)
│   ├── bin/cm-run                  root helper (source: helper/cm-run.c)
│   ├── bin/cm-yk                   YubiKey helper (source: helper/cm-yk.c)
│   ├── cryptomator-cli/            Cryptomator CLI with its own Java runtime for ARM
│   ├── web/                        the page: index.php, api.php, lib.php
│   └── init.sh start.sh stop.sh clean.sh lockall.sh ...
└── custom/cryptomator/             kept when the app is updated or removed
    ├── vaults.json                 the vault list and their settings (no passwords)
    └── cache/                      Java start-up cache
/tmp/cryptomator/                   while running: state, log and mount point of each vault
```


## Security

* The page and API have the same protection as My Cloud Upgrade: only logged-in dashboard **administrators**, only
  from the dashboard's own pages (same origin, a `POST` with a special header).
* Passwords and recovery keys go from the page to the CLI through pipes. They are never written to disk or logs.
* Folders are limited to shares on the data volume (`/mnt/HD/HD_?2`, not `Nas_Prog`); names are checked.
* The CLI never runs as root: `cm-run` switches to the chosen NAS user (uid 1000 or above) before starting it.
* An unlocked vault can be read by anyone with access to its share or mount point, and by root on the NAS - just as
  an unlocked vault on a PC can.


## Building

```sh
# 1. the CLI for ARM (in a clone of YoNevelt/cryptomator-cli, with JAVA_HOME = JDK 25 for x86-64)
./build_linux_armv7.sh                 # -> target/cryptomator-cli-armv7.tar.gz

# 2. the app package
cd wd-cloud-tools/cryptomator-nas
CLI_TARBALL=/path/to/cryptomator-cli-armv7.tar.gz ./build.sh   # -> dist/MyCloudEX2Ultra_cryptomator_<version>.bin
```

`build.sh` needs 64-bit x86 Linux, `curl`, `libxml2`, `openssl` with the legacy provider and the ARM cross compiler
(`sudo apt install gcc-arm-linux-gnueabihf`). Like the My Cloud Upgrade build, it downloads WD's packaging tool once,
checks it, builds `cm-run` statically for ARM, adds the CLI and verifies the package's signature.

Other ARM models (EX4100, EX2100, Mirror Gen 2): `./build.sh WDMyCloudEX4100` etc. - untested. Models with an Intel CPU
(PR2100/PR4100, DL2100/DL4100) would need an x86 build of the CLI and of `cm-run`.

### Tests

```sh
sudo -u <user> ./test/test_fs.sh <unlocked mount point>   # file operations on any unlocked vault
./test/test_yk.sh                                          # the YubiKey helper against a simulated key
sudo PW_DIR=<folder with playwright + jquery> ./test/test_nas.sh dist/<package>.bin
```

`test_nas.sh` turns a **throw-away Linux VM** into a fake My Cloud (users, `/mnt/HD/HD_a2`, Samba, qemu for the ARM
programs), installs the package like the App Server does and tests the API and the page end to end: create, wrong
password, unlock, FUSE file operations, Samba access, busy and forced lock, password change, recovery key, recover,
custom mount point, `stop.sh`, remove and open existing, and the YubiKey steps with a simulated key
(`test/yk_sim.py`; `test_yk.sh` also compares cm-yk's traffic with a client written like Yubico's yubikit). With `PW_DIR` it also runs `ui.test.js` in Chromium.

### Releasing a new version

1. Change `src/cryptomator/`, raise `Version:` in `apkg.rc` and `CV_VERSION` in `web/lib.php`.
2. Build, run the tests, commit `src/` and the new `.bin` in `dist/`.
