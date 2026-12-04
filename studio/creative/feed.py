from PIL import Image, ImageDraw, ImageOps
from studio.creative.renderer import font, wrap, hexrgb
from pathlib import Path

def render_feed(brand, headline, body, photo, output, logo=None, number=None):
    w,h=1080,1350
    accent=hexrgb(brand.primary); bg=hexrgb(brand.secondary)
    im=Image.new('RGB',(w,h),bg); d=ImageDraw.Draw(im)
    if photo:
        with Image.open(photo) as src: im.paste(ImageOps.fit(src.convert('RGB'),(w,720)),(0,0))
    else:
        d.rectangle((0,0,w,720),fill=accent)
        d.ellipse((300,-220,1250,730),outline=bg,width=5)
        d.ellipse((400,-120,1150,630),outline=bg,width=5)
    d=ImageDraw.Draw(im); d.rectangle((0,720,w,h),fill=bg)
    ink=(255,255,255) if sum(bg)<400 else (20,20,20)
    d.text((64,755),brand.name[:38],font=font(28,True),fill=ink)
    if number: d.text((950,755),str(number),font=font(28),fill=ink)
    size=76
    while size>32 and len(wrap(d,headline,font(size,True),950))>3: size-=4
    y=820
    for line in wrap(d,headline,font(size,True),950)[:3]:
        d.text((64,y),line,font=font(size,True),fill=ink); y+=size+8
    for line in wrap(d,body,font(34),950)[:4]:
        d.text((64,y+20),line,font=font(34),fill=ink); y+=43
    if logo:
        with Image.open(logo) as src:
            mark=src.convert('RGBA'); mark.thumbnail((180,100)); im.paste(mark,(w-64-mark.width,40),mark)
    output=Path(output); output.parent.mkdir(parents=True,exist_ok=True); im.save(output,'JPEG',quality=93)
    return output
