import json
from datetime import datetime,timezone
from sqlalchemy import select,func,update
from studio.db import BrandPolicy,Spend,SessionLocal,Publication,Content,InsightSnapshot
from studio.integrations.meta import Instagram

def reserve(brand_id,cents):
    if not isinstance(cents,int) or cents<=0: raise ValueError('Coste inválido')
    month=datetime.now(timezone.utc).strftime('%Y-%m')
    with SessionLocal() as db:
        # Write lock serializes reservations on SQLite; row lock on PostgreSQL.
        db.execute(update(BrandPolicy).where(BrandPolicy.brand_id==brand_id).values(budget_cents=BrandPolicy.budget_cents))
        policy=db.get(BrandPolicy,brand_id)
        used=db.scalar(select(func.coalesce(func.sum(Spend.cents),0)).where(Spend.brand_id==brand_id,Spend.month==month))
        if not policy or used+cents>policy.budget_cents: raise ValueError('Presupuesto agotado o no configurado')
        item=Spend(brand_id=brand_id,month=month,cents=cents);db.add(item);db.commit();return item.id

def refresh_insights(db,brand_id):
    pubs=db.execute(select(Publication,Content).join(Content,Content.id==Publication.content_id).where(Content.brand_id==brand_id,Publication.platform=='instagram',Publication.status=='published')).all()
    count=0
    with Instagram(brand_id) as api:
        for pub,content in pubs:
            if not pub.external_id.isdigit():continue
            result=api.call('GET',pub.external_id,fields='id,media_type,permalink,like_count,comments_count,timestamp')
            row=db.get(InsightSnapshot,pub.id) or InsightSnapshot(publication_id=pub.id)
            row.payload=json.dumps({k:result[k] for k in ('like_count','comments_count','media_type','timestamp','permalink') if k in result});row.updated_at=datetime.now(timezone.utc);db.add(row);db.commit();count+=1
    return count
