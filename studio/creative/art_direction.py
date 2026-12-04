"""Deterministic, editable brand-aware layouts; no external inference required."""
from PIL import ImageColor

def compose(brand, headline, body, asset=None, style='editorial', position=1):
    primary, secondary=brand.primary,brand.secondary
    def ink(c):
        rgb=ImageColor.getrgb(c); return '#151515' if sum(v*w for v,w in zip(rgb,(.299,.587,.114)))>145 else '#ffffff'
    def text(t,x,y,w,h,size,color,bold=True):
        return dict(kind='text',text=str(t or '')[:500],x=x,y=y,w=w,h=h,size=size,color=color,bold=bold)
    def rect(x,y,w,h,color):return dict(kind='rect',x=x,y=y,w=w,h=h,color=color)
    def photo(x,y,w,h):return dict(kind='image',asset=asset,x=x,y=y,w=w,h=h) if asset else rect(x,y,w,h,primary)
    title=str(headline or brand.name); size= min(100,max(42, int(110- len(title)*.65)))
    if style=='poster':
        bg=primary; fg=ink(bg); layers=[rect(64,64,952,12,fg),text(brand.name,64,105,952,75,35,fg),text(title,64,220,952,540,size,fg),text(body,64,790,952,380,42,fg,False)]
    elif style=='split':
        bg=secondary;fg=ink(bg);layers=[photo(0,0,510,1350),text(brand.name,550,70,470,100,30,fg),text(title,550,240,470,550,min(size,66),fg),text(body,550,830,470,420,32,fg,False)]
    else:
        bg=secondary;fg=ink(bg);layers=[text(brand.name,64,55,952,65,32,fg),photo(64,140,952,580),rect(64,755,140,12,primary),text(title,64,800,952,270,min(size,82),fg),text(body,64,1080,952,180,35,fg,False)]
    layers.append(text(f'{position:02d}',920,1280,96,55,28,fg))
    return {'background':bg,'layers':layers}
