# Modelos personalizados (fase 1 de inteligencia)

## Qué es y qué no es

| Método | Qué cambia | Pesos | Estado en Creative Studio |
|---|---|---|---|
| Instrucciones (Modelfile) | `SYSTEM`, `PARAMETER` y razonamiento | Los del modelo base: Ollama reutiliza sus capas (`using already created layer`) | Implementado |
| Instrucciones + RAG | Lo anterior + fragmentos recuperados del conocimiento en cada petición | Los del modelo base | Fase 2 |
| Adaptador LoRA | `ADAPTER` entrenado fuera de la plataforma | Base + adaptador | Modelfile generado; la importación la hace el operador en el host y la plataforma la verifica con `/api/show` |
| Entrenamiento completo | — | — | No disponible (no hay canal de entrenamiento con GPU) |

Un modelo personalizado **no es un modelo reentrenado**. La interfaz y el registro (`ai_models.notes`) lo indican.

## Funcionamiento

- Definición editable (`custom_models`) → **versiones inmutables** (`custom_model_versions`), cada una un modelo de Ollama
  `studio/t<cliente>-<identificador>:v<n>` creado con `POST /api/create {from, system, parameters}`.
- Reconstruir con la misma configuración no crea versión nueva (huella SHA-256 del Modelfile y del razonamiento).
- Solo la versión activa está habilitada; las anteriores se pueden reactivar; retirar borra todas las versiones de Ollama
  (el modelo base nunca se toca).
- Propiedad: `ai_models.owner_tenant_id`. Un modelo de cliente nunca se ofrece a otro cliente, ni siquiera pidiéndolo por id.
  Los modelos personalizados no se eligen automáticamente para tareas genéricas: se usan cuando se asignan explícitamente
  (`IntelligenceEngine::run(..., $only)`), como harán los agentes (fase 3).
- Inferencia con la **API nativa de Ollama** (`/api/chat`): `format: json`, `think` (desactivado, bajo, medio, alto) y
  `keep_alive`. Como un mensaje `system` en la petición sustituye al `SYSTEM` del Modelfile, las instrucciones del modelo
  personalizado se envían primero y las de la tarea después.
- Bases permitidas: modelos Ollama registrados, habilitados, autoalojados y con licencia comercial (hoy `qwen3.5:9b` y
  `qwen3.5:4b`, Apache-2.0, verificados en sus fichas de Hugging Face el 10/12/2026).
- Evaluación: casos definidos por el usuario (idioma, máximo de palabras, debe incluir / evitar) ejecutados contra la
  versión activa a coste cero; resultados en `model_evaluations` (`custom:<id>:v<n>`). La detección de idioma es léxica
  (`src/LanguageDetect.php`) y así se indica.
- Gestión de Ollama solo a través del servicio privado de Docker (`http://eveliax-ollama:11434`) o localhost con hardware
  propio confirmado. Ollama no debe publicarse en Internet.

## Pantalla y CLI

- `custom-models.php` (administradores del cliente; superadministración con «Modelos de plataforma»).
- `php bin/custom-models.php list|build|evaluate|modelfile|retire|sync`.

## Verificación real pendiente en Contabo (no ejecutable desde el portátil)

```sh
# Dentro del contenedor web de Creative Studio en Coolify
php bin/migrate.php
php bin/models.php health                       # debe listar qwen3.5:9b y qwen3.5:4b
php bin/custom-models.php sync
# Crear un modelo en custom-models.php, pulsar «Construir versión» y «Evaluar», o:
php bin/custom-models.php build <tenant> <id>
php bin/custom-models.php evaluate <tenant> <id>
# Comprobar en el host que no se han duplicado pesos (solo capas pequeñas nuevas):
docker exec eveliax-ollama ollama show studio/t<tenant>-<slug>:v1 --modelfile
```

Requisitos de configuración ya existentes: `STUDIO_OLLAMA_CONFIRMED=1` y la confirmación de servicio privado
(`ollama_private_docker_confirmed`) en `deployment/runtime/config.coolify.php`.
