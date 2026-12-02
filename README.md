# wd-cloud-tools

Small tools for **WD My Cloud OS 5** NAS devices (tested on a My Cloud EX2 Ultra).

| Tool | What it does |
|---|---|
| [My Cloud Upgrade](my-cloud-upgrade/) | Dashboard app for the usual "after SSH" jobs: SSH key login (edit/import keys, key-only or key + password), root's `.profile`, uploading and installing your own tools as commands, and boot scripts - all kept alive across reboots in fixed folders in `Nas_Prog`. Settings page under **Apps → My Cloud Upgrade → Configure**. |

Ready-built packages are on the [Releases](../../releases) page and in each tool's `dist/` folder.
Each tool's README explains how to install, use and build it.

These tools are not made or supported by Western Digital. Changing the NAS over SSH or installing
custom apps is at your own risk.
