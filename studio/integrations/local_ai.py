"""Local model adapters. No paid endpoints or silent synthetic success."""
import os, json, time
from pathlib import Path
import httpx
from studio.config import OLLAMA_URL, OLLAMA_MODEL

def generate_json(prompt, timeout=120):
    r=httpx.post(OLLAMA_URL+'/api/generate',json={'model':OLLAMA_MODEL,'prompt':prompt,'format':'json','stream':False},timeout=timeout)
    r.raise_for_status()
    return json.loads(r.json()['response'])

def search(query):
    url=os.getenv('SEARXNG_URL','').rstrip('/')
    if not url: return []
    r=httpx.get(url+'/search',params={'q':query,'format':'json','language':'es'},timeout=20);r.raise_for_status()
    return [{'title':str(x.get('title',''))[:200],'url':str(x.get('url',''))[:500],'summary':str(x.get('content',''))[:500]} for x in r.json().get('results',[])[:5]]

def generate_image(prompt, output):
    url=os.getenv('COMFYUI_URL','').rstrip('/')
    workflow=os.getenv('COMFYUI_WORKFLOW','')
    if not url or not workflow: raise RuntimeError('ComfyUI requiere URL y workflow API compatible')
    graph=json.loads(Path(workflow).read_text())
    node=os.environ['COMFYUI_PROMPT_NODE'];graph[node]['inputs']['text']=prompt
    with httpx.Client(timeout=60) as c:
        r=c.post(url+'/prompt',json={'prompt':graph});r.raise_for_status();pid=r.json()['prompt_id']
        for _ in range(180):
            r=c.get(url+'/history/'+pid);r.raise_for_status();entry=r.json().get(pid)
            if entry:
                for item in entry.get('outputs',{}).values():
                    for img in item.get('images',[]):
                        r=c.get(url+'/view',params={k:img[k] for k in ('filename','subfolder','type')});r.raise_for_status()
                        from PIL import Image
                        import io
                        with Image.open(io.BytesIO(r.content)) as im: im.convert('RGB').save(output,'PNG')
                        return output
                raise RuntimeError('ComfyUI terminó sin imagen')
            time.sleep(5)
    raise TimeoutError('ComfyUI no terminó a tiempo')
