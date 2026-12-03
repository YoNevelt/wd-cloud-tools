#!/usr/bin/env python3
"""A simulated YubiKey OTP application (the two "slots") for the tests, on a UNIX socket.

The test build of cm-yk (compiled with -DCMYK_SIM) talks to it instead of a USB device:
  'G'            -> 8-byte feature report from the key
  'S' + 8 bytes  -> feature report to the key, answered with one byte

It behaves like a YubiKey 5 as yubikit (yubikit/core/otp.py, yubiotp.py) expects: 7-byte packets with a
sequence number, a 70-byte frame with CRC, "write flag" while busy, response packets with RESP_PENDING,
the programming sequence number for configuration writes, HMAC-SHA1 with variable-length challenges (HMAC_LT64)
and, for configurations with CHAL_BTN_TRIG, a wait for a touch.

Usage: yk_sim.py SOCKET [--touch auto|never] [--serial N] [--log FILE] [--slot1 otp]
  --touch auto   a touch "happens" after a few polls (never: the touch times out)
  --slot1 otp    slot 1 holds a factory Yubico OTP configuration (touch-triggered, no challenge-response)
  --log FILE     every report written to the key, as hex lines "S <hex>" (to compare two clients' traffic)
"""
import hashlib
import hmac
import json
import os
import socket
import sys

def crc16(data):
    crc = 0xFFFF
    for b in data:
        crc ^= b
        for _ in range(8):
            j = crc & 1
            crc >>= 1
            if j:
                crc ^= 0x8408
    return crc & 0xFFFF

TKT_CHAL_RESP = 0x40
CFG_CHAL_HMAC = 0x22
CFG_HMAC_LT64 = 0x04
CFG_BTN_TRIG = 0x08
EXT_SERIAL_API_VISIBLE = 0x04


class Key:
    def __init__(self, touch='auto', serial=12345678, slot1_otp=False):
        self.version = (5, 4, 3)
        self.pgm_seq = 1 if slot1_otp else 0
        self.slots = {1: None, 2: None}
        if slot1_otp:   # Yubico OTP: no challenge-response, touch-triggered
            self.slots[1] = {'tkt': 0, 'cfg': 0, 'ext': EXT_SERIAL_API_VISIBLE, 'key': b'\x11' * 20, 'acc': b'\0' * 6}
        self.serial = serial
        self.touch = touch
        self.frame = bytearray(70)
        self.busy = 0            # polls with the write flag set after a frame
        self.out = []            # response packets still to send
        self.out_seq = 0
        self.pending = None      # (packets) waiting for a touch
        self.wait_polls = 0

    def touch_level(self):
        t = 0
        for n in (1, 2):
            c = self.slots[n]
            if c:
                t |= (0x01 if n == 1 else 0x02)
                if not (c['tkt'] & TKT_CHAL_RESP):
                    t |= (0x04 if n == 1 else 0x08)
        return t

    def status_report(self, flags=0):
        tl = self.touch_level()
        return bytes([0, *self.version, self.pgm_seq, tl & 0xFF, tl >> 8, flags])

    def get(self):
        if self.busy:
            self.busy -= 1
            return self.status_report(0x80)
        if self.pending is not None:
            self.wait_polls += 1
            if self.touch == 'auto' and self.wait_polls >= 5:
                self.out, self.out_seq, self.pending = self.pending, 0, None
            elif self.touch != 'auto' and self.wait_polls >= 40:
                self.pending = None      # timed out: back to a plain status
                return self.status_report(0)
            else:
                return self.status_report(0x20 | (self.wait_polls & 0x1F))
        if self.out:
            if self.out_seq < len(self.out):
                pkt = self.out[self.out_seq]
                r = bytes(pkt) + bytes([0x40 | self.out_seq])
                self.out_seq += 1
                return r
            return bytes(7) + bytes([0x40])          # transmission complete
        return self.status_report(0)

    def set(self, rpt):
        flag = rpt[7]
        if flag == 0xFF:                             # reset after reading a response
            self.out, self.out_seq = [], 0
            return
        if not flag & 0x80:
            return
        seq = flag & 0x1F
        if seq == 0:
            self.frame = bytearray(70)
        self.frame[seq * 7:seq * 7 + 7] = rpt[:7]
        if seq == 9:
            self.busy = 2
            self.process()

    def respond(self, data, touch=False):
        data = data + ((~crc16(data)) & 0xFFFF).to_bytes(2, 'little')
        data = data.ljust((len(data) + 6) // 7 * 7, b'\0')
        pkts = [data[i:i + 7] for i in range(0, len(data), 7)]
        if touch:
            self.pending, self.wait_polls = pkts, 0
        else:
            self.out, self.out_seq = pkts, 0

    def process(self):
        payload, cmd = bytes(self.frame[:64]), self.frame[64]
        if crc16(payload) != (self.frame[65] | self.frame[66] << 8):
            return                                   # bad frame: ignored
        if cmd in (0x01, 0x03):                      # write slot 1 / 2
            n = 1 if cmd == 0x01 else 2
            cfg, acc = payload[:52], payload[52:58]
            old = self.slots[n]
            if old and old['acc'] != acc:
                return                               # wrong access code: no update
            if cfg == bytes(52):
                self.slots[n] = None
            else:
                if crc16(cfg) != 0xF0B8:
                    return
                self.slots[n] = {'key': cfg[22:38] + cfg[16:20], 'acc': cfg[38:44], 'ext': cfg[45], 'tkt': cfg[46], 'cfg': cfg[47]}
            self.pgm_seq = 0 if not any(self.slots.values()) else self.pgm_seq + 1
        elif cmd in (0x30, 0x38):                    # HMAC-SHA1 challenge-response
            c = self.slots[1 if cmd == 0x30 else 2]
            if not c or not (c['tkt'] & TKT_CHAL_RESP) or (c['cfg'] & CFG_CHAL_HMAC) != CFG_CHAL_HMAC:
                return                               # no data
            msg = payload
            if c['cfg'] & CFG_HMAC_LT64:
                msg = msg.rstrip(msg[-1:])
            self.respond(hmac.new(c['key'], msg, hashlib.sha1).digest(), touch=bool(c['cfg'] & CFG_BTN_TRIG))
        elif cmd == 0x10:                            # serial number
            if self.serial is not None:
                self.respond(self.serial.to_bytes(4, 'big'))


def serve(path, key, log):
    if os.path.exists(path):
        os.unlink(path)
    s = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
    s.bind(path)
    os.chmod(path, 0o600)
    s.listen(4)
    while True:
        c, _ = s.accept()
        with c:
            f = c.makefile('rwb', buffering=0)
            while True:
                op = f.read(1)
                if not op:
                    break
                if op == b'G':
                    f.write(key.get())
                elif op == b'S':
                    rpt = f.read(8)
                    if log:
                        with open(log, 'a') as lf:
                            lf.write('S ' + rpt.hex() + '\n')
                    key.set(rpt)
                    f.write(b'k')
                elif op == b'Q':                     # test hook: the key's state as JSON
                    st = {str(n): (None if not v else {'key': v['key'].hex(), 'cfg': v['cfg'], 'tkt': v['tkt'], 'ext': v['ext']})
                          for n, v in key.slots.items()}
                    st['pgm_seq'] = key.pgm_seq
                    b = json.dumps(st).encode()
                    f.write(len(b).to_bytes(4, 'big') + b)


if __name__ == '__main__':
    a = sys.argv[1:]
    opt = lambda k, d: a[a.index(k) + 1] if k in a else d
    serve(a[0], Key(touch=opt('--touch', 'auto'), serial=int(opt('--serial', '12345678')),
                    slot1_otp=opt('--slot1', '') == 'otp'), opt('--log', ''))
