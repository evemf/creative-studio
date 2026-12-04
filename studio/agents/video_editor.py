import os, subprocess, tempfile, shutil
from pathlib import Path
from types import SimpleNamespace
from studio.agents.base import record
from studio.creative.renderer import render_reel, render_story
from studio.creative.narration import narrate
from studio.config import MEDIA_DIR
from studio.db import Content, Asset


def scenes(content):
    return [(content.headline or content.title, ''), (content.subline or content.title, ''), (content.cta or 'Descubre más', '')]


def edit(ctx,brand,story,output):
    content=ctx.db.get(Content,int(Path(story).stem)) if Path(story).stem.isdigit() else None
    if not content or content.brand_id != brand.id:
        return render_reel(story,output)
    def asset_path(id):
        asset=ctx.db.get(Asset,id) if id else None
        return MEDIA_DIR/asset.filename if asset and asset.brand_id==brand.id else None
    photo=asset_path(content.asset_id)
    generated=Path(story).with_suffix(".background.png")
    if not photo and generated.is_file(): photo=generated
    logo=asset_path(brand.logo_asset_id)
    with tempfile.TemporaryDirectory() as tmp:
        folder=Path(tmp); clips=[]
        for i,(headline,subline) in enumerate(scenes(content)):
            card=folder/f'scene{i}.png'; clip=folder/f'scene{i}.mp4'
            render_story(brand,SimpleNamespace(title=headline,headline=headline,subline=subline,cta=content.cta if i==2 else ' '),photo,card,logo)
            if os.getenv('ENABLE_NARRATION','false').lower()=='true':
                audio,srt,duration=narrate(headline,folder/f'voice{i}')
                base=folder/f'base{i}.mp4'; render_reel(card,base,max(3,duration+.5))
                subprocess.run(['ffmpeg','-v','error','-y','-i',str(base),'-i',str(audio),'-vf',f"subtitles={srt}:force_style='FontSize=18,Alignment=2,MarginV=110,Outline=2'",'-c:v','libx264','-preset','veryfast','-c:a','aac','-ar','48000','-ac','1','-af','apad','-shortest',str(clip)],check=True,timeout=300)
            else:
                render_reel(card,clip,3)
            clips.append(clip)
        manifest=folder/'concat.txt';manifest.write_text(''.join(f"file '{p.name}'\n" for p in clips))
        final=folder/'final.mp4'
        subprocess.run(['ffmpeg','-v','error','-y','-f','concat','-safe','1','-i',str(manifest),'-c','copy','-movflags','+faststart',str(final)],check=True,timeout=180)
        if os.getenv("ENABLE_MUSIC", "false").lower()=="true":
            from studio.creative.music import add_music
            add_music(final,output)
        else: shutil.copyfile(final,output)
    record(ctx,'video_editor','render_reel',detail='Tres escenas: apertura, desarrollo y llamada a la acción')
    return Path(output)
