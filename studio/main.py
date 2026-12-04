import os,re,secrets,uuid,mimetypes,io,json
from pathlib import Path
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo
from contextlib import asynccontextmanager
from fastapi import FastAPI,Request,Form,UploadFile,File,HTTPException,Depends
from fastapi.responses import HTMLResponse,RedirectResponse,FileResponse,JSONResponse
from fastapi.staticfiles import StaticFiles
from starlette.middleware.sessions import SessionMiddleware
from starlette.middleware.trustedhost import TrustedHostMiddleware
from sqlalchemy import select,func
from sqlalchemy.orm import Session, with_loader_criteria
from sqlalchemy import event
from PIL import Image,ImageOps
from studio.config import ROOT,DATA_DIR,MEDIA_DIR,SECRET,ADMIN_EMAIL,ADMIN_PASSWORD,PUBLIC_BASE_URL,SESSION_HTTPS_ONLY
from studio.db import init_db,SessionLocal,User,Brand,Asset,Campaign,Content,AgentRun,SocialConnection,Publication,WeeklyPlan,BrandMember
from studio.db import AccountState, LoginThrottle, AccessAudit
from studio.security import hash_password,verify_password,require_login,csrf_token,check_csrf
from studio.agents.registry import AGENTS
from studio.integrations.postiz import PostizClient,PostizError
from studio.agents.base import AgentContext
from studio.agents import strategist,researcher,scriptwriter,copywriter,designer,video_editor,quality,publisher,analyst
from jinja2 import Environment,FileSystemLoader,select_autoescape

TEMPLATE=Environment(loader=FileSystemLoader(ROOT/'studio'/'templates'),autoescape=select_autoescape(['html','xml']))

def conn(request:Request):
 db=SessionLocal()
 uid=request.session.get('user_id')
 if uid:
  user=db.get(User,uid)
  state=db.get(AccountState,uid)
  if not user or (state and (state.suspended or state.version!=request.session.get("version",0))):
   db.close();request.session.clear();raise HTTPException(401)
  request.state.role=user.role
  request.state.email=user.email
  if user.role!='owner':
   ids=tuple(db.scalars(select(BrandMember.brand_id).where(BrandMember.user_id==uid)).all())
   @event.listens_for(db,'do_orm_execute')
   def scope(state):
    if state.is_select:
     state.statement=state.statement.options(with_loader_criteria(Brand,Brand.id.in_(ids)),*(with_loader_criteria(model,model.brand_id.in_(ids)) for model in (Asset,Campaign,Content,AgentRun,SocialConnection,WeeklyPlan)))
   # Prevent direct identity-map bypass: this session has not loaded any tenant objects yet.

 try:yield db
 finally:db.close()

def seed(db):
 if not ADMIN_EMAIL or not ADMIN_PASSWORD or len(ADMIN_PASSWORD)<14 or ADMIN_PASSWORD.startswith('REPLACE_'):
  raise RuntimeError('Define ADMIN_EMAIL y ADMIN_PASSWORD de al menos 14 caracteres en .env')
 if not db.scalar(select(User).where(User.email==ADMIN_EMAIL)):
  db.add(User(email=ADMIN_EMAIL,password_hash=hash_password(ADMIN_PASSWORD),role='owner'));db.commit()

def verify_config():
 if len(SECRET)<32 or SECRET.startswith('REPLACE_'):
  raise RuntimeError('APP_SECRET debe ser aleatorio y tener al menos 32 caracteres')

@asynccontextmanager
async def lifespan(app):
 verify_config();init_db()
 with SessionLocal() as db:seed(db)
 yield

app=FastAPI(title='Eveliax Creative Studio',version='0.22.0',lifespan=lifespan,docs_url=None,redoc_url=None)
app.add_middleware(TrustedHostMiddleware,allowed_hosts=os.getenv('ALLOWED_HOSTS','localhost,127.0.0.1').split(','))
app.add_middleware(SessionMiddleware,secret_key=SECRET or 'dev-only-unsafe-please-configure',same_site='lax',https_only=SESSION_HTTPS_ONLY,max_age=3600*10)
app.mount('/static',StaticFiles(directory=str(ROOT/'studio'/'static')),name='static')

@app.middleware('http')
async def security_headers(request,call_next):
 response=await call_next(request)
 if not request.url.path.startswith('/static/'):
  response.headers['Cache-Control']='no-store'
 response.headers['X-Content-Type-Options']='nosniff'
 response.headers['Referrer-Policy']='strict-origin-when-cross-origin'
 response.headers['X-Frame-Options']='DENY'
 response.headers['Permissions-Policy']='camera=(), microphone=(), geolocation=()'
 response.headers['Content-Security-Policy']="default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'"
 return response

@app.get('/health')
def health():
 with SessionLocal() as db:db.execute(__import__('sqlalchemy').text('SELECT 1'))
 return {'status':'ok','service':'creative-studio'}

def require_owner(request):
 require_login(request)
 if getattr(request.state,'role',None)!='owner':raise HTTPException(403,'Solo administración')

def view(request,name,**kwargs):
 return HTMLResponse(TEMPLATE.get_template(name).render(request=request,user_id=request.session.get('user_id'),csrf=csrf_token(request),role=getattr(request.state,'role',None),email=getattr(request.state,'email',''),agents=AGENTS,**kwargs))

def redirect(path):return RedirectResponse(path,status_code=303)

def brand_or_404(db,id):
 obj=db.get(Brand,id)
 if not obj:raise HTTPException(404,'Marca no encontrada')
 return obj

def brand_logo_path(db,brand):
 if not brand.logo_asset_id:return None
 logo=db.scalar(select(Asset).where(Asset.id==brand.logo_asset_id,Asset.brand_id==brand.id))
 if logo:return MEDIA_DIR/logo.filename
 return None

def content_or_404(db,id):
 obj=db.get(Content,id)
 if not obj:raise HTTPException(404,'Contenido no encontrado')
 return obj

def slugify(name):
 s=re.sub('[^a-z0-9]+','-',name.lower()).strip('-')
 return s[:90] or 'marca'

@app.get('/login',response_class=HTMLResponse)
def login_page(request:Request):
 if request.session.get('user_id'):return redirect('/')
 return view(request,'login.html',error='')

@app.post('/login')
async def login(request:Request,db:Session=Depends(conn)):
 form=await request.form();check_csrf(request,form)
 email=str(form.get('email','')).strip().lower();password=str(form.get('password',''))
 import hashlib,time
 key=hashlib.sha256(email.encode()).hexdigest();now=int(time.time())
 throttle=db.get(LoginThrottle,key)
 if throttle and throttle.failures>=5 and throttle.until>now:
  return HTMLResponse('Demasiados intentos. Espera 15 minutos.',status_code=429)
 user=db.scalar(select(User).where(User.email==email))
 state=db.get(AccountState,user.id) if user else None
 if not user or len(password)>256 or not verify_password(password,user.password_hash) or (state and state.suspended):
  if not throttle:throttle=LoginThrottle(key=key,failures=0,until=0);db.add(throttle)
  if throttle.until<=now:throttle.failures=0
  throttle.failures+=1;throttle.until=now+900;db.commit()
  return view(request,'login.html',error='Correo o contraseña incorrectos')
 if throttle:db.delete(throttle)
 db.add(AccessAudit(user_id=user.id,actor_id=user.id,action='login'));db.commit()
 request.session.clear();request.session['user_id']=user.id;request.session['version']=state.version if state else 0;csrf_token(request)
 return redirect('/')

@app.post('/logout')
async def logout(request:Request):
 form=await request.form();check_csrf(request,form);request.session.clear();return redirect('/login')

@app.get('/',response_class=HTMLResponse)
def index(request:Request,db:Session=Depends(conn)):
 require_login(request)
 brands=db.scalars(select(Brand).order_by(Brand.created_at.desc())).all()
 content=db.scalars(select(Content).order_by(Content.created_at.desc()).limit(8)).all()
 stats={'brands':len(brands),'assets':db.scalar(select(func.count()).select_from(Asset)),'content':db.scalar(select(func.count()).select_from(Content)),'ready':db.scalar(select(func.count()).select_from(Content).where(Content.status=='approved'))}
 assets={a.id:a for a in db.scalars(select(Asset)).all()}
 return view(request,'dashboard.html',page='dashboard',brands=brands,content=content,stats=stats,assets=assets,active_brand=None)

@app.get('/brands',response_class=HTMLResponse)
def brands_page(request:Request,db:Session=Depends(conn)):
 require_login(request)
 return view(request,'brands.html',page='brands',brands=db.scalars(select(Brand).order_by(Brand.id.desc())).all())

@app.post('/brands')
async def create_brand(request:Request,db:Session=Depends(conn)):
 require_owner(request);f=await request.form();check_csrf(request,f)
 name=str(f.get('name','')).strip()[:120]
 if not name:raise HTTPException(422,'Nombre obligatorio')
 brand=Brand(name=name,slug=slugify(name)+'-'+secrets.token_hex(3),tagline=str(f.get('tagline',''))[:280],description=str(f.get('description',''))[:4000],tone='cercano, natural',primary='#C9F27A',secondary='#111317')
 db.add(brand);db.commit();return redirect(f'/brands/{brand.id}')

@app.get('/brands/{brand_id}',response_class=HTMLResponse)
def brand_page(brand_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);brand=brand_or_404(db,brand_id)
 assets=db.scalars(select(Asset).where(Asset.brand_id==brand_id).order_by(Asset.id.desc())).all()
 campaigns=db.scalars(select(Campaign).where(Campaign.brand_id==brand_id).order_by(Campaign.id.desc())).all()
 content=db.scalars(select(Content).where(Content.brand_id==brand_id).order_by(Content.id.desc())).all()
 runs=db.scalars(select(AgentRun).where(AgentRun.brand_id==brand_id).order_by(AgentRun.id.desc()).limit(12)).all()
 connections=db.scalars(select(SocialConnection).where(SocialConnection.brand_id==brand_id)).all()
 return view(request,'brand.html',page='brand',brand=brand,assets=assets,campaigns=campaigns,content=content,runs=runs,connections=connections,postiz_ready=postiz_configured())

@app.post('/brands/{brand_id}/update')
async def update_brand(brand_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);brand=brand_or_404(db,brand_id);f=await request.form();check_csrf(request,f)
 for field,limit in [('name',120),('tagline',280),('description',4000),('audience',500),('tone',400)]:
  setattr(brand,field,str(f.get(field,''))[:limit])
 for field in ['primary','secondary']:
  val=str(f.get(field,''))
  if re.fullmatch(r'#[0-9a-fA-F]{6}',val):setattr(brand,field,val)
 brand.autopilot_enabled=str(f.get('autopilot_enabled',''))=='on'
 for field in ['reels_week','stories_week']:
  try:setattr(brand,field,max(0,min(30,int(f.get(field,0)))))
  except (TypeError,ValueError):pass
 try:
  logo=int(f.get('logo_asset_id','0'))
  if not logo:brand.logo_asset_id=None
  elif db.scalar(select(Asset).where(Asset.id==logo,Asset.brand_id==brand.id)):brand.logo_asset_id=logo
 except (ValueError,TypeError):pass
 db.commit();return redirect(f'/brands/{brand_id}')

MAX_UPLOAD=12*1024*1024
@app.post('/brands/{brand_id}/assets')
async def upload_asset(brand_id:int,request:Request,file:UploadFile=File(...),db:Session=Depends(conn)):
 require_login(request);brand_or_404(db,brand_id)
 f=await request.form();check_csrf(request,f)
 data=await file.read(MAX_UPLOAD+1)
 if len(data)>MAX_UPLOAD:raise HTTPException(413,'El archivo supera 12 MB')
 try:
  im=Image.open(io.BytesIO(data))
  if im.format not in ('PNG','JPEG','WEBP') or im.width*im.height>45_000_000:raise ValueError('Formato o tamaño inválido')
  im.verify()
  im=Image.open(io.BytesIO(data));im=ImageOps.exif_transpose(im)
  if im.width*im.height>45_000_000:raise ValueError('Imagen demasiado grande')
  im.thumbnail((4000,4000),Image.Resampling.LANCZOS)
  if im.mode not in ('RGB','RGBA'):im=im.convert('RGB')
 except Exception:raise HTTPException(415,'Se aceptan fotografías PNG, JPEG y WebP válidas')
 filename=secrets.token_hex(16)+'.png';folder=MEDIA_DIR/str(brand_id)/'uploads';folder.mkdir(parents=True,exist_ok=True)
 im.save(folder/filename,format='PNG',optimize=True)
 asset=Asset(brand_id=brand_id,filename=str(Path(str(brand_id))/'uploads'/filename),media_type='image/png',size=(folder/filename).stat().st_size,kind=str(f.get('kind','photo'))[:30],original_name=Path(file.filename or '').name[:250]);db.add(asset);db.commit()
 return redirect(f'/brands/{brand_id}#assets')

@app.post('/brands/{brand_id}/generate-week')
async def generate_week(brand_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);brand=brand_or_404(db,brand_id)
 f=await request.form();check_csrf(request,f)
 if not brand.autopilot_enabled:raise HTTPException(409,'Activa primero la producción semanal')
 from studio.autopilot import run_weekly
 from starlette.concurrency import run_in_threadpool
 await run_in_threadpool(run_weekly,brand_id)
 return redirect(f'/studio?brand_id={brand_id}')

@app.get('/media/{asset_id}')
def media(asset_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);asset=db.get(Asset,asset_id)
 if not asset:raise HTTPException(404)
 path=(MEDIA_DIR/asset.filename).resolve()
 if not path.is_relative_to(MEDIA_DIR.resolve()) or not path.is_file():raise HTTPException(404)
 return FileResponse(path,media_type=asset.media_type,headers={'Cache-Control':'private, max-age=900'})

@app.get('/studio',response_class=HTMLResponse)
def studio_page(request:Request,brand_id:int|None=None,db:Session=Depends(conn)):
 require_login(request)
 brands=db.scalars(select(Brand).order_by(Brand.name)).all()
 brand=brand_or_404(db,brand_id) if brand_id else (brands[0] if brands else None)
 assets=db.scalars(select(Asset).where(Asset.brand_id==brand.id).order_by(Asset.id.desc())).all() if brand else []
 campaigns=db.scalars(select(Campaign).where(Campaign.brand_id==brand.id).order_by(Campaign.id.desc())).all() if brand else []
 items=db.scalars(select(Content).where(Content.brand_id==brand.id).order_by(Content.id.desc()).limit(30)).all() if brand else []
 return view(request,'studio.html',page='studio',brands=brands,brand=brand,assets=assets,campaigns=campaigns,content=items)

@app.post('/studio/create')
async def create_content(request:Request,db:Session=Depends(conn)):
 require_login(request);f=await request.form();check_csrf(request,f)
 brand=brand_or_404(db,int(f.get('brand_id',0)))
 kind=str(f.get('kind','story'))
 if kind not in ('reel','story','image','carousel'):raise HTTPException(422,'Formato no válido')
 asset=None
 if f.get('asset_id'):
  asset=db.scalar(select(Asset).where(Asset.id==int(f['asset_id']),Asset.brand_id==brand.id))
  if not asset:raise HTTPException(422,'Recurso de otra marca')
 title=str(f.get('title','')).strip()[:180]
 if not title:raise HTTPException(422,'Título obligatorio')
 headline=str(f.get('headline',title)).strip()[:200]
 content=Content(brand_id=brand.id,title=title,kind=kind,headline=headline,subline=str(f.get('subline',''))[:300],cta=str(f.get('cta','Descubre más'))[:120],caption=str(f.get('caption',''))[:3000],asset_id=asset.id if asset else None)
 db.add(content);db.commit()
 if kind in ('image','carousel'):
  from studio.feed_routes import initialize_feed
  initialize_feed(db,brand,content,asset,brand_logo_path(db,brand))
  return redirect(f'/content/{content.id}/feed')
 ctx=AgentContext(db,brand.id)
 try:
  photo=MEDIA_DIR/asset.filename if asset else None
  image=MEDIA_DIR/str(brand.id)/'generated'/f'{content.id}.png'
  designer.design(ctx,brand,content,photo,image,brand_logo_path(db,brand))
  if kind=='reel':
   path=video_editor.edit(ctx,brand,image,image.with_suffix('.mp4'))
  else:path=image
  quality.validate(ctx,path,kind)
  content.media_path=str(path.relative_to(MEDIA_DIR));db.commit()
 except Exception as exc:
  content.status='failed';db.commit();raise HTTPException(500,f'Error de renderizado: {str(exc)[:180]}')
 return redirect(f'/studio?brand_id={brand.id}')

@app.get('/export/{content_id}')
def export(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);content=content_or_404(db,content_id)
 path=(MEDIA_DIR/content.media_path).resolve()
 if not content.media_path or not path.is_relative_to(MEDIA_DIR.resolve()) or not path.is_file():raise HTTPException(404)
 return FileResponse(path,media_type='video/mp4' if content.kind=='reel' else ('image/jpeg' if path.suffix=='.jpg' else 'image/png'),filename=f'{content.id}-{content.kind}{path.suffix}')

@app.get('/preview/{content_id}')
def preview(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);content=content_or_404(db,content_id)
 path=(MEDIA_DIR/content.media_path).resolve()
 if not content.media_path or not path.is_relative_to(MEDIA_DIR.resolve()) or not path.is_file():raise HTTPException(404)
 return FileResponse(path,media_type='video/mp4' if content.kind=='reel' else ('image/jpeg' if path.suffix=='.jpg' else 'image/png'),headers={'Cache-Control':'private, max-age=900'})

@app.post('/content/{content_id}/status')
async def update_content_status(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);content=content_or_404(db,content_id);f=await request.form();check_csrf(request,f)
 nxt=str(f.get('status',''))
 allowed={'draft':{'approved'},'approved':{'draft','scheduled'},'scheduled':{'approved'}}
 if db.scalar(select(Publication).where(Publication.content_id==content.id)):raise HTTPException(409,'Contenido enviado externamente; gestiona el envío antes de modificarlo')
 if nxt not in allowed.get(content.status,set()):raise HTTPException(409,'Transición no permitida')
 if nxt=='scheduled':
  raw=str(f.get('scheduled_at',''))
  try:dt=datetime.fromisoformat(raw)
  except ValueError:raise HTTPException(422,'Fecha no válida')
  if dt.tzinfo is not None:dt=dt.astimezone(ZoneInfo('Europe/Madrid')).replace(tzinfo=None)
  if dt<datetime.now(ZoneInfo('Europe/Madrid')).replace(tzinfo=None):raise HTTPException(422,'Elige una fecha futura')
  content.scheduled_at=dt
 content.status=nxt;db.commit();return redirect('/calendar')

@app.get('/calendar',response_class=HTMLResponse)
def calendar(request:Request,db:Session=Depends(conn)):
 require_login(request)
 items=db.scalars(select(Content).order_by(Content.scheduled_at.asc(),Content.id.desc()).limit(200)).all()
 brands={b.id:b for b in db.scalars(select(Brand)).all()}
 return view(request,'calendar.html',page='calendar',items=items,brands=brands)

@app.get('/agents',response_class=HTMLResponse)
def agents_page(request:Request,db:Session=Depends(conn)):
 require_login(request)
 brands=db.scalars(select(Brand).order_by(Brand.name)).all()
 runs=db.scalars(select(AgentRun).order_by(AgentRun.id.desc()).limit(40)).all()
 return view(request,'agents.html',page='agents',brands=brands,runs=runs)

@app.post('/agents/plan')
async def plan(request:Request,db:Session=Depends(conn)):
 require_login(request);f=await request.form();check_csrf(request,f)
 brand=brand_or_404(db,int(f.get('brand_id',0)))
 count=max(1,min(12,int(f.get('count',4))))
 ctx=AgentContext(db,brand.id)
 ideas=strategist.plan(ctx,brand,str(f.get('brief',''))[:2000],count)
 ideas=researcher.enrich(ctx,ideas,brand)
 campaign=Campaign(brand_id=brand.id,name=f'Plan editorial · {datetime.now().strftime("%d/%m/%Y")}',objective='awareness',brief=str(f.get('brief',''))[:2000]);db.add(campaign);db.commit()
 for idea in ideas:
  script=scriptwriter.draft(ctx,brand,idea)
  script=copywriter.write(ctx,brand,idea,script)
  db.add(Content(brand_id=brand.id,campaign_id=campaign.id,title=idea['title'],kind=idea['kind'],headline=script['headline'],subline=script['subline'],cta=script['cta'],caption=script['caption'],status='idea'))
 db.commit();return redirect(f'/studio?brand_id={brand.id}')

@app.post('/content/{content_id}/produce')
async def produce_idea(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request);content=content_or_404(db,content_id);f=await request.form();check_csrf(request,f)
 if content.status not in ('idea','failed'):raise HTTPException(409,'Solo se puede producir una idea')
 brand=brand_or_404(db,content.brand_id)
 asset=db.scalar(select(Asset).where(Asset.id==int(f.get('asset_id',0)),Asset.brand_id==brand.id)) if f.get('asset_id') else None
 if asset:content.asset_id=asset.id
 ctx=AgentContext(db,brand.id)
 try:
  path=MEDIA_DIR/str(brand.id)/'generated'/f'{content.id}.png'
  designer.design(ctx,brand,content,MEDIA_DIR/asset.filename if asset else None,path,brand_logo_path(db,brand))
  if content.kind=='reel':path=video_editor.edit(ctx,brand,path,path.with_suffix('.mp4'))
  quality.validate(ctx,path,content.kind)
  content.media_path=str(path.relative_to(MEDIA_DIR));content.status='draft';db.commit()
 except Exception as exc:
  content.status='failed';db.commit();raise HTTPException(500,f'No se pudo producir: {str(exc)[:200]}')
 return redirect(f'/studio?brand_id={brand.id}')

@app.get('/settings',response_class=HTMLResponse)
def settings(request:Request,db:Session=Depends(conn)):
 require_owner(request)
 return view(request,'settings.html',page='settings',url=PUBLIC_BASE_URL,connections=db.scalars(select(SocialConnection)).all(),postiz_ready=postiz_configured())

@app.get('/api/v1/status')
def api_status(request:Request,db:Session=Depends(conn)):
 require_login(request)
 return {'brands':db.scalar(select(func.count()).select_from(Brand)),'assets':db.scalar(select(func.count()).select_from(Asset)),'content':db.scalar(select(func.count()).select_from(Content)),'publishing_enabled':postiz_configured(),'agents':[{'key':a.key,'mode':a.mode} for a in AGENTS]}

@app.get('/content/{content_id}/edit',response_class=HTMLResponse)
def edit_content_page(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request)
 content=content_or_404(db,content_id)
 brand=brand_or_404(db,content.brand_id)
 assets=db.scalars(select(Asset).where(Asset.brand_id==brand.id).order_by(Asset.id.desc())).all()
 connections=db.scalars(select(SocialConnection).where(SocialConnection.brand_id==brand.id,SocialConnection.status=='connected')).all()
 if content.kind in ('image','carousel'):return redirect(f'/content/{content.id}/feed')
 return view(request,'content_edit.html',page='studio',content=content,brand=brand,assets=assets,connections=connections,postiz_ready=postiz_configured())

@app.post('/content/{content_id}/edit')
async def edit_content(content_id:int,request:Request,db:Session=Depends(conn)):
 require_login(request)
 content=content_or_404(db,content_id)
 if content.status not in ('idea','draft','failed'):
  raise HTTPException(409,'Solo se puede editar un borrador o una idea; devuelve primero el contenido a borrador')
 brand=brand_or_404(db,content.brand_id)
 form=await request.form();check_csrf(request,form)
 for field,limit in [('title',180),('headline',200),('subline',300),('cta',120),('caption',3000)]:
  val=str(form.get(field,'')).strip()
  if field in ('title','headline') and not val:raise HTTPException(422,'Título y titular obligatorios')
  setattr(content,field,val[:limit])
 asset=None
 if form.get('asset_id'):
  try:
   asset_id=int(form.get('asset_id'))
  except ValueError:raise HTTPException(422,'Recurso no válido')
  asset=db.scalar(select(Asset).where(Asset.id==asset_id,Asset.brand_id==brand.id))
  if not asset:raise HTTPException(422,'Recurso no pertenece a esta marca')
 if content.kind in ('image','carousel'):
  # Metadata edits must not overwrite the first slide or its editable document.
  content.asset_id=asset.id if asset else None
  db.commit();return redirect(f'/content/{content.id}/feed')
 content.asset_id=asset.id if asset else None
 content.status='draft'
 db.commit()
 ctx=AgentContext(db,brand.id)
 try:
  image=MEDIA_DIR/str(brand.id)/'generated'/f'{content.id}.png'
  designer.design(ctx,brand,content,MEDIA_DIR/asset.filename if asset else None,image,brand_logo_path(db,brand))
  path=video_editor.edit(ctx,brand,image,image.with_suffix('.mp4')) if content.kind=='reel' else image
  quality.validate(ctx,path,content.kind)
  content.media_path=str(path.relative_to(MEDIA_DIR));db.commit()
 except Exception as exc:
  content.status='failed';db.commit();raise HTTPException(500,f'No se pudo regenerar: {str(exc)[:150]}')
 return redirect(f'/studio?brand_id={brand.id}')


def postiz_configured():
 return bool(os.getenv('ENABLE_SOCIAL_PUBLISHING','false').lower()=='true' and os.getenv('POSTIZ_API_KEY','').strip())

def make_postiz():
 if not postiz_configured():raise HTTPException(503,'La publicación Postiz no está configurada')
 return PostizClient(os.getenv('POSTIZ_BASE_URL','http://postiz:4007/public/v1'),os.getenv('POSTIZ_API_KEY',''))

@app.post('/brands/{brand_id}/social/connect')
async def connect_postiz(brand_id:int,request:Request,db:Session=Depends(conn)):
 require_owner(request);brand_or_404(db,brand_id)
 form=await request.form();check_csrf(request,form)
 platform=str(form.get('platform',''))
 integration_id=str(form.get('integration_id','')).strip()
 if platform not in ('instagram','facebook','tiktok') or not integration_id or len(integration_id)>200:
  raise HTTPException(422,'Plataforma o integración no válida')
 try:
  with make_postiz() as client:
   integration=client.verify_integration(integration_id,platform)
 except PostizError as exc:
  raise HTTPException(502,str(exc)[:230])
 existing=db.scalar(select(SocialConnection).where(SocialConnection.brand_id==brand_id,SocialConnection.platform==platform))
 if existing:
  existing.integration_id=integration['id']
  existing.display_name=integration.get('name','')[:160]
  existing.status='connected'
 else:
  db.add(SocialConnection(brand_id=brand_id,platform=platform,integration_id=integration['id'],display_name=integration.get('name','')[:160],status='connected'))
 db.commit()
 return redirect(f'/brands/{brand_id}#social')

@app.post('/content/{content_id}/schedule-social')
async def schedule_postiz(content_id:int,request:Request,db:Session=Depends(conn)):
 require_owner(request)
 content=content_or_404(db,content_id)
 if content.status not in ('approved','scheduled') or not content.media_path:
  raise HTTPException(409,'Solo se publican piezas generadas y aprobadas')
 form=await request.form();check_csrf(request,form)
 platforms=list(dict.fromkeys(form.getlist('platforms')))
 if not platforms or any(p not in ('instagram','facebook','tiktok') for p in platforms):
  raise HTTPException(422,'Selecciona una red social válida')
 if 'tiktok' in platforms and form.get('tiktok_confirm')!='on':
  raise HTTPException(422,'TikTok requiere consentimiento explícito para transferir el vídeo')
 if content.kind=='story' and 'tiktok' in platforms:
  raise HTTPException(422,'TikTok no admite este formato como story')
 try:
  raw=str(form.get('scheduled_at',''))
  # The entered date/time is interpreted in Europe/Madrid, with explicit timezone conversion.
  schedule_date=datetime.fromisoformat(raw).replace(tzinfo=ZoneInfo('Europe/Madrid'))
 except ValueError:
  raise HTTPException(422,'Fecha/hora de publicación incorrecta')
 if schedule_date<=datetime.now(ZoneInfo('Europe/Madrid'))+timedelta(minutes=5):
  raise HTTPException(422,'Programa una fecha con al menos cinco minutos de margen')
 path=(MEDIA_DIR/content.media_path).resolve()
 if not path.is_relative_to(MEDIA_DIR.resolve()) or not path.is_file():
  raise HTTPException(404,'Archivo audiovisual no disponible')
 mapped={x.platform:x for x in db.scalars(select(SocialConnection).where(SocialConnection.brand_id==content.brand_id,SocialConnection.status=='connected')).all()}
 if any(p not in mapped for p in platforms):
  raise HTTPException(409,'No todas las cuentas están conectadas y verificadas')
 if any(db.scalar(select(Publication).where(Publication.content_id==content.id,Publication.platform==p)) for p in platforms):
  raise HTTPException(409,'Ya existe un envío a una de las redes seleccionadas. Comprueba el estado antes de reintentar')
 try:
  with make_postiz() as client:
   verified={p:client.verify_integration(mapped[p].integration_id,p) for p in platforms}
   if content.kind=="carousel":
    from studio.feed_routes import get_slides
    paths=[(MEDIA_DIR/s.media_path).resolve() for s in get_slides(db,content)]
    if len(paths)<2 or any(not p.is_relative_to(MEDIA_DIR.resolve()) or not p.is_file() for p in paths):raise HTTPException(422,"Carrusel incompleto")
    uploaded=[client.upload(p) for p in paths]
   else: uploaded=client.upload(path)
   for platform in platforms:
    # Each remote request may succeed even if a later request fails; persist each accepted result immediately.
    publication=Publication(content_id=content.id,platform=platform,status='submission_unknown')
    db.add(publication);db.commit()
    result=client.schedule(verified[platform],uploaded,content.caption,content.title,content.kind,schedule_date)
    external_id=str(result[0].get('id','')) if isinstance(result,list) and result and isinstance(result[0],dict) else (str(result.get('id','')) if isinstance(result,dict) else '')
    publication.status='tiktok_manual_review' if platform=='tiktok' else 'submitted_to_postiz'
    publication.external_id=external_id
    db.commit()
 except PostizError as exc:
  raise HTTPException(502,str(exc)[:300])
 except Exception:
  # Never hide ambiguous network outcomes: an unknown request might have been accepted externally.
  raise HTTPException(502,'No se pudo confirmar la programación externa. Comprueba Postiz antes de reintentar')
 content.status='scheduled';content.scheduled_at=schedule_date
 db.commit()
 return redirect('/calendar')

@app.get('/api/v1/services')
def services_status(request:Request,db:Session=Depends(conn)):
 require_login(request)
 import httpx,shutil
 from studio.config import OLLAMA_URL,OLLAMA_MODEL
 result={'ffmpeg':bool(shutil.which('ffmpeg')),'espeak_ng':bool(shutil.which('espeak-ng')),'postiz_configured':postiz_configured(),'ollama_model_ready':False,'comfyui_configured':bool(os.getenv('COMFYUI_URL') and os.getenv('COMFYUI_WORKFLOW')),'searxng_configured':bool(os.getenv('SEARXNG_URL'))}
 try:
  r=httpx.get(OLLAMA_URL+'/api/tags',timeout=3);r.raise_for_status();result['ollama_model_ready']=any(m.get('name')==OLLAMA_MODEL for m in r.json().get('models',[]))
 except Exception:pass
 result['piper_ready']=bool(shutil.which('piper') and os.getenv('PIPER_MODEL') and Path(os.environ['PIPER_MODEL']).is_file())
 for key,env,suffix in [('comfyui_reachable','COMFYUI_URL','/system_stats'),('searxng_reachable','SEARXNG_URL','/healthz')]:
  result[key]=False
  if os.getenv(env):
   try: result[key]=httpx.get(os.environ[env].rstrip('/')+suffix,timeout=3).is_success
   except httpx.HTTPError: pass
 result['postiz_reachable']=False
 if postiz_configured():
  try:
   with make_postiz() as client: client.integrations()
   result['postiz_reachable']=True
  except Exception: pass
 return result

@app.get('/team')
def team(request:Request,db:Session=Depends(conn)):
 require_owner(request)
 return view(request,'team.html',page='settings',users=db.scalars(select(User)).all(),brands=db.scalars(select(Brand)).all(),members=db.scalars(select(BrandMember)).all(),states={x.user_id:x for x in db.scalars(select(AccountState))},audit=db.scalars(select(AccessAudit).order_by(AccessAudit.id.desc()).limit(30)).all())

@app.post('/team')
async def add_member(request:Request,db:Session=Depends(conn)):
 require_owner(request);f=await request.form();check_csrf(request,f)
 email=str(f.get('email','')).strip().lower();password=str(f.get('password',''))
 if not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',email) or len(email)>200 or not 14<=len(password)<=256:raise HTTPException(422,'Correo o contraseña inválidos')
 try:bid=int(f.get('brand_id',0))
 except ValueError:raise HTTPException(422)
 brand_or_404(db,bid)
 user=db.scalar(select(User).where(User.email==email))
 if user:raise HTTPException(409,'La cuenta ya existe')
 user=User(email=email,password_hash=hash_password(password),role='client');db.add(user);db.flush();db.add(BrandMember(user_id=user.id,brand_id=bid));db.commit()
 return redirect('/team')

@app.post('/team/revoke')
async def revoke_member(request:Request,db:Session=Depends(conn)):
 require_owner(request);f=await request.form();check_csrf(request,f)
 member=db.get(BrandMember,(int(f['user_id']),int(f['brand_id'])))
 if member:db.delete(member);db.commit()
 return redirect('/team')

from studio.feed_routes import router as feed_router
app.include_router(feed_router)

@app.get('/delivery/{path:path}')
def instagram_delivery(path:str,expiry:int,sig:str):
 import time,hmac
 from studio.integrations.meta import signature
 if expiry<int(time.time()) or expiry>int(time.time())+7200 or not hmac.compare_digest(sig,signature(path,expiry)):raise HTTPException(403)
 target=(MEDIA_DIR/path).resolve()
 if not target.is_relative_to(MEDIA_DIR.resolve()) or not target.is_file():raise HTTPException(404)
 return FileResponse(target)

@app.post('/content/{content_id}/schedule-instagram')
async def schedule_instagram(content_id:int,request:Request,db:Session=Depends(conn)):
 from studio.db import InstagramJob
 from studio.integrations.meta import credentials
 from sqlalchemy.exc import IntegrityError
 require_owner(request);c=content_or_404(db,content_id);f=await request.form();check_csrf(request,f)
 if c.status!='approved' or not c.media_path:raise HTTPException(409,'Aprueba la pieza primero')
 if not all(credentials(c.brand_id)) or not PUBLIC_BASE_URL.startswith('https://'):raise HTTPException(422,'Configura credenciales de la marca y HTTPS público')
 try:due=datetime.fromisoformat(str(f.get('scheduled_at',''))).replace(tzinfo=ZoneInfo('Europe/Madrid')).astimezone(timezone.utc)
 except ValueError:raise HTTPException(422,'Fecha inválida')
 if due<=datetime.now(timezone.utc):raise HTTPException(422,'Fecha pasada')
 db.add(InstagramJob(content_id=c.id,due=due));db.add(Publication(content_id=c.id,platform='instagram',status='queued'));c.status='scheduled';c.scheduled_at=due
 try:db.commit()
 except IntegrityError:db.rollback();raise HTTPException(409,'Ya existe una publicación Instagram')
 return redirect('/calendar')

from studio.operations_routes import router as operations_router
app.include_router(operations_router)

@app.post('/team/manage')
async def manage_account(request:Request,db:Session=Depends(conn)):
 require_owner(request);f=await request.form();check_csrf(request,f)
 try:uid=int(f.get('user_id',0))
 except ValueError:raise HTTPException(422)
 user=db.get(User,uid)
 if not user or user.role=='owner':raise HTTPException(404)
 action=str(f.get('action',''))
 state=db.get(AccountState,uid)
 if not state:state=AccountState(user_id=uid,suspended=False,version=0);db.add(state)
 if action=='suspend':state.suspended=True
 elif action=='reactivate':state.suspended=False
 elif action=='reset':
  password=str(f.get('password',''))
  if not 14<=len(password)<=256:raise HTTPException(422,'Contraseña inválida')
  user.password_hash=hash_password(password)
 elif action=='assign':
  try:bid=int(f.get('brand_id',0))
  except ValueError:raise HTTPException(422)
  brand_or_404(db,bid)
  if not db.get(BrandMember,(uid,bid)):db.add(BrandMember(user_id=uid,brand_id=bid))
 elif action!='revoke_sessions':raise HTTPException(422)
 state.version+=1
 db.add(AccessAudit(user_id=uid,actor_id=request.session['user_id'],action=action));db.commit()
 return redirect('/team')

@app.get('/account')
def account(request:Request,db:Session=Depends(conn)):
 require_login(request);return view(request,'account.html')

@app.post('/account')
async def account_password(request:Request,db:Session=Depends(conn)):
 require_login(request);f=await request.form();check_csrf(request,f)
 uid=request.session['user_id'];user=db.get(User,uid)
 old=str(f.get('old',''));new=str(f.get('password',''))
 if len(old)>256 or not verify_password(old,user.password_hash) or not 14<=len(new)<=256:raise HTTPException(422,'Contraseña incorrecta o inválida')
 state=db.get(AccountState,uid)
 if not state:state=AccountState(user_id=uid,suspended=False,version=0);db.add(state)
 state.version+=1;user.password_hash=hash_password(new)
 db.add(AccessAudit(user_id=uid,actor_id=uid,action='password_change'));db.commit();request.session.clear()
 return redirect('/login')
