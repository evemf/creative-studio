"""Read-only integrity checks. Never repair or delete customer data automatically."""
from sqlalchemy import text
from studio.db import engine
from studio.config import MEDIA_DIR

def audit():
    issues=[]
    with engine.connect() as c:
        if engine.dialect.name=='sqlite':
            issues.extend('SQLite FK: '+str(tuple(r)) for r in c.execute(text('PRAGMA foreign_key_check')))
            issues.extend('SQLite: '+r[0] for r in c.execute(text('PRAGMA integrity_check')) if r[0]!='ok')
        for name,sql in {
            'content asset':'SELECT c.id FROM content c LEFT JOIN assets a ON a.id=c.asset_id WHERE c.asset_id IS NOT NULL AND (a.id IS NULL OR a.brand_id<>c.brand_id)',
            'campaign':'SELECT c.id FROM content c LEFT JOIN campaigns a ON a.id=c.campaign_id WHERE c.campaign_id IS NOT NULL AND (a.id IS NULL OR a.brand_id<>c.brand_id)',
            'slide asset':'SELECT s.id FROM slides s JOIN content c ON c.id=s.content_id LEFT JOIN assets a ON a.id=s.asset_id WHERE s.asset_id IS NOT NULL AND (a.id IS NULL OR a.brand_id<>c.brand_id)',
            'brand logo':'SELECT b.id FROM brands b LEFT JOIN assets a ON a.id=b.logo_asset_id WHERE b.logo_asset_id IS NOT NULL AND (a.id IS NULL OR a.brand_id<>b.id)',
            'duplicate slide':'SELECT content_id FROM slides GROUP BY content_id,position HAVING count(*)>1',
        }.items():
            issues.extend(f'{name}: {r[0]}' for r in c.execute(text(sql)))
        for table,col in [('assets','filename'),('content','media_path'),('slides','media_path'),('design_revisions','media_path')]:
            for id,path in c.execute(text(f'SELECT id,{col} FROM {table} WHERE {col} IS NOT NULL AND {col} != \'\'')):
                p=(MEDIA_DIR/path).resolve()
                if not p.is_relative_to(MEDIA_DIR.resolve()) or not p.is_file():issues.append(f'{table}: {id}: missing or unsafe media')
    return issues

if __name__=='__main__':
    errors=audit()
    print('\n'.join(errors) if errors else 'Integrity audit: OK')
    raise SystemExit(bool(errors))
