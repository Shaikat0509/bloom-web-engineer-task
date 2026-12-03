"""Build the responsive hero images from one source picture.

    python3 tools/build-hero-images.py [source]     # default source: tools/hero-source.png

Writes assets/images/hero-{480,800,1200,1600}.{avif,webp,jpg}, cropped to 4:3 (the size the
template's width/height attributes reserve, so nothing jumps while the image loads).
Works with any photo: run it on a real photo of Bloom's carers to replace the placeholder.
Needs Pillow 11+ (built-in AVIF and WebP support).
"""

import sys
from pathlib import Path

from PIL import Image, ImageOps

ROOT = Path(__file__).resolve().parent.parent
SOURCE = Path(sys.argv[1]) if len(sys.argv) > 1 else Path(__file__).with_name("hero-source.png")
OUT = ROOT / "assets" / "images"
WIDTHS = (480, 800, 1200, 1600)
RATIO = (4, 3)

# Quality settings chosen by eye: no visible artefacts at 100 % zoom, smallest file.
FORMATS = {
    "avif": {"quality": 55, "speed": 4},
    "webp": {"quality": 78, "method": 6},
    "jpg": {"quality": 80, "optimize": True, "progressive": True},
}

OUT.mkdir(parents=True, exist_ok=True)
src = ImageOps.exif_transpose(Image.open(SOURCE)).convert("RGB")
src = ImageOps.fit(src, (src.width, src.width * RATIO[1] // RATIO[0]))  # Centre-crop to 4:3.

for width in WIDTHS:
    resized = src.resize((width, width * RATIO[1] // RATIO[0]), Image.LANCZOS)
    for ext, options in FORMATS.items():
        path = OUT / f"hero-{width}.{ext}"
        resized.save(path, **options)
        print(f"{path.relative_to(ROOT)}  {path.stat().st_size / 1024:6.1f} KB")
