# File Browser

A file manager for **WD My Cloud OS 5** NAS devices, in the style of Double Commander (one panel for now),
that runs in the browser. It shows each user only what they are allowed to see:

| Who | Sees | Signs in |
|---|---|---|
| **Administrators** (members of the `administrators` group) | the whole system (**Root**, `/`), every data volume (`Volume_1`, ...) and every share, read and write | in the dashboard: **Apps → File Browser → Configure** |
| **Other NAS users** | only the shares they may use on the network, read only or read and write, the same as over SMB | on the app's own page, `http://<your-nas>/apps/filebrowser/`, with their NAS user name and password |

The share rights are read from the NAS's Samba settings (`/etc/samba/smb.conf`), which the dashboard writes
when you set **Full access / Read only / Deny access** for a user or group under **Shares**. So the File
Browser follows the dashboard: change a user's access there and the File Browser follows at once.
Files the NAS hides on the network (`.wdmc`, `Nas_Prog`, `lost+found`, `.DS_Store`, ...) are hidden from
other users here as well, and nobody can leave a share by a `..` path or a link that points outside.

> Tested on a **My Cloud EX2 Ultra** (OS 5). Other OS 5 models should work the same way, but have not
> been tested. Use at your own risk - WD does not support custom apps.


## Install

1. Download `MyCloudEX2Ultra_filebrowser_1.00.bin` from the [Releases](../../releases) page (or `dist/`).
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Click **Configure**.

Other users open `http://<your-nas>/apps/filebrowser/` (or `https://...` if you use the dashboard over HTTPS)
and sign in. The OS 5 dashboard only lets `admin` log in, which is why the app has a sign-in of its own; it
checks the password against the NAS's own user list (`/etc/shadow`), so there is nothing extra to set up.


## The panel

* **Locations** on the left: volumes (administrators only) and shares. A lock marks a read-only share,
  and a yellow note above the list says so too. With **Hidden files** on, administrators also get **Root** at
  the top: the whole system from `/`. The top of the system itself (the folders directly in `/`, such as `lib`
  or `usr`) is protected even for administrators: there only View (F3), New folder (F7), Info (F9) and Download
  work - nothing in `/` is renamed, deleted, moved, edited, overwritten, uploaded into or has its rights changed.
  Inside those folders everything works as usual.
* **Your name** at the top right shows what you can reach. For administrators it is a menu of all NAS users with
  theirs (e.g. *2 shares: 1 read/write, 1 read only*); choosing one makes the panel **work as that user**, with
  exactly their rights: their shares only, read only where they are, new files theirs. Choose yourself to go
  back. (It is not remembered: a new page starts as you.)
* **Toolbar**: back, forward, up, the path as clickable parts (administrators also see the real folder,
  e.g. `/mnt/HD/HD_a2/Public`), a filter (`*` and `?` work), **Hidden files**, refresh and **Panel settings**.
* **The list**: a tick column, then Name, Ext, Size, Modified, Owner and Rights. Inside the dashboard's pane,
  which is narrow, only Name and Ext are shown and the name column takes the width that is left, so nothing
scrolls sideways; Floating and Full screen show the columns you chose. Click a header to sort by
  it (again to reverse; the tick column sorts ticked/unticked), drag a header's edge to change its width.
  Folders stay on top; `..` goes up.
* **Status bar**: how many are ticked and their size, free space, and the progress of a copy, move,
  delete or upload, with **Stop**.
* **Function keys** at the bottom, also clickable: F3 View, F4 Edit, F5 Copy, F6 Move, F7 New folder,
  F8 Delete, F2 Rename, F9 Info, **Upload** and **Download**. Keys that would change a read-only share are greyed out.

### Keys and mouse

| Key | |
|---|---|
| arrows, Home, End, PgUp, PgDn | move |
| Space or Insert | tick / untick (and move down) |
| Ctrl+A | tick all / none |
| Enter | open a folder, view a file |
| Backspace | up one folder |
| Alt+Left / Alt+Right | back / forward |
| typing letters | jump to a name |
| F2 F3 F4 F5 F6 F7 F8 F9, Delete | as on the key bar |
| Ctrl+R | refresh |
| Esc | close a window; leave full screen |

Commands work on the ticked items, or on the current row when nothing is ticked.

**Right-click** (or the Menu key, Shift+F10) opens the File Browser's own menu instead of the browser's: View,
Edit · Cut, Copy, Paste · Copy to..., Move to... · Delete, Rename · Properties - only what can be done right
there. Right-clicking below the rows offers Paste. **Ctrl+C / Ctrl+X / Ctrl+V** copy or cut the ticked items
(or the current one) and paste them into another folder; cut items are shown dimmed until they are pasted, and
the status bar shows what is waiting. Esc empties the clipboard.

A **double-click** on a file views it (or downloads or ticks it - see Panel settings); it never opens a new
browser tab. Hold **Shift** and the row under the mouse shows as a link; **Shift+click** opens the file (or
folder) in a new tab.

### Copy, move and delete

F5 / F6 open a window with a tree of the places you can write to. Click a folder to choose it, click it again
to open or close it. If files with the same names are there already, you choose: **Overwrite**, **Skip them**
or **Keep both** (the new one gets a name like `photo (2).jpg`). Folders that exist on both sides are merged,
as in Double Commander.

The NAS does the work in the background, so a big copy carries on if you close the page; the status bar shows
it again when you come back. A move within the same volume is instant. **Delete is permanent** (there is no
recycle bin) and always asks first.

New files and folders belong to the user who made them, as when they are made over the network, with the
rights Samba gives them (0777) - except in the system (Root), where new folders get 0755, new files 0644, and
copies keep the rights and owner of the original (like `cp -p`). Devices, pipes and sockets are not copied.

### File info (F9)

Everything about the item under the cursor: where it is (administrators also see the real path), type (a link
shows where it points), size and space used on disk (for a folder: how many files and folders are inside and
their size - counted for at most 4 seconds, "at least" after that), modified / changed / accessed, owner, group
and rights.

Administrators can change the rights - tick Read / Write / Execute for owner, group and others, or type the
number (`0755`), plus Set user ID, Set group ID and Sticky - and the owner and group, also for everything inside
a folder. Other users see the same information without changing it.

### View and edit

F3 shows pictures, audio, video and PDFs (Left/Right step through the pictures and media in the folder). Any
other file is shown as **Text** (up to 2 MB), **Hex** (offset, bytes, characters) or **Text only** (the
readable runs of characters, like `strings`) - switch with the buttons next to its name; a file that is not
text opens in Hex. Hex and Text only show 64 KB at a time, with **Show more**.

F4 edits a text file of up to 1 MB in the browser. Ctrl+S saves. If the file was changed by someone else in
the meantime, the app says so instead of overwriting it.

### Upload and download

**Upload**: the button, or drag files from your computer onto the list. A normal browser upload of a big file
fails on a NAS: PHP keeps the whole upload in a temporary file in the NAS's memory (`/var/tmp`) and the request
can run into time limits. The File Browser sends each file in 4 MB pieces instead - each piece a small upload
of its own that the NAS adds to the file on the disk straight away - so a 2 GB or 200 GB file is the same as a
small one: the size is only limited by the free space (checked before it starts). A lost piece is sent again;
if the web server refuses pieces that big, smaller ones are used.

Administrators get a window for each file with its name in the destination (change it to save the file under
another name) and its owner (**Remember for all** uses the same owner for the rest of the files, which keep
their names). Keep the page open until
the upload finishes; a cut-off upload leaves only a hidden part file, which **Stop** removes at once
and the app clears away within a day otherwise.

**Download**: one file downloads as it is (and can be resumed). Several ticked items, or a folder, come as
one `.tar` file that is made while it downloads: nothing is written on the NAS (no temporary copy, so no free
space is needed and nothing is left behind), the download starts at once, and the browser shows the exact
size and the time left, because the app adds up the size first. Cancel it in the browser's downloads and the
NAS stops. It is not compressed (`.tar.gz`): photos, videos and music are compressed already, and gzip on the
NAS's ARM processor would usually be slower than a home network. Windows 11, macOS and Linux open `.tar` files.

### Window

The buttons at the top right:

* **Dashboard** - inside the dashboard's app pane, using its full height.
* **Floating** - a window of its own over the dashboard: drag it by its title bar, resize it at the bottom
  right corner. Double-click the title bar for full screen.
* **Full screen** - the whole browser window. Esc goes back.

The choice, the floating window's place and size, the columns and widths, and the last folder are saved for
each user.

### Panel settings

Columns shown, hidden files, folders first, sizes (short or exact bytes), date format, row height (the icons
grow with it), the font of the list and the locations (family, style, size - the fonts this computer has from a list of common ones;
Chrome and Edge over HTTPS can list every installed font), file type colours, where to start (the last folder
or a chosen location), and what a double-click on a file does. Saved per user.

**File type colours** (ON / OFF):

| Colour | Files |
|---|---|
| deep green | programs: the x (execute) attribute with no extension or a program extension (`.bin`, `.run`, `.AppImage`...), and Windows programs (`.exe`, `.msi`, `.com`) |
| lighter green | scripts (`.sh`, `.py`, `.pl`, `.php`, `.js`, `.ps1`, `.bat`, `.cmd`...), whatever their attribute |
| blue | pictures, video and sound |
| purple | documents and text (`.txt`, `.pdf`, `.doc(x)`, `.xls(x)`, `.odt`, `.csv`, `.md`, `.json`, `.xml`...) |
| normal | everything else |

The shares give every file the x attribute (Samba's 0777), so there x alone would make everything green; that
is why it only counts without an extension or for program extensions.


## Security

* Only the user's own rights count: the app runs as root on the NAS, but checks every request against the
  user's share rights first, resolves every path and refuses anything that leads outside the location.
* The app's sign-in: the password is checked against `/etc/shadow` and is never stored. After 5 wrong tries
  the sign-in waits 30 seconds, doubling up to 15 minutes. A sign-in lasts until the browser is closed or
  12 hours without use; the cookie is HttpOnly and SameSite=Strict. Users without a password, locked users
  and system users cannot sign in.
* Administrators use their dashboard login; the dashboard's 30-minute timeout is kept alive while you use
  the panel. Only administrators can work as another user, change rights and owners, choose the owner of an
  upload, or open Root.
* Every request must come from the page itself (a custom header and the same origin), so other web sites
  cannot use your sign-in.
* Files are shown in the browser only for safe types (pictures, audio, video, PDF; text always as plain
  text). Everything else, including `.html` and `.svg`, is downloaded instead of opened.
* The app stores its settings and sign-ins in `Nas_Prog/custom/filebrowser` (readable by root only). It does
  not change Samba, the users or anything else on the NAS.


## Building

```sh
./build.sh
```

builds `dist/MyCloudEX2Ultra_filebrowser_<version>.bin` (other models: `./build.sh <model>`, see
[My Cloud Upgrade's README](../my-cloud-upgrade/README.md#building-for-another-model)). WD's packaging
tool is downloaded into `tools/` the first time. The app is PHP only - no programs for the NAS.


## Tests

* `test/test.sh` - the app's functions against a fake NAS folder: users, groups and passwords, working as
  another user, Root, file info and rights, the share
  rights as Samba reads them (including the dashboard's exact `smb.conf` lines), paths and links, listing,
  changes, uploads in pieces, background copy / move / delete, settings and the `.tar` download (checked with
  GNU tar and Python).
* `test/test_nas.sh` - the app installed into a fake NAS: the install / enable / disable / remove scripts, the
  API through a web server with a dashboard session and the app's own sign-in for an administrator, a
  read/write user, a read-only user and a denied user, and the page in a browser (`test/ui.test.js`,
  Playwright, Chromium or `BROWSER=firefox`). It changes the machine it runs on, so use a throwaway container,
  as root: `PW=/path/with/node_modules ./test/test_nas.sh`.
