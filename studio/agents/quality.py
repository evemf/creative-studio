from PIL import Image
from studio.agents.base import record

def validate(ctx,path,kind):
 if not path.exists() or path.stat().st_size==0:raise ValueError('Archivo de salida no válido')
 if kind=='story':
  with Image.open(path) as im:
   if im.size!=(1080,1920):raise ValueError('Dimensiones incorrectas')
 record(ctx,'quality','validate_media',detail=f'Verificado {kind} {path.stat().st_size} bytes')
 return True
