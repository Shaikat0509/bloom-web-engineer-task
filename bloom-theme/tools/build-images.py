"""Build the responsive versions of one photo.

    python3 tools/build-images.py tools/hero-source.jpg hero 3:2

Writes assets/images/{name}-{480,800,1200,1600}.{avif,webp} plus one JPEG fallback (1200 px).
Needs Pillow 11+ (built-in AVIF and WebP support).
"""

import sys
from pathlib import Path

from PIL import Image, ImageOps

source, name, ratio = Path(sys.argv[1]), sys.argv[2], [int(n) for n in sys.argv[3].split(":")]
out = Path(__file__).resolve().parent.parent / "assets" / "images"
photo = ImageOps.exif_transpose(Image.open(source)).convert("RGB")

for width in (480, 800, 1200, 1600):
    image = ImageOps.fit(photo, (width, round(width * ratio[1] / ratio[0])), Image.LANCZOS)
    image.save(out / f"{name}-{width}.avif", quality=55, speed=4)
    image.save(out / f"{name}-{width}.webp", quality=76, method=6)
    if width == 1200:
        image.save(out / f"{name}-{width}.jpg", quality=80, optimize=True, progressive=True)
