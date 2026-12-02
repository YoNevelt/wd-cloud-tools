#!/bin/sh
# Keeps root's login settings (.profile) and SSH key login (.ssh/authorized_keys) across reboots
# with Boot Restore. Run once over SSH as root; run again after changing your authorized keys.
# Adjust NAS_PROG if the app is installed on a volume other than HD_a2.
set -e
NAS_PROG=/mnt/HD/HD_a2/Nas_Prog
CUSTOM=$NAS_PROG/custom
PERSIST=$CUSTOM/persist

mkdir -p "$CUSTOM/bin" "$PERSIST/home/root"

# 1. Login settings: one editable file on the data volume (custom/profile),
#    linked to /home/root/.profile at every boot.
[ -f "$CUSTOM/profile" ] || cp "$(dirname "$0")/profile" "$CUSTOM/profile"
ln -sfn "$CUSTOM/profile" "$PERSIST/home/root/.profile"

# 2. SSH key login: only authorized_keys (the public keys allowed to log in) is kept.
#    sshd needs the folder at 700 and the file at 600.
if [ -f /home/root/.ssh/authorized_keys ]; then
    mkdir -p "$PERSIST/home/root/.ssh"
    chmod 700 "$PERSIST/home/root/.ssh"
    cp /home/root/.ssh/authorized_keys "$PERSIST/home/root/.ssh/authorized_keys"
    chmod 600 "$PERSIST/home/root/.ssh/authorized_keys"
else
    echo "No /home/root/.ssh/authorized_keys yet - set up key login first, then run this again."
fi

# 3. Apply now instead of waiting for the next reboot, and show what was done.
"$NAS_PROG/bootrestore/bootrestore.sh" --force
tail -n 20 "$CUSTOM/bootrestore.log"
