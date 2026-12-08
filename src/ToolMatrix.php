<?php
declare(strict_types=1);
/** Planning metadata only. Never activates a provider or authorizes expenditure. */
function studio_tool_matrix(): array {
 return [
 ['Texto y estrategia','GPT-OSS / Qwen','Router LLM existente; cuota y modelo sujetos al proveedor','Groq / OpenRouter / Google','https://groq.com/pricing/'],
 ['Diseño y stickers','Canvas / SVG','Editor local existente; sin inferencia neuronal','Adobe Firefly (sin adaptador)','https://www.adobe.com/products/firefly.html'],
 ['Imagen IA','FLUX.1 schnell / Qwen-Image','ComfyUI: requiere workflow, pesos y GPU; revisar licencia exacta','RunPod Qwen Image: candidato, sin adaptador específico','https://www.runpod.io/pricing'],
 ['Vídeo IA','Wan 2.1','ComfyUI: requiere workflow y GPU','Runway: adaptador existente, autorización previa','https://dev.runwayml.com/'],
 ['Montaje','FFmpeg','Render CPU existente; comprobar binarios y licencia de compilación','CapCut (sin adaptador)','https://www.capcut.com/'],
 ['Voz CA/ES/EN','eSpeak / eSpeak NG','Locución sintética local; no clonación','ElevenLabs: adaptador existente, comprobar idioma y plan','https://elevenlabs.io/pricing'],
 ['Voz neuronal','Kokoro / Chatterbox','Worker RunPod existente; catalán no soportado por ese worker','ElevenLabs: adaptador existente','https://github.com/resemble-ai/chatterbox'],
 ['Música','ACE-Step 1.5','Candidato MIT; no desplegado ni integrado','ElevenLabs Music: candidato, sin adaptador','https://github.com/ace-step/ACE-Step-1.5'],
 ['Investigación','SearXNG','Adaptador existente; instancia requerida','Proveedor de búsqueda comercial: sin adaptador','https://docs.searxng.org/'],
 ['Recursos sociales','GIPHY / Creative Center','Exploración externa; no importación automática','Distribución SoundOn: externa','https://developers.giphy.com/'],
 ];
}
