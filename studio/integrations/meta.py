"""Instagram Login API: explicit per-brand credentials, signed temporary media URLs."""
import os, time, hmac, hashlib
from urllib.parse import urlparse
import httpx
from studio.config import SECRET, PUBLIC_BASE_URL

class MetaError(Exception): pass

def credentials(brand_id):
    from studio.vault import load
    stored=load(brand_id)
    if stored: return stored
    return os.getenv(f'INSTAGRAM_{brand_id}_USER_ID',''), os.getenv(f'INSTAGRAM_{brand_id}_TOKEN','')

def signature(path, expiry):
    return hmac.new(SECRET.encode(), f'{path}:{expiry}'.encode(), hashlib.sha256).hexdigest()

def media_url(path):
    if urlparse(PUBLIC_BASE_URL).scheme != 'https': raise MetaError('Instagram necesita PUBLIC_BASE_URL HTTPS accesible públicamente')
    expiry=int(time.time())+7200
    return f'{PUBLIC_BASE_URL}/delivery/{path}?expiry={expiry}&sig={signature(path,expiry)}'

class Instagram:
    def __init__(self, brand_id, client=None):
        self.uid,self.token=credentials(brand_id)
        if not self.uid.isdigit() or not self.token: raise MetaError('Credenciales Instagram no configuradas')
        self.client=client or httpx.Client(timeout=45)
        self.owns=client is None
        self.base='https://graph.instagram.com/'+os.getenv('META_GRAPH_VERSION','v23.0')
    def __enter__(self): return self
    def __exit__(self,*args):
        if self.owns:self.client.close()
    def call(self, method, path, **params):
        try:
            r=self.client.request(method,self.base+'/'+path,headers={'Authorization':'Bearer '+self.token},**({'params':params} if method=='GET' else {'data':params}))
            r.raise_for_status(); result=r.json()
            if 'error' in result: raise MetaError('Meta rechazó la operación')
            return result
        except (httpx.HTTPError,ValueError) as e: raise MetaError('Error de comunicación con Meta; revisar permisos y estado remoto') from e
    def create(self, **params): return self.call('POST',self.uid+'/media',**params)['id']
    def wait(self, cid):
        for _ in range(60):
            state=self.call('GET',cid,fields='status_code').get('status_code')
            if state=='FINISHED':return
            if state in ('ERROR','EXPIRED'):raise MetaError('Contenedor rechazado por Instagram')
            time.sleep(5)
        raise MetaError('Tiempo de procesamiento agotado')
    def publish(self, kind, paths, caption):
        urls=[media_url(p) for p in paths]
        if kind=='carousel':
            if not 2<=len(urls)<=10:raise MetaError('Carrusel requiere 2–10 imágenes')
            children=[self.create(image_url=u,is_carousel_item='true') for u in urls]
            for c in children:self.wait(c)
            cid=self.create(media_type='CAROUSEL',children=','.join(children),caption=caption)
        elif kind=='reel':cid=self.create(media_type='REELS',video_url=urls[0],caption=caption)
        elif kind=='story':cid=self.create(media_type='STORIES',image_url=urls[0])
        else:cid=self.create(image_url=urls[0],caption=caption)
        self.wait(cid)
        return self.call('POST',self.uid+'/media_publish',creation_id=cid)['id']
