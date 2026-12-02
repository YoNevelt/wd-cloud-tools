# Example persist.d script: runs at every boot after My Cloud Upgrade has restored the settings and
# linked the commands. Copy to Nas_Prog/custom/persist.d/ and adjust. Scripts run in alphabetical
# order (10-..., 20-...); output and errors go to Nas_Prog/custom/mycloudupgrade.log.

# e.g. a message shown after SSH login
echo "Welcome to $(hostname) - custom tools are in /usr/local/bin" > /etc/motd
echo "motd written"
