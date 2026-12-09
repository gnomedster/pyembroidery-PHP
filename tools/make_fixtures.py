"""Build minimal synthetic binary fixtures for read-only formats.

Each fixture is constructed by inverting the upstream reader logic
(documented per format in oracle notes). Read with both the Python
upstream reader and the PHP port; canonical pattern dumps must match.

Usage: python3 tools/make_fixtures.py <upstream> <outdir>
"""
import random
import struct
import sys
import zlib
from pathlib import Path

upstream = Path(sys.argv[1])
outdir = Path(sys.argv[2])
outdir.mkdir(parents=True, exist_ok=True)
sys.path.insert(0, str(upstream))

from pyembroidery.DstWriter import encode_record
from pyembroidery.EmbCompress import compress as hus_compress, expand as hus_expand
from pyembroidery.EmbConstant import STITCH, JUMP, COLOR_CHANGE, END


def put(buf, offset, data):
    if len(buf) < offset:
        buf.extend(b"\x00" * (offset - len(buf)))
    end = offset + len(data)
    if len(buf) < end:
        buf.extend(b"\x00" * (end - len(buf)))
    buf[offset:end] = data


def u16le(v):
    return struct.pack("<H", v & 0xFFFF)


def u16be(v):
    return struct.pack(">H", v & 0xFFFF)


def u32le(v):
    return struct.pack("<I", v & 0xFFFFFFFF)


def u32be(v):
    return struct.pack(">I", v & 0xFFFFFFFF)


def i16be_signed(v):
    return struct.pack(">h", v)


def s24le(v):
    return struct.pack("<i", v)[:3]


def s24be(v):
    return struct.pack(">i", v)[1:4]


def dst_header(name=b"Test"):
    h = b"LA:" + name.ljust(16, b" ") + b"\rST:    3\rCO:  1\r"
    return h.ljust(512, b" ")


fixtures = {}

# .10o (A10oReader): [ctrl, ybyte, xbyte]; ctrl 0x40 flips y, 0x20 flips x
fixtures["a10o.10o"] = bytes([
    0x00, 20, 10,    # stitch(10,-20)
    0x20, 0, 5,      # stitch(-5,0)
    0x10, 0, 7,      # move(7,0)
    0x85, 0, 0,      # color_change
    0x81, 0, 0,      # trim
    0x82, 0, 0,      # stop
    0x87, 0, 0,      # end break
])

# .100 (A100Reader): [b0,b1,x,y]
fixtures["a100.100"] = bytes([
    0x61, 0, 10, 20,    # stitch(10,-20)
    0x61, 0, 200, 0,    # stitch(-72,0)
    0x01, 0, 3, 4,      # move(3,-4)
    0x02, 0, 0, 0,      # color_change
])

# .bro: header 0x100, then 2-byte stitches / 0x80 controls
bro = bytearray(0x100)
bro += bytes([10, 236])                    # stitch(10, 20) (y=-signed8(236)=20)
bro += bytes([0x80, 0xE3]) + u16le(100) + u16le(50)   # needle 3, move(100,-50)
bro += bytes([0x80, 0x02])                 # break
fixtures["bro.bro"] = bytes(bro)

# .dsb: 512 header + b-encoding [ctrl, ybyte, xbyte]
fixtures["dsb.dsb"] = dst_header() + bytes([
    0x00, 20, 10,   # stitch(10,-20)
    0xE7, 0, 0,     # trim
    0xE9, 0, 0,     # needle_change(1)
    0x00, 0, 5,     # stitch(5,0)
    0xF8, 0, 0,     # break
])

# .dsz: 512 header + z-encoding [ybyte, xbyte, ctrl]
fixtures["dsz.dsz"] = dst_header() + bytes([
    20, 10, 0x00,   # stitch(10,-20)
    0, 0, 0x9B,     # trim
    0, 0, 0x83,     # needle_change(0)
    0, 5, 0x01,     # move(5,0)
    0, 0, 0xFF,     # uncaught break
])

# .emd: seek 0x30, 2-byte records
emd = bytearray(0x30)
emd += bytes([10, 246])          # stitch(10,-10) y=-signed8(246)=10? signed8(246)=-10 -> y=10
emd += bytes([0x80, 0x80, 5, 0]) # move(5,0)
emd += bytes([0x80, 0x2A])       # color_change
emd += bytes([0x80, 0xAD])       # trim
emd += bytes([0x80, 0xFD])       # end
fixtures["emd.emd"] = bytes(emd)

# .exy: seek 0x100 then DST stitches
exy = bytearray(0x100)
exy += encode_record(10, 20, STITCH)
exy += encode_record(5, 0, JUMP)
exy += encode_record(0, 0, COLOR_CHANGE)
exy += encode_record(10, 10, STITCH)
exy += encode_record(0, 0, END)
fixtures["exy.exy"] = bytes(exy)

# .fxy: seek 0x100 then z-encoding
fxy = bytearray(0x100)
fxy += bytes([20, 10, 0x00, 0, 0, 0xFF])
fixtures["fxy.fxy"] = bytes(fxy)

# .gt: seek 0x200 then z-encoding
gt = bytearray(0x200)
gt += bytes([20, 10, 0x00, 0, 0, 0xFF])
fixtures["gt.gt"] = bytes(gt)

# .tap: DST stitches at offset 0
fixtures["tap.tap"] = (
    encode_record(10, 20, STITCH)
    + encode_record(0, 0, COLOR_CHANGE)
    + encode_record(5, 5, STITCH)
    + encode_record(0, 0, END)
)

# .dat (Barudan): [ctrl|0x80, ybyte, xbyte]
fixtures["dat_barudan.dat"] = bytes([
    0x80, 20, 10,   # stitch(10,-20)
    0x81, 0, 5,     # jump(5,0)  (ctrl&0x1F==1)
    0x86, 0, 0,     # trim (command 6)
    0xF8, 0, 0,     # command 0x18 break
])

# .dat (Sunstar): first byte bit7 clear -> sunstar path at 0x100; records [x,y,ctrl]
sun = bytearray(0x100)
sun[0] = 0x00
sun += bytes([10, 20, 0x07])   # stitch(10,-20): x=10, y: byte20 -> y=-20 after flips
sun += bytes([5, 0, 0x04])     # move(5,0)
sun += bytes([0, 0, 0x87])     # color_change
sun += bytes([0, 0, 0x80])     # trim
sun += bytes([0, 0, 0x00])     # break
fixtures["dat_sunstar.dat"] = bytes(sun)

# .hus: header + EmbCompress streams
commands = bytes([0x80, 0x80, 0x84, 0x88, 0x90])
xs = bytes([10, 0, 5, 0, 0])
ys = bytes([20, 0, 0, 0, 0])
for raw in (commands, xs, ys):
    assert hus_expand(hus_compress(bytearray(raw)), len(raw)) == list(raw), "hus compress roundtrip"
hus = bytearray()
hus += u32le(0xABCD1234) + u32le(5) + u32le(2)
hus += struct.pack("<hhhh", 100, 50, -100, -50)
hus += u32le(0x100)             # command offset (filled below)
hus += u32le(0) + u32le(0)      # x/y offsets patched below
hus += b"HUSVMS\0\0"
hus += u16le(0)
hus += u16le(3) + u16le(1)      # 2 thread indexes (Hus chart: Red, Blue)
cmd_off = 0x100
cmd_comp = hus_compress(bytearray(commands))
x_comp = hus_compress(bytearray(xs))
y_comp = hus_compress(bytearray(ys))
x_off = cmd_off + len(cmd_comp)
y_off = x_off + len(x_comp)
put(hus, 24, u32le(cmd_off))
put(hus, 28, u32le(x_off))
put(hus, 32, u32le(y_off))
put(hus, cmd_off, bytes(cmd_comp))
put(hus, x_off, bytes(x_comp))
put(hus, y_off, bytes(y_comp))
fixtures["hus.hus"] = bytes(hus)

# .inb: seek 0x2000; records [x, ybyte, ctrl]
inb = bytearray(0x2000)
inb += bytes([10, 20, 0x00])  # stitch(10,-20)
inb += bytes([5, 0, 0x02])    # move(5,0)
inb += bytes([0, 0, 0x01])    # color_change(0,0)
inb += bytes([0, 0, 0x04])    # break
fixtures["inb.inb"] = bytes(inb)

# .ksm: seek 0x200; records [ybyte, xbyte, ctrl]
ksm = bytearray(0x200)
ksm += bytes([20, 10, 0x00])  # stitch(10,-20)
ksm += bytes([0, 0, 0x07])    # trim (stitched_yet)
ksm += bytes([0, 5, 0x00])    # trimmed -> move(5,0)
ksm += bytes([0, 0, 0x17])    # start sewing again
ksm += bytes([0, 5, 0x00])    # stitch(5,0)
ksm += bytes([0, 0, 0x08])    # end break
fixtures["ksm.ksm"] = bytes(ksm)

# .max: seek 0xD5; count u32le; records x24le,c0,y24le,c1
maxf = bytearray(0xD5)
maxf += u32le(2)
maxf += s24le(100) + b"\x00" + s24le(-50) + b"\x00"
maxf += s24le(-25) + b"\x00" + s24le(25) + b"\x00"
fixtures["max.max"] = bytes(maxf)

# .mit: 2-byte records, ctrl field split across bytes
mit = bytearray()
# stitch ctrl=0b0111: b0 = x(10) | 0x20, b1 = ylow5(10) | 0x60 -> stitch(20,-20)
mit += bytes([10 | 0x20, 10 | 0x60])
# move ctrl=0b1100: b0 = x(5) | 0x60, b1 = ylow5(0) -> move(10,0)
mit += bytes([5 | 0x60, 0])
# stitch again so previous=7, then ctrl=0b1000 color trigger: b0=0x40, b1=0
mit += bytes([10 | 0x20, 10 | 0x60])
mit += bytes([0x40, 0])
fixtures["mit.mit"] = bytes(mit)

# .new: skip 2, records [x, ybyte, ctrl]
new = bytearray()
new += u16le(3)
new += bytes([10, 20, 0x00])  # stitch(10,-20)
new += bytes([0, 0, 0x02])    # color_change
new += bytes([5, 0, 0x01])    # move(5,0)
new += bytes([0, 0, 0x11])    # break
fixtures["new.new"] = bytes(new)

# .phb: crafted offsets (see notes in make script history)
phb = bytearray(0x200)
put(phb, 0x52, u32le(16))        # v2 read at 0x52 -> file_offset 0x52+16+2=0x64
put(phb, 0x54, u32le(0))         # v1 at 0x54 = 0 (overlaps v2 high bytes - same zeros)
put(phb, 0x64, u32le(0))         # v3 at 0x64 = 0
phb[0x71] = 1                    # color_count lo
phb[0x72] = 0                    # color_count hi AND color_count2 at 0x72 = 0
phb[0x73] = 5                    # thread index (Pec chart)
# stitches at 0x73 + (0 + 0x15) = 0x88
put(phb, 0x88, bytes([10, 20]))  # pec stitch(10,20)
put(phb, 0x8A, bytes([0xFE, 0xB0, 0x02]))
put(phb, 0x8D, bytes([0xFF, 0x00]))
fixtures["phb.phb"] = bytes(phb)

# .phc
phc = bytearray(0x300)
phc[0x2B] = 0                    # pec_add
put(phc, 0x30, u16le(0xF0))      # pec_offset
phc[0x4A] = 2                    # icon height
phc[0x4C] = 6                    # stride
put(phc, 0x4D, u16le(1))         # color count
phc[0x4F] = 7                    # thread index
# graphics 1 x (6*2)=12 bytes at 0x50 (zeros)
put(phc, 0xF0, u16le(0) + u32le(0))
# color_count2 at 0xFC = 0 (zeros); stitches at 0xFC+1+0x1D = 0x11A
put(phc, 0x11A, bytes([10, 20]))
put(phc, 0x11C, bytes([0xFE, 0xB0, 0x02]))
put(phc, 0x11F, bytes([0xFF, 0x00]))
fixtures["phc.phc"] = bytes(phc)

# .sew: colors u16le each, pad to 0x1D78, 2-byte records
sew = bytearray()
sew += u16le(2) + u16le(2) + u16le(1)  # colors=2, indexes White(2), Black(1) in Sew chart
sew = sew.ljust(0x1D78, b"\x00")
sew += bytes([10, 246])            # stitch(10,10) y=-signed8(246)=10
sew += bytes([0x80, 0x02, 5, 0])   # move(5,0)
sew += bytes([0x80, 0x01, 0, 0])   # control&1 color_change (coords ignored)
sew += bytes([0, 10])              # stitch(0,-10)
fixtures["sew.sew"] = bytes(sew)

# .shv: crafted as per reader offsets
shv = bytearray(0x200)
shv[0x56] = 3
put(shv, 0x57, b"ABC")
shv[0x5A] = 10
shv[0x5B] = 10
# after h(0x5C) skip 4+ceil(10/2)*10=54 -> 0x92 color_count
shv[0x92] = 1
# seek +18 -> 0xA5; stitch_count u32be=2; color_code=1 (Shv chart)
put(shv, 0xA5, u32be(2))
shv[0xA9] = 1
# +9 seek -> 0xB2, then -2 -> stitches at 0xB0
put(shv, 0xB0, bytes([10, 20]))       # stitch rel (10,20)
put(shv, 0xB2, bytes([0x80, 2]))      # in_jump=False continue
put(shv, 0xB4, bytes([5, 5]))         # stitches_since_stop>=2 -> color_change, then stitch(5,5)
fixtures["shv.shv"] = bytes(shv)

# PC family: version, hoop, colors u16le, [color24be, skip1]*, stitch_count u16le, records c0,x24le,c1,y24le,ctrl
def pc_fixture():
    b = bytearray()
    b += bytes([0, 0]) + u16le(1)
    b += bytes([0xFF, 0x00, 0x00, 0x00])  # red thread + skip byte
    b += u16le(3)
    b += b"\x00" + s24le(60) + b"\x00" + s24le(30) + b"\x00"   # stitch_abs(100,-50) scaled 5/3: x=60*5/3=100, y=-30*5/3=-50
    b += b"\x00" + s24le(0) + b"\x00" + s24le(0) + b"\x01"     # color_change
    b += b"\x00" + s24le(30) + b"\x00" + s24le(0) + b"\x04"    # move_abs(50,0)
    return bytes(b)

fixtures["pcd.pcd"] = pc_fixture()
fixtures["pcq.pcq"] = pc_fixture()
fixtures["pcs.pcs"] = pc_fixture()

# .pcm: seek2, colors u16be, indexes u16be, count u16be, records x24be,c0,y24be,c1,ctrl
pcm = bytearray(2)
pcm += u16be(2) + u16be(8) + u16be(0)   # PCM colors 9 (red), 1 (black)
pcm += u16be(2)
pcm += s24be(60) + b"\x00" + s24be(30) + b"\x00\x00"
pcm += s24be(0) + b"\x00" + s24be(0) + b"\x00\x01"
fixtures["pcm.pcm"] = bytes(pcm)

# .jpx
jpx = bytearray()
jpx += u32le(0x100)
jpx = jpx.ljust(0x20, b"\x00")
jpx += u32le(1)                # colors at 0x20
jpx = jpx.ljust(0x2C, b"\x00")
jpx += u32le(42)               # color index (random thread in both impls)
jpx = jpx.ljust(0x100, b"\x00")
jpx += bytes([10, 246])        # stitch(10,10)
jpx += bytes([0x80, 0x02, 5, 0])  # move(5,0)
jpx += bytes([0x80, 0x10])     # break (then 2 more bytes read... reader reads 2 more first)
fixtures["jpx.jpx"] = bytes(jpx)

# .stc: seek cur 0x28; records [x,y,ctrl]
stc = bytearray(0x28)
stc += bytes([10, 246, 0x01])  # stitch(10,10)
stc += bytes([5, 0, 0x00])     # move(5,0)
stc += bytes([0, 0, 0x05])     # needle_change(3)
stc += bytes([0, 0, 25])       # break
fixtures["stc.stc"] = bytes(stc)

# .stx: seek cur 0x0C; 3x u32le; seek stitch_start; exp stitches
stx = bytearray(0x0C)
stx += u32le(0) + u32le(0) + u32le(0x40)
stx = stx.ljust(0x40, b"\x00")
stx += bytes([10, 246])        # stitch(10,10)
stx += bytes([0x80, 0x04, 5, 0])  # jump move(5,0)
fixtures["stx.stx"] = bytes(stx)

# .spx: seek cur 0x11E; records: 2 dummy, dy16be, dx16be, c8, 2 dummy
spx = bytearray(0x11E)
spx += b"\x00\x00" + i16be_signed(-10) + i16be_signed(20) + b"\x00" + b"\x00\x00"  # stitch(20,10)
spx += b"\x00\x00" + i16be_signed(0) + i16be_signed(5) + b"\x00" + b"\x00\x00"     # stitch(5,0)
fixtures["spx.spx"] = bytes(spx)

# .zhs
def zhs_encode(xbyte, ybyte):
    b1 = (xbyte & 0b00000001) | (xbyte & 0b00000100) | (xbyte & 0b00010000) | (xbyte & 0b01000000)
    b1 |= (ybyte & 0b00000010) | (ybyte & 0b00001000) | (ybyte & 0b00100000) | (ybyte & 0b10000000)
    b2 = (xbyte & 0b00000010) | (xbyte & 0b00001000) | (xbyte & 0b00100000) | (xbyte & 0b10000000)
    b2 |= (ybyte & 0b00000001) | (ybyte & 0b00000100) | (ybyte & 0b00010000) | (ybyte & 0b01000000)
    return b1, b2

zhs = bytearray(0x100)
put(zhs, 0x0F, u32le(0x200) + u32le(0x100))
put(zhs, 0x100, bytes([1]) + bytes([0x12, 0x34, 0x56]))
thread_str = b"XX&$CHART&#Red Thread&#CAT99ZZ"
put(zhs, 0x104, u16le(len(thread_str)) + thread_str)
b1, b2 = zhs_encode(10, 20)
zhs = zhs.ljust(0x200, b"\x00")
zhs += bytes([0x02, b1, b2])   # stitch(10,-20)
zhs += bytes([0x04, 0, 0])     # color_change (resets accumulators)
b1, b2 = zhs_encode(5, 0)
zhs += bytes([0x01, b1, b2])   # move(5,0)
zhs += bytes([0x80, 0, 0])     # break
fixtures["zhs.zhs"] = bytes(zhs)

# .zxy: seek abs1, distance u16be, seek cur distance -> stitches at 0x40
zxy = bytearray(0x40)
zxy[0] = 0
put(zxy, 1, u16be(0x3D))
zxy += bytes([0x00, 10, 20])   # stitch(10,-20)
zxy += bytes([0x02, 5, 0])     # move(5,0)
zxy += bytes([0x20, 5, 3])     # needle_change(3)
zxy += bytes([0x20, 0xFF, 0])  # end break
fixtures["zxy.zxy"] = bytes(zxy)

# --- ART fixtures: minimal CFB containers built from scratch ----------
def _cfb_entry(name, typ, start, size, child=0xFFFFFFFF):
    entry = bytearray(128)
    nb = name.encode("utf-16le") + b"\x00\x00"
    entry[0:len(nb)] = nb
    struct.pack_into("<H", entry, 64, len(nb))
    entry[66] = typ
    entry[67] = 1
    struct.pack_into("<I", entry, 68, 0xFFFFFFFF)
    struct.pack_into("<I", entry, 72, 0xFFFFFFFF)
    struct.pack_into("<I", entry, 76, child)
    struct.pack_into("<I", entry, 116, start & 0xFFFFFFFF)
    struct.pack_into("<Q", entry, 120, size)
    return bytes(entry)


def _cfb_header(first_dir, first_minifat, num_minifat):
    h = bytearray(512)
    h[0:8] = bytes.fromhex("d0cf11e0a1b11ae1")
    struct.pack_into("<H", h, 24, 0x3E)
    struct.pack_into("<H", h, 26, 3)
    struct.pack_into("<H", h, 28, 0xFFFE)
    struct.pack_into("<H", h, 30, 9)
    struct.pack_into("<H", h, 32, 6)
    struct.pack_into("<I", h, 44, 1)
    struct.pack_into("<I", h, 48, first_dir)
    struct.pack_into("<I", h, 56, 4096)
    struct.pack_into("<I", h, 60, first_minifat)
    struct.pack_into("<I", h, 64, num_minifat)
    struct.pack_into("<I", h, 68, 0xFFFFFFFE)
    struct.pack_into("<I", h, 72, 0)
    for i in range(109):
        struct.pack_into("<I", h, 76 + i * 4, 0xFFFFFFFF)
    struct.pack_into("<I", h, 76, 0)  # DIFAT[0] = FAT sector 0
    return bytes(h)


def build_art_cfb(contents_encoded, mini):
    END = 0xFFFFFFFE
    FREE = 0xFFFFFFFF
    if mini:
        chunks = []
        for i in range(0, len(contents_encoded), 64):
            chunk = contents_encoded[i:i + 64]
            chunks.append(chunk.ljust(64, b"\x00"))
        container = b"".join(chunks)
        cont_sectors = max(1, (len(container) + 511) // 512)
        container = container.ljust(cont_sectors * 512, b"\x00")
        fat = [FREE] * 128
        fat[0] = 0xFFFFFFFD
        fat[1] = END
        fat[2] = END
        for i in range(cont_sectors):
            fat[3 + i] = (4 + i) if i < cont_sectors - 1 else END
        minifat = [0xFFFF] * 256
        for i in range(len(chunks)):
            minifat[i] = (i + 1) if i < len(chunks) - 1 else 0xFFFE
        dir_bytes = (
            _cfb_entry("Root Entry", 5, 3, len(container), child=1)
            + _cfb_entry("Contents", 2, 0, len(contents_encoded))
        ).ljust(512, b"\x00")
        header = _cfb_header(1, 2, 1)
        sectors = [
            struct.pack("<128I", *fat),
            dir_bytes,
            struct.pack("<256H", *minifat),
            container,
        ]
        return header + b"".join(sectors)
    chunks = [contents_encoded[i:i + 512] for i in range(0, len(contents_encoded), 512)]
    fat = [FREE] * 128
    fat[0] = 0xFFFFFFFD
    fat[1] = END
    for i in range(len(chunks)):
        fat[2 + i] = (3 + i) if i < len(chunks) - 1 else END
    dir_bytes = (
        _cfb_entry("Root Entry", 5, END, 0, child=1)
        + _cfb_entry("Contents", 2, 2, len(contents_encoded))
    ).ljust(512, b"\x00")
    header = _cfb_header(1, END, 0)
    sectors = [struct.pack("<128I", *fat), dir_bytes] + [c.ljust(512, b"\x00") for c in chunks]
    return header + b"".join(sectors)


def swizzle_encrypt(data):
    out = bytearray()
    for b in data:
        ror = ((b >> 1) | ((b & 1) << 7)) & 0xFF
        out.append(ror ^ 0xD2)
    return bytes(out)


def art_records():
    return (
        encode_record(10, 20, STITCH)
        + encode_record(0, 10, STITCH)
        + encode_record(0, 0, COLOR_CHANGE)
        + encode_record(-5, 0, STITCH)
        + encode_record(10, 0, JUMP)
        + encode_record(0, 0, END)
    )


art_prefix = b"Bernina design\x00Wilcom Contents\x00"
inflated_mini = art_prefix + art_records()
encoded_mini = swizzle_encrypt(u32le(len(inflated_mini)) + zlib.compress(inflated_mini))
assert len(encoded_mini) < 4096
fixtures["art_mini.art"] = build_art_cfb(encoded_mini, mini=True)

inflated_regular = art_prefix + art_records() + random.Random(42).randbytes(6000)
encoded_regular = swizzle_encrypt(u32le(len(inflated_regular)) + zlib.compress(inflated_regular))
assert len(encoded_regular) >= 4096, len(encoded_regular)
fixtures["art_regular.art"] = build_art_cfb(encoded_regular, mini=False)


for name, data in fixtures.items():
    (outdir / name).write_bytes(data)
print(f"wrote {len(fixtures)} fixtures to {outdir}")
