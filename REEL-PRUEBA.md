# Reel ilustrado de prueba

Conserva config.php. En ese array habilita allow_autonomous_render, allow_educational_render, allow_illustrated_reels y allow_local_narration (true). Configura un motor de texto y uno de generación de imágenes autorizado en la administración existente. No habilites gasto ni publicación automática para esta prueba.

En Series crea una pieza en estilo motion, idioma es, con guion breve y escenas de duración suficiente para la locución. Ejecuta el worker existente. Revisa el montaje en la campaña, aprueba calidad y abre Preparar publicación. Guarda el borrador y revisa el MP4 antes de programar. Si falta un motor o una imagen, no se sustituye por un resultado ficticio.

Esta modalidad anima imágenes mediante FFmpeg y usa eSpeak local, no vídeo neuronal ni voz clonada. No requiere pesos locales. La prueba real con MySQL y proveedores sigue siendo necesaria. No es una certificación comercial.
