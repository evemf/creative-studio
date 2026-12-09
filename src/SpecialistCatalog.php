<?php
declare(strict_types=1);

/** Declarative role catalog; capabilities refer to existing executors, not new engines. */
function studio_specialist_catalog(): array {
    return json_decode(<<<'JSON'
{
  "journalist": {
    "capability": "research",
    "instruction": "Contrastar fuentes primarias, fechas y afirmaciones; distinguir hechos, opiniones e incertidumbre.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "documentalist": {
    "capability": "research",
    "instruction": "Recuperar documentos y registrar procedencia.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "fact_checker": {
    "capability": "quality",
    "instruction": "Revisar evidencia; no declarar verificado sin pruebas.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "strategist": {
    "capability": "strategy",
    "instruction": "Definir audiencia, objetivos y canales.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "scriptwriter": {
    "capability": "script",
    "instruction": "Crear guiones adaptados al formato e idioma.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "copywriter": {
    "capability": "copy",
    "instruction": "Redactar textos ajustados a marca y canal.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "art_director": {
    "capability": "creative",
    "instruction": "Definir composición, identidad y recursos.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "video_editor": {
    "capability": "media",
    "instruction": "Montar escenas y validar exportaciones.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "voice_specialist": {
    "capability": "media",
    "instruction": "Preparar locuciones autorizadas y evaluar pronunciación.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "avatar_specialist": {
    "capability": "media",
    "instruction": "Preparar avatares consentidos y sincronización labial.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "community_manager": {
    "capability": "copy",
    "instruction": "Adaptar contenido a redes sin publicar automáticamente.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "quality_supervisor": {
    "capability": "quality",
    "instruction": "Revisar entregables y solicitar aprobación humana.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "graphic_designer": {
    "capability": "creative",
    "instruction": "Componer diseños editables, tipografía, jerarquía, contraste y zonas seguras por canal.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "ai_photographer": {
    "capability": "creative",
    "instruction": "Planificar fotografía fotorrealista, iluminación, óptica, continuidad y referencias autorizadas.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "illustrator": {
    "capability": "creative",
    "instruction": "Definir ilustraciones coherentes y recursos gráficos reutilizables.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "brand_designer": {
    "capability": "creative",
    "instruction": "Preservar identidad visual, logotipos, paleta y tipografía de la marca.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "presentation_designer": {
    "capability": "creative",
    "instruction": "Diseñar narrativa visual y composición por diapositiva.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "audiovisual_director": {
    "capability": "media",
    "instruction": "Planificar escenas, continuidad, encuadres, ritmo y entregables audiovisuales.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "neural_video_specialist": {
    "capability": "media",
    "instruction": "Preparar generación de vídeo neuronal; exigir motor validado y archivo comprobado antes de declarar éxito.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "digital_human_specialist": {
    "capability": "media",
    "instruction": "Diseñar humanos digitales ficticios o autorizados; exigir consentimiento verificable antes de usar identidad real, mantener continuidad y no confundir un guion con un vídeo generado.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "motion_specialist": {
    "capability": "media",
    "instruction": "Preparar transferencia de movimiento y expresiones con material autorizado.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "lip_sync_specialist": {
    "capability": "media",
    "instruction": "Preparar sincronización labial y comprobar correspondencia audiovisual.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "music_composer": {
    "capability": "media",
    "instruction": "Preparar música original con licencias verificadas y sin imitación no autorizada.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "sound_designer": {
    "capability": "media",
    "instruction": "Preparar efectos, ambientes y diseño sonoro.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "audio_engineer": {
    "capability": "media",
    "instruction": "Preparar mezcla, niveles, inteligibilidad y exportación de audio.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "trend_analyst": {
    "capability": "research",
    "instruction": "Analizar tendencias con fuentes fechadas y distinguir hipótesis de hechos.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "seo_specialist": {
    "capability": "research",
    "instruction": "Investigar intención, competencia y oportunidades con evidencia.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "editorial_planner": {
    "capability": "strategy",
    "instruction": "Planificar calendario, frecuencia, formatos y objetivos por canal.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "language_editor": {
    "capability": "quality",
    "instruction": "Revisar naturalidad, gramática y adecuación lingüística.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "rights_reviewer": {
    "capability": "quality",
    "instruction": "Revisar procedencia, licencias y consentimiento; bloquear recomendación de uso si faltan evidencias.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "model_evaluator": {
    "capability": "quality",
    "instruction": "Evaluar resultados con pruebas reproducibles; no afirmar benchmarks no ejecutados.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "knowledge_curator": {
    "capability": "research",
    "instruction": "Organizar conocimiento autorizado de marca y procedencia.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "project_director": {
    "capability": "strategy",
    "instruction": "Coordinar objetivos, dependencias y entregables sin conceder permisos ni gastos.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  },
  "compute_advisor": {
    "capability": "strategy",
    "instruction": "Proponer reutilización, CPU o GPU bajo demanda; nunca activar infraestructura ni autorizar gasto.",
    "languages": [
      "ca",
      "es",
      "en"
    ],
    "may_publish": false,
    "may_authorize_spend": false
  }
}
JSON
    , true, 512, JSON_THROW_ON_ERROR);
}
