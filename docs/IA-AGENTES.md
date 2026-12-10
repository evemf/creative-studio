# Agentes especializados (fase 3 de inteligencia)

## Qué es un agente
Una identidad (identificador, nombre, especialidad y, opcionalmente, su avatar de la oficina) con **versiones inmutables**
de su configuración:

| Elemento | Contenido |
|---|---|
| Instrucciones | El oficio del agente (8 000 caracteres como máximo) |
| Modelo | Uno de los modelos habilitados para la empresa (de plataforma o personalizados del cliente) + hasta 3 alternativas |
| Herramientas | Lista autorizada (ver abajo); cada una con su riesgo |
| Conocimiento y memoria | Tipos de fuente, memoria propia (`agent_key`), número de fragmentos, exclusión de fragmentos sospechosos |
| Permisos y autonomía | Iteraciones, llamadas a herramientas, segundos por tramo, herramientas que requieren aprobación, escritura en memoria |
| Calidad y entrega | Campos JSON con tipo, idioma, máximo de palabras, palabras obligatorias o prohibidas, citas obligatorias |

Varios agentes pueden compartir el mismo modelo base con instrucciones, herramientas y criterios distintos.
Editar crea una versión nueva (si la configuración cambia) y se puede volver a cualquier versión anterior.

## Herramientas reales
| Herramienta | Riesgo | Qué hace |
|---|---|---|
| `knowledge_search` | lectura | Búsqueda híbrida en el conocimiento de la empresa/marca/agente con citas `[S#]` |
| `remember` | escritura | Guarda una nota en la memoria del agente (si tiene permiso) |
| `web_search` | lectura | SearXNG propio; resultados sin verificar (contaminan la ejecución) |
| `brand_profile` | lectura | Nombre, contexto, colores, tipografías y perfil de la marca |
| `recent_publications` | lectura | Textos de publicaciones publicadas o programadas |
| `create_image` | coste | Encola una imagen en el motor autorizado: **siempre requiere aprobación** |
| `image_status` | lectura | Estado de un trabajo de imagen |
| `draft_publication` | escritura | Crea un borrador (nunca publica) |

## Ejecución
Bucle acotado. En cada iteración, el modelo asignado (API nativa de Ollama, JSON, sin razonamiento salvo que el modelo
personalizado lo active) decide entre usar una herramienta o entregar. Reglas:
- Solo herramientas autorizadas; entradas validadas por esquema (campos extra rechazados).
- Escritura o coste configurados para aprobación → la ejecución se detiene (`waiting_approval`) hasta que una persona apruebe o
  rechace. Las acciones con coste solo las aprueba administración. Un agente nunca autoriza gastos: los modelos de pago pasan por
  CostEngine/SpendGuard y la ejecución queda `blocked`.
- **Contaminación**: tras leer resultados web o contenido marcado como sospechoso, toda herramienta de escritura o coste pasa a
  requerir aprobación.
- La entrega se valida (campos, tipos, idioma por léxico, longitud, términos, citas que procedan de las búsquedas de esa ejecución);
  los fallos vuelven al modelo mientras queden iteraciones; si no, `needs_review`.
- Cada decisión, llamada y resultado se registra (`agent_run_steps`). La llamada a una herramienta se registra antes de ejecutarla:
  tras una caída, una escritura sin resultado no se repite. El worker que ejecuta mantiene un bloqueo ligado a su conexión; una
  ejecución huérfana se reanuda (3 intentos como máximo).
- Métricas por versión: ejecuciones, terminadas, a revisar, errores, duración, iteraciones, tokens.

## Pantalla
`ai-agents.php`: plantillas (estratega, investigador, redactor, guionista, director creativo, revisor), creación desde cero,
edición con versiones, encargos de prueba, aprobaciones, pasos detallados y rendimiento.

## Pruebas
- `tests/integration/agents.php`: 32 comprobaciones con modelo guionizado (declarado) y herramientas y datos reales.
- `tests/http/ai_agents.php`: roles, aprobaciones, aislamiento.
- `tests/integration/agents_real.php`: ejecución real con Ollama (bloqueada sin túnel).
