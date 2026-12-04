/*
 * cm-yk - talks to a YubiKey's OTP application (the one with the two "slots") for HMAC-SHA1 challenge-response.
 * Part of the Cryptomator app for WD My Cloud OS 5 (github.com/YoNevelt/wd-cloud-tools).
 *
 * Must be started as root (the dashboard's PHP runs as root). Secrets come on standard input, never as arguments.
 * Every command prints one line of JSON: {"ok":true,...} or {"ok":false,"error":"..."}.
 *
 *   cm-yk find                          the YubiKeys plugged in (no USB traffic): id (the USB port), product, device
 *   cm-yk list                          the same, each with its status (as status)
 *   cm-yk status [--key ID]             firmware version, serial number, what is in slot 1 and slot 2
 *
 * program, chal and status take --key ID (an id from find/list) when more than one YubiKey is plugged in;
 * without it they refuse to choose.
 *   cm-yk program SLOT [--touch] [--overwrite]
 *                                       stdin: the 20-byte secret (seed) as 40 hex digits. Writes an HMAC-SHA1
 *                                       challenge-response configuration (variable-length challenges, as
 *                                       ykman / ykpersonalize -ochal-resp -ochal-hmac -ohmac-lt64 do) to the slot.
 *                                       A slot that is in use is only overwritten with --overwrite.
 *   cm-yk chal SLOT                     stdin: the challenge (1 to 63 bytes) in hex; prints the 20-byte response
 *
 * The key is found through sysfs: preferably its keyboard interface as a hidraw device (feature reports, as
 * yubikey-manager does on Linux); without hidraw, through usbfs (control transfers on the keyboard interface;
 * the kernel's keyboard driver is detached for that moment and attached again afterwards).
 * The frame protocol follows yubikit's yubikit/core/otp.py and yubiotp.py (Yubico, BSD-2-Clause).
 *
 * Exit codes: 0 done, 1 failed (see the JSON), 2 usage.
 */
#define _GNU_SOURCE
#include <dirent.h>
#include <limits.h>
#include <errno.h>
#include <fcntl.h>
#include <stdarg.h>
#include <stdint.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/file.h>
#include <sys/ioctl.h>
#include <sys/stat.h>
#include <sys/sysmacros.h>
#include <sys/types.h>
#include <time.h>
#include <unistd.h>
#include <linux/hidraw.h>
#include <linux/usbdevice_fs.h>
#ifdef CMYK_SIM
/* test build: a simulated key on a UNIX socket (test/yk_sim.py) stands in for the USB device; it is "plugged in"
   while its socket exists */
#include <sys/socket.h>
#include <sys/un.h>
#ifndef CMYK_SIM_SOCK
#define CMYK_SIM_SOCK "/tmp/cv-yk.sock"
#endif
static const char *sim_path(void) { const char *p = getenv("CMYK_SIM"); return p && *p ? p : CMYK_SIM_SOCK; }
#endif

#define YUBICO_VID 0x1050
#define RUN_DIR "/tmp/cryptomator"

/* OTP application (yubikit) */
#define FEATURE_RPT_SIZE 8
#define FEATURE_RPT_DATA_SIZE 7
#define SLOT_DATA_SIZE 64
#define FRAME_SIZE (SLOT_DATA_SIZE + 6)
#define RESP_PENDING_FLAG 0x40
#define SLOT_WRITE_FLAG 0x80
#define RESP_TIMEOUT_WAIT_FLAG 0x20
#define SEQUENCE_MASK 0x1F
#define STATUS_OFFSET_PROG_SEQ 4
#define STATUS_OFFSET_TOUCH_LOW 5
#define CONFIG_SLOTS_PROGRAMMED_MASK 0x03
#define CRC_OK_RESIDUAL 0xF0B8

#define CMD_CONFIG_1 0x01
#define CMD_CONFIG_2 0x03
#define CMD_DEVICE_SERIAL 0x10
#define CMD_CHAL_HMAC_1 0x30
#define CMD_CHAL_HMAC_2 0x38

#define TKTFLAG_CHAL_RESP 0x40
#define CFGFLAG_CHAL_HMAC 0x22
#define CFGFLAG_HMAC_LT64 0x04
#define CFGFLAG_CHAL_BTN_TRIG 0x08
#define EXTFLAG_SERIAL_API_VISIBLE 0x04
#define EXTFLAG_ALLOW_UPDATE 0x20

#define CFGSTATE_SLOT1_VALID 0x01
#define CFGSTATE_SLOT2_VALID 0x02
#define CFGSTATE_SLOT1_TOUCH 0x04
#define CFGSTATE_SLOT2_TOUCH 0x08

/* ---------------------------------------------------------------------------------------------------------- */
/* output */

static char g_err[512];

static void fail(const char *fmt, ...) {
    va_list ap;
    va_start(ap, fmt);
    vsnprintf(g_err, sizeof g_err, fmt, ap);
    va_end(ap);
}

static void json_str(const char *s) {
    putchar('"');
    for (; *s; s++) {
        unsigned char c = (unsigned char)*s;
        if (c == '"' || c == '\\') printf("\\%c", c);
        else if (c < 0x20) printf("\\u%04x", c);
        else putchar(c);
    }
    putchar('"');
}

static int print_error(void) {
    printf("{\"ok\":false,\"error\":");
    json_str(g_err[0] ? g_err : "unknown error");
    printf("}\n");
    return 1;
}

/* snprintf that says when the result did not fit (no truncated paths) */
static int pathf(char *buf, size_t size, const char *fmt, ...) {
    va_list ap;
    va_start(ap, fmt);
    int n = vsnprintf(buf, size, fmt, ap);
    va_end(ap);
    return (n < 0 || (size_t)n >= size) ? -1 : 0;
}

static void wipe(void *p, size_t n) {
    volatile unsigned char *v = p;
    while (n--) *v++ = 0;
}

static void sleep_ms(int ms) {
    struct timespec ts = { ms / 1000, (long)(ms % 1000) * 1000000L };
    while (nanosleep(&ts, &ts) && errno == EINTR) {}
}

static long now_ms(void) {
    struct timespec ts;
    clock_gettime(CLOCK_MONOTONIC, &ts);
    return ts.tv_sec * 1000L + ts.tv_nsec / 1000000L;
}

/* ---------------------------------------------------------------------------------------------------------- */
/* finding the key (sysfs) */

static const char *g_sys = "/sys";       /* test builds may point these at a fake tree */
static const char *g_dev = "/dev";

/* reads a small sysfs file into buf (trimmed); 0 on success */
static int read_text(const char *path, char *buf, size_t size) {
    int fd = open(path, O_RDONLY | O_CLOEXEC);
    if (fd < 0) return -1;
    ssize_t n = read(fd, buf, size - 1);
    close(fd);
    if (n < 0) return -1;
    buf[n] = 0;
    while (n > 0 && (buf[n - 1] == '\n' || buf[n - 1] == ' ')) buf[--n] = 0;
    return 0;
}

static int read_hex(const char *path, unsigned *out) {
    char b[32];
    if (read_text(path, b, sizeof b)) return -1;
    char *end;
    unsigned long v = strtoul(b, &end, 16);
    if (end == b) return -1;
    *out = (unsigned)v;
    return 0;
}

/* first usage page and usage in a HID report descriptor (as yubikey-manager's get_usage) */
static int report_usage(const unsigned char *d, size_t len, unsigned *page, unsigned *usage) {
    int have_page = 0, have_usage = 0;
    size_t i = 0;
    while (i < len) {
        unsigned char head = d[i++];
        if (head == 0xFE) return -1;                      /* long item: not in a keyboard's descriptor */
        size_t size = (size_t[]){ 0, 1, 2, 4 }[head & 3];
        if (i + size > len) return -1;
        unsigned v = 0;
        for (size_t k = 0; k < size; k++) v |= (unsigned)d[i + k] << (8 * k);
        i += size;
        if ((head & 0xFC) == 0x04) { *page = v; have_page = 1; }
        else if ((head & 0xFC) == 0x08) { *usage = v; have_usage = 1; }
        if (have_page && have_usage) return 0;
    }
    return -1;
}

#define MAX_KEYS 8

struct found {
    int kind;                 /* 1 hidraw, 2 usbfs, 3 simulator (test builds) */
    char id[64];              /* the USB device's sysfs name (1-1, 1-1.2): which port; "sim1" in test builds */
    char product[128];        /* the USB product string, e.g. "YubiKey OTP+FIDO+CCID" */
    char node[256];           /* device node to open (the socket in test builds) */
    unsigned devmajor, devminor;
    int ifc;                  /* usbfs: interface number of the keyboard */
    unsigned pid;
};

static int dev_numbers(const char *sysdev, unsigned *ma, unsigned *mi) {
    char b[32];
    return read_text(sysdev, b, sizeof b) || sscanf(b, "%u:%u", ma, mi) != 2 ? -1 : 0;
}

/* the hidraw device of USB device `id`'s keyboard interface (usage page 1, usage 6), if the kernel has hidraw */
static int hidraw_of(const char *id, struct found *f) {
    char path[512], real[PATH_MAX], needle[80];
    pathf(path, sizeof path, "%s/class/hidraw", g_sys);
    if (pathf(needle, sizeof needle, "/%s:", id)) return -1;
    DIR *dir = opendir(path);
    if (!dir) return -1;
    struct dirent *e;
    int ok = -1;
    while (ok && (e = readdir(dir)) != NULL) {
        if (strncmp(e->d_name, "hidraw", 6) != 0) continue;
        pathf(path, sizeof path, "%s/class/hidraw/%s/device", g_sys, e->d_name);
        if (!realpath(path, real) || !strstr(real, needle)) continue;
        char ue[2048];
        pathf(path, sizeof path, "%s/class/hidraw/%s/device/uevent", g_sys, e->d_name);
        if (read_text(path, ue, sizeof ue)) continue;
        char *hid = strstr(ue, "HID_ID=");
        unsigned bus, vid, pid;
        if (!hid || sscanf(hid, "HID_ID=%x:%x:%x", &bus, &vid, &pid) != 3 || vid != YUBICO_VID) continue;
        pathf(path, sizeof path, "%s/class/hidraw/%s/device/report_descriptor", g_sys, e->d_name);
        unsigned char desc[4096];
        int fd = open(path, O_RDONLY | O_CLOEXEC);
        if (fd < 0) continue;
        ssize_t n = read(fd, desc, sizeof desc);
        close(fd);
        unsigned page = 0, usage = 0;
        if (n <= 0 || report_usage(desc, (size_t)n, &page, &usage) || page != 1 || usage != 6) continue;
        unsigned ma, mi;
        pathf(path, sizeof path, "%s/class/hidraw/%s/dev", g_sys, e->d_name);
        if (dev_numbers(path, &ma, &mi)) continue;
        if (pathf(f->node, sizeof f->node, "%s/%s", g_dev, e->d_name)) continue;
        f->kind = 1;
        f->devmajor = ma;
        f->devminor = mi;
        ok = 0;
    }
    closedir(dir);
    return ok;
}

static int cmp_names(const void *a, const void *b) { return strcmp((const char *)a, (const char *)b); }

/* every YubiKey with a keyboard (OTP) interface - class 3, protocol 1 - on the USB bus, in port order; through
   hidraw where the kernel has it, otherwise usbfs. *other: a Yubico device without one (a FIDO-only key). */
static int find_keys(struct found *out, int max, int *other) {
    int n = 0;
    *other = 0;
#ifdef CMYK_SIM
    for (int i = 1; i <= max; i++) {
        struct found *f = &out[n];
        memset(f, 0, sizeof *f);
        if (i == 1) pathf(f->node, sizeof f->node, "%s", sim_path()); else pathf(f->node, sizeof f->node, "%s.%d", sim_path(), i);
        if (access(f->node, F_OK)) continue;
        f->kind = 3;
        f->pid = 0x0407;
        pathf(f->id, sizeof f->id, "sim%d", i);
        pathf(f->product, sizeof f->product, "YubiKey OTP+FIDO+CCID (simulated %d)", i);
        n++;
    }
    if (n) return n;
#endif
    char path[512], names[32][64];
    int nn = 0;
    pathf(path, sizeof path, "%s/bus/usb/devices", g_sys);
    DIR *dir = opendir(path);
    if (!dir) return 0;
    struct dirent *e;
    while (nn < 32 && (e = readdir(dir)) != NULL) {
        if (e->d_name[0] == '.' || strchr(e->d_name, ':') || strlen(e->d_name) >= 64) continue;      /* devices, not interfaces */
        memcpy(names[nn++], e->d_name, strlen(e->d_name) + 1);
    }
    closedir(dir);
    qsort(names, (size_t)nn, sizeof names[0], cmp_names);
    for (int d = 0; d < nn && n < max; d++) {
        const char *name = names[d];
        unsigned vid, pid;
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/idVendor", g_sys, name);
        if (read_hex(path, &vid) || vid != YUBICO_VID) continue;
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/idProduct", g_sys, name);
        if (read_hex(path, &pid)) continue;
        struct found *f = &out[n];
        memset(f, 0, sizeof *f);
        int ifc = -1;
        char cfg[16] = "1";
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/bConfigurationValue", g_sys, name);
        read_text(path, cfg, sizeof cfg);
        for (int i = 0; i < 8 && ifc < 0; i++) {
            unsigned cls, proto;
            pathf(path, sizeof path, "%s/bus/usb/devices/%s/%s:%s.%d/bInterfaceClass", g_sys, name, name, cfg, i);
            if (read_hex(path, &cls)) continue;
            pathf(path, sizeof path, "%s/bus/usb/devices/%s/%s:%s.%d/bInterfaceProtocol", g_sys, name, name, cfg, i);
            if (read_hex(path, &proto)) continue;
            if (cls == 3 && proto == 1) ifc = i;
        }
        if (ifc < 0) { *other = 1; continue; }
        unsigned busnum, devnum;
        char b[16];
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/busnum", g_sys, name);
        if (read_text(path, b, sizeof b) || sscanf(b, "%u", &busnum) != 1) continue;
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/devnum", g_sys, name);
        if (read_text(path, b, sizeof b) || sscanf(b, "%u", &devnum) != 1) continue;
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/dev", g_sys, name);
        if (dev_numbers(path, &f->devmajor, &f->devminor)) continue;
        if (pathf(f->id, sizeof f->id, "%s", name) || pathf(f->node, sizeof f->node, "%s/bus/usb/%03u/%03u", g_dev, busnum, devnum)) continue;
        pathf(path, sizeof path, "%s/bus/usb/devices/%s/product", g_sys, name);
        if (read_text(path, f->product, sizeof f->product) || !f->product[0]) pathf(f->product, sizeof f->product, "YubiKey");
        f->kind = 2;
        f->ifc = ifc;
        f->pid = pid;
        hidraw_of(name, f);
        n++;
    }
    return n;
}

static int valid_id(const char *s) {
    size_t n = strlen(s);
    if (!n || n > 32) return 0;
    for (; *s; s++) if (!((*s >= '0' && *s <= '9') || (*s >= 'a' && *s <= 'z') || (*s >= 'A' && *s <= 'Z') || *s == '.' || *s == '-' || *s == ':')) return 0;
    return 1;
}

/* the key to use: the one asked for (--key), or the only one plugged in */
static int select_key(const char *want, struct found *f) {
    struct found all[MAX_KEYS];
    int other = 0, n = find_keys(all, MAX_KEYS, &other);
    memset(f, 0, sizeof *f);
    if (want) {
        for (int i = 0; i < n; i++) if (!strcmp(all[i].id, want)) { *f = all[i]; return 0; }
        fail("the chosen YubiKey (USB port %s) is not plugged in any more", want);
        return -1;
    }
    if (n == 1) { *f = all[0]; return 0; }
    if (n > 1) { fail("%d YubiKeys are plugged in - choose one", n); return -1; }
    if (other) fail("a YubiKey is plugged in, but it has no OTP (keyboard) interface - a FIDO-only Security Key "
                    "cannot do HMAC-SHA1 challenge-response, and on a YubiKey 5 the OTP application may be switched off");
    else fail("no YubiKey is plugged into the NAS");
    return -1;
}

static void print_key(const struct found *f) {
    printf("\"id\":");
    json_str(f->id);
    printf(",\"product\":");
    json_str(f->product);
    printf(",\"transport\":\"%s\",\"device\":", f->kind == 1 ? "hidraw" : f->kind == 2 ? "usbfs" : "simulator");
    json_str(f->node);
    printf(",\"pid\":%u,\"interface\":%d", f->pid, f->ifc);
}

/* ---------------------------------------------------------------------------------------------------------- */
/* transport: 8-byte feature reports */

struct yk {
    int kind;                 /* 1 hidraw, 2 usbfs, 3 simulator (test builds) */
    int fd;
    int ifc;
    int detached;             /* usbfs: the keyboard driver was detached and has to be attached again */
};

/* opens the device node; makes a private one in RUN_DIR if /dev has none (or a different one) */
static int open_node(struct found *f) {
    struct stat st;
    dev_t want = makedev(f->devmajor, f->devminor);
    if (stat(f->node, &st) == 0 && S_ISCHR(st.st_mode) && st.st_rdev == want) {
        int fd = open(f->node, O_RDWR | O_CLOEXEC);
        if (fd >= 0 || errno != ENOENT) return fd;
    }
    char tmp[256];
    pathf(tmp, sizeof tmp, "%s/.yk-node-%d", RUN_DIR, (int)getpid());
    mkdir(RUN_DIR, 0700);
    unlink(tmp);
    if (mknod(tmp, S_IFCHR | 0600, want)) return -1;
    int fd = open(tmp, O_RDWR | O_CLOEXEC);
    int saved = errno;
    unlink(tmp);
    errno = saved;
    return fd;
}

static int yk_open(struct yk *k, struct found *f) {
    memset(k, 0, sizeof *k);
    k->fd = -1;
#ifdef CMYK_SIM
    if (f->kind == 3) {
        const char *sim = f->node;
        struct sockaddr_un a;
        memset(&a, 0, sizeof a);
        a.sun_family = AF_UNIX;
        if (pathf(a.sun_path, sizeof a.sun_path, "%s", sim)) { fail("simulator path too long"); return -1; }
        k->fd = socket(AF_UNIX, SOCK_STREAM | SOCK_CLOEXEC, 0);
        if (k->fd < 0 || connect(k->fd, (struct sockaddr *)&a, sizeof a)) { fail("simulator: %s", strerror(errno)); return -1; }
        k->kind = 3;
        return 0;
    }
#endif
    k->kind = f->kind;
    k->ifc = f->ifc;
    k->fd = open_node(f);
    if (k->fd < 0) {
        fail("cannot open the YubiKey (%s): %s", f->node, strerror(errno));
        return -1;
    }
    if (k->kind == 2) {
        struct usbdevfs_ioctl cmd = { k->ifc, USBDEVFS_DISCONNECT, NULL };
        if (ioctl(k->fd, USBDEVFS_IOCTL, &cmd) == 0) k->detached = 1;
        unsigned int ifc = (unsigned)k->ifc;
        if (ioctl(k->fd, USBDEVFS_CLAIMINTERFACE, &ifc)) {
            fail("cannot use the YubiKey's keyboard interface over usbfs: %s", strerror(errno));
            return -1;
        }
    }
    return 0;
}

static void yk_close(struct yk *k) {
    if (k->fd < 0) return;
    if (k->kind == 2) {
        unsigned int ifc = (unsigned)k->ifc;
        ioctl(k->fd, USBDEVFS_RELEASEINTERFACE, &ifc);
        if (k->detached) {
            struct usbdevfs_ioctl cmd = { k->ifc, USBDEVFS_CONNECT, NULL };
            ioctl(k->fd, USBDEVFS_IOCTL, &cmd);
        }
    }
    close(k->fd);
    k->fd = -1;
}

#ifdef CMYK_SIM
static int sim_io(int fd, void *buf, size_t len, int out) {
    size_t done = 0;
    while (done < len) {
        ssize_t n = out ? write(fd, (char *)buf + done, len - done) : read(fd, (char *)buf + done, len - done);
        if (n <= 0) return -1;
        done += (size_t)n;
    }
    return 0;
}
#endif

static int rpt_get(struct yk *k, unsigned char out[FEATURE_RPT_SIZE]) {
    if (k->kind == 1) {
        unsigned char buf[1 + FEATURE_RPT_SIZE] = { 0 };
        if (ioctl(k->fd, HIDIOCGFEATURE(sizeof buf), buf) < 0) { fail("reading from the YubiKey failed: %s", strerror(errno)); return -1; }
        memcpy(out, buf + 1, FEATURE_RPT_SIZE);
        return 0;
    }
    if (k->kind == 2) {
        struct usbdevfs_ctrltransfer t = { 0xA1, 0x01, 0x0300, (uint16_t)k->ifc, FEATURE_RPT_SIZE, 1000, out };
        if (ioctl(k->fd, USBDEVFS_CONTROL, &t) != FEATURE_RPT_SIZE) { fail("reading from the YubiKey failed: %s", strerror(errno)); return -1; }
        return 0;
    }
#ifdef CMYK_SIM
    char c = 'G';
    if (sim_io(k->fd, &c, 1, 1) || sim_io(k->fd, out, FEATURE_RPT_SIZE, 0)) { fail("simulator gone"); return -1; }
    return 0;
#else
    return -1;
#endif
}

static int rpt_set(struct yk *k, const unsigned char in[FEATURE_RPT_SIZE]) {
    if (k->kind == 1) {
        unsigned char buf[1 + FEATURE_RPT_SIZE] = { 0 };
        memcpy(buf + 1, in, FEATURE_RPT_SIZE);
        int rc = ioctl(k->fd, HIDIOCSFEATURE(sizeof buf), buf);
        wipe(buf, sizeof buf);
        if (rc < 0) { fail("writing to the YubiKey failed: %s", strerror(errno)); return -1; }
        return 0;
    }
    if (k->kind == 2) {
        unsigned char buf[FEATURE_RPT_SIZE];
        memcpy(buf, in, sizeof buf);
        struct usbdevfs_ctrltransfer t = { 0x21, 0x09, 0x0300, (uint16_t)k->ifc, FEATURE_RPT_SIZE, 1000, buf };
        int rc = ioctl(k->fd, USBDEVFS_CONTROL, &t);
        wipe(buf, sizeof buf);
        if (rc != FEATURE_RPT_SIZE) { fail("writing to the YubiKey failed: %s", strerror(errno)); return -1; }
        return 0;
    }
#ifdef CMYK_SIM
    unsigned char msg[1 + FEATURE_RPT_SIZE], ack;
    msg[0] = 'S';
    memcpy(msg + 1, in, FEATURE_RPT_SIZE);
    if (sim_io(k->fd, msg, sizeof msg, 1) || sim_io(k->fd, &ack, 1, 0)) { fail("simulator gone"); return -1; }
    return 0;
#else
    return -1;
#endif
}

/* ---------------------------------------------------------------------------------------------------------- */
/* the OTP frame protocol */

static uint16_t crc16(const unsigned char *d, size_t n) {
    uint16_t crc = 0xFFFF;
    for (size_t i = 0; i < n; i++) {
        crc ^= d[i];
        for (int b = 0; b < 8; b++) {
            int j = crc & 1;
            crc >>= 1;
            if (j) crc ^= 0x8408;
        }
    }
    return crc;
}

static int await_ready_to_write(struct yk *k) {
    unsigned char r[FEATURE_RPT_SIZE];
    for (int i = 0; i < 20; i++) {
        if (rpt_get(k, r)) return -1;
        if (!(r[FEATURE_RPT_DATA_SIZE] & SLOT_WRITE_FLAG)) return 0;
        sleep_ms(50);
    }
    fail("the YubiKey did not get ready to receive");
    return -1;
}

static int reset_state(struct yk *k) {
    unsigned char r[FEATURE_RPT_SIZE] = { 0, 0, 0, 0, 0, 0, 0, 0xFF };
    return rpt_set(k, r);
}

/* sends a command with up to 64 bytes of data; returns the programming sequence number before it, or -1 */
static int send_frame(struct yk *k, unsigned char slot, const unsigned char *data, size_t len) {
    unsigned char frame[FRAME_SIZE], r[FEATURE_RPT_SIZE];
    memset(frame, 0, sizeof frame);
    memcpy(frame, data, len);
    uint16_t crc = crc16(frame, SLOT_DATA_SIZE);
    frame[SLOT_DATA_SIZE] = slot;
    frame[SLOT_DATA_SIZE + 1] = crc & 0xFF;
    frame[SLOT_DATA_SIZE + 2] = crc >> 8;
    if (rpt_get(k, r)) return -1;
    int prog_seq = r[STATUS_OFFSET_PROG_SEQ];
    for (int seq = 0; seq < FRAME_SIZE / FEATURE_RPT_DATA_SIZE; seq++) {
        unsigned char pkt[FEATURE_RPT_SIZE];
        memcpy(pkt, frame + seq * FEATURE_RPT_DATA_SIZE, FEATURE_RPT_DATA_SIZE);
        int any = 0;
        for (int i = 0; i < FEATURE_RPT_DATA_SIZE; i++) any |= pkt[i];
        if (seq != 0 && seq != 9 && !any) continue;     /* all-zero packets are skipped except the first and last */
        pkt[FEATURE_RPT_DATA_SIZE] = (unsigned char)(0x80 | seq);
        if (await_ready_to_write(k) || rpt_set(k, pkt)) { wipe(frame, sizeof frame); wipe(pkt, sizeof pkt); return -1; }
        wipe(pkt, sizeof pkt);
    }
    wipe(frame, sizeof frame);
    return prog_seq;
}

/* reads the answer: data (returns its length, >0) or an updated status (returns 0, status[6] filled); -1 error */
static int read_frame(struct yk *k, int prog_seq, unsigned char *resp, size_t cap, unsigned char status[6]) {
    size_t len = 0;
    int seq = 0, needs_touch = 0, told = 0;
    long end = now_ms() + 30000;
    for (;;) {
        unsigned char r[FEATURE_RPT_SIZE];
        if (rpt_get(k, r)) return -1;
        unsigned char st = r[FEATURE_RPT_DATA_SIZE];
        if (st & RESP_PENDING_FLAG) {
            if (seq == (st & SEQUENCE_MASK)) {
                if (len + FEATURE_RPT_DATA_SIZE > cap) { reset_state(k); fail("the YubiKey's answer is too long"); return -1; }
                memcpy(resp + len, r, FEATURE_RPT_DATA_SIZE);
                len += FEATURE_RPT_DATA_SIZE;
                seq++;
            } else if ((st & SEQUENCE_MASK) == 0) {
                if (reset_state(k)) return -1;
                return (int)len;
            }
        } else if (st == 0) {
            int next = r[STATUS_OFFSET_PROG_SEQ];
            if (len) { fail("incomplete answer from the YubiKey"); return -1; }
            if (next == prog_seq + 1 || (next == 0 && prog_seq > 0 && (r[STATUS_OFFSET_TOUCH_LOW] & CONFIG_SLOTS_PROGRAMMED_MASK) == 0)) {
                memcpy(status, r + 1, 6);
                return 0;
            }
            if (needs_touch) fail("nobody touched the YubiKey in time");
            else fail("the YubiKey did not accept the command");
            return -2;                                    /* rejected: no data */
        } else {
            if (st & RESP_TIMEOUT_WAIT_FLAG) {
                needs_touch = 1;
                if (!told) { fprintf(stderr, "touch the YubiKey\n"); told = 1; }
                sleep_ms(100);
            } else {
                sleep_ms(20);
            }
        }
        if (now_ms() > end) { reset_state(k); fail("the YubiKey did not answer in time"); return -1; }
    }
}

struct ykstatus { int major, minor, build, prog_seq; unsigned touch_level; };

static int read_status(struct yk *k, struct ykstatus *s) {
    unsigned char r[FEATURE_RPT_SIZE];
    if (rpt_get(k, r)) return -1;
    s->major = r[1]; s->minor = r[2]; s->build = r[3]; s->prog_seq = r[4];
    s->touch_level = (unsigned)r[5] | ((unsigned)r[6] << 8);
    if (s->major == 0 && s->minor == 0 && s->build == 0) { fail("the YubiKey did not report its firmware version"); return -1; }
    return 0;
}

static int version_at_least(const struct ykstatus *s, int a, int b, int c) {
    if (s->major != a) return s->major > a;
    if (s->minor != b) return s->minor > b;
    return s->build >= c;
}

/* ---------------------------------------------------------------------------------------------------------- */
/* commands */

static int read_stdin_hex(unsigned char *out, size_t max, size_t *len) {
    char buf[300];
    size_t n = 0;
    ssize_t r;
    while (n < sizeof buf - 1 && (r = read(0, buf + n, sizeof buf - 1 - n)) > 0) n += (size_t)r;
    buf[n] = 0;
    size_t o = 0;
    int hi = -1, bad = 0;
    for (size_t i = 0; i < n; i++) {
        char c = buf[i];
        int v = (c >= '0' && c <= '9') ? c - '0' : (c >= 'a' && c <= 'f') ? c - 'a' + 10 : (c >= 'A' && c <= 'F') ? c - 'A' + 10 : -1;
        if (v < 0) { if (c != ' ' && c != '\n' && c != '\r' && c != '\t') bad = 1; continue; }
        if (hi < 0) { hi = v; continue; }
        if (o >= max) { bad = 1; break; }
        out[o++] = (unsigned char)(hi << 4 | v);
        hi = -1;
    }
    wipe(buf, sizeof buf);
    if (bad || hi >= 0) return -1;
    *len = o;
    return 0;
}

static void print_slot(const char *name, int valid, int touch, int last) {
    printf("\"%s\":{\"configured\":%s,\"touch_triggered\":%s}%s", name, valid ? "true" : "false", touch ? "true" : "false", last ? "" : ",");
}

static int cmd_status(struct yk *k, struct found *f) {
    struct ykstatus s;
    if (read_status(k, &s)) return -1;
    long serial = -1;
    if (version_at_least(&s, 2, 2, 0)) {
        unsigned char resp[64], st[6];
        int pseq = send_frame(k, CMD_DEVICE_SERIAL, NULL, 0);
        if (pseq >= 0) {
            int n = read_frame(k, pseq, resp, sizeof resp, st);
            if (n >= 6 && crc16(resp, 6) == CRC_OK_RESIDUAL)
                serial = ((long)resp[0] << 24) | ((long)resp[1] << 16) | ((long)resp[2] << 8) | resp[3];
        }
        g_err[0] = 0;                                   /* the serial number is optional (it can be hidden) */
    }
    int known = version_at_least(&s, 2, 1, 0), touch_known = version_at_least(&s, 3, 0, 0);
    printf("{\"ok\":true,");
    print_key(f);
    printf(",\"version\":\"%d.%d.%d\",\"serial\":", s.major, s.minor, s.build);
    if (serial >= 0) printf("%ld", serial); else printf("null");
    printf(",\"slots_known\":%s,\"hmac\":%s,", known ? "true" : "false", version_at_least(&s, 2, 2, 0) ? "true" : "false");
    print_slot("slot1", known && (s.touch_level & CFGSTATE_SLOT1_VALID), touch_known && (s.touch_level & CFGSTATE_SLOT1_TOUCH), 0);
    print_slot("slot2", known && (s.touch_level & CFGSTATE_SLOT2_VALID), touch_known && (s.touch_level & CFGSTATE_SLOT2_TOUCH), 1);
    printf("}");
    return 0;
}

static int cmd_program(struct yk *k, int slot, int touch, int overwrite) {
    unsigned char seed[64];
    size_t n = 0;
    if (read_stdin_hex(seed, sizeof seed, &n) || n != 20) { wipe(seed, sizeof seed); fail("the seed must be 20 bytes (40 hex digits)"); return -1; }
    struct ykstatus s;
    if (read_status(k, &s)) { wipe(seed, sizeof seed); return -1; }
    if (!version_at_least(&s, 2, 2, 0)) { wipe(seed, sizeof seed); fail("this YubiKey (firmware %d.%d.%d) has no HMAC-SHA1 challenge-response", s.major, s.minor, s.build); return -1; }
    unsigned valid = slot == 1 ? CFGSTATE_SLOT1_VALID : CFGSTATE_SLOT2_VALID;
    if ((s.touch_level & valid) && !overwrite) { wipe(seed, sizeof seed); fail("slot %d is in use - it is only overwritten when you confirm it", slot); return -1; }

    /* configuration (52 bytes): fixed 16, uid 6, key 16, access code 6, fixed size, ext, tkt, cfg, rfu 2, crc 2;
       an HMAC key of 20 bytes goes into key (16) + uid (first 4) */
    unsigned char payload[58];
    memset(payload, 0, sizeof payload);
    memcpy(payload + 16 + 6, seed, 16);
    memcpy(payload + 16, seed + 16, 4);
    payload[44] = 0;                                     /* fixed size */
    payload[45] = EXTFLAG_SERIAL_API_VISIBLE | EXTFLAG_ALLOW_UPDATE;
    payload[46] = TKTFLAG_CHAL_RESP;
    payload[47] = CFGFLAG_CHAL_HMAC | CFGFLAG_HMAC_LT64 | (touch ? CFGFLAG_CHAL_BTN_TRIG : 0);
    uint16_t crc = (uint16_t)~crc16(payload, 50);
    payload[50] = crc & 0xFF;
    payload[51] = crc >> 8;
    /* followed by the current access code (none: 6 zero bytes) */
    wipe(seed, sizeof seed);

    int pseq = send_frame(k, slot == 1 ? CMD_CONFIG_1 : CMD_CONFIG_2, payload, sizeof payload);
    wipe(payload, sizeof payload);
    if (pseq < 0) return -1;
    unsigned char resp[64], st[6];
    int r = read_frame(k, pseq, resp, sizeof resp, st);
    if (r == -2) fail("the YubiKey refused the new configuration for slot %d - is the slot protected with an access code?", slot);
    if (r != 0) return -1;
    unsigned tl = (unsigned)st[4] | ((unsigned)st[5] << 8);
    if (version_at_least(&s, 2, 1, 0) && !(tl & valid)) { fail("slot %d does not show as configured after writing", slot); return -1; }
    printf("{\"ok\":true,\"slot\":%d,\"touch\":%s}\n", slot, touch ? "true" : "false");
    return 0;
}

static int cmd_chal(struct yk *k, int slot) {
    unsigned char ch[SLOT_DATA_SIZE];
    size_t n = 0;
    /* at most 63 bytes: with variable-length challenges (HMAC_LT64) the key always takes the last byte of a full
       64-byte buffer for padding */
    if (read_stdin_hex(ch, sizeof ch, &n) || n == 0 || n > SLOT_DATA_SIZE - 1) { fail("the challenge must be 1 to 63 bytes in hex"); return -1; }
    struct ykstatus s;
    if (read_status(k, &s)) return -1;
    if (!version_at_least(&s, 2, 2, 0)) { fail("this YubiKey (firmware %d.%d.%d) has no HMAC-SHA1 challenge-response", s.major, s.minor, s.build); return -1; }
    /* pad to 64 bytes with a byte different from the last one (the key drops the padding: HMAC_LT64) */
    unsigned char pad = ch[n - 1] == 0 ? 1 : 0;
    for (size_t i = n; i < SLOT_DATA_SIZE; i++) ch[i] = pad;
    int pseq = send_frame(k, slot == 1 ? CMD_CHAL_HMAC_1 : CMD_CHAL_HMAC_2, ch, SLOT_DATA_SIZE);
    wipe(ch, sizeof ch);
    if (pseq < 0) return -1;
    unsigned char resp[64], st[6];
    int r = read_frame(k, pseq, resp, sizeof resp, st);
    if (r == -2 && !strstr(g_err, "touched"))
        fail("slot %d did not answer - it is empty or not set up for HMAC-SHA1 challenge-response", slot);
    if (r < 0) return -1;
    if (r < 22 || crc16(resp, 22) != CRC_OK_RESIDUAL) { wipe(resp, sizeof resp); fail("the YubiKey's answer is damaged (CRC)"); return -1; }
    printf("{\"ok\":true,\"response\":\"");
    for (int i = 0; i < 20; i++) printf("%02x", resp[i]);
    printf("\"}\n");
    wipe(resp, sizeof resp);
    return 0;
}

static int usage(void) {
    fprintf(stderr, "usage: cm-yk find | list | status [--key ID] | program 1|2 [--touch] [--overwrite] [--key ID] | chal 1|2 [--key ID]   (secrets in hex on stdin)\n");
    return 2;
}

int main(int argc, char **argv) {
    if (argc < 2) return usage();
#ifdef CMYK_SIM
    if (getenv("CMYK_SYS")) g_sys = getenv("CMYK_SYS");
    if (getenv("CMYK_DEV")) g_dev = getenv("CMYK_DEV");
#endif
    const char *cmd = argv[1], *want = NULL;
    int slot = 0, touch = 0, overwrite = 0, first = 2;
    int is_prog = !strcmp(cmd, "program"), is_chal = !strcmp(cmd, "chal");
    if (!is_prog && !is_chal && strcmp(cmd, "find") && strcmp(cmd, "status") && strcmp(cmd, "list")) return usage();
    if (is_prog || is_chal) {
        if (argc < 3 || (strcmp(argv[2], "1") && strcmp(argv[2], "2"))) return usage();
        slot = argv[2][0] - '0';
        first = 3;
    }
    for (int i = first; i < argc; i++) {
        if (!strcmp(argv[i], "--touch") && is_prog) touch = 1;
        else if (!strcmp(argv[i], "--overwrite") && is_prog) overwrite = 1;
        else if (!strcmp(argv[i], "--key") && i + 1 < argc && (is_prog || is_chal || !strcmp(cmd, "status")) && valid_id(argv[i + 1])) want = argv[++i];
        else return usage();
    }

    struct found all[MAX_KEYS], f;
    int other = 0;
    if (!strcmp(cmd, "find")) {                          /* no USB traffic */
        int n = find_keys(all, MAX_KEYS, &other);
        if (!n) { select_key(NULL, &f); return print_error(); }
        printf("{\"ok\":true,\"count\":%d,\"keys\":[", n);
        for (int i = 0; i < n; i++) { printf(i ? ",{" : "{"); print_key(&all[i]); printf("}"); }
        printf("]}\n");
        return 0;
    }
#ifndef CMYK_SIM
    if (geteuid() != 0) { fail("cm-yk must run as root"); return print_error(); }
#endif

    /* one program at a time talks to the keys */
    mkdir(RUN_DIR, 0700);
    int lock = open(RUN_DIR "/yk.lock", O_RDWR | O_CREAT | O_CLOEXEC, 0600);
    if (lock >= 0) flock(lock, LOCK_EX);

    struct yk k;
    int rc = 0;
    memset(&k, 0, sizeof k);
    k.fd = -1;
    if (!strcmp(cmd, "list")) {                          /* every key with its status */
        int n = find_keys(all, MAX_KEYS, &other);
        printf("{\"ok\":true,\"keys\":[");
        for (int i = 0; i < n; i++) {
            if (i) printf(",");
            g_err[0] = 0;
            if (yk_open(&k, &all[i]) || cmd_status(&k, &all[i])) {
                printf("{\"ok\":false,");
                print_key(&all[i]);
                printf(",\"error\":");
                json_str(g_err);
                printf("}");
            }
            yk_close(&k);
        }
        printf("]}\n");
        if (lock >= 0) close(lock);
        return 0;
    }
    if (select_key(want, &f) || yk_open(&k, &f)) {
        rc = -1;
    } else if (!strcmp(cmd, "status")) {
        rc = cmd_status(&k, &f);
        if (!rc) printf("\n");
    } else if (is_prog) {
        rc = cmd_program(&k, slot, touch, overwrite);
    } else {
        rc = cmd_chal(&k, slot);
    }
    yk_close(&k);
    if (lock >= 0) close(lock);
    return rc ? print_error() : 0;
}
