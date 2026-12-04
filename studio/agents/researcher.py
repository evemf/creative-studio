import json
from studio.agents.base import record
from studio.integrations.local_ai import search

def enrich(ctx,items,brand):
    try:
        sources=search(f'{brand.name} {brand.description[:200]} tendencias')
        for item in items: item['references']=sources or 'Brief de marca y recursos autorizados'
        record(ctx,'researcher','review_references',status='completed' if sources else 'fallback',detail=json.dumps(sources,ensure_ascii=False) if sources else 'Solo referencias locales')
    except Exception:
        for item in items: item['references']='Brief de marca y recursos autorizados'
        record(ctx,'researcher','review_references',status='fallback',detail='Buscador no disponible; solo referencias locales')
    return items
