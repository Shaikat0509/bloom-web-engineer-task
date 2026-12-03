"""Draw the placeholder hero picture: a family home with a flowering garden at sunrise.

The test pack has no images, so this generates an original, licence-free picture instead of
using a stock photo. To use a real photo, skip this script and run build-hero-images.py on it.

    python3 tools/make-placeholder-hero.py          # writes tools/hero-source.png (1600 x 1200)
"""

import random
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter

W, H = 1600, 1200
OUT = Path(__file__).with_name("hero-source.png")
random.seed(7)  # Same picture every run.


def lerp(a, b, t):
    return tuple(round(x + (y - x) * t) for x, y in zip(a, b))


def vertical_gradient(size, top, bottom):
    w, h = size
    img = Image.new("RGB", size)
    px = ImageDraw.Draw(img)
    for y in range(h):
        px.line([(0, y), (w, y)], fill=lerp(top, bottom, y / (h - 1)))
    return img


def layer():
    return Image.new("RGBA", (W, H), (0, 0, 0, 0))


# Sky: warm sunrise.
img = vertical_gradient((W, H), (255, 214, 170), (196, 226, 240)).convert("RGBA")

# Sun glow.
glow = layer()
g = ImageDraw.Draw(glow)
for r, a in ((420, 40), (300, 60), (190, 90), (110, 200)):
    g.ellipse([1180 - r, 300 - r, 1180 + r, 300 + r], fill=(255, 236, 190, a))
img = Image.alpha_composite(img, glow.filter(ImageFilter.GaussianBlur(40)))

# Distant hills (soft, blurred = depth).
for y0, colour, blur in ((640, (150, 190, 160), 6), (720, (110, 165, 125), 3)):
    hills = layer()
    d = ImageDraw.Draw(hills)
    pts = [(0, H)]
    for x in range(0, W + 1, 40):
        pts.append((x, y0 + 40 * __import__("math").sin(x / 210 + y0)))
    pts.append((W, H))
    d.polygon(pts, fill=colour + (255,))
    img = Image.alpha_composite(img, hills.filter(ImageFilter.GaussianBlur(blur)))

# Lawn.
lawn = vertical_gradient((W, H - 820), (96, 158, 92), (58, 118, 64)).convert("RGBA")
img.alpha_composite(lawn, (0, 820))

# House.
house = layer()
d = ImageDraw.Draw(house)
d.rectangle([420, 560, 1020, 900], fill=(247, 240, 228, 255))          # walls
d.polygon([(380, 580), (720, 360), (1060, 580)], fill=(150, 72, 58, 255))  # roof
d.rectangle([860, 400, 910, 500], fill=(130, 64, 52, 255))              # chimney
for x in (480, 830):                                                    # windows, warm light
    d.rectangle([x, 640, x + 130, 760], fill=(255, 214, 140, 255))
    d.rectangle([x, 640, x + 130, 760], outline=(255, 255, 255, 255), width=10)
    d.line([(x + 65, 640), (x + 65, 760)], fill=(255, 255, 255, 255), width=8)
d.rectangle([665, 700, 775, 900], fill=(46, 94, 66, 255))               # door
d.ellipse([748, 795, 762, 809], fill=(230, 190, 90, 255))
d.polygon([(690, 900), (750, 900), (860, H), (580, H)], fill=(222, 206, 180, 255))  # path
shadow = layer()
ImageDraw.Draw(shadow).ellipse([380, 880, 1080, 930], fill=(20, 60, 30, 90))
img = Image.alpha_composite(img, shadow.filter(ImageFilter.GaussianBlur(14)))
img = Image.alpha_composite(img, house)

# Trees either side.
trees = layer()
d = ImageDraw.Draw(trees)
for cx, cy, r in ((200, 640, 170), (1330, 660, 150), (1480, 700, 120)):
    d.rectangle([cx - 18, cy + r - 40, cx + 18, cy + r + 140], fill=(96, 70, 50, 255))
    for _ in range(26):
        ox, oy = random.randint(-r, r) * 0.7, random.randint(-r, r) * 0.6
        rr = random.randint(r // 3, r // 2)
        shade = random.choice([(52, 120, 70), (70, 140, 80), (40, 100, 60)])
        d.ellipse([cx + ox - rr, cy + oy - rr, cx + ox + rr, cy + oy + rr], fill=shade + (255,))
img = Image.alpha_composite(img, trees.filter(ImageFilter.GaussianBlur(1.5)))

# Flower beds ("bloom") along the front.
flowers = layer()
d = ImageDraw.Draw(flowers)
palette = [(236, 112, 140), (250, 200, 80), (255, 245, 245), (200, 120, 210), (245, 150, 90)]
for _ in range(900):
    x = random.choice([random.randint(0, 600), random.randint(840, W)])
    y = random.randint(930, H)
    r = random.randint(7, 15) * (0.6 + (y - 930) / 500)
    d.ellipse([x - r - 6, y - r + 8, x + r + 6, y + r + 14], fill=(46, 110, 58, 255))  # leaves
    d.ellipse([x - r, y - r, x + r, y + r], fill=random.choice(palette) + (255,))
img = Image.alpha_composite(img, flowers)

# Light film grain so it reads more like a photo than flat vector art.
noise = Image.effect_noise((W, H), 18).convert("L")
grain = Image.merge("RGBA", (noise, noise, noise, Image.new("L", (W, H), 14)))
img = Image.alpha_composite(img, grain).convert("RGB")

img.save(OUT)
print(f"Wrote {OUT} ({W}x{H})")
