"""Download the configured Spanish voice and its metadata once into persistent storage."""
import os
from pathlib import Path
import urllib.request

def main():
    value=os.getenv('PIPER_MODEL','')
    if not value: return
    target=Path(value)
    if target.name!='es_ES-davefx-medium.onnx':
        if not target.is_file() or not Path(str(target)+'.json').is_file():
            raise RuntimeError('Custom Piper model and JSON must be supplied')
        return
    target.parent.mkdir(parents=True,exist_ok=True)
    base='https://huggingface.co/rhasspy/piper-voices/resolve/main/es/es_ES/davefx/medium/'
    for path in (target,Path(str(target)+'.json')):
        if path.is_file() and path.stat().st_size>0: continue
        temp=path.with_suffix(path.suffix+'.part')
        with urllib.request.urlopen(base+path.name,timeout=120) as response, temp.open('wb') as out:
            import shutil
            shutil.copyfileobj(response,out)
        temp.replace(path)
if __name__=='__main__': main()
