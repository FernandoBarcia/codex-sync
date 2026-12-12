#!/usr/bin/env python3
"""Build deterministic ZIPs from explicit runtime directories; never package secrets."""
from pathlib import Path
import hashlib
import zipfile
ROOT = Path(__file__).resolve().parents[1]
VERSION = '0.1.0-alpha.1'
OUT = ROOT / 'dist'
OUT.mkdir(exist_ok=True)
for kind, source, prefix in [('wordpress', ROOT/'wordpress/codex-sync', 'codex-sync'), ('xteink', ROOT/'xteink/codex-sync', 'plugins/codex-sync')]:
    target = OUT / f'codex-sync-{kind}-{VERSION}.zip'
    with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED) as archive:
        files = [(p, prefix+'/'+str(p.relative_to(source))) for p in sorted(source.rglob('*')) if p.is_file()]
        files.append((ROOT/'LICENSE', prefix+'/LICENSE'))
        for file, name in files:
            if file.suffix not in {'.php','.js','.json','.md'} and file.name != 'LICENSE': raise ValueError(f'Unexpected runtime file: {file}')
            info=zipfile.ZipInfo(name,(2026,12,12,0,0,0)); info.compress_type=zipfile.ZIP_DEFLATED; info.external_attr=0o100644<<16
            archive.writestr(info,file.read_bytes())
    with zipfile.ZipFile(target) as archive: assert archive.testzip() is None
    print(target.name)
(OUT/'SHA256SUMS').write_text(''.join(f'{hashlib.sha256(p.read_bytes()).hexdigest()}  {p.name}\n' for p in sorted(OUT.glob('*.zip'))))
