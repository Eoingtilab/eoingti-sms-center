#!/usr/bin/env python3
"""Build the installation ZIP from the committed plugin subtree (or --working for QA)."""
from pathlib import Path, PurePosixPath
import argparse, hashlib, json, re, subprocess, zipfile
root=Path(__file__).resolve().parent.parent
slug='eoingti-sms-center'
def git(*args):return subprocess.check_output(['git','-C',str(root),*args])
def sha(b):return hashlib.sha256(b).hexdigest()
def build(ref='HEAD', working=False):
    prefix=slug+'/'
    names=git('ls-files','-z','--',slug).decode('utf-8').split('\0') if working else git('ls-tree','-r','--name-only','-z',ref,'--',slug).decode('utf-8').split('\0')
    names=sorted(x for x in names if x)
    assert names and all(n.startswith(prefix) and '..' not in PurePosixPath(n).parts for n in names)
    allowed={'.php','.css','.js','.txt','.json'}
    data={}
    for n in names:
        assert PurePosixPath(n).suffix in allowed and not any(part.startswith('.') for part in PurePosixPath(n).parts)
        assert not (root/n).is_symlink()
        b=(root/n).read_bytes() if working else git('show',f'{ref}:{n}')
        # Git text normalization: packaging must use LF for byte-identical canonical sources.
        data[n]=b.replace(b'\r\n',b'\n')
    main=data[prefix+slug+'.php'].decode()
    v=re.search(r'^\s*\*\s*Version:\s*(\S+)',main,re.M).group(1)
    assert f"const VERSION = '{v}';" in main
    assert f'Stable tag: {v}' in data[prefix+'readme.txt'].decode()
    kit=json.loads(data[prefix+'design-kit.json'])
    for name,digest in kit['files'].items():
        assert sha(data[prefix+name])==digest, f'design kit mismatch {name}'
    out=root/'artifacts'/f'{slug}-{v}.zip'
    out.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(out,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
        for name,b in data.items():
            info=zipfile.ZipInfo(name,(2026,12,13,0,0,0))
            info.compress_type=zipfile.ZIP_DEFLATED
            info.external_attr=0o100644<<16
            z.writestr(info,b,compresslevel=9)
    with zipfile.ZipFile(out) as z:
        assert z.testzip() is None and sorted(z.namelist())==names
        assert all(z.read(n)==data[n] for n in names)
    digest=sha(out.read_bytes())
    (out.parent/(out.name+'.sha256')).write_text(digest+'  '+out.name+'\n',encoding='ascii')
    print(json.dumps({'package':out.name,'bytes':out.stat().st_size,'sha256':digest,'files':len(names),'version':v},ensure_ascii=False))
    return out
if __name__=='__main__':
    ap=argparse.ArgumentParser();ap.add_argument('--ref',default='HEAD');ap.add_argument('--working',action='store_true')
    a=ap.parse_args();build(a.ref,a.working)
