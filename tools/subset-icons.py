"""Builds a small Bootstrap Icons font + CSS with only the icons this site uses.

The full set (2,050 icons, 216 KB of font and CSS) lives in tools/bootstrap-icons/.
This keeps every icon name that appears anywhere in views/, src/ or public/js/,
and writes public/vendor/bootstrap-icons/bootstrap-icons.min.css and fonts/bootstrap-icons.woff2.

Run it again after you use a new icon name:
    pip install fonttools brotli
    python tools/subset-icons.py
Then raise ASSET_V in src/helpers.php.
"""
import hashlib
import pathlib
import re

from fontTools import subset
from fontTools.ttLib import TTFont

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / "tools" / "bootstrap-icons"
OUT = ROOT / "public" / "vendor" / "bootstrap-icons"

css = (SRC / "bootstrap-icons.min.css").read_text(encoding="utf-8")
rules = dict(re.findall(r'\.bi-([a-z0-9-]+)::before\{content:"\\([0-9a-f]+)"\}', css))

# Every word-like token in the source; a token that matches an icon name keeps that icon.
# This over-keeps a few common words (check, list, x) on purpose, so no icon goes missing.
words = set()
for folder in ("views", "src", "public/js"):
    for f in (ROOT / folder).rglob("*"):
        if f.suffix in (".php", ".js"):
            words.update(re.findall(r"[a-z0-9]+(?:-[a-z0-9]+)*", f.read_text(encoding="utf-8")))
used = sorted(n for n in rules if n in words)
assert used, "no icon names found"

font = TTFont(SRC / "bootstrap-icons.woff2")
opts = subset.Options()
opts.flavor = "woff2"
opts.layout_features = []
opts.name_IDs = []
opts.notdef_outline = False
sub = subset.Subsetter(opts)
sub.populate(unicodes=[int(rules[n], 16) for n in used])
sub.subset(font)
(OUT / "fonts").mkdir(parents=True, exist_ok=True)
font_path = OUT / "fonts" / "bootstrap-icons.woff2"
subset.save_font(font, font_path, opts)
version = hashlib.md5(font_path.read_bytes()).hexdigest()[:10]

base = (
    "@font-face{font-display:block;font-family:bootstrap-icons;"
    f'src:url("fonts/bootstrap-icons.woff2?{version}") format("woff2")}}'
    '.bi::before,[class*=" bi-"]::before,[class^=bi-]::before{display:inline-block;'
    "font-family:bootstrap-icons!important;font-style:normal;font-weight:400!important;"
    "font-variant:normal;text-transform:none;line-height:1;vertical-align:-.125em;"
    "-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale}"
)
body = "".join(f'.bi-{n}::before{{content:"\\{rules[n]}"}}' for n in used)
header = "/*! Bootstrap Icons v1.11.3 (MIT) | subset by tools/subset-icons.py */"
(OUT / "bootstrap-icons.min.css").write_text(header + base + body, encoding="utf-8")
print(f"{len(used)} icons, font {font_path.stat().st_size} bytes")
