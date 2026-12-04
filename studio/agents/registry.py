from dataclasses import dataclass

@dataclass(frozen=True)
class AgentDefinition:
 key:str
 name:str
 role:str
 description:str
 icon:str
 mode:str

AGENTS=[
 AgentDefinition('strategist','Estratega','Estrategia','Define el enfoque editorial y los objetivos de la campaña.','compass','local'),
 AgentDefinition('researcher','Investigador','Investigación','Estructura ideas a partir del brief y materiales suministrados.','search','local'),
 AgentDefinition('scriptwriter','Guionista','Narrativa','Redacta guiones, titulares y microhistorias.','pen-tool','ollama'),
 AgentDefinition('designer','Director de arte','Diseño','Produce composiciones fieles al Brand Kit.','palette','cpu'),
 AgentDefinition('video_editor','Editor audiovisual','Vídeo','Anima, monta y exporta piezas verticales.','clapperboard','ffmpeg'),
 AgentDefinition('copywriter','Copywriter','Textos','Propone copys y llamadas a la acción.','message-square','ollama'),
 AgentDefinition('quality','Supervisor de calidad','Verificación','Comprueba salidas, datos y formatos de publicación.','shield-check','local'),
 AgentDefinition('publisher','Publicador','Distribución','Prepara y valida publicaciones; no simula publicaciones reales.','send','external'),
 AgentDefinition('analyst','Analista','Analítica','Organiza histórico y métricas cuando las integraciones estén conectadas.','chart-line','external'),
]
