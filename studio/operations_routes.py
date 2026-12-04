import json
from fastapi import APIRouter,Request,Depends,HTTPException
from sqlalchemy import select,func
from studio.main import conn,view,redirect,brand_or_404,require_owner,require_login,check_csrf
from studio.db import BrandPolicy,Spend,InsightSnapshot,Publication,Content
from studio.vault import save
from studio.operations import refresh_insights
from studio.integrations.meta import credentials
from studio.config import PUBLIC_BASE_URL
from starlette.concurrency import run_in_threadpool
router=APIRouter()
@router.get('/brands/{bid}/operations')
def panel(bid:int,request:Request,db=Depends(conn)):
    require_login(request);brand=brand_or_404(db,bid);policy=db.get(BrandPolicy,bid)
    rows=db.execute(select(InsightSnapshot,Content).join(Publication,Publication.id==InsightSnapshot.publication_id).join(Content,Content.id==Publication.content_id).where(Content.brand_id==bid)).all()
    spend=db.execute(select(Spend.month,func.sum(Spend.cents)).where(Spend.brand_id==bid).group_by(Spend.month)).all()
    return view(request,'operations.html',page='brand',brand=brand,policy=policy,connected=all(credentials(bid)),spend=spend,metrics=[(c.title,json.loads(s.payload),s.updated_at) for s,c in rows])
@router.post('/brands/{bid}/operations')
async def settings(bid:int,request:Request,db=Depends(conn)):
    require_owner(request);brand_or_404(db,bid);f=await request.form();check_csrf(request,f)
    try:
        budget=int(f.get('budget_cents','0'));assert 0<=budget<=1000000
    except (ValueError,AssertionError):raise HTTPException(422,'Presupuesto inválido')
    uid=str(f.get('uid','')).strip();token=str(f.get('token','')).strip()
    if uid or token:
        try:save(db,bid,uid,token)
        except ValueError:raise HTTPException(422,'Credenciales inválidas')
    auto=f.get('auto_publish')=='on'
    if auto and (not all(credentials(bid)) or not PUBLIC_BASE_URL.startswith('https://')):raise HTTPException(422,'Configura Instagram y HTTPS antes de activar publicación automática')
    p=db.get(BrandPolicy,bid) or BrandPolicy(brand_id=bid);p.budget_cents=budget;p.auto_publish=auto;db.add(p);db.commit();return redirect(f'/brands/{bid}/operations')
@router.post('/brands/{bid}/insights')
async def insights(bid:int,request:Request,db=Depends(conn)):
    require_owner(request);brand_or_404(db,bid);check_csrf(request,await request.form())
    try:await run_in_threadpool(refresh_insights,db,bid)
    except Exception:raise HTTPException(502,'No se pudieron recuperar métricas; comprueba permisos y token')
    return redirect(f'/brands/{bid}/operations')
