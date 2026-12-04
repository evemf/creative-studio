from fastapi import APIRouter, Request, Depends, HTTPException
from fastapi.responses import FileResponse
from sqlalchemy import select
from studio.db import Slide, Asset, Publication, SocialConnection
from studio.config import MEDIA_DIR
from studio.creative.feed import render_feed
from studio.main import conn, require_login, check_csrf, content_or_404, brand_or_404, brand_logo_path, view, redirect, postiz_configured
router=APIRouter()

def archive_design(db,slide):
    from studio.db import SlideDesign, DesignRevision
    saved=db.get(SlideDesign,slide.id)
    if saved or slide.media_path:
        db.add(DesignRevision(slide_id=slide.id,document=saved.document if saved else '',media_path=slide.media_path))


def draw(brand,content,slide,asset,logo):
    path=MEDIA_DIR/str(brand.id)/'generated'/f'{content.id}-slide-{slide.position}-{__import__("uuid").uuid4().hex}.jpg'
    render_feed(brand,slide.headline,slide.body,MEDIA_DIR/asset.filename if asset else None,path,logo,slide.position if content.kind=='carousel' else None)
    slide.media_path=str(path.relative_to(MEDIA_DIR))
    if slide.position==1: content.media_path=slide.media_path

def initialize_feed(db,brand,content,asset,logo):
    for i in range(1,6 if content.kind=='carousel' else 2):
        slide=Slide(content_id=content.id,position=i,headline=content.headline if i==1 else '',body=content.subline if i==1 else '',asset_id=asset.id if asset else None)
        draw(brand,content,slide,asset,logo);db.add(slide)
    db.commit()

def get_slides(db,c):return db.scalars(select(Slide).where(Slide.content_id==c.id).order_by(Slide.position)).all()

@router.get('/content/{cid}/feed')
def editor(cid:int,request:Request,db=Depends(conn)):
    require_login(request);c=content_or_404(db,cid);b=brand_or_404(db,c.brand_id)
    if c.kind not in ('image','carousel'):raise HTTPException(404)
    return view(request,'feed.html',page='studio',content=c,brand=b,slides=get_slides(db,c),postiz_ready=postiz_configured(),connections=db.scalars(select(SocialConnection).where(SocialConnection.brand_id==b.id,SocialConnection.status=='connected')).all(),assets=db.scalars(select(Asset).where(Asset.brand_id==b.id)).all())

@router.get('/content/{cid}/slides/{sid}')
def preview(cid:int,sid:int,request:Request,db=Depends(conn)):
    require_login(request);c=content_or_404(db,cid);s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==c.id))
    if not s:raise HTTPException(404)
    return FileResponse(MEDIA_DIR/s.media_path,media_type='image/jpeg')

@router.post('/content/{cid}/slides/{sid}')
async def edit(cid:int,sid:int,request:Request,db=Depends(conn)):
    require_login(request);c=content_or_404(db,cid);b=brand_or_404(db,c.brand_id);f=await request.form();check_csrf(request,f)
    if c.status!='draft' or db.scalar(select(Publication).where(Publication.content_id==cid)):raise HTTPException(409)
    s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==cid))
    if not s:raise HTTPException(404)
    asset=None
    if f.get('asset_id'):
        asset=db.scalar(select(Asset).where(Asset.id==int(f['asset_id']),Asset.brand_id==b.id))
        if not asset:raise HTTPException(422)
    s.headline=str(f.get('headline',''))[:200];s.body=str(f.get('body',''))[:300];s.asset_id=asset.id if asset else None
    from studio.db import SlideDesign
    archive_design(db,s)
    old=db.get(SlideDesign,s.id)
    if old:db.delete(old)
    draw(b,c,s,asset,brand_logo_path(db,b));db.commit();return redirect(f'/content/{cid}/feed')

@router.get('/content/{cid}/slides/{sid}/design')
def design(cid:int,sid:int,request:Request,db=Depends(conn)):
    import json
    from studio.db import SlideDesign
    require_login(request); c=content_or_404(db,cid); b=brand_or_404(db,c.brand_id)
    s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==cid))
    if not s:raise HTTPException(404)
    saved=db.get(SlideDesign,sid)
    doc=json.loads(saved.document) if saved else {'background':b.secondary,'layers':[{'kind':'text','x':64,'y':800,'w':952,'h':300,'text':s.headline,'size':76,'bold':True,'color':'#ffffff'}]}
    from studio.db import DesignRevision
    revisions=db.scalars(select(DesignRevision).where(DesignRevision.slide_id==sid).order_by(DesignRevision.id.desc()).limit(30)).all()
    return view(request,'design.html',page='studio',content=c,slide=s,document=doc,revisions=revisions,assets=db.scalars(select(Asset).where(Asset.brand_id==b.id)).all())

@router.post('/content/{cid}/slides/{sid}/design')
async def save_design(cid:int,sid:int,request:Request,db=Depends(conn)):
    import json,uuid
    from studio.db import SlideDesign
    from studio.creative.layers import render_layers
    require_login(request);c=content_or_404(db,cid);f=await request.form();check_csrf(request,f)
    if c.status!='draft' or db.scalar(select(Publication).where(Publication.content_id==cid)):raise HTTPException(409)
    s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==cid))
    if not s:raise HTTPException(404)
    def asset_path(aid):
        a=db.scalar(select(Asset).where(Asset.id==aid,Asset.brand_id==c.brand_id))
        if not a:raise ValueError('Recurso no autorizado')
        return MEDIA_DIR/a.filename
    path=MEDIA_DIR/str(c.brand_id)/'generated'/f'{cid}-{sid}-{uuid.uuid4().hex}.jpg';path.parent.mkdir(parents=True,exist_ok=True)
    try:
        raw=str(f.get('document',''))
        if len(raw)>50000:raise ValueError('Documento demasiado grande')
        doc=json.loads(raw);render_layers(doc['layers'],doc['background'],path,asset_path)
    except (ValueError,TypeError,KeyError,OSError,OverflowError):
        path.unlink(missing_ok=True);raise HTTPException(422,'Diseño inválido')
    archive_design(db,s)
    saved=db.get(SlideDesign,sid)
    if saved:saved.document=raw
    else:db.add(SlideDesign(slide_id=sid,document=raw))
    s.media_path=str(path.relative_to(MEDIA_DIR))
    if s.position==1:c.media_path=s.media_path
    db.commit();return redirect(f'/content/{cid}/slides/{sid}/design')

@router.post('/content/{cid}/slides/{sid}/compose')
async def compose_slide(cid:int,sid:int,request:Request,db=Depends(conn)):
    import json,uuid
    from studio.db import SlideDesign
    from studio.creative.art_direction import compose
    from studio.creative.layers import render_layers
    require_login(request);c=content_or_404(db,cid);b=brand_or_404(db,c.brand_id);f=await request.form();check_csrf(request,f)
    if c.status!='draft' or db.scalar(select(Publication).where(Publication.content_id==cid)):raise HTTPException(409)
    s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==cid))
    if not s:raise HTTPException(404)
    style=str(f.get('style','editorial'))
    if style not in ('editorial','poster','split'):raise HTTPException(422)
    def asset_path(aid):
        a=db.scalar(select(Asset).where(Asset.id==aid,Asset.brand_id==b.id))
        if not a:raise ValueError('Recurso no autorizado')
        return MEDIA_DIR/a.filename
    doc=compose(b,s.headline or c.headline,s.body or c.subline,s.asset_id,style,s.position)
    path=MEDIA_DIR/str(b.id)/'generated'/f'{cid}-{sid}-{uuid.uuid4().hex}.jpg';path.parent.mkdir(parents=True,exist_ok=True)
    try:render_layers(doc['layers'],doc['background'],path,asset_path)
    except (ValueError,OSError):
        path.unlink(missing_ok=True);raise HTTPException(422,'No se pudo componer el diseño')
    archive_design(db,s)
    saved=db.get(SlideDesign,sid)
    if saved:saved.document=json.dumps(doc)
    else:db.add(SlideDesign(slide_id=sid,document=json.dumps(doc)))
    s.media_path=str(path.relative_to(MEDIA_DIR))
    if s.position==1:c.media_path=s.media_path
    db.commit();return redirect(f'/content/{cid}/slides/{sid}/design')

@router.post('/content/{cid}/slides/{sid}/restore/{rid}')
async def restore_design(cid:int,sid:int,rid:int,request:Request,db=Depends(conn)):
    from studio.db import DesignRevision, SlideDesign
    require_login(request);c=content_or_404(db,cid);check_csrf(request,await request.form())
    if c.status!='draft' or db.scalar(select(Publication).where(Publication.content_id==cid)):raise HTTPException(409)
    s=db.scalar(select(Slide).where(Slide.id==sid,Slide.content_id==cid))
    r=db.scalar(select(DesignRevision).where(DesignRevision.id==rid,DesignRevision.slide_id==sid)) if s else None
    if not r:raise HTTPException(404)
    path=(MEDIA_DIR/r.media_path).resolve()
    if not path.is_relative_to((MEDIA_DIR/str(c.brand_id)).resolve()) or not path.is_file():raise HTTPException(409,'Archivo no disponible')
    archive_design(db,s)
    saved=db.get(SlideDesign,sid)
    if r.document:
        if saved:saved.document=r.document
        else:db.add(SlideDesign(slide_id=sid,document=r.document))
    elif saved:db.delete(saved)
    s.media_path=r.media_path
    if s.position==1:c.media_path=s.media_path
    db.commit();return redirect(f'/content/{cid}/slides/{sid}/design')
