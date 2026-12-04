from studio.agents.base import record

def preflight(ctx,content,platform):
 # No fake publication. Official OAuth, reviews and platform conditions are prerequisites.
 result={'ready':bool(content.media_path and content.status=='approved'), 'platform':platform,'published':False, 'reason':'Conector OAuth de publicación aún no habilitado'}
 record(ctx,'publisher','preflight',status='requires_configuration',detail=result['reason'])
 return result
