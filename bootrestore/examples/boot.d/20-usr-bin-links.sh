# Example boot.d script: make tools from the data volume available to every user and script
# by linking them into /usr/bin at boot. Copy to Nas_Prog/custom/boot.d/ and adjust.
# Output and errors end up in Nas_Prog/custom/bootrestore.log.

for tool in /mnt/HD/HD_a2/Nas_Prog/custom/bin/*; do
    [ -x "$tool" ] || continue
    ln -sf "$tool" "/usr/bin/$(basename "$tool")" && echo "linked $(basename "$tool")"
done
