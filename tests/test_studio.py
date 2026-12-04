import os
import tempfile
import io
from pathlib import Path
from PIL import Image

# Tests isolate sqlite database and media in a temporary directory.
_tmp=tempfile.TemporaryDirectory()
os.environ['DATA_DIR']=_tmp.name
os.environ['DATABASE_URL']='sqlite:///'+str(Path(_tmp.name)/'test.sqlite')
os.environ['APP_SECRET']='a'*64
os.environ['ADMIN_EMAIL']='owner@eveliax.test'
os.environ['ADMIN_PASSWORD']='very-long-testing-password-2026'
os.environ['ALLOWED_HOSTS']='testserver,localhost,127.0.0.1'
from fastapi.testclient import TestClient
from studio.main import app


def csrf(client):
 return __import__('re').search(r'name="csrf" value="([^"]+)"',client.get('/login').text).group(1)

def authenticate(client):
 token=csrf(client)
 r=client.post('/login',data={'email':'owner@eveliax.test','password':'very-long-testing-password-2026','csrf':token},follow_redirects=False)
 assert r.status_code==303


def test_full_story_workflow():
 with TestClient(app) as c:
  assert c.get('/health').json()['status']=='ok'
  assert c.get('/').status_code==401
  authenticate(c)
  assert c.get('/').status_code==200
  token=__import__('re').search(r'name="csrf" value="([^"]+)"',c.get('/brands').text).group(1)
  r=c.post('/brands',data={'csrf':token,'name':'Marca de prueba','tagline':'Creatividad real','description':'Productos de diseño'},follow_redirects=False)
  assert r.status_code==303
  brand_url=r.headers['location'];bid=int(brand_url.rsplit('/',1)[1])
  assert c.get(brand_url).status_code==200
  image=Image.new('RGB',(800,1100),(145,42,70));buf=io.BytesIO();image.save(buf,'PNG')
  r=c.post(f'/brands/{bid}/assets',data={'csrf':token,'kind':'photo'},files={'file':('product.png',buf.getvalue(),'image/png')},follow_redirects=False)
  assert r.status_code==303
  html=c.get(brand_url).text
  assert 'product.png' in html
  r=c.post('/studio/create',data={'csrf':token,'brand_id':bid,'title':'Novedad de temporada','headline':'Diseño que inspira','subline':'Calidad y personalidad','cta':'Descubre la colección','kind':'story'},follow_redirects=False)
  assert r.status_code==303, r.text
  from studio.db import SessionLocal,Content
  with SessionLocal() as db:
   created=db.query(Content).filter(Content.brand_id==bid).first()
   assert created.status=='draft'
   assert created.media_path.endswith('.png')
   cid=created.id
  p=c.get(f'/preview/{cid}')
  assert p.status_code==200 and p.headers['content-type'].startswith('image/png')
  with Image.open(io.BytesIO(p.content)) as im:assert im.size==(1080,1920)
  assert c.get('/agents').status_code==200
  assert c.get('/settings').status_code==200
  assert c.get('/calendar').status_code==200
  assert c.get('/api/v1/status').json()['publishing_enabled'] is False
  r=c.post(f'/content/{cid}/status',data={'csrf':token,'status':'approved'},follow_redirects=False)
  assert r.status_code==303
  r=c.post(f'/content/{cid}/status',data={'csrf':token,'status':'scheduled','scheduled_at':'2030-10-10T12:00'},follow_redirects=False)
  assert r.status_code==303
  assert 'Novedad de temporada' in c.get('/calendar').text


def test_security_and_planning():
 with TestClient(app) as c:
  authenticate(c)
  assert c.post('/brands',data={'name':'Bad'}).status_code==403
  from studio.db import SessionLocal,Brand
  with SessionLocal() as db: bid=db.query(Brand).first().id
  tok=__import__('re').search(r'name="csrf" value="([^"]+)"',c.get('/brands').text).group(1)
  r=c.post('/agents/plan',data={'csrf':tok,'brand_id':bid,'count':2,'brief':'Beneficios de un nuevo producto'},follow_redirects=False)
  assert r.status_code==303
  with SessionLocal() as db:
   from studio.db import Content,AgentRun
   assert db.query(Content).filter(Content.status=='idea').count()==2
   names={x.agent_name for x in db.query(AgentRun).all()}
   assert {'strategist','researcher','scriptwriter','copywriter'}.issubset(names)

def test_reel_export():
 with TestClient(app) as c:
  authenticate(c)
  from studio.db import SessionLocal,Brand
  with SessionLocal() as db: bid=db.query(Brand).first().id
  tok=__import__('re').search(r'name="csrf" value="([^"]+)"',c.get('/brands').text).group(1)
  r=c.post('/studio/create',data={'csrf':tok,'brand_id':bid,'title':'Un reel de prueba','headline':'Una idea en movimiento','kind':'reel'},follow_redirects=False)
  assert r.status_code==303, r.text
  from studio.db import Content
  with SessionLocal() as db:
   cid=db.query(Content).filter(Content.title=='Un reel de prueba').first().id
  mp4=c.get(f'/export/{cid}')
  assert mp4.status_code==200
  assert mp4.headers['content-type'].startswith('video/mp4')
  assert len(mp4.content)>5000

def test_autopilot_weekly_idempotent():
 with TestClient(app) as c:
  authenticate(c)
  from studio.db import SessionLocal,Brand,WeeklyPlan,Content
  from studio.autopilot import run_weekly
  with SessionLocal() as db:
   brand=db.query(Brand).first()
   brand.autopilot_enabled=True
   brand.reels_week=0
   brand.stories_week=1
   bid=brand.id
   db.commit()
  result=run_weekly(bid,'2030-W04')
  assert result['state']=='completed', result
  assert result['created']==1
  assert run_weekly(bid,'2030-W04')['state']=='already_planned'
  with SessionLocal() as db:
   assert db.query(WeeklyPlan).filter(WeeklyPlan.brand_id==bid).count()>=1
   assert db.query(Content).filter(Content.brand_id==bid,Content.status=='draft').count()>=1

def test_postiz_adapter_offline_contract(tmp_path):
 import httpx
 import json
 from datetime import datetime
 from zoneinfo import ZoneInfo
 from studio.integrations.postiz import PostizClient
 requests=[]
 def handler(req):
  requests.append((req.method,req.url.path,req.content))
  if req.url.path.endswith('/integrations'):
   return httpx.Response(200,json=[{'id':'ig-001','identifier':'instagram','name':'Marca demo','disabled':False},{'id':'tt-001','identifier':'tiktok','name':'Canal TikTok','disabled':False}])
  if req.url.path.endswith('/upload'):
   return httpx.Response(200,json={'id':'asset-001','path':'https://example.test/asset.mp4'})
  if req.url.path.endswith('/posts'):
   return httpx.Response(200,json=[{'id':'post-001'}])
  return httpx.Response(404)
 transport=httpx.MockTransport(handler)
 http=httpx.Client(transport=transport,headers={'Authorization':'test-token'})
 file=tmp_path/'reel.mp4';file.write_bytes(b'fake-test-media')
 client=PostizClient('https://postiz.example/public/v1','test-token',http)
 ig=client.verify_integration('ig-001','instagram')
 media=client.upload(file)
 result=client.schedule(ig,media,'Caption','Campaña','reel',datetime(2030,1,1,12,tzinfo=ZoneInfo('Europe/Madrid')))
 assert result==[{'id':'post-001'}]
 payload=json.loads([r[2] for r in requests if r[1].endswith('/posts')][0])
 assert payload['posts'][0]['settings']['__type']=='instagram'
 assert payload['posts'][0]['settings']['post_type']=='post'
 assert payload['date'].endswith('Z')
 assert PostizClient.settings('tiktok','reel','Demo')['content_posting_method']=='UPLOAD'


def test_planner_supports_full_week():
 from studio.agents import strategist
 from unittest.mock import patch
 from types import SimpleNamespace
 with patch.object(strategist,'record'):
  assert len(strategist.plan(None,SimpleNamespace(name='Test',description='Brief',tagline=''), 'Brief',60))==60


def test_private_responses_not_cached():
 with TestClient(app) as c:
  assert c.get('/login').headers['cache-control']=='no-store'

def test_local_service_status():
 with TestClient(app) as c:
  authenticate(c)
  r=c.get('/api/v1/services');assert r.status_code==200
  assert r.json()['ffmpeg'] is True

def test_search_adapter_disabled(monkeypatch):
 from studio.integrations.local_ai import search
 monkeypatch.delenv('SEARXNG_URL',raising=False)
 assert search('test')==[]

def test_client_isolation_and_revocation():
 with TestClient(app) as owner, TestClient(app) as client:
  authenticate(owner)
  token=__import__('re').search(r'name="csrf" value="([^"]+)"',owner.get('/brands').text).group(1)
  def brand(name):
   return int(owner.post('/brands',data={'csrf':token,'name':name},follow_redirects=False).headers['location'].split('/')[-1])
  a,b=brand('Cliente permitido'),brand('Marca confidencial')
  assert owner.post('/team',data={'csrf':token,'email':'client@example.test','password':'long-client-password','brand_id':a},follow_redirects=False).status_code==303
  assert client.post('/login',data={'csrf':csrf(client),'email':'client@example.test','password':'long-client-password'},follow_redirects=False).status_code==303
  assert client.get(f'/brands/{a}').status_code==200
  assert client.get(f'/brands/{b}').status_code==404
  assert 'Marca confidencial' not in client.get('/').text
  assert client.get('/api/v1/status').json()['brands']==1
  assert client.get('/team').status_code==403
  from studio.db import SessionLocal,User,Content
  with SessionLocal() as db:
   uid=db.query(User).filter_by(email='client@example.test').one().id
   item=Content(brand_id=b,title='Privado');db.add(item);db.commit();cid=item.id
  assert client.get(f'/content/{cid}/edit').status_code==404
  assert client.get(f'/preview/{cid}').status_code==404
  assert owner.post('/team/revoke',data={'csrf':token,'user_id':uid,'brand_id':a},follow_redirects=False).status_code==303
  assert client.get(f'/brands/{a}').status_code==404


def test_storytelling_scenes():
 from studio.agents.video_editor import scenes
 from types import SimpleNamespace
 assert scenes(SimpleNamespace(headline='Inicio',title='Tema',subline='Desarrollo',cta='Acción')) == [('Inicio',''),('Desarrollo',''),('Acción','')]


def test_narration_real(tmp_path):
 import shutil, pytest
 if not (shutil.which('espeak-ng') or shutil.which('espeak')): pytest.skip('Motor de voz no instalado')
 from studio.creative.narration import narrate
 audio,srt,duration=narrate('Una historia para nuestra marca',tmp_path)
 assert audio.stat().st_size>44 and duration>0 and '00:00:00,000' in srt.read_text()


def test_multiscene_video(tmp_path, monkeypatch):
 import shutil, pytest, subprocess, json
 from types import SimpleNamespace
 from studio.agents import video_editor
 if not shutil.which('ffmpeg'): pytest.skip('FFmpeg no instalado')
 monkeypatch.setenv('ENABLE_NARRATION','false')
 monkeypatch.setattr(video_editor,'record',lambda *a,**kw:None)
 content=SimpleNamespace(brand_id=1,asset_id=None,title='Tema',headline='Inicio',subline='Desarrollo',cta='Acción')
 brand=SimpleNamespace(id=1,logo_asset_id=None,name='Demo',primary='#A8E3B0',tagline='Demo')
 ctx=SimpleNamespace(db=SimpleNamespace(get=lambda *a:content))
 out=video_editor.edit(ctx,brand,tmp_path/'1.png',tmp_path/'1.mp4')
 probe=json.loads(subprocess.check_output(['ffprobe','-v','error','-show_format','-of','json',str(out)]))
 assert float(probe['format']['duration'])>=8.9


def test_original_music(tmp_path):
 import wave
 from studio.creative.music import make_bed
 p=tmp_path/'bed.wav';make_bed(p,1)
 with wave.open(str(p)) as w:
  assert w.getnframes()==22050
  assert any(w.readframes(22050))

def test_carousel_editor():
 with TestClient(app) as c:
  authenticate(c); token=csrf(c)
  r=c.post('/brands',data={'csrf':token,'name':'Carousel test'},follow_redirects=False)
  bid=int(r.headers['location'].split('/')[-1])
  r=c.post('/studio/create',data={'csrf':token,'brand_id':bid,'title':'Cinco ideas','kind':'carousel'},follow_redirects=False)
  assert r.status_code==303
  page=c.get(r.headers['location']);assert page.status_code==200
  import re
  urls=re.findall(r'<img src="(/content/\d+/slides/\d+)"',page.text)
  assert len(urls)==5
  assert Image.open(io.BytesIO(c.get(urls[0]).content)).size==(1080,1350)
  assert c.post(urls[1],data={'csrf':token,'headline':'Nueva idea','body':'Texto'},follow_redirects=False).status_code==303

def test_carousel_postiz_payload():
 import httpx
 from datetime import datetime, timezone
 from studio.integrations.postiz import PostizClient
 def handler(request):
  import json
  payload=json.loads(request.content)
  assert payload['posts'][0]['value'][0]['image']==[{'id':'a','path':'/a.jpg'},{'id':'b','path':'/b.jpg'}]
  return httpx.Response(200,json={'id':'scheduled'})
 with httpx.Client(transport=httpx.MockTransport(handler)) as http:
  client=PostizClient('https://postiz.example/public/v1','test',http)
  assert client.schedule({'id':'ig','identifier':'instagram'},[{'id':'a','path':'/a.jpg'},{'id':'b','path':'/b.jpg'}],'Caption','Title','carousel',datetime.now(timezone.utc))['id']=='scheduled'

def test_meta_carousel_mock(monkeypatch):
 import httpx
 from studio.integrations import meta
 monkeypatch.setenv('INSTAGRAM_99_USER_ID','123')
 monkeypatch.setenv('INSTAGRAM_99_TOKEN','test-token')
 monkeypatch.setattr(meta,'PUBLIC_BASE_URL','https://studio.example.com')
 calls=[]
 def handler(req):
  calls.append(req)
  assert req.headers['Authorization']=='Bearer test-token'
  if req.method=='GET':return httpx.Response(200,json={'status_code':'FINISHED'})
  return httpx.Response(200,json={'id':str(len(calls))})
 with httpx.Client(transport=httpx.MockTransport(handler)) as client:
  with meta.Instagram(99,client) as api: assert api.publish('carousel',['1/a.jpg','1/b.jpg'],'test')
 assert len(calls)==7
 assert calls[-1].url.path.endswith('/media_publish')
 assert b'media_type=CAROUSEL' in calls[4].content

def test_signed_delivery():
 import time
 from studio.integrations.meta import signature
 from studio.config import MEDIA_DIR
 path='test-delivery.jpg';(MEDIA_DIR/path).write_bytes(b'test')
 expiry=int(time.time())+60
 with TestClient(app) as c:
  assert c.get(f'/delivery/{path}?expiry={expiry}&sig=bad').status_code==403
  assert c.get(f'/delivery/{path}?expiry={expiry}&sig={signature(path,expiry)}').content==b'test'
  old=expiry-120
  assert c.get(f'/delivery/{path}?expiry={old}&sig={signature(path,old)}').status_code==403

def test_vault_budget_and_operations():
 from studio.db import SessionLocal,Brand,BrandPolicy,SecretCredential
 from studio.vault import save,load
 from studio.operations import reserve
 import pytest
 with TestClient(app) as c:
  authenticate(c)
  with SessionLocal() as db:
   b=Brand(name='Operations test',slug='operations-test');db.add(b);db.commit();bid=b.id
   save(db,bid,'123456','private-test-token')
   assert 'private-test-token' not in db.get(SecretCredential,bid).encrypted
   db.add(BrandPolicy(brand_id=bid,budget_cents=5));db.commit()
  assert load(bid)==('123456','private-test-token')
  assert reserve(bid,3)>0
  with pytest.raises(ValueError):reserve(bid,3)
  r=c.get(f'/brands/{bid}/operations');assert r.status_code==200
  assert 'private-test-token' not in r.text


def test_account_suspension_and_session_revocation():
 import re
 from studio.db import SessionLocal,User
 with TestClient(app) as owner, TestClient(app) as client:
  authenticate(owner);token=re.search(r'name="csrf" value="([^"]+)"',owner.get('/team').text).group(1)
  bid=int(owner.post('/brands',data={'csrf':token,'name':'Account test'},follow_redirects=False).headers['location'].split('/')[-1])
  assert owner.post('/team',data={'csrf':token,'email':'suspend@example.test','password':'long-client-password','brand_id':bid},follow_redirects=False).status_code==303
  assert client.post('/login',data={'csrf':csrf(client),'email':'suspend@example.test','password':'long-client-password'},follow_redirects=False).status_code==303
  with SessionLocal() as db:uid=db.query(User).filter_by(email='suspend@example.test').one().id
  assert owner.post('/team/manage',data={'csrf':token,'user_id':uid,'action':'suspend'},follow_redirects=False).status_code==303
  assert client.get('/account').status_code==401
  assert client.post('/login',data={'csrf':csrf(client),'email':'suspend@example.test','password':'long-client-password'},follow_redirects=False).status_code==200
  assert owner.post('/team/manage',data={'csrf':token,'user_id':uid,'action':'reactivate'},follow_redirects=False).status_code==303
  assert client.post('/login',data={'csrf':csrf(client),'email':'suspend@example.test','password':'long-client-password'},follow_redirects=False).status_code==303
  assert client.get('/account').status_code==200
  assert owner.post('/team/manage',data={'csrf':token,'user_id':uid,'action':'revoke_sessions'},follow_redirects=False).status_code==303
  assert client.get('/account').status_code==401

def test_canvas_render(tmp_path):
 from studio.creative.layers import render_layers
 from PIL import Image
 p=tmp_path/'canvas.jpg'
 render_layers([{'kind':'rect','x':0,'y':0,'w':100,'h':100,'color':'#ff0000'}],'#ffffff',p,lambda _:None)
 with Image.open(p) as im:
  assert im.size==(1080,1350)
  assert im.getpixel((40,40))[0]>240
 import pytest
 with pytest.raises(ValueError):render_layers([{'kind':'rect','x':-1,'y':0,'w':100,'h':100,'color':'#ff0000'}],'#ffffff',p,lambda _:None)

def test_brand_art_direction():
 with TestClient(app) as c:
  authenticate(c); token=csrf(c)
  r=c.post('/brands',data={'csrf':token,'name':'Art direction test'},follow_redirects=False)
  bid=int(r.headers['location'].split('/')[-1])
  r=c.post('/studio/create',data={'csrf':token,'brand_id':bid,'title':'Diseño editorial','kind':'image'},follow_redirects=False)
  import re
  url=re.findall(r'<img src="(/content/\d+/slides/\d+)"',c.get(r.headers['location']).text)[0]
  for style in ('editorial','poster','split'):
   assert c.post(url+'/compose',data={'csrf':token,'style':style},follow_redirects=False).status_code==303
   assert c.get(url+'/design').status_code==200
   assert Image.open(io.BytesIO(c.get(url).content)).size==(1080,1350)

def test_revision_restore_and_integrity():
 from studio.db import SessionLocal, Slide, Content, DesignRevision, Brand
 from sqlalchemy import select
 from studio.integrity import audit
 with TestClient(app) as c:
  authenticate(c)
  token=__import__('re').search(r'name="csrf" value="([^"]+)"',c.get('/brands').text).group(1)
  with SessionLocal() as db: bid=db.scalar(select(Brand.id))
  r=c.post('/studio/create',data={'csrf':token,'brand_id':bid,'title':'Revision test','kind':'image'},follow_redirects=False)
  assert r.status_code==303
  cid=int(r.headers['location'].split('/')[2])
  with SessionLocal() as db:
   s=db.scalar(select(Slide).where(Slide.content_id==cid));sid=s.id;original=s.media_path
  url=f'/content/{cid}/slides/{sid}'
  assert c.post(url+'/compose',data={'csrf':token,'style':'poster'},follow_redirects=False).status_code==303
  with SessionLocal() as db:
   rev=db.scalar(select(DesignRevision).where(DesignRevision.slide_id==sid));rid=rev.id
   assert rev.media_path==original
  assert c.post(url+f'/restore/{rid}',data={'csrf':token},follow_redirects=False).status_code==303
  with SessionLocal() as db:
   assert db.get(Content,cid).media_path==original
   assert db.get(Slide,sid).media_path==original
  assert c.get(url).status_code==200
