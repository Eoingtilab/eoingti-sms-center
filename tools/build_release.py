#!/usr/bin/env python3
"""Build an immutable release ZIP, or a separate content-addressed QA candidate."""
from pathlib import Path, PurePosixPath
import argparse, hashlib, io, json, os, re, subprocess, tempfile, zipfile
root=Path(__file__).resolve().parent.parent
slug='eoingti-sms-center'
def git(*args):return subprocess.check_output(['git','-C',str(root),*args])
def sha(b):return hashlib.sha256(b).hexdigest()

def matches_existing(path, content, checksum=False):
    if path.is_symlink():
        raise FileExistsError(f'Refusing a symbolic-link artifact: {path.name}')
    if not path.exists():return False
    saved=path.read_bytes()
    # Preserve older Windows CRLF checksum files without rewriting them.
    if saved==content or (checksum and saved.replace(b'\r\n',b'\n')==content):
        return True
    raise FileExistsError(
        f'Artifact conflict: {path.name} already has different content. '
        'Existing files were preserved. Increase the plugin version before a release build; '
        'use --working for an isolated QA candidate.'
    )

def create_complete_file(path, content, checksum=False):
    """Publish a completed file without replacing a file created by another process."""
    fd, temporary=tempfile.mkstemp(prefix='.'+path.name+'.',suffix='.tmp',dir=path.parent)
    try:
        with os.fdopen(fd,'wb') as output:
            output.write(content)
            output.flush()
            os.fsync(output.fileno())
        try:
            # A hard link publishes the complete file atomically and fails if the name exists.
            os.link(temporary,path)
            return True
        except FileExistsError:
            matches_existing(path,content,checksum)
            return False
    finally:
        Path(temporary).unlink(missing_ok=True)

def publish_artifact(out, payload):
    checksum=out.with_name(out.name+'.sha256')
    checksum_data=(sha(payload)+'  '+out.name+'\n').encode('ascii')
    zip_exists=matches_existing(out,payload)
    sum_exists=matches_existing(checksum,checksum_data,True)
    if zip_exists and sum_exists:return 'UNCHANGED'
    out.parent.mkdir(parents=True,exist_ok=True)
    created_zip=False if zip_exists else create_complete_file(out,payload)
    created_sum=False if sum_exists else create_complete_file(checksum,checksum_data,True)
    return 'CREATED' if created_zip else ('CHECKSUM_CREATED' if created_sum else 'UNCHANGED')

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
    assert re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9._-]*',v), 'Invalid package version'
    assert f"const VERSION = '{v}';" in main
    assert f'Stable tag: {v}' in data[prefix+'readme.txt'].decode()
    kit=json.loads(data[prefix+'design-kit.json'])
    for name,digest in kit['files'].items():
        assert sha(data[prefix+name])==digest, f'design kit mismatch {name}'
    buffer=io.BytesIO()
    with zipfile.ZipFile(buffer,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
        for name,b in data.items():
            info=zipfile.ZipInfo(name,(2026,12,13,0,0,0))
            info.compress_type=zipfile.ZIP_DEFLATED
            info.external_attr=0o100644<<16
            z.writestr(info,b,compresslevel=9)
    payload=buffer.getvalue()
    with zipfile.ZipFile(io.BytesIO(payload)) as z:
        assert z.testzip() is None and sorted(z.namelist())==names
        assert all(z.read(n)==data[n] for n in names)
    digest=sha(payload)
    out=(root/'artifacts'/'candidates'/f'{slug}-{v}-{digest[:12]}.zip') if working else (root/'artifacts'/f'{slug}-{v}.zip')
    status=publish_artifact(out,payload)
    print(json.dumps({'status':status,'package':out.name,'path':str(out.relative_to(root)),
        'bytes':len(payload),'sha256':digest,'files':len(names),'version':v,
        'kind':'candidate' if working else 'release'},ensure_ascii=False))
    return out
if __name__=='__main__':
    ap=argparse.ArgumentParser();ap.add_argument('--ref',default='HEAD');ap.add_argument('--working',action='store_true')
    a=ap.parse_args()
    try:
        build(a.ref,a.working)
    except (OSError,AssertionError,ValueError) as error:
        ap.exit(1,'Build stopped: '+str(error)+'\n')
