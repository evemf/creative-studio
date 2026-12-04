from datetime import datetime,timezone
from sqlalchemy import select,update
from studio.db import SessionLocal,InstagramJob,Content,Slide,Publication
from studio.integrations.meta import Instagram
from studio.config import MEDIA_DIR

def run_due():
    with SessionLocal() as db:
        ids=db.scalars(select(InstagramJob.id).where(InstagramJob.state=='queued',InstagramJob.due<=datetime.now(timezone.utc))).all()
    for jid in ids:
        with SessionLocal() as db:
            if db.execute(update(InstagramJob).where(InstagramJob.id==jid,InstagramJob.state=='queued').values(state='submission_unknown')).rowcount!=1:continue
            db.commit()
            job=db.get(InstagramJob,jid); c=db.get(Content,job.content_id)
            pub=db.scalar(select(Publication).where(Publication.content_id==c.id,Publication.platform=='instagram'))
            try:
                paths=[s.media_path for s in db.scalars(select(Slide).where(Slide.content_id==c.id).order_by(Slide.position))] if c.kind=='carousel' else [c.media_path]
                if not paths or any(not (MEDIA_DIR/p).resolve().is_relative_to(MEDIA_DIR.resolve()) or not (MEDIA_DIR/p).is_file() for p in paths):raise ValueError('Archivos ausentes')
                if c.kind=='story' and paths[0].endswith('.png'):
                    from PIL import Image
                    dest=(MEDIA_DIR/paths[0]).with_suffix('.instagram.jpg')
                    with Image.open(MEDIA_DIR/paths[0]) as im: im.convert('RGB').save(dest,'JPEG',quality=94)
                    paths=[str(dest.relative_to(MEDIA_DIR))]
                with Instagram(c.brand_id) as api: remote=api.publish(c.kind,paths,c.caption)
                job.external_id=pub.external_id=str(remote);job.state=pub.status='published';c.status='published'
            except Exception:
                job.state=pub.status='submission_unknown';pub.error='Verificar Instagram antes de reintentar; no se reenvía automáticamente.'
            db.commit()
