"""Build a code-only hosting ZIP from an explicit allowlist.

Source enumeration always excludes the protected filename before inspection.
Local data, credentials, developer tools and design previews are never traversed.
"""
from pathlib import Path, PurePosixPath
import hashlib
import json
import re
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / 'dist'
FAMILIES = ('blackhansans', 'gowunbatang', 'gowundodum', 'jua', 'notosanskr', 'notoserifkr')


def source_files():
    files = []
    for base in ('app', 'html'):
        for path in (ROOT / base).rglob('*'):
            if path.is_file():
                rel = path.relative_to(ROOT)
                posix = rel.as_posix()
                if rel.name == 'globals.properties' or posix.startswith('html/designs/'):
                    continue
                files.append(rel)
    files.extend(Path(name) for name in (
        'data/.htaccess', 'data/.gitkeep', 'CAFE24_DEPLOYMENT_CHECKLIST.md',
        'THIRD_PARTY_README.md', 'DEPLOY_README.md', 'FUNCTIONAL_AUDIT_2026-10-15.md',
    ))
    return sorted(files, key=lambda path: path.as_posix())


def build():
    files = source_files()
    entries = {}
    for relative in files:
        normalized = relative.as_posix()
        if relative.name == 'globals.properties':
            raise RuntimeError('Protected filename in release manifest')
        if normalized.startswith('data/') and normalized not in {'data/.htaccess', 'data/.gitkeep'}:
            raise RuntimeError('Local data in release manifest')
        source = ROOT / relative
        if source.is_symlink():
            raise RuntimeError('Symlink in release manifest: ' + normalized)
        body = source.read_bytes()
        # Fail closed instead of silently removing a possible attribution notice.
        if re.search(rb'avocado|avocad|\xec\x95\x84\xeb\xb3\xb4\xec\xb9\xb4\xeb\x8f\x84', body, re.IGNORECASE):
            raise RuntimeError('Excluded reference in release file: ' + normalized)
        archive_name = 'README.md' if normalized == 'DEPLOY_README.md' else normalized
        entries[archive_name] = body

    for family in FAMILIES:
        path = 'html/assets/fonts/' + family + '-OFL.txt'
        if path not in entries or b'SIL OPEN FONT LICENSE' not in entries[path] or b'Copyright' not in entries[path]:
            raise RuntimeError('Missing original font license: ' + path)
    css = entries['html/assets/css/core/fonts.css'].decode('utf-8')
    jquery_path = 'html/assets/vendor/jquery/jquery-4.0.0.min.js'
    jquery_license = 'html/assets/vendor/jquery/LICENSE.txt'
    if not entries.get(jquery_path, b'').startswith(b'/*! jQuery v4.0.0') or b'Permission is hereby granted' not in entries.get(jquery_license, b''):
        raise RuntimeError('Missing pinned jQuery distribution or MIT license')
    for reference in re.findall(r'url\(([^)]+)\)', css):
        filename = reference.strip(' "\'')
        if not filename.startswith('/assets/fonts/') or 'html' + filename not in entries:
            raise RuntimeError('Unbundled font reference: ' + filename)

    OUTPUT.mkdir(exist_ok=True)
    archive = OUTPUT / 'namyu-kit-release.zip'
    manifest = {
        name: {'bytes': len(body), 'sha256': hashlib.sha256(body).hexdigest()}
        for name, body in sorted(entries.items())
    }
    entries['RELEASE_MANIFEST.json'] = json.dumps(manifest, ensure_ascii=False, indent=2).encode('utf-8')
    with zipfile.ZipFile(archive, 'w', compression=zipfile.ZIP_DEFLATED) as package:
        for name, body in sorted(entries.items()):
            if PurePosixPath(name).is_absolute() or '..' in PurePosixPath(name).parts:
                raise RuntimeError('Invalid archive path')
            package.writestr(name, body)
        for directory in ('data/uploads/', 'data/attachments/', 'data/backups/'):
            package.writestr(directory, b'')
    with zipfile.ZipFile(archive) as package:
        if package.testzip() is not None:
            raise RuntimeError('ZIP integrity check failed')
    print(f'Release: {archive}')
    print(f'{len(manifest)} files, 6 original font licenses, code-only ZIP verified')


if __name__ == '__main__':
    build()
