"""Vendor the pinned official full jQuery build and its original MIT license."""
from pathlib import Path
from urllib.request import urlopen
import hashlib

root = Path(__file__).resolve().parents[1]
destination = root / 'public/assets/vendor/jquery'
destination.mkdir(parents=True, exist_ok=True)
url = 'https://code.jquery.com/jquery-4.0.0.min.js'
license_url = 'https://raw.githubusercontent.com/jquery/jquery/4.0.0/LICENSE.txt'
with urlopen(url, timeout=30) as response:
    library = response.read()
with urlopen(license_url, timeout=30) as response:
    license_text = response.read()
if not library.startswith(b'/*! jQuery v4.0.0') or b'Permission is hereby granted' not in license_text:
    raise RuntimeError('Unexpected official distribution')
(destination / 'jquery-4.0.0.min.js').write_bytes(library)
(destination / 'LICENSE.txt').write_bytes(license_text)
digest = hashlib.sha256(library).hexdigest()
(destination / 'README.md').write_text(
    '# jQuery 4.0.0\n\n'
    'Full production build (Ajax and effects included), hosted locally.\n\n'
    f'- Original file: {url}\n- Original license: {license_url}\n'
    '- License: MIT; keep LICENSE.txt and the copyright header.\n'
    f'- SHA-256: `{digest}`\n\n'
    'The downloaded file and license are unmodified.\n', encoding='utf-8')
print('jQuery 4.0.0 and MIT license downloaded; SHA-256 ' + digest)
