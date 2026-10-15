"""Check a clean release install without using the local data directory."""
import base64
import json
from pathlib import Path, PurePosixPath
import subprocess
import zipfile

root = Path(__file__).resolve().parents[1]
with zipfile.ZipFile(root / 'dist/namyu-kit-release.zip') as archive:
    files = {}
    for name in archive.namelist():
        path = PurePosixPath(name)
        if path.name == 'globals.properties' or name.endswith('/'):
            continue
        if name.startswith('app/') or (name.startswith('public/') and name.endswith('.php')):
            files[name] = base64.b64encode(archive.read(name)).decode('ascii')
encoded = base64.b64encode(json.dumps(files).encode()).decode('ascii')
driver = (root / 'tests/release-install-driver.php').read_text(encoding='utf-8').removeprefix('<?php')
source = ("<?php $releaseFiles=json_decode(base64_decode('" + encoded + "'),true,512,JSON_THROW_ON_ERROR);" + driver).encode()
result = subprocess.run(['docker','compose','-f','compose.preview.yml','exec','-e','NAMYU_REVIEW_ROOT_PASSWORD=namyu-preview-root','-T','preview','php'],cwd=root,input=source)
raise SystemExit(result.returncode)
