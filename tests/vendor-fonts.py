"""Download only the site's six Google Fonts families and their OFL licenses."""
from pathlib import Path
from urllib.request import Request, urlopen
from concurrent.futures import ThreadPoolExecutor
import hashlib
import re

root = Path(__file__).resolve().parents[1]
destination = root / 'public/assets/fonts'
destination.mkdir(parents=True, exist_ok=True)
url = 'https://fonts.googleapis.com/css2?family=Black+Han+Sans&family=Gowun+Batang:wght@400;700&family=Gowun+Dodum&family=Jua&family=Noto+Sans+KR:wght@400;500;600;700&family=Noto+Serif+KR:wght@400;600;700&display=swap'
def fetch(url):
    request = Request(url, headers={'User-Agent':'Mozilla/5.0 Chrome/120.0.0.0 Safari/537.36'})
    with urlopen(request, timeout=60) as response:
        return response.read()
css = fetch(url).decode('utf-8')
sources = sorted(set(re.findall(r'https://fonts\.gstatic\.com/[^)\s]+', css)))
def download(source):
    extension = '.woff2' if '.woff2' in source else '.ttf'
    filename = hashlib.sha256(source.encode()).hexdigest()[:24] + extension
    data = fetch(source)
    if data[:4] not in [b'wOF2', b'\x00\x01\x00\x00', b'OTTO']:
        raise RuntimeError('Expected font binary: ' + source)
    (destination / filename).write_bytes(data)
    return source, '/assets/fonts/' + filename
with ThreadPoolExecutor(max_workers=6) as pool:
    for source, local in pool.map(download, sources):
        css = css.replace(source, local)
for family in ['blackhansans','gowunbatang','gowundodum','jua','notosanskr','notoserifkr']:
    (destination / (family + '-OFL.txt')).write_bytes(fetch('https://raw.githubusercontent.com/google/fonts/main/ofl/' + family + '/OFL.txt'))
css = re.sub(r'@font-face\s*\{[^}]*\}', lambda match: ' '.join(match[0].split()), css)
(root / 'public/assets/css/core/fonts.css').write_text(css, encoding='utf-8')
(destination / 'SOURCES.md').write_text('# Self-hosted Google Fonts\n\nSource CSS: ' + url + '\n\nFont files: fonts.gstatic.com. Licenses: google/fonts (OFL.txt included per family).\n', encoding='utf-8')
print('Vendored', len(sources), 'font files with family licenses.')
