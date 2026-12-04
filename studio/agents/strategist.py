from studio.agents.base import record

def plan(ctx,brand,brief,count):
 count=max(1,min(60,int(count)))
 subjects=[f'{brand.name}: una nueva mirada', 'Detrás de cada detalle', 'Lo que nos hace diferentes', 'Una historia para contar', 'Una idea que merece compartirse','De la inspiración a la realidad','El detalle importa']
 items=[]
 for i in range(count):
  items.append({'title':subjects[i%len(subjects)],'kind':'reel' if i%2==0 else 'story','objective':'notoriedad','angle':brief.strip() or brand.description or brand.tagline})
 record(ctx,'strategist','plan',detail=f'{count} piezas planificadas')
 return items
