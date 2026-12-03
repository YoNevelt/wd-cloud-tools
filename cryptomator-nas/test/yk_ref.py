#!/usr/bin/env python3
"""Reference client for the tests: the OTP frame protocol and the HMAC-SHA1 slot configuration written the way
yubikit does it (yubikit/core/otp.py: OtpProtocol, yubikit/yubiotp.py: HmacSha1SlotConfiguration,
calculate_hmac_sha1). test_yk.sh runs it and cm-yk against yk_sim.py and compares what both send to the key.

Usage: yk_ref.py SOCKET program SLOT SEEDHEX [--touch]  |  yk_ref.py SOCKET chal SLOT CHALLENGEHEX
"""
import socket
import struct
import sys
import time


def calculate_crc(data):
    crc = 0xFFFF
    for b in data:
        crc ^= b
        for _ in range(8):
            j = crc & 1
            crc >>= 1
            if j == 1:
                crc ^= 0x8408
    return crc & 0xFFFF


class Conn:
    def __init__(self, path):
        self.s = socket.socket(socket.AF_UNIX, socket.SOCK_STREAM)
        self.s.connect(path)
        self.f = self.s.makefile('rwb', buffering=0)

    def receive(self):
        self.f.write(b'G')
        return self.f.read(8)

    def send(self, data):
        self.f.write(b'S' + data)
        self.f.read(1)


class OtpProtocol:   # as yubikit.core.otp.OtpProtocol
    def __init__(self, conn):
        self.connection = conn

    def send_and_receive(self, slot, data=None):
        payload = (data or b'').ljust(64, b'\0')
        frame = payload + struct.pack('<BH', slot, calculate_crc(payload)) + b'\0\0\0'
        return self._read_frame(self._send_frame(frame))

    def _await_ready_to_write(self):
        for _ in range(20):
            if (self.connection.receive()[7] & 0x80) == 0:
                return
            time.sleep(0.05)
        raise Exception('Timeout waiting for YubiKey to become ready to receive')

    def _send_frame(self, buf):
        prog_seq = self.connection.receive()[4]
        seq = 0
        while buf:
            report, buf = buf[:7], buf[7:]
            if seq in (0, 9) or any(report):
                report += struct.pack('>B', 0x80 | seq)
                self._await_ready_to_write()
                self.connection.send(report)
            seq += 1
        return prog_seq

    def _read_frame(self, prog_seq):
        response = b''
        seq = 0
        needs_touch = False
        while True:
            report = self.connection.receive()
            status_byte = report[7]
            if status_byte & 0x40:
                if seq == status_byte & 0x1F:
                    response += report[:7]
                    seq += 1
                elif 0 == status_byte & 0x1F:
                    self.connection.send(b'\xff'.rjust(8, b'\0'))
                    return response
            elif status_byte == 0:
                next_seq = report[4]
                if response:
                    raise Exception('Incomplete transfer')
                elif next_seq == prog_seq + 1 or (next_seq == 0 and prog_seq > 0 and report[5] & 3 == 0):
                    return report[1:-1]
                elif needs_touch:
                    raise Exception('Timed out waiting for touch')
                else:
                    raise Exception('No data')
            else:
                if status_byte & 0x20:
                    needs_touch = True
                    time.sleep(0.1)
                else:
                    time.sleep(0.02)


def build_config(fixed, uid, key, ext, tkt, cfg, acc_code=None):   # as yubiotp._build_config
    buf = fixed.ljust(16, b'\0') + uid + key + (acc_code or b'\0' * 6) + struct.pack('>BBBB', len(fixed), ext, tkt, cfg) + b'\0\0'
    return buf + struct.pack('<H', 0xFFFF & ~calculate_crc(buf))


if __name__ == '__main__':
    path, cmd, slot, arg = sys.argv[1], sys.argv[2], int(sys.argv[3]), bytes.fromhex(sys.argv[4])
    p = OtpProtocol(Conn(path))
    if cmd == 'program':
        key = arg
        cfg = 0x22 | 0x04 | (0x08 if '--touch' in sys.argv else 0)          # CHAL_HMAC | HMAC_LT64 [| CHAL_BTN_TRIG]
        conf = build_config(b'', key[16:].ljust(6, b'\0'), key[:16], 0x04 | 0x20, 0x40, cfg)   # ext SERIAL_API_VISIBLE|ALLOW_UPDATE, tkt CHAL_RESP
        p.send_and_receive(1 if slot == 1 else 3, conf + b'\0' * 6)
        print('programmed')
    else:
        challenge = arg.ljust(64, b'\1' if arg.endswith(b'\0') else b'\0')
        r = p.send_and_receive(0x30 if slot == 1 else 0x38, challenge)
        assert calculate_crc(r[:22]) == 0xF0B8, 'CRC'
        print(r[:20].hex())
