<?php
declare(strict_types=1);
/** Editorial recipes, not generated content; opening a recipe has no cost or side effects. */
function studio_recipes():array {
 return [
 'education'=>['title'=>'Academia en redes','description'=>'Microlecciones, explicaciones visuales y ejemplos prácticos.','brief'=>'Crea una serie educativa para la actividad real de mi marca. Cada pieza explica un concepto útil con un ejemplo, un titular claro, texto legible en pantalla y un copy editorial independiente. Varía temas, estructuras y llamadas a la acción. No inventes datos, testimonios ni precios.','frequency'=>'three','style'=>'motion','platforms'=>['instagram','facebook','tiktok','linkedin']],
 'daily'=>['title'=>'Presencia diaria','description'=>'Contenido de valor, comunidad y presentación de servicios.','brief'=>'Planifica contenido variado para mi negocio: consejos aplicables, preguntas frecuentes, procesos reales, presentación de servicios y comunidad. Alterna enfoques y formatos compatibles con las redes. Incluye copy editorial, visuales, CTA y hashtags pertinentes.','frequency'=>'daily','style'=>'mixed','platforms'=>['instagram','facebook']],
 'carousel'=>['title'=>'Carruseles que enseñan','description'=>'Guías paso a paso, listas útiles y comparativas fundamentadas.','brief'=>'Prepara carruseles educativos con portada atractiva, desarrollo paso a paso y cierre útil. Redacta cada diapositiva y un texto editorial complementario. Usa únicamente información contrastada de la marca.','frequency'=>'three','style'=>'carousel','platforms'=>['instagram','linkedin']],
 'intensive'=>['title'=>'Producción intensiva de microlecciones','description'=>'50 piezas semanales sujetas a capacidad, límites y revisión.','brief'=>'Prepara microlecciones originales e independientes. Cada una debe tener una idea concreta, explicación autónoma, ejemplo práctico, texto editorial y dirección visual. Evita repeticiones y datos sin verificar. No publiques sin aprobación.','frequency'=>'intensive','style'=>'motion','platforms'=>['instagram','tiktok']],
 ];
}
function studio_recipe(string $key):?array{return studio_recipes()[$key]??null;}
