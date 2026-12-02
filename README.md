# wd-cloud-tools

Small tools for **WD My Cloud OS 5** NAS devices (tested on a My Cloud EX2 Ultra).

| Tool | What it does |
|---|---|
| [Boot Restore](bootrestore/) | Dashboard app that keeps custom settings alive across reboots - root's `.profile`, SSH key login (`authorized_keys`) and any other file you place in its fixed folder in `Nas_Prog` - and runs your own scripts at boot. |

Ready-built packages are on the [Releases](../../releases) page and in each tool's `dist/` folder.
Each tool's README explains how to install, use and build it.

These tools are not made or supported by Western Digital. Changing the NAS over SSH or installing
custom apps is at your own risk.
