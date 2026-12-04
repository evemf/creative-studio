from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageFilter, ImageOps
import subprocess, math

FONT='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'
FONT_BOLD='/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'
if not Path(FONT).exists():
 FONT='/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf'
 FONT_BOLD='/usr/share/fonts/truetype/liberation2/LiberationSans-Bold.ttf'

def font(size,bold=False): return ImageFont.truetype(FONT_BOLD if bold else FONT,size)

def hexrgb(value):
 try:
  value=value.lstrip('#');return tuple(int(value[i:i+2],16) for i in (0,2,4))
 except Exception:return (170,226,180)

def wrap(draw,text,ft,max_width):
 lines=[];line=''
 for word in text.split():
  candidate=(line+' '+word).strip()
  if line and draw.textbbox((0,0),candidate,font=ft)[2]>max_width:
   lines.append(line);line=word
  else:line=candidate
 if line:lines.append(line)
 return lines[:7]

def render_story(brand,content,asset_path,output,logo_path=None):
 W,H=1080,1920
 bg=Image.new('RGB',(W,H),(15,18,23))
 if asset_path and Path(asset_path).exists():
  with Image.open(asset_path) as origin:
   picture=ImageOps.fit(origin.convert('RGB'),(W,H),method=Image.Resampling.LANCZOS,centering=(.5,.4))
   bg.paste(picture)
  # dim photo preserving strong visual imagery
  veil=Image.new('RGBA',(W,H),(0,0,0,0)); vd=ImageDraw.Draw(veil)
  for y in range(H):
   a=int(14+165*(y/H)**1.8)
   vd.line((0,y,W,y),fill=(5,7,10,a))
  bg=Image.alpha_composite(bg.convert('RGBA'),veil).convert('RGB')
 else:
  d=ImageDraw.Draw(bg)
  accent=hexrgb(brand.primary)
  for y in range(H):
   t=y/H;col=(round(15+accent[0]*t*.1),round(17+accent[1]*t*.08),round(21+accent[2]*t*.08))
   d.line((0,y,W,y),fill=col)
  for i in range(7):
   x=750+i*160;y=500+i*225
   d.ellipse((x-600,y-600,x+600,y+600),outline=(*accent,),width=2)
 d=ImageDraw.Draw(bg)
 accent=hexrgb(brand.primary)
 d.rounded_rectangle((76,86,365,145),radius=28,fill=(32,34,40),outline=(93,99,109),width=2)
 d.text((103,102),brand.name.upper()[:20],font=font(22,True),fill=(242,243,243))
 if logo_path and Path(logo_path).is_file():
  # Overlay the exact brand-provided logo; never ask an image model to redraw it.
  with Image.open(logo_path) as source:
   logo=source.convert('RGBA')
   logo.thumbnail((390,220), Image.Resampling.LANCZOS)
   bg_rgba=bg.convert('RGBA')
   bg_rgba.alpha_composite(logo,(W-75-logo.width,95))
   bg=bg_rgba.convert('RGB')
   d=ImageDraw.Draw(bg)
 d.line((78,1130,245,1130),fill=accent,width=9)
 headline_size=98
 while headline_size>42 and len(wrap(d,content.headline or content.title,font(headline_size,True),930))>3:headline_size-=4
 headline=wrap(d,content.headline or content.title,font(headline_size,True),930)[:3]
 y=1190
 for line in headline:
  d.text((75,y),line,font=font(headline_size,True),fill=(255,255,255),stroke_width=1,stroke_fill=(25,25,25));y+=headline_size+12
 y+=32
 for line in wrap(d,content.subline or brand.tagline,font(36),900)[:3]:
  d.text((78,y),line,font=font(36),fill=(224,226,228));y+=48
 d.rounded_rectangle((75,1745,540,1842),radius=50,fill=accent)
 d.text((110,1773),(content.cta or 'Descubre más')[:25],font=font(32,True),fill=(13,18,24))
 d.text((78,1670),brand.name.upper()[:34],font=font(27,True),fill=(235,235,235))
 output=Path(output);output.parent.mkdir(parents=True,exist_ok=True)
 bg.save(output,'PNG',optimize=True)
 return output

def render_reel(story_path,output,duration=8):
 output=Path(output);output.parent.mkdir(parents=True,exist_ok=True)
 # Deterministic, CPU-only 9:16 motion graphic. Adds dynamic zoom and fade.
 filters=f"scale=1160:2064,crop=1080:1920:x='40+25*sin(t*0.8)':y='72+30*cos(t*0.7)',fade=t=in:st=0:d=0.5,fade=t=out:st={duration-0.7}:d=0.7,format=yuv420p"
 cmd=['ffmpeg','-hide_banner','-loglevel','error','-y','-loop','1','-framerate','25','-i',str(story_path),'-t',str(duration),'-vf',filters,'-c:v','libx264','-preset','veryfast','-crf','25','-movflags','+faststart',str(output)]
 result=subprocess.run(cmd,capture_output=True,text=True,timeout=180)
 if result.returncode:raise RuntimeError('FFmpeg: '+result.stderr[-600:])
 return output
