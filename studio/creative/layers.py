import re
from PIL import Image, ImageDraw, ImageOps
from studio.creative.renderer import font, wrap

def render_layers(layers, background, output, asset_path):
    def color(v):
        if not isinstance(v,str) or not re.fullmatch(r'#[0-9a-fA-F]{6}',v): raise ValueError('Color inválido')
        return v
    if not isinstance(layers,list) or len(layers)>40: raise ValueError('Máximo 40 capas')
    im=Image.new('RGB',(1080,1350),color(background))
    for l in layers:
        x,y,w,h=[int(l[k]) for k in ('x','y','w','h')]
        if not (0<=x<1080 and 0<=y<1350 and 1<=w<=1080-x and 1<=h<=1350-y): raise ValueError('Geometría inválida')
        kind=l['kind']; tile=Image.new('RGBA',(w,h)); d=ImageDraw.Draw(tile)
        if kind=='rect': d.rectangle((0,0,w,h),fill=color(l['color']))
        elif kind=='image':
            with Image.open(asset_path(int(l['asset']))) as src: tile=ImageOps.fit(src.convert('RGBA'),(w,h))
        elif kind=='text':
            size=int(l['size']); text=l['text']
            if not 12<=size<=200 or not isinstance(text,str) or len(text)>500: raise ValueError('Texto inválido')
            f=font(size,bool(l.get('bold'))); yy=0
            for paragraph in text.split('\n'):
                for line in wrap(d,paragraph,f,w):
                    d.text((0,yy),line,font=f,fill=color(l['color'])); yy+=int(size*1.25)
        else: raise ValueError('Tipo inválido')
        im.paste(tile,(x,y),tile)
    im.save(output,'JPEG',quality=94)
