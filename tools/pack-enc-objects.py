#!/usr/bin/env python3
"""Pack the Identify copy (tools/build-enc-objects.py output: t/*.json +
meta.json) into zips that each stay under GitHub's 100 MB file limit.

The first part is always enc-objects.zip and holds meta.json, which lists every
part under "parts"; inc/enc-local.php downloads the first, reads the list, then
fetches the rest into the same folder. (An older site that only knows
enc-objects.zip sees too few tiles and keeps its old copy.)

  python3 tools/pack-enc-objects.py /tmp/out /tmp/pub
"""
import json, os, sys, zipfile

LIMIT = int(os.environ.get("PACK_LIMIT", 85 * 1024 * 1024))

src, dst = sys.argv[1], sys.argv[2]
os.makedirs(dst, exist_ok=True)
files = sorted(os.listdir(os.path.join(src, 't')))
names = lambda i: 'enc-objects.zip' if i == 0 else 'enc-objects-%d.zip' % (i + 1)


def pack(parts_count):
    """write parts; return number of parts used"""
    i, zf, size = 0, None, 0
    def open_part(i):
        return zipfile.ZipFile(os.path.join(dst, names(i)), 'w', zipfile.ZIP_DEFLATED, compresslevel=9)
    zf = open_part(0)
    m = json.load(open(os.path.join(src, 'meta.json')))
    m['parts'] = [names(k) for k in range(parts_count)]
    zf.writestr('meta.json', json.dumps(m, separators=(',', ':')))
    for f in files:
        if size > LIMIT:
            zf.close(); i += 1; zf = open_part(i); size = 0
        zf.write(os.path.join(src, 't', f), 't/' + f)
        size += zf.infolist()[-1].compress_size
    zf.close()
    return i + 1


n = 1
while True:
    for f in os.listdir(dst):
        if f.startswith('enc-objects') and f.endswith('.zip'):
            os.remove(os.path.join(dst, f))
    used = pack(n)
    if used == n:
        break
    n = used
m = json.load(zipfile.ZipFile(os.path.join(dst, 'enc-objects.zip')).open('meta.json'))
m['parts'] = m['parts'][:used]
json.dump(m, open(os.path.join(dst, 'meta.json'), 'w'), separators=(',', ':'))
for k in range(used):
    print(names(k), os.path.getsize(os.path.join(dst, names(k))))
