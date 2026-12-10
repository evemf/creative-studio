# Conocimiento y memoria (fase 2 de inteligencia)

## Qué hace
- **Fuentes** (`knowledge_sources`): documento, manual de marca, recurso, ejemplo aprobado, preferencia y memoria.
  Ámbito dentro de un cliente: toda la empresa, una marca, y opcionalmente un agente (`agent_key`).
  Una consulta para la marca B y el agente X ve: empresa + marca B, y entre lo específico de agentes solo lo de X.
- **Formatos**: TXT, MD, CSV, HTML, DOCX y PDF con texto (`pdftotext` de poppler-utils, añadido a la imagen).
  Los PDF escaneados necesitan OCR, que no está disponible: se rechazan con ese motivo.
- **Fragmentos** (`knowledge_chunks`): ~900 caracteres con 150 de solapamiento, cortados en encabezados, párrafos
  o frases, con posición exacta (`char_start`/`char_end`) y encabezado de sección.
- **Embeddings**: Qwen3-Embedding (Apache-2.0) en el Ollama propio, `POST /api/embed` con 1024 dimensiones;
  las consultas llevan la instrucción recomendada por Qwen. Modelo configurable con `STUDIO_EMBEDDING_MODEL`
  (`qwen3-embedding:0.6b` por defecto o `:4b`); cambiarlo exige «Reindexar todo».
- **Recuperación híbrida**: similitud coseno + FULLTEXT de MariaDB, fusionadas por rango recíproco.
  Sin servicio de embeddings, la búsqueda funciona por palabras clave y lo indica (`mode: keyword`).
- **Sin duplicados**: contenido idéntico en el mismo ámbito no se vuelve a añadir; al editar sube la versión y
  se reindexan solo los fragmentos cambiados (los vectores de fragmentos idénticos se reutilizan por huella).
  Eliminar borra fuente y fragmentos.
- **Citas verificables**: cada resultado lleva `[S<fuente>#<fragmento>]`; `knowledge_verify_citations()` separa las
  citas válidas de las inventadas.
- **Instrucciones maliciosas**: frases que intentan dar órdenes (es/ca/en) marcan fuente y fragmento; el bloque de
  contexto los delimita como datos con aviso y pueden excluirse (`exclude_suspicious`).
- **Señales existentes**: el worker importa las notas de `agent_memory` como memoria del agente y los textos de
  publicaciones publicadas o programadas como ejemplos aprobados, sin duplicarlos.
- **Compatibilidad**: `StudioKnowledge::retrieve/add` (asistente y orquestador) usan ahora la búsqueda híbrida;
  los documentos antiguos se importan en la migración.

## Seguridad (revisión del 10/12/2026)
- **Aislamiento**: toda consulta filtra por `tenant_id` (también la reutilización de vectores); una marca o agente
  ajenos, claves de agente malformadas o tipos inventados no amplían el ámbito. Pruebas: `tests/integration/knowledge_security.php`.
- **Instrucciones incrustadas**: el texto se guarda en NFC sin caracteres invisibles ni de control bidireccional, y se
  analiza en NFKC (detecta anchos completos y caracteres de ancho cero). Patrones en ca/es/en para órdenes, cambio de rol,
  revelación de secretos, tokens de chat (`<|im_start|>`, `[INST]`) y exfiltración por imagen Markdown con parámetros.
  Corpus de prueba: 14 ataques detectados y 0 falsos positivos en 8 textos benignos (no es una garantía absoluta:
  la detección marca y avisa; el contenido siempre se entrega al modelo como datos delimitados).
- **Texto oculto**: en HTML se descartan `script`, `style`, `hidden`, `aria-hidden`, `display:none`, `visibility:hidden`
  y `font-size:0`; en DOCX, las ejecuciones con `<w:vanish/>`.
- **Bloque de contexto**: limitado a 7 000 caracteres; los delimitadores no se pueden cerrar desde un documento y las
  citas con forma `[S#]` dentro del texto se neutralizan (un documento no puede falsificar citas).
- **Archivos**: tamaño descomprimido del DOCX comprobado antes de descomprimir (bomba zip rechazada sin expandirse);
  salida de `pdftotext` limitada a 8 MB y 60 s.
- **Permisos**: la pantalla exige rol editor; reindexar todo, administración. La memoria de un agente solo se recupera
  cuando la consulta es de ese agente.

## Indexación
- **Incremental e idempotente**: `indexed_sha256` + `indexed_model` (modelo@dimensión). Mismo contenido y modelo → no se
  recalcula nada ni se reescriben filas. Mismo contenido con otro modelo → vectores actualizados en el sitio. Contenido
  nuevo → reconstrucción en una transacción reutilizando los vectores de fragmentos idénticos.
- **No bloquea al cliente**: las fuentes de hasta 200 KB se fragmentan en la petición (palabras clave al instante); las
  mayores y todos los embeddings los hace el worker. El botón «Indexar pendientes» trabaja como máximo 15 s.
- **Recuperable**: bloqueo por fuente compartido entre petición y worker; los embeddings se calculan fuera de la
  transacción; un fallo reintenta con espera exponencial y queda en `failed` al tercer intento, sin vectores parciales.
  Una fuente fallida o pendiente sigue encontrándose con su último texto indexado (marcado `stale`).
- **Fragmentación lineal**: 2 MB de texto en menos de 3 s con posiciones exactas.

## Rendimiento (búsqueda semántica en dos fases)
1. Prefiltro con 1 bit por dimensión (128 bytes para 1024 dimensiones, 320 para 2560) recorrido en lotes de 2 000 filas,
   distancia de Hamming con XOR de cadenas y `count_chars` (en C).
2. Coseno exacto solo para los 200 mejores candidatos.

`php bin/knowledge-bench.php N` (solo contra la base `*_test`, vectores sintéticos agrupados):

| Fragmentos | Carga completa (anterior) | Dos fases | recall@10 |
|---|---|---|---|
| 5 000 | 2,0 s · 46 MB | 0,24 s · 3,0 MB | 1,00 |
| 20 000 | 11,0 s · 185 MB | 2,2 s · 2,9 MB | 1,00 |

La memoria ya no crece con el número de fragmentos. El tiempo sigue siendo lineal: por encima de ~50 000 fragmentos por
marca conviene un índice vectorial (p. ej. MariaDB 11.7 `VECTOR`).

## Modelos y dimensiones
| Variante | Dimensión | Uso |
|---|---|---|
| `qwen3-embedding:0.6b` | 1024 (nativa) | Por defecto, rápido en CPU |
| `qwen3-embedding:4b` | 2560 (nativa) | Máxima calidad |
| `qwen3-embedding:4b` | 1024 (truncado MRL) | Calidad del 4B con almacenamiento de 1024 |

Configuración: `STUDIO_EMBEDDING_MODEL` y `STUDIO_EMBEDDING_DIMENSIONS`. Los vectores solo se comparan con los del mismo
modelo y dimensión; cambiar cualquiera de los dos exige «Reindexar» (actualización en el sitio, sin reconstruir fragmentos).

## Verificación real en Contabo (pendiente de ejecutar por la propietaria)
Nunca contra la base de producción: las pruebas usan solo la base desechable `*_test` (el arranque de pruebas lo impone).

```sh
# 1. Desde WSL, túnel temporal solo en 127.0.0.1 (comprueba que Ollama no tiene puertos públicos y se niega si los tiene):
bash bin/ollama-tunnel.sh usuario@contabo 11434
# 2. En otra terminal de WSL (solo lectura sobre Ollama):
STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php bin/ollama-check.php
# 3. Prueba real de embeddings (0.6b@1024, 4b@2560, 4b@1024) sobre la base de pruebas local:
STUDIO_TEST_DSN='mysql:host=127.0.0.1;port=3307;dbname=studio_test;charset=utf8mb4' STUDIO_TEST_USER=studio STUDIO_TEST_PASS=studio_pw \
STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php tests/integration/knowledge_real.php
# Alternativa dentro del contenedor web de Coolify (usa http://eveliax-ollama:11434, sin túnel):
php bin/ollama-check.php            # añade --record para guardar latencias en model_evaluations
```
