# File Browser

A file manager for **WD My Cloud OS 5** NAS devices, in the style of Double Commander (one panel for now),
that runs in the browser. It shows each user only what they are allowed to see:

| Who | Sees | Signs in |
|---|---|---|
| **Administrators** (members of the `administrators` group) | the whole system (**Root**, `/`), every data volume (`Volume_1`, ...) and every share, read and write | in the dashboard: **Apps → File Browser → Configure** |
| **Other NAS users** | the shares they may use on the network, read only or read and write, the same as over SMB - and, by default, the data volumes as far as their Linux account may go (see below) | on the app's own page, `http://<your-nas>/apps/filebrowser/`, with their NAS user name and password |

The share rights are read from the NAS's Samba settings (`/etc/samba/smb.conf`), which the dashboard writes
when you set **Full access / Read only / Deny access** for a user or group under **Shares**. So the File
Browser follows the dashboard: change a user's access there and the File Browser follows at once.
Files the NAS hides on the network (`.wdmc`, `Nas_Prog`, `lost+found`, `.DS_Store`, ...) are hidden from
other users here as well, and nobody can leave a share by a `..` path or a link that points outside.

**Outside their shares** a user sees what their own Linux account may see, as at a login of their own: every
folder on the way must let them pass (x), a folder must let them read it to list it, a file to open or download
it, and changes need write rights (in a sticky folder, such as `/tmp`, only on their own things). So a user with
no share at all - or whose shares are switched off - can still reach the folders that belong to them. What Linux
does not allow is refused with the reason, for example *Linux does not let secshare do this: "Vault" (drwx------
root) may not be opened by secshare.* Copies, downloads as tar and Find leave out what the user may not read, and
say so. Inside a share's folder Samba's rules for that share still hold, however it is reached: a share that is
not open to the user stays closed, and a read-only share stays read only (the WD gives share folders
`drwxrwxrwx`, so Linux alone would open them to everyone).

An administrator chooses how far this goes in **Panel settings › Behaviour › Other users**: *only their shares*,
*their shares and the volumes* (the default) or *their shares and the whole system*. The whole system also shows
what every account may read there, such as the settings in `/etc` - choose it only if all users may see that.

> Tested on a **My Cloud EX2 Ultra** (OS 5). Other OS 5 models should work the same way, but have not
> been tested. Use at your own risk - WD does not support custom apps.


## Install

1. Download `MyCloudEX2Ultra_filebrowser_1.29.bin` (the newest version) from the [Releases](../../releases) page (or `dist/`).
2. In the NAS dashboard: **Apps → Install an app manually** → choose the `.bin` file.
3. Click **Configure**.

Other users open `http://<your-nas>/apps/filebrowser/` (or `https://...` if you use the dashboard over HTTPS)
and sign in. The OS 5 dashboard only lets `admin` log in, which is why the app has a sign-in of its own; it
checks the password against the NAS's own user list (`/etc/shadow`), so there is nothing extra to set up.


## The panel

* **Locations** on the left: volumes (for other users as far as Linux lets them, see above), unlocked
  **Cryptomator vaults** mounted on `/mnt/cryptomator` (by the Cryptomator Vaults app; the same rule) and shares. A lock marks a read-only share,
  and a yellow note above the list says so too. With **Hidden files** on, administrators (and other users, if allowed) also get **Root** at
  the top: the whole system from `/`. The top of the system itself (the folders directly in `/`, such as `lib`
  or `usr`) is protected even for administrators: there only View (F3), New folder (F7), Properties (Alt+Enter) and Download
  work - nothing in `/` is renamed, deleted, moved, edited, overwritten, uploaded into or has its rights changed.
  Inside those folders everything works as usual.
* **Your name** at the top right shows what you can reach. For administrators it is a menu of all NAS users with
  theirs (e.g. *2 shares: 1 read/write, 1 read only*); choosing one makes the panel **work as that user**, with
  exactly their rights: their shares only, read only where they are, new files theirs. Choose yourself to go
  back. (It is not remembered: a new page starts as you.)
* **Favourites** under the locations: folders you added from the tab menu. Click one to open it; right-click
  to open it in a new tab or remove it.
* **The bar above the panels**: **Find** (Alt+F7), **Single | Dual**, **Hidden files**, refresh and **Panel
  settings** - these work for both panels.
* **Each panel**: back, forward, up and the path as clickable parts (administrators also see the real folder,
  e.g. `/mnt/HD/HD_a2/Public`), then its **tabs**, the list, and its status line.
* **The list**: a tick column, then Name, Ext, Size, Modified, Owner and Rights. Inside the dashboard's pane,
  which is narrow, only Name and Ext are shown and the name column takes the width that is left, so nothing
scrolls sideways; Floating and Full screen show the columns you chose. Click a header to sort by
  it (again to reverse; the tick column sorts ticked/unticked), drag a header's edge to change its width.
  **Right-click a header** to choose the columns: Name and Ext always stay (shown greyed), Size, Modified, Owner
  and Rights can be ticked on and off, and **Panel settings...** is there too.
  Folders stay on top; `..` goes up.
* **Status line**: how many are ticked and their size, and the free space. Above the function keys: the
  progress of a copy, move, delete or upload, with **Stop**.
* **Function keys** at the bottom, also clickable: F3 View, F4 Edit, F5 Copy, F6 Move, F7 New folder,
  F8 Delete, F2 Rename, Alt+Enter Properties, **Upload** and **Download**. Keys that would change a read-only share are greyed out.
  They work on the active panel.

### Single and Dual

**Dual** shows two panels side by side, like Double Commander; **Single** one. The active panel has a blue
frame: click in a panel or press **Tab** to switch. The locations and favourites on the left open in the
active panel; Hidden files, refresh and the settings are for both.

In Dual, **F5 / F6** (and Copy to... / Move to...) copy or move to the folder of the **other panel**, after a
confirmation. Administrators also choose who the copies belong to: *as the logged-in user*, *as the target
folder's owner*, or any NAS user (for a move also *unchanged*). Existing names are asked about as usual.
**Ctrl+Left / Ctrl+Right** show the folder under the cursor (or this folder) in the left / right panel.
Single mode, the tabs of both panels and the active tab of each are kept in your settings.

### Tabs

Each panel has tabs above the column names. **Double-click an empty place** in the tab bar for a new tab of the
same folder; click a tab to switch, click its × or middle-click it to close it. **Right-click** a tab for the
tab menu: New tab, Open folder in a new tab, Rename tab, Close tab, Close all other tabs, Close duplicate
tabs, **Tab options** (Normal, Locked, Locked with folder changes allowed, Locked with folders opened in new
tabs), switch to the next / previous tab, add or remove the folder in **favourites**, and the favourite folders.
A locked tab cannot be closed; *Locked* keeps its folder, *... folders opened in new tabs* opens any other
folder in a new tab. The tabs are kept in your settings, so they are there next time. (The browser's own tab
shortcuts are left alone.)

### Keys and mouse

| Key | |
|---|---|
| arrows, Home, End, PgUp, PgDn | move |
| Space or Insert | tick / untick (and move down) |
| Ctrl+A | tick all / none |
| Enter | open a folder, view a file |
| Backspace | up one folder |
| Alt+Left / Alt+Right | back / forward |
| typing | filters the list: a box opens at the bottom (`*` and `?` work); Esc clears it and the cursor goes back |
| + / - (number pad, or the keys when not filtering) | tick / untick by mask (`*.jpg;*.png`, or a predefined type) |
| * | invert the ticks (files; also folders if ticked in the mask window) |
| F2 F3 F4 F5 F6 F7 F8, Delete | as on the key bar |
| Alt+Enter | properties (again to close them) |
| Alt+F7 | find files |
| Ctrl+C / Ctrl+X / Ctrl+V | copy / cut / paste |
| Ctrl+D | download |
| Ctrl+Shift+C | copy the full path (administrators: the NAS path, e.g. `/mnt/HD/HD_a2/Public/a.txt`; others: the network path, e.g. `\\NAS\Public\a.txt`) - in some browsers this key opens the developer tools instead; the menu always works |
| Tab | the other panel (Dual) |
| Ctrl+Left / Ctrl+Right | show a folder in the left / right panel (Dual) |
| Ctrl+R | refresh |
| Esc | close a window; clear the filter or the clipboard; leave full screen |

Commands work on the ticked items, or on the current row when nothing is ticked.

**Right-click** (or the Menu key, Shift+F10) opens the File Browser's own menu instead of the browser's: View,
Edit · Cut, Copy, Paste · Copy to..., Move to... · Delete, Rename · Download, Copy full path · Properties - only
what can be done right there. Right-clicking below the rows offers Paste. **Ctrl+C / Ctrl+X / Ctrl+V** copy or cut the ticked items
(or the current one) and paste them into another folder; cut items are shown dimmed until they are pasted, and
the status bar shows what is waiting. Esc empties the clipboard.

A **double-click** on a file views it (or downloads or ticks it - see Panel settings); it never opens a new
browser tab. With **Open folders with one click** (Panel settings) folder names look like links and one click
opens them; files are not affected. Hold **Shift** and the row under the mouse shows as a link; **Shift+click** opens the file (or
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

### Find files (Alt+F7)

Like Double Commander's, with two pages:

* **Conditions**, in frames:
  * **Folders** - where to start: the panel's folder, or any folder chosen with **Browse...** (a folder chooser:
    a location, **Current path** to go back, double-click or Enter opens a folder, Backspace goes up);
    how deep (all, the current folder only, or 1-10 levels), subfolders to leave out, follow links to folders.
  * **Files** - the file mask (`*.jpg;*.png`; *Part of the name* finds `notes` in
    `my notes.txt`; or a regular expression) and files to leave out.
  * **Find text in file** (ON / OFF; its fields are greyed when OFF) - text in the files, or files *not*
    containing it, case sensitive or not, as a regular expression, or as hexadecimal bytes (`4D 5A 90 00`).
  * **Properties** - files and / or folders, modified between two dates, not older than so many minutes /
    hours / days / weeks / months / years, the file size between two values, the owner (from a list), and the
    rights as in Properties - each box *any* (a dash), *set* (ticked) or *not set* (empty), a click goes round.
    With *Regular expression* ticked for the mask, `*` and `?` are not wildcards: `\.conf$` finds names
    ending in `.conf`.
* **Copy paths** and **Go to file** show on the Results page, **Stop** only while a search runs.
* **Results** - shown once something is found, and opened by itself when the search is finished (if nothing
  matches, the line at the bottom says so): the files found (up to 10 000) with their folder, size and date -
  sortable, with ticks.
  **Go to file** (or Enter, or a double-click) opens its folder in the active panel with the cursor on it;
  **Copy paths** copies the full paths of the ticked ones; Shift+click opens one in a new browser tab.

The search runs on the NAS in the background with progress (folders and files looked at, found so far);
**Stop** ends it. It sees exactly what you see in the panel: other users never find hidden names or anything
outside their shares.

### Properties (Alt+Enter)

Everything about the item under the cursor: where it is (administrators also see the real path), type (a link
shows where it points), size and space used on disk (for a folder: how many files and folders are inside and
their size - counted for at most 4 seconds, "at least" after that), modified / changed / accessed, owner, group
and rights.

Administrators can change the rights - tick Read / Write / Execute for owner, group and others, or type the
number (`0755`), plus Set user ID, Set group ID and Sticky - and the owner and group, also for everything inside
a folder. Other users see the same information without changing it.

### Download manager (wget, local AI models, download lists)

**Download manager** next to Find, **Download manager...** in the right-click menu (also below the rows), or
**Shift+click** on the **Download** button downloads from the internet straight into the current folder - the NAS
does it with its wget, so it carries on if you close the page. The window has two pages.

A **badge** on the Download manager button counts the download lists, for example **7/8 (1,5,1)**: 7 of the 8
lists are done - 1 stopped (orange), 5 finished (green), 1 failed (red); the button's tooltip says it in words,
with what is not done yet (running, paused, scheduled, not started). It is updated every 30 seconds (10 while a
list runs); asking for it does not keep your sign-in or the dashboard's login alive.

**wget** - one file from any address. You give:

* the **web address** (`http://`, `https://` or `ftp://`) and the name to **save as** (taken from the address;
  change it if you like), and what to do if the name exists: keep both, overwrite or skip;
* (administrators) the **owner** of the file, as for copies: the logged-in user, the target folder's owner, or
  any NAS user;
* the usual wget options: **continue** a partly downloaded file (`-c`), do not check the server's certificate
  (`--no-check-certificate`), pretend to be a web browser (`-U`), a **login** (user name and password), an
  **extra header** (`--header`, for example a cookie), a **timeout** (`-T`), and - with GNU Wget - **retries**
  (`-t`) and a **speed limit** (`--limit-rate`). The window says which wget the NAS has; what BusyBox's wget
  cannot do is greyed out.

A window shows the progress (percent, size, speed, time left) with **Cancel download**; **Hide** leaves it
running, and the line above the function keys still shows it with **Stop**. The file is downloaded to a hidden
part file and gets its name, rights and owner when it is complete; a cancelled or failed download leaves nothing
behind (a file being *continued* stays, so it can be continued again).

**Local AI models** - choose **Hugging Face** or **Ollama**, search (empty: the most popular), and pick the model
from the list:

* **Hugging Face**: filters for the format (GGUF, safetensors, MLX, ONNX; a note at the bottom of the window says what
  the chosen format - or the one under the mouse in its list - is best for) and the order (most downloaded, most
  liked, trending, recently updated). The model's files are listed with their sizes - sortable, ticked as you
  like (Space ticks the file under the cursor); in a GGUF repository, which holds one model in many sizes, no
  `.gguf` file is ticked at first, so you choose one. They are saved with their paths, into a folder named after
  the model if you like. Gated or private models need an **access token** (`hf_...`, from your Hugging Face
  settings, with the model's terms accepted on the site); it is used for this download only and not kept (an item added to a download list keeps it, to run later).

  **Source**: *Regular source* (models, the default) and/or *Bucket (mirror)* - Hugging Face's
  [storage buckets](https://huggingface.co/docs/hub/storage-buckets), often mirrors of models. Buckets cannot be
  searched by name: type an **owner** (their buckets are listed) or paste a bucket's **address**
  (`https://huggingface.co/buckets/owner/name`, `hf://buckets/owner/name` or just `owner/name`); an address with
  `/tree/<folder>` lists only that folder. With both ticked, the buckets come first, then the models. The bucket's
  files are listed and downloaded the same way (with their paths below the folder, into a folder named after the
  bucket if you like). A private bucket needs the access token. Hugging Face gives no checksum for bucket files, so
  they are checked by their size only. One source at least stays ticked.
* **Ollama**: filters for the kind (tools, vision, thinking, embedding) and newest first; the list shows the
  sizes, pulls and kinds. Choose a **tag** (its size is shown). The model is saved the way Ollama keeps its
  models - `blobs/sha256-...` and `manifests/registry.ollama.ai/library/<model>/<tag>` in the folder - so point
  Ollama there (`OLLAMA_MODELS`) to use it. Every part is checked against its sha256 checksum before it is kept,
  the manifest is written last (Ollama only sees complete models), and models in the same folder share parts.

The NAS's own list of certificate authorities is old - Hugging Face's certificate cannot be checked with it - so
the app brings Mozilla's list (`cacert.pem`, from the certifi package, MPL 2.0) and GNU Wget uses it for these
downloads and for wget (unless *Do not check the server's certificate* is ticked).

Each file is fetched into a hidden part file next to it; a stopped or failed download keeps it, so starting the
same download again continues where it stopped, and files already there with the right size are skipped. The
progress window shows which file of how many, the bytes, speed and time left.

### View and edit

F3 shows a file as what it is - the first of the buttons next to its name - or as **Text** (up to 2 MB), **Hex**
(offset, bytes, characters) or **Text only** (the readable runs of characters, like `strings`). Hex and Text only
show 64 KB at a time, with **Show more**; a file with no viewer of its own opens as Text, or in Hex when it is not
text. The viewers:

| Button | Files | Shows |
|---|---|---|
| **Picture** | jpg, png, gif, webp, bmp, ico, avif, svg | the picture (Left/Right: the other pictures and media in the folder) |
| **Video**, **Sound** | mp4, m4v, webm, ogv, mov / mp3, m4a, aac, wav, ogg, opus, flac | the player (Left/Right as above) |
| **PDF** | pdf | the browser's PDF viewer |
| **Markdown** | md, markdown | as GitHub shows it: headings, lists, task lists, tables, code, quotes and GitHub's note / warning boxes, links, pictures, front matter |
| **Formatted** | json (also geojson, webmanifest, ipynb) | indented, with line numbers; broken JSON is shown as it is, with the reason |
| **Table** | csv, tsv | a table (the first row as its heading; `;` instead of `,` is recognised) |
| **Page** | html, htm | the page, without its scripts, forms or plug-ins |

In Markdown, pictures and links next to the file work: a picture comes from its folder, a link to another file
opens it in the View window, a link to a folder opens the folder, `#...` scrolls to the heading, web links open in
a new tab. Only plain formatting is kept from HTML inside the file - scripts, styles, frames, forms and event
handlers (`onclick` ...) are removed, as are `javascript:` links.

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

**Download** (Ctrl+D): one file downloads as it is (and can be resumed). Several ticked items, or a folder, come as
one `.tar` file that is made while it downloads: nothing is written on the NAS (no temporary copy, so no free
space is needed and nothing is left behind), the download starts at once, and the browser shows the exact
size and the time left, because the app adds up the size first. Cancel it in the browser's downloads and the
NAS stops. It is not compressed (`.tar.gz`): photos, videos and music are compressed already, and gzip on the
NAS's ARM processor would usually be slower than a home network. Windows 11, macOS and Linux open `.tar` files.
Before an archive of more than 2 GB the File Browser shows its size and asks first.

### Window

The buttons at the top right:

* **Dashboard** - inside the dashboard's app pane, using its full height.
* **Floating** - a window of its own over the dashboard: drag it by its title bar, resize it at the bottom
  right corner (not smaller than 766 x 870, so everything fits). Double-click the title bar for full screen; double-click anywhere outside the window to put it
  back into the dashboard (not while another window, such as Copy or the settings, is open).
* **Full screen** - the whole browser window. Esc goes back.

The choice, the floating window's place and size, the columns and widths, and the last folder are saved for
each user.

View (F3) and Edit (F4) open smaller and can be resized at their bottom right corner (not smaller than their
content); text shows line numbers, with a **Word wrap** box. Every window (settings, copy, find, properties...)
can be moved by its title bar; a window opened from another
one (such as Browse... in Find) stands over it.

### Panel settings

Three pages, saved per user; the window takes the size of the page you are on:

* **Columns** - Size, Modified, Owner and Rights (Name and Ext are always shown), width reset, hidden files,
  folders first.
* **Style** - sizes (short or exact bytes), date format, row height (the icons grow with it), the font of the
  list and the locations (family, style, size - the fonts this computer has from a list of common ones; Chrome
  and Edge over HTTPS can list every installed font), and the colours, as in Double Commander's *File panels*
  colours: text, background, background 2 (every other row), mark (ticked) text and background, cursor and
  cursor text, inactive cursor and inactive mark (Dual), cursor border; **Use frame cursor** (only a frame in the
  cursor colour - the File Browser's own look) or a filled cursor, optionally with a border; **Use inverted
  selection** (ticked rows filled with the mark colour); **Use inactive selection colours** (the other panel's
  cursor and marks in the inactive colours); the brightness of the inactive panel; and the current path's
  text and background, active and inactive. A preview shows an active and an inactive panel as you change
  them. **Presets**: **System default** (the File Browser's own colours - fixed ones, not read from the
  computer) and **Nostalgic theme** (the classic blue file manager look) fill in every colour at once. Each colour is a
  drop-down of the standard colours, as in Double Commander (Black, Maroon, Green ... White, Money Green, Sky
  Blue, Cream, Medium Gray); **Custom...** opens the browser's colour picker for any other. (Double Commander's
  list also has the Windows system colours, such as Window or Menu Highlight; they follow the Windows theme, so
  they are not offered here.)
* **Behaviour** - where to start (the last folder or a chosen location), what a double-click on a file does,
  opening folders with one click, **Other users** (administrators only: what users who are not administrators may
  browse besides their shares, for everyone) and **Warnings**: each warning with an ON / OFF switch - the read-only share
  note, the protected top of the system note, and the question before an archive download larger than 2 GB -
  and **All warnings** under them to switch them all off (or on) at once.

The notes above the list have a **×** to close them (they come back after a reload) and **Don't show again**
(switches that warning off; Panel settings › Behaviour turns it on again). The large-download question has a
**Don't ask again** tick.

**File type colours** (on the Style page: a colour for programs, scripts, media - pictures, video and sound - and
documents, and an ON / OFF switch): ON colours the names
by type over the text colour (a ticked row or the cursor still uses its own colours); OFF uses the text colour
only. The System default colours:

| Colour | Files |
|---|---|
| deep green | programs: the x (execute) attribute with no extension or a program extension (`.bin`, `.run`, `.AppImage`...), and Windows programs (`.exe`, `.msi`, `.com`) |
| lighter green | scripts (`.sh`, `.py`, `.pl`, `.php`, `.js`, `.ps1`, `.bat`, `.cmd`...), whatever their attribute |
| blue | pictures, video and sound |
| purple | documents and text (`.txt`, `.pdf`, `.doc(x)`, `.xls(x)`, `.odt`, `.csv`, `.md`, `.json`, `.xml`...) |
| normal | everything else |

The shares give every file the x attribute (Samba's 0777), so there x alone would make everything green; that
is why it only counts without an extension or for program extensions.


### Download lists

Downloads can also be collected in **lists** that run on the NAS later, on a schedule, or now - one item after the
other, also with the page closed (a small runner in the app, `web/dlrun.php`, does it; it starts with the NAS and
when the app is turned on).

**Add to list ▾** in the Download manager (any page: wget, Hugging Face, Ollama) opens a menu:

* **New list...** - a new list with this item; its editor opens, to name it and set its schedule;
* **Add to existing list ›** - the lists, by name;
* **Edit lists...** - the lists window.

**Right-click on Download manager** (or **Download lists...** in the right-click menu) opens the lists window on
its own. The lists (sorted by name; click a heading to sort, Space ticks) show their **name**, when they are
**scheduled to start** (↻: the schedule repeats) and their **state**: Not started, Scheduled, In progress,
Paused, Stopped, Finished, Finished with errors. Below are the items of the highlighted list: target folder,
size and state (percent and speed while it downloads). **Double-click a name** to rename the list there, a
**start time** to change it there (empty: Not set). The buttons work on the ticked lists (or the highlighted one):

* **Start now** - downloads the items that are not finished (when all are, all of them again); **Resume** for a
  paused list;
* **Pause** - the download in progress stops and keeps what it has; Resume continues it;
* **Stop** - the list stops; finished items stay, and Start now carries on where it stopped (partly downloaded
  files are continued too);
* **Edit...** and **Delete** (asks first; what was downloaded stays, partly downloaded files are removed);
* **Log...** - the list's log (see below).

**The items** (click to highlight, ↑ / ↓): a model shows how many files it has. **Double-click an item** (or
Enter) to open its window: you can **change** it when it is not downloading - the address, its file name, what
happens if the name exists, the login and password (left empty: the saved one stays; *Remove it* deletes it), the
target folder (checked and moved as in the editor); for a Hugging Face model the files to download (**Show all
files of the model** lists the ones you did not tick, to tick more), *into a folder named after the model* and the
access token; for Ollama the tag. While the item downloads, the window opens **read only**. A changed item
downloads again at the next start; files that are already complete are not downloaded again, and partly
downloaded ones are continued (or removed, if the item no longer downloads them). Its files are listed with
their size, what is on the disk and their state (done, partly downloaded, failed - hover for the reason).
**Right-click an item** for its menu: **Edit...** (or **View details** while it downloads), **Current progress**
and **Log of the list...**. **Current progress** shows what the item is downloading: the file in progress,
percent, speed, time running and about how long is left, and every file with its own progress bar and state
(sortable); it refreshes while the item runs, and shows what is on the disk when it does not.

**The log** of a list says what each run did: when and why it started (Start now, the schedule, late, trying the
failed items again), each item and each of its files (started, continued from, already there, done with its size,
time and speed), errors with the last lines wget wrote, pauses and stops (and who pressed the button), changes,
and at the end of a run how many items finished or failed and how much was downloaded in how long. Times are the
list's own. Addresses are written without their query part (signed download links), logins and tokens never; about
1 MB is kept. **Clear log** empties it (not while the list runs).

The **editor** has three pages:

* **Items** - the name; the items in the order they download (**Move up** / **Move down**, Ctrl+↑ / Ctrl+↓; a
  click on a heading sorts them, which changes the order); **Remove**; **Target folder...** for the ticked items
  (or the highlighted one); **Add item...** opens the Download manager for this list - not when the
  lists were opened from that window, so the windows never open each other in a circle (add items there instead).
  A target folder can be changed for every item except the one that is downloading (pause or stop the list, or
  wait until that item is finished). Before anything
  changes, the new folder is checked: may you write there, is there enough free space for what is left to
  download (and for what is moved there from another volume), which names are already there. If something was
  already downloaded, you can **move it** to the new folder (instant on the same volume; copied, then removed,
  from another one) - or leave the finished files where they are, and the partly downloaded ones start again.
  Ollama models are not moved: they share their parts with the other models in their folder.
* **Schedule** - as Windows' Task Scheduler: **Not set** (only Start now), **One time**, **Daily** (every n
  days), **Weekly** (every n weeks, on the ticked days) or **Monthly** (the ticked months and days, or the last
  day), from a start date and time; **Repeat every** 5 minutes ... 12 hours **for a duration of** 15 minutes ...
  1 day or indefinitely (optionally stopping the list at the end of the duration), and **Expire**.
* **Settings** - **run as soon as possible after a missed start** (the NAS was off); **if the list finishes with
  errors, try the failed items again** every n minutes, up to n times; **stop the list if it runs longer than**
  ...; **if it is not scheduled to run again, delete it after** ... (its files stay). A start that comes while the
  list is still running is left out.

**Start now** and **Save** are at the bottom. Times are those of the browser that set them. A list runs with the
rights of the user who made it, with the same checks as a download started at once; its downloads also show in
the line above the function keys (cancelling one there stops the list). Before each item, the free space is
checked: if it is not enough, the list pauses and says why. Turning the app off pauses running lists; they carry
on when it is turned on again, and downloads cut off by a restart of the NAS start again where they stopped.
The lists are kept in `Nas_Prog/custom/filebrowser/lists` (readable by root only: an item keeps a site's login or a
Hugging Face token you gave it, so that it can run later), each with its `<id>.log`.

**Files over 2 GB.** The NAS's PHP is 32-bit, and it reads the size of a file over 2 GB wrongly (5 GB as 1 GB, 3 GB
as -1 GB) and cannot seek past 2 GB. The app reads such sizes from the file's blocks, or asks the system's `stat`,
and reads on past 2 GB itself - so model files are checked against their real size (before 1.28 a model file
over 2 GB never finished: it was seen as "the wrong size arrived", and its progress was wrong), and uploads,
downloads (also from a position, as video players ask), tar archives, the hex view, folder sizes and the search
work with big files. The tests run this on a 32-bit ARM PHP.

**Busy NAS.** The NAS's web server turns a browser away when it sends too many requests (HTTP 429), and then
blocks it for a while (an empty HTTP 403). Before 1.29 the page could cause this itself: each refresh of the jobs
line (and of the badge or the lists window) made while the previous one was still on its way started one more
update loop, and with a long download running these added up. Now each of them runs once at a time. When a request
of yours gets a 429, the page waits a moment and asks again (up to four times) instead of showing an error; what the
page asks by itself waits 10 s after a 429 and a minute after an empty 403, and the windows ask for updates less
often (the jobs line every 2 s, a running list every 3 s, the Current progress window every 2.5 s).

## Security

* Only the user's own rights count: the app runs as root on the NAS, but checks every request against the
  user's share rights and their Linux rights (owner, group, others, the sticky bit) first, resolves every path
  and refuses anything that leads outside the location.
* The app's sign-in: the password is checked against `/etc/shadow` and is never stored. After 5 wrong tries
  the sign-in waits 30 seconds, doubling up to 15 minutes. A sign-in lasts until the browser is closed or
  12 hours without use; the cookie is HttpOnly and SameSite=Strict. Users without a password, locked users
  and system users cannot sign in.
* Administrators use their dashboard login; the dashboard's **Web Access Timeout** is kept alive while you
  work in the app (clicks, keys and scrolling restart the dashboard's timer, and the login's session on the NAS
  is kept fresh). Only administrators can work as another user, change rights and owners, choose the owner of an
  upload, or open Root (other users only if an administrator allows the whole system).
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

The minor version is the internal build number (`FB_BUILD` in `web/lib.php`): build 9 is version 1.09. When
the files change, raise `FB_BUILD` (also in `api.php`, `dl.php` and `index.php`) and the version in `apkg.rc`
and `FB_VERSION`; `build.sh` stops if they do not match.


## Tests

* `test/test.sh` - the app's functions against a fake NAS folder (with `fnmatch` and `ctype` switched off, as on
  the NAS): users, groups and passwords, working as another user, Root, file info and rights, search, owners of
  copies, tabs and favourites in the settings, the share
  rights as Samba reads them (including the dashboard's exact `smb.conf` lines), paths and links, listing,
  changes, uploads in pieces, background copy / move / delete, settings and the `.tar` download (checked with
  GNU tar and Python).
* `test/test_nas.sh` - the app installed into a fake NAS: the install / enable / disable / remove scripts, the
  API through a web server with a dashboard session and the app's own sign-in for an administrator, a
  read/write user, a read-only user and a denied user, and the page in a browser (`test/ui.test.js`,
  Playwright, Chromium or `BROWSER=firefox`). It changes the machine it runs on, so use a throwaway container,
  as root: `PW=/path/with/node_modules ./test/test_nas.sh`.
