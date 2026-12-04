"""Weekly creative draft generation. No third-party posting takes place here."""
from datetime import datetime, timedelta, timezone
from pathlib import Path
from sqlalchemy import select
from sqlalchemy.exc import IntegrityError
from studio.db import SessionLocal, Brand, Asset, Campaign, Content, WeeklyPlan, BrandPolicy, InstagramJob, Publication
from studio.config import MEDIA_DIR
from studio.agents.base import AgentContext, record
from studio.agents import strategist, researcher, scriptwriter, copywriter, designer, video_editor, quality


def run_weekly(brand_id: int, year_week: str | None = None):
    year_week = year_week or datetime.now().strftime('%G-W%V')
    with SessionLocal() as db:
        brand=db.get(Brand,brand_id)
        if not brand or not brand.autopilot_enabled:
            return {'state':'skipped','reason':'Autopilot no habilitado'}
        previous=db.scalar(select(WeeklyPlan).where(WeeklyPlan.brand_id==brand_id, WeeklyPlan.year_week==year_week))
        if previous:
            return {'state':'already_planned','status':previous.status}
        week=WeeklyPlan(brand_id=brand_id,year_week=year_week,status='running')
        db.add(week)
        try:db.commit()
        except IntegrityError:
            db.rollback()
            return {'state':'already_planned'}
        ctx=AgentContext(db,brand_id)
        try:
            reels=min(brand.reels_week,30)
            stories=min(brand.stories_week,30)
            plan=strategist.plan(ctx,brand,brand.description or brand.tagline,max(1,reels+stories)) if reels+stories else []
            plan=researcher.enrich(ctx,plan,brand)
            campaign=Campaign(brand_id=brand_id,name=f'Editorial {year_week}',objective='awareness',brief=f'Producción semanal automática, semana {year_week}')
            db.add(campaign);db.commit()
            assets=db.scalars(select(Asset).where(Asset.brand_id==brand_id,Asset.kind.in_(['photo','product'])).order_by(Asset.id)).all()
            logos=db.scalars(select(Asset).where(Asset.brand_id==brand_id,Asset.id==brand.logo_asset_id)).all() if brand.logo_asset_id else []
            logo=MEDIA_DIR/logos[0].filename if logos else None
            created=0
            for i, idea in enumerate(plan):
                kind='reel' if i<reels else 'story'
                script=copywriter.write(ctx,brand,idea,scriptwriter.draft(ctx,brand,idea))
                photo=assets[i%len(assets)] if assets else None
                content=Content(brand_id=brand_id,campaign_id=campaign.id,title=idea['title'],kind=kind,headline=script['headline'],subline=script['subline'],cta=script['cta'],caption=script['caption'],asset_id=photo.id if photo else None,status='draft')
                db.add(content);db.commit()
                try:
                    image=MEDIA_DIR/str(brand_id)/'generated'/f'{content.id}.png'
                    designer.design(ctx,brand,content,MEDIA_DIR/photo.filename if photo else None,image,logo)
                    path=video_editor.edit(ctx,brand,image,image.with_suffix('.mp4')) if kind=='reel' else image
                    quality.validate(ctx,path,kind)
                    content.media_path=str(path.relative_to(MEDIA_DIR))
                    policy=db.get(BrandPolicy,brand_id)
                    if policy and policy.auto_publish:
                        from studio.integrations.meta import credentials
                        from studio.config import PUBLIC_BASE_URL
                        if all(credentials(brand_id)) and PUBLIC_BASE_URL.startswith('https://'):
                            due=datetime.now(timezone.utc)+timedelta(hours=1+i*3)
                            content.status='scheduled';content.scheduled_at=due
                            db.add(InstagramJob(content_id=content.id,due=due));db.add(Publication(content_id=content.id,platform='instagram',status='queued'))
                    db.commit();created+=1
                except Exception as exc:
                    content.status='failed';db.commit()
                    record(ctx,'quality','weekly_render',status='failed',detail=f'Item {content.id}: {str(exc)[:250]}')
            week.status='completed' if created==len(plan) else 'partial'
            week.detail=f'Piezas generadas {created}/{len(plan)}. La distribución depende de la política de la marca.'
            db.commit()
            return {'state':week.status,'created':created,'total':len(plan)}
        except Exception as exc:
            db.rollback()
            saved=db.get(WeeklyPlan,week.id)
            if saved:
                saved.status='failed';saved.detail=str(exc)[:500];db.commit()
            raise


def run_all():
    with SessionLocal() as db:
        brands=[b.id for b in db.scalars(select(Brand).where(Brand.autopilot_enabled==True)).all()]
    results={}
    for bid in brands:
        try: results[str(bid)]=run_weekly(bid)
        except Exception: results[str(bid)]={"state":"failed"}
    return results
