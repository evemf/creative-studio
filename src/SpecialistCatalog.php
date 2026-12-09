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
  }
}
JSON
    , true, 512, JSON_THROW_ON_ERROR);
}
