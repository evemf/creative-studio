<?php
declare(strict_types=1);
require_once __DIR__.'/Editorial.php';

/** Editorial assets, not generated media or promises of commercial availability.
 * Each tuple: offset from event, format, headline, ready-to-adapt copy, art direction, CTA.
 * All dates use the existing Spain/Catalonia reference calendar. */
function seasonal_editorial_catalogue():array {
 return [
 'new_year'=>['title'=>'Año Nuevo y nuevos comienzos','month'=>1,'date'=>'01-01','category'=>'seasonal','objective'=>'Comunidad y planificación','pieces'=>[
 [-7,'carousel','Antes de empezar otra vez','No hace falta reinventarlo todo. Elige qué conservar, qué dejar atrás y qué probar por primera vez.','Tres tarjetas: conservar, soltar, probar; objetos cotidianos y tipografía editorial.','Guarda este ejercicio.'],
 [-2,'reel','El equipaje que no se ve','También viajamos con lo que aprendimos. Que el próximo paso sea posible, no perfecto.','Tres planos: cerrar libreta, preparar mochila, abrir puerta; sonido ambiente.','¿Qué aprendizaje te llevas?'],
 [0,'feed','Un año no empieza de cero','Empieza con lo que ya sabes y con todo lo que aún puedes descubrir. Feliz año.','Luz de amanecer, calendario sin marcas ni números generados, titular en capa.','Comparte un propósito realista.'],
 [4,'story','Un pequeño primer paso','Hoy basta con una acción que puedas repetir mañana.','Dos opciones de acción con espacio para respuesta nativa.','¿Cuál será tu primer paso?']]],
 'reyes'=>['title'=>'Reyes y regalos con sentido','month'=>1,'date'=>'01-06','category'=>'culture','objective'=>'Tradición y conversación','pieces'=>[
 [-5,'carousel','Regalar no es llenar una caja','Tiempo, compañía y atención también pueden ser regalos. Haz una lista que tenga sentido para quien la recibe.','Objetos simbólicos sobre papel, tarjetas con ideas no comerciales.','Guárdalo para tu próxima lista.'],
 [-1,'reel','La ilusión de la víspera','Hay momentos en los que esperar también forma parte de la magia.','Luces nocturnas, manos preparando una mesa, plano detalle de envoltorio.','¿Qué tradición conservas?'],
 [0,'feed','Lo que no cabe en un envoltorio','Que hoy encuentres tiempo para compartir, descansar o disfrutar de una pequeña sorpresa.','Composición cálida con estrella y papel reciclable; sin productos ficticios.','Etiqueta a alguien con quien compartirías el día.']]],
 'winter_sales'=>['title'=>'Rebajas de invierno','month'=>1,'date'=>'01-07','category'=>'commercial','objective'=>'Decisión informada y conversión','pieces'=>[
 [-4,'carousel','Antes de mirar el descuento','Una buena compra empieza por una necesidad real. Compara utilidad, condiciones y presupuesto, no solo el número del cartel.','Checklist visual con tres bloques, sin porcentajes inventados.','Guárdalo antes de comprar.'],
 [0,'reel','La diferencia entre querer y necesitar','Ese impulso de llenar el carrito merece una pausa. A veces la mejor elección es esperar.','Meme original: mano a punto de pulsar comprar, pausa, lista de prioridades.','¿Te ha pasado?'],
 [4,'feed','El valor que permanece','Elige por lo que vas a utilizar y por las condiciones reales. El precio es solo una parte de la decisión.','Detalle de materiales neutros y titular limpio.','Consulta las condiciones antes de decidir.']]],
 'valentine'=>['title'=>'San Valentín y vínculos','month'=>2,'date'=>'02-14','category'=>'commercial','objective'=>'Conexión emocional y participación','pieces'=>[
 [-9,'carousel','Cinco detalles sin etiqueta de precio','Escuchar, recordar, acompañar, agradecer y respetar los tiempos de alguien también son maneras de cuidar.','Cinco viñetas cotidianas, paleta cálida sin clichés obligatorios.','Envíaselo a quien lo necesita.'],
 [-5,'reel','Expectativa romántica, realidad cotidiana','El gran gesto puede esperar. A veces lo más bonito es que alguien se acuerde de cómo tomas el café.','Dos escenas contrastadas, remate editable; actores o recursos autorizados.','¿Qué detalle te gana?'],
 [-2,'story','Un plan para compartir','Una conversación, una caminata o una tarde sin reloj. ¿Con qué te quedas?','Dos tarjetas verticales para encuesta manual.','Elige tu plan.'],
 [0,'feed','El cariño también es cotidiano','Celebremos los vínculos que nos hacen sentir escuchados y libres de ser quienes somos.','Dos tazas y luz natural; sin asumir pareja o género.','Dedícale estas palabras a alguien.']]],
 'carnival'=>['title'=>'Carnaval','month'=>2,'date'=>'carnival','category'=>'culture','objective'=>'Creatividad y humor','pieces'=>[
 [-8,'carousel','Una identidad, muchas formas','Cambiar de aspecto durante un rato puede ser un juego creativo. Explora colores, personajes y formas sin perder tu esencia.','Collage de máscaras geométricas originales; sin copiar personajes protegidos.','¿Qué estilo elegirías?'],
 [-3,'reel','Cuando el disfraz tiene vida propia','La idea era algo sencillo. Cinco accesorios después, ya tenemos una producción entera.','Tres planos de accesorios acumulándose, remate con texto en capa.','Comparte tu versión.'],
 [0,'feed','Permiso para jugar','Hoy celebramos la imaginación, la música y las maneras distintas de vivir una tradición.','Confeti, movimiento y máscara abstracta.','¿Cómo se celebra donde vives?']]],
 'women_science'=>['title'=>'Mujeres y niñas en la ciencia','month'=>2,'date'=>'02-11','category'=>'awareness','objective'=>'Aprendizaje y referentes','pieces'=>[
 [-5,'carousel','La ciencia empieza con una pregunta','Observar, formular una pregunta y comprobar una hipótesis son acciones que cualquiera puede practicar. La curiosidad no tiene género.','Tres pasos ilustrados con cuaderno y experimentos seguros.','Comparte una pregunta científica.'],
 [-2,'reel','Una historia que merece conocerse','Detrás de cada investigación hay personas, equipos y preguntas. Busquemos referentes documentados, no relatos inventados.','Retrato o archivo autorizado de una investigadora con fuente comprobada antes de producir.','Recomienda una científica.'],
 [0,'feed','Más espacio para la curiosidad','Que ninguna niña tenga que elegir entre su curiosidad y las expectativas de los demás.','Ilustración original de distintas niñas observando el cielo y un microscopio.','Comparte para abrir conversación.']]],
 'women_day'=>['title'=>'Día Internacional de la Mujer','month'=>3,'date'=>'03-08','category'=>'awareness','objective'=>'Reflexión y reconocimiento','pieces'=>[
 [-6,'carousel','Reconocer también es escuchar','Dar crédito, escuchar sin interrumpir y revisar quién tiene espacio para participar son gestos concretos.','Tres acciones tipográficas, sin estadísticas sin fuente.','Guarda estas preguntas para tu equipo.'],
 [-2,'story','¿A quién darías voz?','Piensa en una mujer cuyo trabajo merezca ser conocido y explica por qué.','Tarjeta de pregunta, sin retratos no autorizados.','Comparte un referente.'],
 [0,'feed','Reconocimiento, no solo una fecha','Hoy es una oportunidad para escuchar experiencias distintas y reconocer contribuciones que a veces pasan desapercibidas.','Retratos autorizados o ilustración diversa, sin promociones oportunistas.','Reconoce una contribución concreta.']]],
 'father_day'=>['title'=>'Día del Padre','month'=>3,'date'=>'03-19','category'=>'commercial','objective'=>'Vínculos y gratitud','pieces'=>[
 [-6,'carousel','Lo que aprendimos sin darnos cuenta','Una receta, una frase o una manera de resolver las cosas puede quedarse contigo durante años.','Objetos de memoria cotidiana, tres viñetas.','¿Qué aprendizaje recuerdas?'],
 [-2,'reel','El manual de instrucciones invisible','Cuando alguien te enseñó algo y años después te descubres repitiendo exactamente aquel gesto.','Planos de un gesto sencillo en dos momentos, humor afectuoso.','¿Te reconoces?'],
 [0,'feed','Para quienes acompañan','Un reconocimiento a quienes cuidan, enseñan y acompañan, con todas las formas de familia y todas las experiencias.','Composición sobria de dos sillas y luz de tarde.','Comparte un recuerdo si te apetece.']]],
 'down_syndrome'=>['title'=>'Día Mundial del Síndrome de Down','month'=>3,'date'=>'03-21','category'=>'awareness','objective'=>'Derechos, inclusión y accesibilidad','pieces'=>[
 [-5,'carousel','La accesibilidad se diseña','Un lenguaje claro, instrucciones comprensibles y tiempo para responder facilitan la participación.','Tres ejemplos de comunicación accesible con alto contraste.','Revisa una barrera de tu entorno.'],
 [-2,'story','Escuchar antes de decidir','Preguntar qué apoyo necesita una persona es mejor que darlo por supuesto.','Pregunta breve, espacio de respuesta, sin usar fotos de terceros sin consentimiento.','¿Qué cambio harías?'],
 [0,'feed','Participar en igualdad','Las personas con síndrome de Down tienen sus propios intereses, decisiones y proyectos. La inclusión empieza por respetarlos.','Ilustración de participación en un entorno cotidiano; sin infantilización.','Comparte una acción concreta de inclusión.']]],
 'spring'=>['title'=>'Primavera y renovación','month'=>3,'date'=>'03-20','category'=>'seasonal','objective'=>'Inspiración y descubrimiento','pieces'=>[
 [-7,'carousel','Cambiar el paisaje cotidiano','No necesitas un cambio enorme para mirar lo de siempre de otra manera. Prueba otro recorrido, otra pregunta o un nuevo hábito.','Mapa abstracto, detalle botánico y diario visual.','Guarda una idea para esta semana.'],
 [0,'reel','La luz cambia, la mirada también','Una misma escena puede contar otra historia cuando cambia la luz.','Tres planos del mismo espacio con distintos encuadres; recursos propios o stock.','¿Qué detalle has descubierto hoy?'],
 [7,'feed','Dejar sitio a lo nuevo','Renovar también significa hacer espacio para aquello que quieres cuidar.','Naturaleza y espacio negativo; titular editorial.','¿Qué quieres recuperar esta primavera?']]],
 'easter'=>['title'=>'Semana Santa y Pascua','month'=>4,'date'=>'easter','category'=>'culture','objective'=>'Tradiciones y tiempo compartido','pieces'=>[
 [-10,'carousel','Tradiciones que viajan','Una celebración puede vivirse de muchas maneras. Las costumbres familiares, culturales y locales cambian según el lugar.','Mapa ilustrado y tres escenas neutras; verificar fuentes si se añaden datos históricos.','Cuéntanos una costumbre local.'],
 [-4,'reel','Pequeñas pausas','A veces un cambio de ritmo permite descubrir un detalle que el resto del año pasa inadvertido.','Calle tranquila, mesa compartida, paseo; sonido ambiente.','¿Cómo desconectas?'],
 [-2,'feed','Una pausa con sentido','Hoy puede ser un día de recogimiento, descanso o encuentro. Cada persona lo vive de una manera.','Luz suave y composición respetuosa.','Comparte un momento de tranquilidad.'],
 [0,'story','Tradiciones de Pascua','¿Qué recuerdo, receta o actividad asocias con estas fechas?','Pregunta vertical con espacio para respuestas.','Cuéntanos tu tradición.'],
 [1,'feed','Un día para compartir','Que el tiempo compartido sea el protagonista, con o sin grandes planes.','Mesa de picnic y planos detalle sin marcas.','Etiqueta a quien invitarías.']]],
 'sant_jordi'=>['title'=>'Sant Jordi y Día del Libro','month'=>4,'date'=>'04-23','category'=>'culture','objective'=>'Lectura, cultura y comunidad','pieces'=>[
 [-10,'carousel','Libros que nos cambian la mirada','Una historia puede hacernos descubrir otra época, otra perspectiva o una pregunta que nunca nos habíamos hecho.','Tres tarjetas de géneros literarios; cubiertas propias o autorizadas.','Recomienda un libro y di por qué.'],
 [-5,'reel','Una rosa, muchas historias','Un gesto pequeño puede contar una historia enorme. ¿Qué historia elegirías regalar?','Rosa, manos pasando páginas, calle con puestos autorizados; tres planos.','¿Rosa, libro o ambos?'],
 [-1,'story','La víspera de las recomendaciones','Mañana puede ser el día perfecto para descubrir una lectura que alguien recuerde durante años.','Pregunta y espacio para respuesta.','Deja un título.'],
 [0,'feed','Hoy regalamos historias','Feliç Sant Jordi. Que no falten las historias que nos acompañan, las palabras compartidas y las ganas de descubrir.','Rosa roja y libro sin portada protegida, fondo editorial.','Comparte tu próxima lectura.']]],
 'earth_day'=>['title'=>'Día de la Tierra','month'=>4,'date'=>'04-22','category'=>'awareness','objective'=>'Hábitos responsables','pieces'=>[
 [-5,'carousel','Tres preguntas antes de desechar','¿Se puede reparar, reutilizar o compartir? No todas las respuestas son iguales, pero preguntarlo cambia la forma de decidir.','Tres tarjetas con objetos cotidianos reparables.','Guarda la lista.'],
 [-2,'reel','Una segunda vida','Un objeto que ya tenemos puede encontrar un uso distinto. Empieza por mirar qué hay a tu alrededor.','Antes y después realista de reutilización, sin afirmar impacto cuantificado.','Muestra una reutilización.'],
 [0,'feed','Cuidar empieza por observar','Elegir mejor también implica saber qué necesitamos y qué podemos evitar. No hace falta prometer un mundo perfecto para empezar.','Entorno natural o urbano real, sin sellos ecológicos inventados.','¿Qué hábito puedes revisar?']]],
 'mother_day'=>['title'=>'Día de la Madre','month'=>5,'date'=>'mother','category'=>'commercial','objective'=>'Gratitud y conversación','pieces'=>[
 [-7,'carousel','El cuidado tiene muchas formas','Escuchar, sostener, enseñar o acompañar no siempre se ven. A veces basta con ponerles nombre.','Cuatro gestos de cuidado ilustrados, sin estereotipos.','Reconoce un gesto concreto.'],
 [-3,'reel','Las frases que se quedan','Hay expresiones que repetimos años después y que nos devuelven a un momento compartido.','Escena cotidiana con remate original, sin imitar voces reales.','¿Qué frase recuerdas?'],
 [0,'feed','Gracias por acompañar','Para quienes cuidan y para quienes recuerdan: hoy puede ser una fecha bonita, difícil o ambas cosas.','Flor y nota escrita en capa; tono inclusivo.','Comparte si te representa.']]],
 'workers_day'=>['title'=>'Día del Trabajo','month'=>5,'date'=>'05-01','category'=>'awareness','objective'=>'Reconocimiento del oficio','pieces'=>[
 [-4,'carousel','Lo que no se ve del trabajo','Preparar, revisar y coordinar son tareas que suelen quedar detrás de un resultado. Reconocerlas también importa.','Tres planos editoriales de procesos reales o ilustrados.','¿Qué tarea merece más reconocimiento?'],
 [0,'feed','Detrás de cada resultado','Cada oficio tiene aprendizajes, retos y personas. Hoy reconocemos el trabajo y el valor del tiempo de descanso.','Herramientas de diferentes oficios, sin atribuciones a empleados ficticios.','Reconoce a alguien de tu equipo.']]],
 'environment'=>['title'=>'Día Mundial del Medio Ambiente','month'=>6,'date'=>'06-05','category'=>'awareness','objective'=>'Educación ambiental sin greenwashing','pieces'=>[
 [-6,'carousel','Preguntas para consumir con criterio','Antes de elegir, pregunta por duración, mantenimiento y alternativas. Las respuestas importan más que las etiquetas bonitas.','Checklist editorial y símbolos simples, sin sellos de certificación.','Guárdalo como referencia.'],
 [-2,'reel','Menos desperdicio, más creatividad','Transformar algo que ya tienes puede ser una oportunidad para aprender una habilidad nueva.','Proceso real paso a paso, evitar cifras no verificadas.','Comparte tu idea.'],
 [0,'feed','Compromisos que se pueden comprobar','Las buenas intenciones ganan sentido cuando se convierten en acciones concretas y verificables.','Composición minimalista con una acción escrita en capa.','¿Qué acción puedes medir?']]],
 'sant_joan'=>['title'=>'Sant Joan y solsticio','month'=>6,'date'=>'06-24','category'=>'culture','objective'=>'Tradición y convivencia','pieces'=>[
 [-5,'carousel','Preparar una verbena con cuidado','Organiza el encuentro pensando en el espacio, el descanso y la convivencia con quienes lo viven de otra manera.','Mesa de verbena, guirnaldas, lista de preparación; consultar normas locales si procede.','Comparte con tu grupo.'],
 [-1,'reel','La noche de las pequeñas luces','Una celebración puede ser especial sin grandes preparativos. La compañía y el ambiente hacen mucho.','Luces decorativas y mesa de coca, sin mostrar usos peligrosos.','¿Qué tradición mantienes?'],
 [0,'feed','Bon Sant Joan','Que la celebración deje buenos recuerdos y espacio para todas las maneras de disfrutarla.','Amanecer mediterráneo, paleta cálida.','Comparte un recuerdo de la verbena.']]],
 'pride'=>['title'=>'Orgullo y diversidad','month'=>6,'date'=>'06-28','category'=>'awareness','objective'=>'Respeto y convivencia','pieces'=>[
 [-6,'carousel','El respeto se practica','Escuchar cómo quiere ser nombrada una persona, no dar por supuesta su historia y respetar su privacidad son acciones cotidianas.','Tres tarjetas con ejemplos claros; no identificar a nadie sin consentimiento.','Guarda estas pautas.'],
 [0,'feed','Espacio para ser','Todas las personas merecen vivir y participar con dignidad, sin tener que explicar su identidad para ser respetadas.','Ilustración original de comunidad y colores diversos; sin apropiarse de testimonios.','Comparte si te representa.']]],
 'summer_sales'=>['title'=>'Rebajas y oportunidades de verano','month'=>7,'date'=>'07-01','category'=>'commercial','objective'=>'Elección responsable y conversión','pieces'=>[
 [-5,'carousel','Prepara tu lista antes de las rebajas','Piensa en lo que utilizarás de verdad, en lo que ya tienes y en cuánto puedes gastar.','Lista de tres pasos, estética estival sin precios.','Guarda tu lista.'],
 [0,'feed','Una oportunidad no es una obligación','Compara condiciones, duración y utilidad. El mejor momento para elegir es cuando tienes información suficiente.','Producto genérico abstracto, espacio reservado a oferta real aprobada.','Consulta las condiciones reales.'],
 [5,'reel','Yo antes y después de mirar el carrito','Una pausa puede cambiar la decisión. No todo lo que llama la atención tiene que acabar en el carrito.','Meme original de reacción con dos escenas.','¿Te identificas?']]],
 'friendship'=>['title'=>'Día Internacional de la Amistad','month'=>7,'date'=>'07-30','category'=>'awareness','objective'=>'Conversación y comunidad','pieces'=>[
 [-4,'carousel','Pequeños gestos de amistad','Escuchar sin prisa, recordar un detalle y dejar espacio cuando hace falta también son formas de estar cerca.','Tres escenas cotidianas ilustradas.','Envíalo a quien te acompaña.'],
 [0,'reel','El mensaje que llega en el momento justo','No siempre hace falta un discurso. Un simple «¿cómo vas?» puede abrir una conversación.','Notificación ficticia, reacción cálida, sin datos personales.','Escribe a alguien hoy.']]],
 'back_to_school'=>['title'=>'Vuelta al cole y a la rutina','month'=>9,'date'=>'09-01','category'=>'seasonal','objective'=>'Utilidad y organización','pieces'=>[
 [-7,'carousel','Volver sin intentar hacerlo todo','Elige tres prioridades para la primera semana, prepara lo imprescindible y deja hueco para imprevistos.','Planificador de tres prioridades y objetos neutros.','Guarda el plan.'],
 [0,'reel','El primer día frente al día cinco','El entusiasmo de estrenar agenda y la realidad de adaptarse al ritmo. Ambos forman parte del proceso.','Dos escenas con cambio de ritmo, meme original.','¿En qué fase estás?'],
 [4,'story','Un hábito que sí puedes mantener','¿Preparar la mochila, ordenar la mesa o dedicar diez minutos a planificar?','Pregunta vertical con opciones.','Elige uno.'],
 [10,'feed','No es una carrera','Recuperar la rutina lleva tiempo. Haz espacio para aprender, descansar y ajustar lo que no funciona.','Mesa de trabajo luminosa, tipografía editorial.','Comparte con alguien que vuelve a empezar.']]],
 'diada'=>['title'=>'Diada y cultura catalana','month'=>9,'date'=>'09-11','category'=>'culture','objective'=>'Lengua y patrimonio cultural','pieces'=>[
 [-4,'carousel','Palabras que cuentan historias','La lengua, las tradiciones y los espacios cotidianos conservan recuerdos compartidos. Descubre una expresión y pregunta por su origen.','Tipografía catalana y elementos culturales; documentar etimologías antes de afirmarlas.','Comparte una expresión catalana.'],
 [0,'feed','Bona Diada','Una invitación a descubrir, cuidar y compartir la cultura catalana desde el respeto a todas las personas.','Composición editorial de libros y paisaje local autorizado, sin mensaje electoral.','Recomienda un lugar o tradición.']]],
 'autumn'=>['title'=>'Otoño y cambio de ritmo','month'=>9,'date'=>'09-22','category'=>'seasonal','objective'=>'Inspiración y hábitos','pieces'=>[
 [-5,'carousel','Preparar un cambio de ritmo','Revisa qué tareas puedes simplificar, qué espacios quieres recuperar y qué tiempo necesitas reservarte.','Tres tarjetas con texturas otoñales.','Guarda una idea.'],
 [0,'reel','La misma calle, otro paisaje','Una nueva estación invita a fijarse en los cambios de luz, color y ambiente que nos rodean.','Tres planos de hojas, luz y calle; transición por movimiento.','¿Qué detalle te gusta del otoño?'],
 [7,'feed','Menos prisa, más intención','Cambiar de ritmo no significa dejar de avanzar. A veces es elegir mejor dónde ponemos la atención.','Naturaleza otoñal, titular con aire.','Comparte tu pequeño ritual.']]],
 'tourism'=>['title'=>'Día Mundial del Turismo','month'=>9,'date'=>'09-27','category'=>'awareness','objective'=>'Descubrimiento y cultura local','pieces'=>[
 [-5,'carousel','Viajar también es aprender a mirar','Antes de llegar, pregunta por las costumbres, los horarios y cómo cuidar los espacios que visitas.','Mapa abstracto y cuaderno de viaje, sin rutas ni horarios inventados.','Guarda estas preguntas.'],
 [0,'reel','Descubrir cerca de casa','Un paseo por un lugar conocido puede revelar una historia que nunca habías escuchado.','Planos de detalle urbano y naturaleza; verificar localización antes de etiquetar.','Recomienda un rincón.']]],
 'mental_health'=>['title'=>'Día Mundial de la Salud Mental','month'=>10,'date'=>'10-10','category'=>'awareness','objective'=>'Escucha y bienestar sin promesas clínicas','pieces'=>[
 [-4,'carousel','Escuchar sin tener todas las respuestas','Preguntar cómo está alguien, respetar sus límites y ofrecer compañía son maneras de escuchar sin imponer soluciones.','Tres tarjetas serenas, sin consejos médicos ni diagnósticos.','Guarda estas ideas.'],
 [0,'feed','No todo tiene que convertirse en productividad','El descanso y el tiempo para estar con otras personas también forman parte de una vida cotidiana.','Espacio tranquilo, tipografía legible y sin promesas terapéuticas.','Comparte si te resulta útil.']]],
 'singles_day'=>['title'=>'11.11 y compras con criterio','month'=>11,'date'=>'11-11','category'=>'commercial','objective'=>'Interés comercial sin presión ficticia','pieces'=>[
 [-4,'carousel','Antes del 11.11','Compara lo que necesitas, lo que cuesta y las condiciones. Un número llamativo no sustituye a la información.','Tres tarjetas de decisión, sin descuentos simulados.','Guárdalo para decidir.'],
 [0,'feed','Elige sin prisa','Si hay una oportunidad real que encaja contigo, comprueba los detalles. Si no, esperar también es una decisión.','Cartel 11.11 tipográfico con espacio para oferta aprobada.','Consulta las condiciones reales.']]],
 'cyber_monday'=>['title'=>'Cyber Monday','month'=>11,'date'=>'cyber_monday','category'=>'commercial','objective'=>'Compra digital informada','pieces'=>[
 [-2,'carousel','Antes de comprar por internet','Comprueba quién vende, las condiciones de entrega, las devoluciones y el precio final antes de confirmar.','Cuatro pantallas simuladas sin datos personales ni marcas ajenas.','Guarda esta lista.'],
 [0,'reel','El último clic','Cuando todo parece decidido, una lectura final de las condiciones puede evitar sorpresas.','Plano de cursor y checklist, pausa humorística antes de confirmar.','Revisa antes de pulsar.']]],
 'disability_day'=>['title'=>'Día Internacional de las Personas con Discapacidad','month'=>12,'date'=>'12-03','category'=>'awareness','objective'=>'Accesibilidad y participación','pieces'=>[
 [-5,'carousel','Diseñar para participar','Subtítulos, texto legible y navegación comprensible permiten que más personas accedan a un contenido.','Comparativa visual accesible con ejemplos, no personas como metáforas.','Revisa una publicación propia.'],
 [0,'feed','La inclusión se construye','Preguntar, escuchar y eliminar barreras son acciones concretas. La participación no debería depender de que alguien tenga que pedirla siempre.','Diseño de entorno accesible y tipografía clara.','Comparte una mejora concreta.']]],
 'human_rights'=>['title'=>'Día de los Derechos Humanos','month'=>12,'date'=>'12-10','category'=>'awareness','objective'=>'Dignidad y convivencia','pieces'=>[
 [-4,'carousel','La dignidad en lo cotidiano','Respetar la privacidad, escuchar y tratar a las personas con igualdad son decisiones que tomamos cada día.','Tres escenas ilustradas sin iconografía partidista.','Guarda una acción para practicar.'],
 [0,'feed','Una dignidad compartida','Reconocer los derechos de cada persona empieza también en la forma de relacionarnos en los espacios que compartimos.','Composición tipográfica sobria, diversidad de figuras.','Comparte una acción de respeto.']]],
 'year_review'=>['title'=>'Balance del año y agradecimiento','month'=>12,'date'=>'12-31','category'=>'seasonal','objective'=>'Comunidad y fidelización','pieces'=>[
 [-5,'carousel','Lo que merece quedarse','Tres preguntas para cerrar el año: qué aprendiste, qué compartiste y qué quieres llevar contigo.','Retrospectiva en tres tarjetas; si se adapta a marca, usar hitos reales.','Guarda estas preguntas.'],
 [-2,'reel','Doce meses en pequeños momentos','No hace falta que cada mes haya sido extraordinario para recordar algo valioso.','Montaje con recursos reales autorizados o escenas genéricas, no logros ficticios.','¿Qué momento conservarías?'],
 [0,'feed','Gracias por lo compartido','Cerramos un capítulo con ganas de seguir aprendiendo. Gracias a quienes han formado parte del camino.','Luz nocturna, titular editable y espacio para marca.','Comparte un recuerdo del año.']]],
 ];
}

function seasonal_editorial_anchor(string $rule,int $year):DateTimeImmutable {
 $tz=new DateTimeZone('Europe/Madrid');
 if(preg_match('/^\d{2}-\d{2}$/D',$rule))return new DateTimeImmutable("$year-$rule",$tz);
 if($rule==='mother')return (new DateTimeImmutable("$year-05-01",$tz))->modify('first sunday of this month');
 $target=$rule==='cyber_monday'?'Cyber Monday':'Pascua';
 foreach(editorial_dates($year) as $date=>$events)foreach($events as $e)if($e['title']===$target){
  $d=new DateTimeImmutable($date,$tz);return $rule==='carnival'?$d->modify('-47 days'):$d;
 }
 throw new LogicException('Fecha editorial no disponible.');
}
function seasonal_editorial_brief(string $campaign,string $objective,string $copy,string $visual,string $cta,string $format,string $phase):string {
 $execution=match($format){
 'carousel'=>'Portada con gancho; 3–5 páginas con una idea autónoma y cierre. Texto editable y buen contraste.',
 'reel'=>'Storyboard de 3 planos distintos con movimiento real; gancho en los primeros segundos, cierre y subtítulos editables. Recursos autorizados.',
 'story'=>'Una o dos pantallas verticales, zonas seguras y una pregunta o interacción que pueda añadirse en la red.',
 default=>'Imagen editorial o composición gráfica original; titular breve en capa y espacio para identidad visual.'};
 return "Campaña: $campaign\nObjetivo: $objective\nFase: $phase\nTexto base: $copy\nDirección visual: $visual\nFormato y ejecución: $execution\nLlamada a la acción: $cta\nEtiquetas sugeridas: ".seasonal_editorial_tags($campaign)."\nAdaptación: conserva la idea y mejora el texto en el idioma seleccionado; adapta a la actividad, identidad y recursos reales de la marca cuando existan. No inventes productos, descuentos, precios, testimonios, resultados, certificaciones ni hechos. Verifica cualquier afirmación factual y derechos de recursos externos. No publiques sin aprobación.";
}
function seasonal_editorial_tags(string $campaign):string {
 $tag=preg_replace('/[^\p{L}\p{N}]+/u','',$campaign);
 return '#'.$tag.' · añadir 2–4 etiquetas específicas de la temática y la marca, sin etiquetas irrelevantes.';
}
function seasonal_event_slots(string $key,int $year):array {
 $t=seasonal_editorial_catalogue()[$key]??throw new InvalidArgumentException('Campaña no válida.');
 $anchor=seasonal_editorial_anchor($t['date'],$year);$out=[];
 foreach($t['pieces'] as $i=>[$offset,$format,$title,$copy,$visual,$cta]){
  $day=$anchor->modify(sprintf('%+d days',$offset));$phase=$offset<0?'Anticipación':($offset===0?'Fecha clave':'Continuidad');
  $out[]=['position'=>$i+1,'when'=>$day->format('Y-m-d').'T'.($offset===0?'10:00':($format==='reel'?'19:00':'12:00')),'title'=>$title,'brief'=>seasonal_editorial_brief($t['title'],$t['objective'],$copy,$visual,$cta,$format,$phase),'format'=>$format];
 }
 return $out;
}
/** Long campaigns: use specific topic instructions plus a complementary editorial treatment,
 * not a single generic prompt with a changing date. */
function seasonal_long_brief(string $key,string $title,int $i,int $count,string $format,?string $event):string {
 $themes=[
 'black_friday'=>['Black Friday','Decisión informada y conversión','Una buena elección no empieza con un descuento, sino con entender qué necesitas.','Composición de producto o servicio abstracto, fondo contrastado y espacio para información verificada.'],
 'christmas'=>['Navidad y fin de año','Vínculos, utilidad y comunidad','Estas fechas también son una oportunidad para compartir tiempo, recordar pequeños gestos y hacer espacio para lo importante.','Luz cálida, papel, detalles de invierno y escenas cotidianas sin productos ficticios.'],
 'halloween'=>['Halloween y Castañada','Cultura, humor y participación','El otoño tiene muchas maneras de contar historias: tradiciones, sorpresas y situaciones que nos hacen sonreír.','Texturas de otoño, castañas, sombras suaves y composiciones humorísticas originales.'],
 'summer'=>['Verano','Inspiración, utilidad y participación','Cambiar de ritmo invita a mirar lo cotidiano de otra manera y disfrutar de aquello que tenemos cerca.','Luz natural mediterránea, planos detalle y colores frescos; recursos reales o generados sin marcas ficticias.'],
 ];
 [$campaign,$objective,$opening,$visual]=$themes[$key];
 $treatments=[
 ['Guía práctica','Propón tres acciones concretas que cualquiera pueda probar.','Tres tarjetas con objetos o pictogramas sencillos.','Guarda esta idea para cuando la necesites.'],
 ['Contraste visual','Contrasta dos situaciones sin ridiculizar personas ni inventar resultados.','Pantalla partida o dos encuadres contrastados.','¿Con cuál te identificas?'],
 ['Historia breve','Cuenta un momento cotidiano con inicio, cambio y cierre.','Secuencia de tres momentos unidos por el mismo objeto o ambiente.','Cuéntanos una experiencia parecida.'],
 ['Humor original','Plantea una expectativa cotidiana y un remate inesperado y amable.','Meme de dos paneles o reacción en vídeo, textos separados del fondo.','Comparte con quien lo entendería.'],
 ['Pregunta abierta','Formula una pregunta concreta y ofrece un ejemplo de respuesta sin darlo por universal.','Composición tipográfica con espacio para interacción.','Deja tu respuesta.'],
 ['Descubrimiento','Explica un detalle interesante; si es factual, exige una fuente antes de publicarlo.','Macro o ilustración explicativa, fuente en el copy cuando proceda.','¿Lo conocías?'],
 ['Consejo aplicable','Ofrece una decisión sencilla con un ejemplo práctico.','Checklist breve, fotografía real o iconografía.','Guarda este consejo.'],
 ['Perspectiva sensorial','Invita a observar un sonido, una textura o un pequeño cambio.','Planos detalle, luz y sonido ambiente.','¿Qué detalle añadirías?'],
 ['Comunidad','Invita a compartir una experiencia o una recomendación propia.','Escena abierta con elementos cotidianos y pregunta editable.','Comparte tu versión.'],
 ['Resumen útil','Recoge lo esencial de la temática sin afirmar resultados ni promociones.','Retícula de tres conceptos con cierre visual.','Envíalo a quien le pueda servir.'],
 ];
 [$angle,$action,$shot,$cta]=$treatments[$i%count($treatments)];
 $phase=$event?'Fecha clave':($i<max(1,(int)($count*.25))?'Anticipación':($i>=(int)($count*.8)?'Cierre':'Desarrollo'));
 $copy=$event?"Hoy ponemos el foco en $title. $opening":match($angle){
 'Guía práctica'=>"Antes de seguir, piensa en qué necesitas y en qué pequeño paso puedes dar hoy. $title.",
 'Contraste visual'=>"No siempre coinciden lo que imaginamos y lo que ocurre. $title: mira las dos perspectivas.",
 'Historia breve'=>"A veces una escena cotidiana cuenta más de lo que parece. Hoy nos fijamos en $title.",
 'Humor original'=>"Cuando todo parece sencillo hasta que aparece ese pequeño detalle… $title.",
 'Pregunta abierta'=>"$title: si solo pudieras elegir una opción, ¿cuál sería y por qué?",
 'Descubrimiento'=>"Hay detalles que pasan desapercibidos hasta que alguien nos invita a mirarlos. Hoy: $title.",
 'Consejo aplicable'=>"Una idea para poner en práctica sin grandes complicaciones: $title.",
 'Perspectiva sensorial'=>"Fíjate en lo que cambia cuando prestamos atención a los pequeños detalles. $title.",
 'Comunidad'=>"$title. Nos interesa conocer otras formas de vivirlo, no solo una respuesta.",
 default=>"Quédate con una idea que puedas aplicar de verdad. Hoy cerramos el foco en $title."};
 return seasonal_editorial_brief($campaign,$objective,$copy,$visual.' '.$shot,$cta,$format,$phase)."\nEnfoque específico: $title. $action";
}
