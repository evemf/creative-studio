from studio.agents.base import record

def write(ctx, brand, item, script):
    # Deterministic copy based only on brand context.
    script['caption'] = script.get('caption') or f"{script['headline']}\n\n{brand.tagline or brand.description}\n\n{script['cta']}.".strip()
    record(ctx, 'copywriter', 'copy', detail='Caption editable generado')
    return script
