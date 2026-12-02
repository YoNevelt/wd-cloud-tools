/*
 * cm-run - starts a program as another user, optionally on a freshly mounted FUSE file system.
 * Part of the Cryptomator app for WD My Cloud OS 5 (github.com/YoNevelt/wd-cloud-tools).
 *
 * Must be started as root (the dashboard's PHP runs as root).
 *
 *   cm-run --uid N --gid N [--groups N,N,..] [--umask OOO] -- PROGRAM [ARGS...]
 *       Drops to the given user and group and runs PROGRAM. Standard input/output stay as they are.
 *
 *   cm-run --uid N --gid N [...] --mount DIR --fsname NAME [--read-only] [--state FILE] -- PROGRAM [ARGS...]
 *       Reads a passphrase from standard input (until EOF), opens /dev/fuse and mounts it on DIR (as root, with
 *       allow_other, so Samba can use it), then starts PROGRAM in the background as the given user with
 *         - standard input  = the FUSE device (PROGRAM answers the kernel's requests; cryptomator-cli nas-mount)
 *         - file descriptor 3 = a pipe holding the passphrase (read it from /proc/self/fd/3)
 *       and returns as soon as PROGRAM has been started. A watcher process stays behind: when PROGRAM ends it
 *       unmounts DIR (only if the same mount is still there) and writes "exit <code>" to the state file.
 *       While PROGRAM runs, the state file holds "run <watcher pid> <program pid>".
 *
 * Exit codes: 0 started, 2 usage error, 3 not root, 4 mount failed, 5 start failed.
 */
#define _GNU_SOURCE
#include <errno.h>
#include <fcntl.h>
#include <grp.h>
#include <signal.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/mount.h>
#include <sys/stat.h>
#include <sys/types.h>
#include <sys/wait.h>
#include <unistd.h>

#define MAX_GROUPS 64
#define MAX_SECRET 8192

static void die(int code, const char *msg) {
    fprintf(stderr, "cm-run: %s%s%s\n", msg, errno ? ": " : "", errno ? strerror(errno) : "");
    exit(code);
}

static int parse_uint(const char *s, unsigned long *out) {
    char *end;
    if (!s || !*s) return -1;
    errno = 0;
    *out = strtoul(s, &end, 10);
    return (errno || *end) ? -1 : 0;
}

static int parse_groups(char *s, gid_t *groups) {
    int n = 0;
    for (char *tok = strtok(s, ","); tok; tok = strtok(NULL, ",")) {
        unsigned long v;
        if (n >= MAX_GROUPS || parse_uint(tok, &v)) return -1;
        groups[n++] = (gid_t)v;
    }
    return n;
}

static void drop_privileges(uid_t uid, gid_t gid, gid_t *groups, int ngroups, mode_t mask) {
    if (setgroups(ngroups, groups) || setgid(gid) || setuid(uid)) die(5, "cannot switch user");
    if (uid != 0 && setuid(0) == 0) { errno = 0; die(5, "could still regain root - refusing to continue"); }
    umask(mask);
}

/* Writes the whole text to a file, replacing it atomically. */
static void write_state(const char *file, const char *text) {
    if (!file) return;
    char tmp[4096];
    if (snprintf(tmp, sizeof tmp, "%s.tmp", file) >= (int)sizeof tmp) return;
    int fd = open(tmp, O_WRONLY | O_CREAT | O_TRUNC | O_CLOEXEC, 0644);
    if (fd < 0) return;
    ssize_t len = (ssize_t)strlen(text);
    if (write(fd, text, len) == len) rename(tmp, file); else unlink(tmp);
    close(fd);
}

/* Unescapes a path from /proc/self/mountinfo (\040 for space etc.) in place. */
static void unescape(char *s) {
    char *o = s;
    while (*s) {
        if (s[0] == '\\' && s[1] >= '0' && s[1] <= '7' && s[2] >= '0' && s[2] <= '7' && s[3] >= '0' && s[3] <= '7') {
            *o++ = (char)(((s[1] - '0') << 6) | ((s[2] - '0') << 3) | (s[3] - '0'));
            s += 4;
        } else {
            *o++ = *s++;
        }
    }
    *o = 0;
}

/* Device number ("major:minor") of the topmost mount on DIR, or "" when there is none. */
static void mount_device(const char *dir, char *dev, size_t devlen) {
    dev[0] = 0;
    FILE *f = fopen("/proc/self/mountinfo", "re");
    if (!f) return;
    char line[8192];
    while (fgets(line, sizeof line, f)) {
        /* id parent major:minor root mountpoint ... */
        char *save, *fields[5];
        int i = 0;
        for (char *t = strtok_r(line, " ", &save); t && i < 5; t = strtok_r(NULL, " ", &save)) fields[i++] = t;
        if (i < 5) continue;
        unescape(fields[4]);
        if (strcmp(fields[4], dir) == 0) snprintf(dev, devlen, "%s", fields[2]); /* last one wins = topmost */
    }
    fclose(f);
}

int main(int argc, char **argv) {
    unsigned long uid = 0, gid = 0, mask = 0;
    int have_uid = 0, have_gid = 0, ngroups = -1, read_only = 0;
    gid_t groups[MAX_GROUPS];
    const char *mountpoint = NULL, *fsname = "cryptomator", *state = NULL;
    int i;

    for (i = 1; i < argc; i++) {
        const char *a = argv[i];
        if (strcmp(a, "--") == 0) { i++; break; }
        if (i + 1 >= argc && strcmp(a, "--read-only") != 0) { errno = 0; die(2, "missing value"); }
        if (strcmp(a, "--uid") == 0) { if (parse_uint(argv[++i], &uid)) { errno = 0; die(2, "bad --uid"); } have_uid = 1; }
        else if (strcmp(a, "--gid") == 0) { if (parse_uint(argv[++i], &gid)) { errno = 0; die(2, "bad --gid"); } have_gid = 1; }
        else if (strcmp(a, "--groups") == 0) { if ((ngroups = parse_groups(argv[++i], groups)) < 0) { errno = 0; die(2, "bad --groups"); } }
        else if (strcmp(a, "--umask") == 0) { char *e; mask = strtoul(argv[++i], &e, 8); if (*e || mask > 0777) { errno = 0; die(2, "bad --umask"); } }
        else if (strcmp(a, "--mount") == 0) mountpoint = argv[++i];
        else if (strcmp(a, "--fsname") == 0) fsname = argv[++i];
        else if (strcmp(a, "--state") == 0) state = argv[++i];
        else if (strcmp(a, "--read-only") == 0) read_only = 1;
        else { errno = 0; die(2, "unknown option (see the top of cm-run.c)"); }
    }
    if (i >= argc || !have_uid || !have_gid) { errno = 0; die(2, "usage: cm-run --uid N --gid N [...] -- PROGRAM [ARGS...]"); }
    if (uid == 0) { errno = 0; die(2, "refusing to run the program as root"); }
    if (geteuid() != 0) { errno = 0; die(3, "must be started as root"); }
    if (ngroups < 0) { groups[0] = (gid_t)gid; ngroups = 1; }
    char **prog = &argv[i];

    /* don't pass on anything the caller had open (e.g. the web server's sockets) - only stdin/out/err */
    long maxfd = sysconf(_SC_OPEN_MAX);
    for (long fd = 3; fd < (maxfd > 0 && maxfd < 65536 ? maxfd : 1024); fd++) close((int)fd);

    if (!mountpoint) {
        drop_privileges((uid_t)uid, (gid_t)gid, groups, ngroups, (mode_t)mask);
        execv(prog[0], prog);
        die(5, "cannot start the program");
    }

    /* --- mount mode ------------------------------------------------------------------------------ */
    if (mountpoint[0] != '/' || strchr(fsname, ',') || strchr(fsname, ' ')) { errno = 0; die(2, "bad --mount or --fsname"); }

    /* the passphrase, from our standard input */
    static char secret[MAX_SECRET];
    size_t slen = 0;
    for (;;) {
        ssize_t r = read(0, secret + slen, sizeof secret - slen);
        if (r < 0 && errno == EINTR) continue;
        if (r < 0) die(5, "cannot read the passphrase");
        if (r == 0) break;
        slen += (size_t)r;
        if (slen == sizeof secret) { errno = 0; die(2, "passphrase too long"); }
    }

    struct stat st;
    if (stat(mountpoint, &st) || !S_ISDIR(st.st_mode)) { errno = errno ? errno : ENOTDIR; die(4, "mount point is not a folder"); }
    int fuse = open("/dev/fuse", O_RDWR);
    if (fuse < 0) die(4, "cannot open /dev/fuse");

    char opts[512];
    snprintf(opts, sizeof opts, "fd=%d,rootmode=%o,user_id=%lu,group_id=%lu,allow_other,max_read=131072",
             fuse, st.st_mode & S_IFMT, uid, gid);
    unsigned long flags = MS_NOSUID | MS_NODEV | (read_only ? MS_RDONLY : 0);
    if (mount(fsname, mountpoint, "fuse.cryptomator", flags, opts) && mount(fsname, mountpoint, "fuse", flags, opts))
        die(4, "mount failed");
    char dev[64];
    mount_device(mountpoint, dev, sizeof dev);

    /* the original process returns once the watcher has started the program and written the state file */
    int sync[2];
    if (pipe(sync)) { umount2(mountpoint, MNT_DETACH); die(5, "pipe"); }
    pid_t watcher = fork();
    if (watcher < 0) { umount2(mountpoint, MNT_DETACH); die(5, "fork"); }
    if (watcher > 0) {
        memset(secret, 0, sizeof secret);
        close(fuse);
        close(sync[1]);
        char c;
        ssize_t r;
        while ((r = read(sync[0], &c, 1)) < 0 && errno == EINTR) {}
        return r == 1 ? 0 : 5;
    }
    close(sync[0]);

    /* watcher: own session, so it survives the caller */
    setsid();
    signal(SIGHUP, SIG_IGN);
    signal(SIGPIPE, SIG_IGN);
    pid_t child = fork();
    if (child < 0) { umount2(mountpoint, MNT_DETACH); write_state(state, "exit 127\n"); _exit(5); }   /* caller sees EOF: 5 */
    if (child == 0) {
        close(sync[1]);
        if (dup2(fuse, 0) < 0) _exit(127);
        if (fuse != 0) close(fuse);
        drop_privileges((uid_t)uid, (gid_t)gid, groups, ngroups, (mode_t)mask);
        /* the passphrase goes into a pipe made by the new user (so the program may open /proc/self/fd/3);
           it fits into the pipe buffer, so it can be written before the program reads it */
        int pw[2];
        if (pipe(pw)) _exit(127);
        if (write(pw[1], secret, slen) != (ssize_t)slen) _exit(127);
        memset(secret, 0, sizeof secret);
        close(pw[1]);
        if (pw[0] != 3) {
            if (dup2(pw[0], 3) < 0) _exit(127);
            close(pw[0]);
        }
        execv(prog[0], prog);
        perror("cm-run: cannot start the program");
        _exit(127);
    }
    memset(secret, 0, sizeof secret);
    close(fuse);
    char text[128];
    snprintf(text, sizeof text, "run %ld %ld\n", (long)getpid(), (long)child);
    write_state(state, text);
    if (write(sync[1], "1", 1) != 1) { /* the caller is gone - carry on anyway */ }
    close(sync[1]);

    int status = 0;
    while (waitpid(child, &status, 0) < 0 && errno == EINTR) {}
    int code = WIFEXITED(status) ? WEXITSTATUS(status) : 128 + WTERMSIG(status);

    /* clean up the mount - but only if it is still ours (it may already be unmounted and mounted again) */
    char now[64];
    mount_device(mountpoint, now, sizeof now);
    if (dev[0] && strcmp(dev, now) == 0) umount2(mountpoint, MNT_DETACH);

    snprintf(text, sizeof text, "exit %d\n", code);
    write_state(state, text);
    fprintf(stderr, "cm-run: program ended with code %d, mount %s released\n", code, mountpoint);
    return 0;
}
