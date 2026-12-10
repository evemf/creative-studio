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

## Rendimiento y límites
La similitud se calcula en PHP sobre los vectores del ámbito (hasta 20 000 fragmentos por consulta). Es suficiente
para cientos de documentos por marca; más allá conviene un índice vectorial (p. ej. MariaDB 11.7 con `VECTOR`).

## Verificación real pendiente (Contabo)
```sh
# En Contabo: comprobar que los modelos existen y que Ollama no escucha en una IP pública
docker exec eveliax-ollama ollama list | grep qwen3-embedding
ss -ltnp | grep 11434            # debe ser 127.0.0.1 o la red Docker, nunca 0.0.0.0 publicado
# Desde WSL, con túnel SSH (sin exponer Ollama):
ssh -N -L 11434:127.0.0.1:11434 usuario@contabo    # si Ollama publica en el loopback del host
STUDIO_TEST_DSN=... STUDIO_TEST_OLLAMA_URL=http://127.0.0.1:11434 php tests/integration/knowledge_real.php
# En el contenedor web: indexar y comprobar
php bin/migrate.php && php bin/worker.php
```
