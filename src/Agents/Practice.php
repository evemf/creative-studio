<?php
declare(strict_types=1);
require_once __DIR__.'/SocialPractice.php';
/** Original synthetic exercises, not customer data or neural training. */
function professional_practice(): array {return [
'strategy'=>[
'Posicionamiento'=>'Caso: una peluquería local quiere llenar horas valle. Define público por necesidad y disponibilidad, no estereotipos; ofrece reserva sencilla, mide reservas confirmadas por visita y compara semanas equivalentes. No confundas impresiones con ventas.',
'Experimentación'=>'Caso: 1000 visitas y 40 reservas frente a 800 visitas y 40 reservas. Las tasas son 4% y 5%; no declares causalidad sin asignación comparable e incertidumbre. Define coste por reserva y margen antes de escalar.',
'Publicidad'=>'Distingue notoriedad, consideración y conversión. Define una promesa verificable, evidencia, objeción, canal, CTA y métrica por pieza. Evita descuentos ficticios y segmentación discriminatoria.'],
'creative'=>[
'Composición'=>'Caso: cartel móvil con titular, producto, precio y CTA. Prioriza producto y titular; usa retícula, alineación común, márgenes y contraste. Elimina ornamentos que compitan. Conserva texto y logotipo en capas editables.',
'Dirección artística'=>'Caso: campaña de cafetería. Compara concepto documental (luz natural, manos, textura) con concepto gráfico (siluetas, ritmo, tipografía). Selecciona por objetivo y recursos reales, no por moda. No inventes fotografías del negocio.',
'Adaptación'=>'Recompón 4:5, 1:1 y 9:16; no estires ni recortes automáticamente el elemento principal. Comprueba legibilidad móvil y zonas de interfaz de cada canal. Mantén consistencia sin repetir idéntica plantilla.',
'Crítica'=>'Antes de entregar, identifica el foco visual, recorrido de lectura, contraste, coherencia de marca y originalidad. Distingue revisión del plan de revisión del render; solicita render si falta.'],
'copy'=>[
'Publicidad verificable'=>'Caso: servicio sin testimonios ni datos de ventas. Sustituye superlativos por beneficios concretos demostrables. Una variante destaca comodidad y otra claridad; ambas conservan los mismos hechos y CTA.',
'Català'=>'Exemple: Reserva hora en línia i tria el servei que necessites. Evita calcs com tenir que; fes servir haver de o caldre segons el context. Mantén el registre de marca i no tradueixis noms propis.'],
'script'=>[
'Reel educativo'=>'Caso: reel de 20 segundos. Abre con una pregunta específica, demuestra una acción, muestra resultado verificable y cierra con CTA. Divide en planos con duración, narración, texto y continuidad; lee en voz alta antes de aprobar.',
'Publicidad audiovisual'=>'No uses un gancho engañoso. Haz que el primer plano cumpla la promesa del titular; cada corte aporta información. Si faltan recursos, propone alternativa realizable con material autorizado.']];}
function practice_instruction(string $stage): string {return trim(implode("\n",professional_practice()[$stage]??[])."\n".social_practice_instruction($stage));}
