from studio.agents.base import record

def summarize(ctx,published):
 record(ctx,'analyst','summary',status='requires_configuration',detail='Pendiente de permisos de lectura de estadísticas')
 return {'published':published,'metrics_connected':False}
