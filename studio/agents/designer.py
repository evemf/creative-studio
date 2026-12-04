import os
from pathlib import Path
from studio.agents.base import record
from studio.creative.renderer import render_story
from studio.integrations.local_ai import generate_image

def design(ctx,brand,content,asset,output,logo=None):
    # Never replace a supplied product photo with a hallucinated product.
    if not asset and os.getenv('COMFYUI_URL') and os.getenv('COMFYUI_WORKFLOW'):
        background=Path(output).with_suffix('.background.png');background.parent.mkdir(parents=True,exist_ok=True)
        try:
            asset=generate_image(f'Editorial abstract advertising background, no text, no logos. Palette {brand.primary} {brand.secondary}. Theme: {content.title}',background)
            record(ctx,'designer','generate_background',detail='ComfyUI image generated')
        except Exception:
            record(ctx,'designer','generate_background',status='fallback',detail='ComfyUI unavailable; using graphic composition')
    result=render_story(brand,content,asset,output,logo)
    record(ctx,'designer','render_story',detail=str(result.name))
    return result
