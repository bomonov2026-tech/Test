#!/usr/bin/env python3
"""
Bitta faylli versiyani yangilash: single/index.php ichidagi BEGIN/END belgilari
orasiga sxema, seed, CSS, HTML va JS ni ko'p faylli loyihadan joylaydi.
  python3 single/build.py
Qayta ishga tushirish xavfsiz. PHP backend qismi index.php ning o'zida qo'lda yoziladi.
"""
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / 'single' / 'index.php'


def between(text, begin, end, content):
    pattern = re.compile(re.escape(begin) + r'.*?' + re.escape(end), re.S)
    assert len(pattern.findall(text)) == 1, begin
    return pattern.sub(lambda _: begin + '\n' + content.rstrip('\n') + '\n' + end, text)


def main():
    schema = (ROOT / 'database/migrations/001_init.sql').read_text()
    # Qayta o'rnatish xavfsiz bo'lsin
    schema = schema.replace('CREATE TABLE ', 'CREATE TABLE IF NOT EXISTS ')
    seed = (ROOT / 'database/seed.sql').read_text()
    css = (ROOT / 'public/assets/css/app.css').read_text()
    js = (ROOT / 'public/assets/js/app.js').read_text()
    html = (ROOT / 'public/index.html').read_text()
    body = re.search(r'<body>(.*?)<script src="assets/js/app.js"', html, re.S).group(1)

    # Bitta faylda API manzili: index.php?r=/yo'l&param=...
    js = js.replace(
        "  const API = 'api'; // nisbiy yo'l: index.html bilan bir papkada, /api/* -> index.php\n",
        "  /** Bitta faylli versiya: API shu faylning o'ziga ?r=/yo'l bilan murojaat qiladi. */\n"
        "  const apiUrl = (path) => { const i = path.indexOf('?'); const route = i < 0 ? path : path.slice(0, i);"
        " return `${location.pathname}?r=${encodeURIComponent(route)}${i < 0 ? '' : '&' + path.slice(i + 1)}`; };\n")
    js = js.replace('res = await fetch(`${API}${path}`, opts);', 'res = await fetch(apiUrl(path), opts);')
    js = js.replace('window.open(`api/reports/', 'window.open(apiUrl(`/reports/')
    js = re.sub(r"(apiUrl\(`/reports/(?:export|print)\?from=\$\{encodeURIComponent\(\$\('#rFrom'\)\.value\)\}&to=\$\{encodeURIComponent\(\$\('#rTo'\)\.value\)\}`)", r'\1)', js)
    assert 'API}' not in js and "'api/" not in js and '`api/' not in js, 'API yo\'li qoldi'

    for chunk, label in ((css, 'CSS'), (js, 'JS'), (body, 'BODY')):
        assert '<?' not in chunk and '?>' not in chunk, f'{label}: PHP teg ichida bo\'lmasin'
    for chunk in (schema, seed):
        assert '\nSQL;' not in chunk

    s = OUT.read_text()
    s = between(s, '/*KH:SCHEMA:BEGIN*/', '/*KH:SCHEMA:END*/', schema)
    s = between(s, '/*KH:SEED:BEGIN*/', '/*KH:SEED:END*/', seed)
    s = between(s, '/*KH:CSS:BEGIN*/', '/*KH:CSS:END*/', css)
    s = between(s, '/*KH:JS:BEGIN*/', '/*KH:JS:END*/', js)
    s = between(s, '<!--KH:BODY:BEGIN-->', '<!--KH:BODY:END-->', body.strip('\n'))
    OUT.write_text(s)
    print(f'{OUT.relative_to(ROOT)}: {len(s.splitlines())} qator, {len(s.encode()) // 1024} KB')


if __name__ == '__main__':
    main()
