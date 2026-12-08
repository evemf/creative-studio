from pathlib import Path
from PIL import Image, ImageSequence, ImageOps
import numpy as np
ROOT=Path(__file__).resolve().parents[1]/'public/visual'
OUT=ROOT/'sprites'; OUT.mkdir(exist_ok=True)
colors={'blue':'#496d92','green':'#557c65','wine':'#884b5c','gray':'#626971'}
def save(name,frames):
 for i,f in enumerate(frames): f.save(OUT/f'{name}-{i+1}.webp',lossless=True,method=6)
 frames[0].save(OUT/f'{name}-still.webp',lossless=True)
 frames[0].save(OUT/f'{name}-loop.webp',save_all=True,append_images=frames[1:],duration=[650,450,650,450],loop=0,lossless=True,method=6)
def normalize(im,n):
 im=im.convert('RGBA'); im=im.resize((round(im.width*150/im.height),150),Image.Resampling.LANCZOS)
 c=Image.new('RGBA',(240,180)); c.alpha_composite(im,((240-im.width)//2,164-im.height)); return c
for n in range(1,13):
 src=Image.open(ROOT/f'office-{n}-loop.webp'); frames=[f.convert('RGBA') for f in ImageSequence.Iterator(src)]
 assert len(frames)==4
 save(str(n),[normalize(f,n) for f in frames])
 if n<=10: continue
 mask=Image.open(ROOT/f'office-{n}-shirt.webp').convert('RGBA'); m=np.array(mask)[:,:,3]/255
 # Restrict tint to garment, preserving original face, hair and transparency.
 for key,color in colors.items():
  rgb=np.array(tuple(bytes.fromhex(color[1:])),dtype=float)
  out=[]
  for f in frames:
   a=np.array(f).astype(float); lum=a[:,:,:3]@np.array([.299,.587,.114]); tint=np.clip(rgb[None,None,:]*(lum[:,:,None]/165),0,255); a[:,:,:3]=a[:,:,:3]*(1-m[:,:,None])+tint*m[:,:,None]; out.append(normalize(Image.fromarray(a.astype('uint8'),'RGBA'),n))
  save(f'{n}-{key}',out)
