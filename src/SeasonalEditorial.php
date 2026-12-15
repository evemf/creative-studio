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
 'sant_joan'=>['title'=>'Sant Joan y comienzo del verano','month'=>6,'date'=>'06-24','category'=>'culture','objective'=>'Tradición y convivencia','pieces'=>[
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

 'summer_discovery'=>['title'=>'Agosto: descubre lo que tienes cerca','month'=>8,'date'=>'08-15','category'=>'seasonal','objective'=>'Descubrimiento, descanso y comunidad','pieces'=>[
 [-10,'carousel','Un pequeño mapa de descubrimientos','Elige un lugar conocido, un detalle que nunca has fotografiado y una historia que te gustaría conocer. No hace falta viajar lejos para explorar.','Mapa abstracto con tres tarjetas ilustradas, sin destinos ficticios.','Guarda este pequeño reto.'],
 [-5,'reel','El verano a cámara lenta','El sonido de las hojas, una sombra que cambia y una conversación sin reloj. ¿Qué momento de agosto guardarías?','Tres clips reales o autorizados con sonido ambiente y montaje pausado.','Comparte tu pequeño momento.'],
 [0,'feed','Un día sin lista de pendientes','Deja un hueco para hacer algo simplemente porque te apetece. No todo necesita convertirse en una tarea.','Sombra de árbol y cuaderno cerrado, composición limpia.','¿Qué harías con una hora libre?'],
 [5,'story','Descubre algo nuevo en tu barrio','Una fachada, una palabra, un árbol o una historia. Hoy el reto es observar algo que siempre pasa desapercibido.','Tarjeta vertical con marco fotográfico y pregunta.','Comparte tu descubrimiento.']]],
 'education_day'=>['title'=>'Día Internacional de la Educación','month'=>1,'date'=>'01-24','category'=>'awareness','objective'=>'Aprendizaje y acceso al conocimiento','pieces'=>[
 [-5,'carousel','Aprender no es solo memorizar','Prueba a explicar una idea con tus propias palabras, buscar un ejemplo y formular una pregunta nueva.','Tres tarjetas con ejemplos de aprendizaje cotidiano.','Guárdalo para tu próxima sesión.'],
 [0,'feed','El conocimiento se comparte','Una pregunta bien planteada puede abrir una conversación que nos enseñe algo a todos.','Libreta abierta, bocadillos de diálogo y tipografía legible.','¿Qué te gustaría aprender este año?']]],
 'innovation'=>['title'=>'Creatividad e innovación','month'=>4,'date'=>'04-21','category'=>'awareness','objective'=>'Ideas y resolución de problemas','pieces'=>[
 [-4,'carousel','Tres formas de desbloquear una idea','Cambia de punto de vista, combina dos cosas distintas y prueba una versión pequeña antes de complicarla.','Tres composiciones geométricas y ejemplo visual por página.','Guarda el ejercicio.'],
 [0,'reel','El prototipo imperfecto','La primera versión no tiene que impresionar: tiene que ayudarte a descubrir qué mejorar.','Boceto, prueba y revisión en tres planos; no atribuir resultados a una marca ficticia.','¿Qué idea probarías hoy?']]],
 'small_business'=>['title'=>'Día de las microempresas y pymes','month'=>6,'date'=>'06-27','category'=>'commercial','objective'=>'Visibilidad y confianza','pieces'=>[
 [-5,'carousel','Lo que sostiene un pequeño negocio','Preparar, escuchar, resolver imprevistos y revisar los detalles son partes del trabajo que no siempre llegan al escaparate.','Cuatro escenas de oficios genéricos, sustituibles por recursos reales de marca.','Reconoce un negocio de tu entorno.'],
 [0,'feed','Detrás de cada proyecto hay decisiones','Apoyar a un pequeño negocio también puede ser recomendarlo, dar una opinión útil o respetar su trabajo.','Ilustración editorial de comercios y talleres sin logotipos ficticios.','Comparte un proyecto que merece conocerse.']]],
 'food_day'=>['title'=>'Día Mundial de la Alimentación','month'=>10,'date'=>'10-16','category'=>'awareness','objective'=>'Alimentación y aprovechamiento responsable','pieces'=>[
 [-5,'carousel','Antes de que algo termine en la basura','Revisa qué tienes, piensa qué puedes aprovechar y planifica una comida con lo que ya está disponible.','Tres tarjetas con ingredientes neutros y almacenamiento, sin consejos médicos.','Guarda la lista.'],
 [0,'reel','Una nueva idea con lo que ya tienes','Abrir la nevera también puede ser un ejercicio de creatividad. Empieza por los ingredientes que necesitan utilizarse primero.','Planos de ingredientes, preparación y resultado; respetar seguridad alimentaria.','Comparte una idea de aprovechamiento.']]],
 'language_day'=>['title'=>'Día Internacional de la Lengua Materna','month'=>2,'date'=>'02-21','category'=>'culture','objective'=>'Lenguas y diversidad cultural','pieces'=>[
 [-4,'carousel','Palabras que no queremos perder','Cada lengua ofrece maneras de contar lo cotidiano. Pregunta por una expresión familiar y por el contexto en que se utiliza.','Tarjetas tipográficas con ejemplos aportados por hablantes y revisados.','Comparte una expresión de tu lengua.'],
 [0,'feed','Hay muchas maneras de decir lo mismo','Escuchar otras lenguas permite descubrir matices, historias y formas distintas de expresar una misma emoción.','Composición con bocadillos de conversación sin traducciones inventadas.','¿Qué palabra te gusta especialmente?']]],
 'year_review'=>['title'=>'Balance del año y agradecimiento','month'=>12,'date'=>'12-31','category'=>'seasonal','objective'=>'Comunidad y fidelización','pieces'=>[
 [-5,'carousel','Lo que merece quedarse','Tres preguntas para cerrar el año: qué aprendiste, qué compartiste y qué quieres llevar contigo.','Retrospectiva en tres tarjetas; si se adapta a marca, usar hitos reales.','Guarda estas preguntas.'],
 [-2,'reel','Doce meses en pequeños momentos','No hace falta que cada mes haya sido extraordinario para recordar algo valioso.','Montaje con recursos reales autorizados o escenas genéricas, no logros ficticios.','¿Qué momento conservarías?'],
 [0,'feed','Gracias por lo compartido','Cerramos un capítulo con ganas de seguir aprendiendo. Gracias a quienes han formado parte del camino.','Luz nocturna, titular editable y espacio para marca.','Comparte un recuerdo del año.']]],
 ]+evergreen_education_campaigns();
}
function evergreen_education_campaigns():array {
 return [
 'microlearning'=>['title'=>'Microaprendizaje · una idea cada semana','month'=>1,'date'=>'01-11','category'=>'education','objective'=>'Autoridad útil y aprendizaje continuo','editorial_tags'=>['educación','formación','aprendizaje','tecnología','education','training','learning'],'pieces'=>[
 [0,'reel','Aprende algo nuevo hoy','Elige una pregunta concreta y resuélvela en tres pasos. Empieza por algo que puedas aplicar.','Editorial arena, titular, tarjeta numerada, espacio para avatar opcional; voz en off o música.','Guarda la idea.'],
 [7,'carousel','Un ejemplo vale más que una definición','Compara una explicación abstracta con una situación cotidiana y explica qué cambia.','Portada, ejemplo, explicación y aplicación; ilustraciones editables.','¿Dónde lo aplicarías?'],
 [14,'reel','El error que conviene detectar','Antes de repetir una solución, comprueba si responde al problema real.','Estudio verde, contraste entre dos opciones y explicación; presentador opcional.','Comparte una duda real.'],
 [21,'story','Comprueba qué has aprendido','Formula una pregunta, deja tiempo para responder y revela la explicación revisada.','Dos pantallas, pregunta y respuesta; sin inventar resultados.','Responde antes de ver la solución.']]],
 'curiosity_series'=>['title'=>'Curiosidades que merecen explicación','month'=>2,'date'=>'02-08','category'=>'education','objective'=>'Descubrimiento cultural y conversación fundamentada','editorial_tags'=>['ciencia','historia','cultura','astronomía','naturaleza','research','science','history','culture'],'pieces'=>[
 [0,'reel','¿De dónde viene esta idea?','Investiga el origen de un concepto relacionado con tu ámbito y sitúalo en su contexto.','Estudio verde con ilustración y titular; narración y fuente visible.','¿Conocías su origen?'],
 [7,'carousel','Mito, evidencia y matices','Distingue una creencia extendida de lo que puede sostener una fuente fiable. Si falta evidencia, déjalo como pregunta.','Tres tarjetas: pregunta, evidencia, matiz; citas editables.','Guárdalo para contrastarlo.'],
 [14,'reel','Una comparación que aclara','Elige dos conceptos cercanos y muestra con un ejemplo en qué se diferencian.','Dos planos relacionados, tarjeta de explicación y avatar opcional.','¿Cuál te sorprende más?'],
 [21,'story','El reto de la semana','Plantea una pregunta cuya respuesta esté documentada y revela la solución después.','Pregunta vertical, pausa, respuesta y fuente.','Intenta responder.']]],
 'behind_the_craft'=>['title'=>'Del oficio al resultado','month'=>3,'date'=>'03-08','category'=>'education','objective'=>'Mostrar conocimiento práctico y trabajo real','editorial_tags'=>['artesanía','cocina','cuina','gastronomía','diseño','craft','restaurant','food','materiales','taller','software'],'pieces'=>[
 [0,'reel','El detalle que lo cambia todo','Explica una decisión concreta de un proceso que conozcas y por qué importa.','Planos detalle de manos y materiales autorizados; presentador opcional.','¿Te habías fijado en ese detalle?'],
 [7,'carousel','De la primera idea al resultado','Describe las fases reales de un proceso y qué se comprueba en cada una.','Cuaderno editorial, fotografías reales o ilustraciones marcadas como tales.','Guarda el proceso.'],
 [14,'reel','Una técnica para probar','Elige una práctica sencilla del oficio que el público pueda comprender o aplicar.','Pizarra fotográfica o editorial arena; demostración, explicación y cierre.','¿Qué técnica quieres ver después?'],
 [21,'feed','Lo que aprendimos al revisar','Comparte una observación confirmada sobre el proceso, o formula una pregunta abierta si aún no hay datos.','Fotografía autorizada del trabajo o composición tipográfica original.','Comparte tu experiencia.']]],
 'practice_challenge'=>['title'=>'Cuatro semanas de práctica','month'=>4,'date'=>'04-05','category'=>'education','objective'=>'Participación y mejora progresiva','editorial_tags'=>['deporte','esport','billar','blackball','training','sport','educación','hábitos','practice'],'pieces'=>[
 [0,'reel','El punto de partida','Define una habilidad concreta y una práctica pequeña que puedas repetir.','Editorial arena; demostración autorizada y zona para locutor.','Elige tu objetivo.'],
 [7,'story','La primera prueba','Observa cómo ejecutas el ejercicio y anota una dificultad concreta.','Tarjeta vertical con una pregunta, no una valoración automática.','¿Qué te cuesta más?'],
 [14,'carousel','Cambia una sola cosa','Prueba un ajuste a la vez y observa si te ayuda a ejecutar mejor la tarea.','Antes y después ilustrativo, sin inventar mejoras cuantitativas.','Guarda tu observación.'],
 [21,'reel','Revisa lo aprendido','Compara tu práctica actual con tu punto de partida y decide el siguiente paso.','Estudio verde, dos escenas de práctica y cierre narrado opcional.','¿Qué quieres practicar ahora?']]]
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
/** Specific, usable editorial copy and format for every regular long-campaign slot.
 * The selected calendar date is independent from the creative sequence. */
function seasonal_long_pieces(string $key):array {
 return match($key){
 'black_friday'=>[
 ['Antes de llenar el carrito','Haz una lista de lo que realmente necesitas. Si una oferta no encaja en ella, también puedes dejarla pasar.','carousel','Lista escrita a mano, tres tarjetas de prioridades.'],
 ['Tres preguntas para decidir','¿Lo usarás? ¿Encaja en tu presupuesto? ¿Has revisado las condiciones? Tres preguntas antes de comprar.','carousel','Tres tarjetas con casillas y producto abstracto.'],
 ['El precio no lo cuenta todo','Compara duración, utilidad y condiciones. Una decisión informada va más allá de un número grande en pantalla.','feed','Detalle de materiales y balanza visual sin cifras.'],
 ['Yo entrando a mirar una cosa','La intención era mirar. El carrito tenía otros planes. Una pausa antes de confirmar puede venir bien.','reel','Meme original: entrada tranquila, carrito creciente, mirada de sorpresa.'],
 ['Elige según tu necesidad','Empieza por el problema que quieres resolver y compara solo alternativas que cumplan esa función.','carousel','Diagrama de decisión con tres ramas.'],
 ['¿Qué compra volverías a hacer?','Piensa en algo que sigues utilizando con gusto. ¿Qué hizo que aquella decisión mereciera la pena?','story','Pregunta vertical con espacio para respuesta.'],
 ['Comprar menos, elegir mejor','No necesitas comparar todo el catálogo. Dos opciones bien entendidas pueden ser más útiles que veinte pestañas abiertas.','feed','Dos objetos y espacio negativo.'],
 ['Mira de cerca','Un acabado, una unión o una instrucción clara pueden ayudarte a valorar un producto. Comprueba lo que importa en tu caso.','reel','Macro, plano general y detalle funcional.'],
 ['La lista de última hora','Antes de confirmar: precio final, condiciones de devolución y entrega. Que las sorpresas no lleguen después.','carousel','Checklist de tres comprobaciones.'],
 ['El coste del impulso','¿Lo querías antes de verlo anunciado? Si no lo tienes claro, date tiempo para pensarlo.','feed','Reloj, lista y botón de pausa en capa.'],
 ['Lo caro y lo barato','El precio por sí solo no demuestra calidad. Compara características y condiciones concretas.','carousel','Dos columnas con criterios, sin precios ni marcas.'],
 ['Una etiqueta que conviene leer','Busca información comprensible sobre lo que eliges. Si algo no queda claro, pregunta antes de comprar.','reel','Planos de etiqueta neutra, lupa y pregunta editable.'],
 ['Regalos que tienen sentido','Piensa primero en la persona, no en el escaparate. Sus hábitos e intereses pueden orientar mejor el regalo.','feed','Objetos simbólicos y tarjeta sin producto ficticio.'],
 ['Detrás de un buen resultado','Preparar, revisar y cuidar los detalles también aporta valor. Descubre qué hay detrás de aquello que eliges.','reel','Tres planos de un proceso genérico o real de marca.'],
 ['Una pausa de diez minutos','Deja la decisión en espera y vuelve a tu lista de necesidades. No tienes que resolverlo todo ahora.','story','Temporizador gráfico sin urgencia comercial.'],
 ['El carrito frente a la lista','Cuando recuerdas que la lista tenía dos cosas y el carrito ya parece una mudanza.','reel','Dos planos de contraste con remate original.'],
 ['Preguntas que sí ayudan','Si tienes dudas sobre uso, condiciones o entrega, escríbelas antes de decidir.','carousel','Tarjetas de preguntas frecuentes sin respuestas inventadas.'],
 ['Revisa la letra pequeña','Lee las condiciones de la promoción y qué incluye exactamente. Una oferta clara se entiende sin adivinar.','feed','Documento neutro con detalles destacados.'],
 ['¿Y si no compras nada?','Reparar, reutilizar o esperar también son alternativas válidas cuando cubren la misma necesidad.','carousel','Tres rutas de decisión con ilustraciones.'],
 ['Lo que utilizas de verdad','Piensa en los objetos o servicios que forman parte de tu día. ¿Qué características hacen que los sigas eligiendo?','story','Pregunta sobre uso cotidiano.'],
 ['Reconoce la calidad','Observa materiales, funcionamiento y mantenimiento cuando sean relevantes. Busca información comprobable.','reel','Planos detalle con anotaciones editables.'],
 ['Ordena prioridades','Imprescindible, útil, prescindible. Clasifica tus opciones antes de que llegue la fecha.','carousel','Tres columnas claras.'],
 ['Condiciones antes del titular','Comprueba si la promoción tiene límites, fechas o requisitos. No des por hecho que todo está incluido.','feed','Bloque informativo y espacio para condiciones reales.'],
 ['Cuenta atrás sin presión','Quedan decisiones por tomar, no obligaciones de comprar. Quédate con las opciones que ya has revisado.','story','Calendario sencillo y pregunta.'],
 ['Antes del último día','Recupera tu lista y confirma lo que aún necesita respuesta. Si hay dudas importantes, pregúntalas.','carousel','Lista con casillas pendientes.'],
 ['Último repaso','Precio final, entrega, condiciones y necesidad real. Cuatro comprobaciones antes de confirmar.','carousel','Cuatro tarjetas de cierre.'],
 ['Tu elección, tu ritmo','No hay una compra obligatoria. Decide con la información que tienes y el presupuesto que te has marcado.','feed','Cartel tipográfico con reloj y espacio negativo.'],
 ['La decisión de mañana','Si aún tienes preguntas, resuélvelas antes de confirmar. Una decisión tranquila es mejor que una compra que no entiendes.','story','Pregunta vertical con espacio para dudas concretas.'],
 ],
 'christmas'=>[
 ['Diciembre empieza con una lista distinta','Además de las tareas, reserva tiempo para las personas y los pequeños momentos que quieres disfrutar.','carousel','Planificador con tres bloques: hacer, compartir, descansar.'],
 ['La tradición que vuelve','Cada familia guarda alguna costumbre que reaparece cuando llega diciembre. ¿Cuál es la tuya?','story','Pregunta sobre fondo de luces suaves.'],
 ['Un regalo que no ocupa espacio','Una conversación, una receta enseñada o una tarde compartida también pueden convertirse en un regalo.','reel','Tres momentos cotidianos con transiciones suaves.'],
 ['Cuando diciembre tiene demasiadas cenas','El calendario decía «una tarde tranquila». Diciembre tenía otros planes.','reel','Meme de agenda que se llena y reacción humorística.'],
 ['Menos envoltorio, más intención','Piensa en lo que la otra persona necesita o disfruta. El detalle empieza antes de envolverlo.','carousel','Papel, tarjeta y objeto simbólico en capas.'],
 ['Una mesa para conversar','No hace falta que todo salga perfecto para disfrutar de una conversación compartida.','feed','Mesa cálida con sillas distintas, sin personas ficticias de marca.'],
 ['La historia de un adorno','Elige un objeto que solo aparece en estas fechas y cuenta de dónde viene, si conoces su historia.','story','Marco para foto y pregunta editable.'],
 ['La receta que alguien recuerda','Hay sabores que nos devuelven a un lugar o a una conversación. ¿Cuál asocias con estas fechas?','reel','Ingredientes, preparación y mesa; archivo autorizado.'],
 ['El descanso también se celebra','Deja algún hueco sin planes. Celebrar no significa llenar todos los días.','feed','Ventana de invierno y composición tranquila.'],
 ['Pequeños gestos para acompañar','Pregunta, escucha y ofrece compañía sin imponer un plan. Cada persona vive diciembre a su manera.','carousel','Tres escenas ilustradas inclusivas.'],
 ['El detalle que quedó para el final','Cuando tienes todo preparado y recuerdas justo aquello que faltaba.','reel','Meme original con lista y remate visual.'],
 ['Una recomendación para estas fechas','Comparte una lectura, una actividad o una película que te haya acompañado.','story','Tarjetas de recomendación sin portadas protegidas.'],
 ['Recordar lo compartido','Antes de cerrar el año, piensa en un momento sencillo que te gustaría conservar.','feed','Fotografía abstracta con luz cálida.'],
 ['Una idea para el próximo capítulo','Elige una cosa que quieras repetir y otra que quieras hacer de una manera distinta.','carousel','Dos bloques de reflexión.'],
 ['Gracias por estar','A quienes han compartido conversación, tiempo o ideas: gracias por formar parte del camino.','feed','Tipografía de agradecimiento con fondo sencillo.'],
 ],
 'halloween'=>[
 ['El otoño también cuenta historias','Una castaña, una calabaza o una tarde de hojas secas pueden ser el inicio de una historia.','feed','Bodegón otoñal con textura y luz lateral.'],
 ['Cuando el susto era el presupuesto','Pensabas que lo difícil era elegir el disfraz. Luego apareció la lista de accesorios.','reel','Meme de accesorios acumulados y reacción final.'],
 ['Castañada o Halloween','Hay distintas formas de celebrar el otoño. ¿Qué tradición disfrutas y cómo la haces tuya?','story','Dos ambientes visuales sin oposición cultural.'],
 ['Un ambiente de misterio en tres planos','Sombra, sonido y un detalle inesperado: tres recursos para contar una pequeña historia.','carousel','Tres encuadres ilustrados, sin violencia.'],
 ['El disfraz improvisado','Cuando tienes cinco minutos y decides que una sábana ya es una dirección de arte.','reel','Humor con disfraz original y remate editable.'],
 ['Tradiciones que pasan de mano en mano','Pregunta cómo se celebraba el otoño en tu casa y qué costumbres se han mantenido.','feed','Manos preparando castañas y mesa familiar genérica.'],
 ['Una historia sin monstruos','El misterio puede estar en una puerta entreabierta, una luz que cambia o una pregunta sin responder.','reel','Tres planos de suspense suave.'],
 ['¿Qué sabor tiene octubre?','Castañas, boniatos, panellets o aquello que asocias con las tardes de otoño.','story','Pregunta con ilustraciones de temporada.'],
 ['Decorar con lo que ya tienes','Prueba a combinar papel, sombras y objetos cotidianos para crear un rincón otoñal.','carousel','Tres pasos de decoración sencilla.'],
 ['La película que siempre vuelve','¿Qué película o relato asocias con estas fechas? Cuéntanos qué ambiente te gusta, sin spoilers.','feed','Butaca y proyector abstractos, sin fotogramas protegidos.'],
 ['La reacción cuando se apaga la luz','Un ruido cotidiano parece otra cosa cuando cambia el ambiente.','reel','Reacción original con final humorístico.'],
 ['Una noche para compartir historias','Prepara una pequeña historia, una pregunta y algo para compartir. No hace falta un gran escenario.','carousel','Tres tarjetas con instrucciones de encuentro.'],
 ['Reto: una historia en tres imágenes','Elige un objeto, una sombra y un desenlace. ¿Qué historia puedes construir con ellos?','story','Tres marcos vacíos para participación.'],
 ['El último detalle antes de celebrar','Reserva tiempo para disfrutar, revisa lo imprescindible y deja hueco a la improvisación.','feed','Checklist otoñal de cierre.'],
 ],
 'summer'=>[
 ['Un verano con menos prisa','Elige un momento del día que quieras disfrutar sin convertirlo en una tarea.','feed','Sombra, reloj y luz mediterránea.'],
 ['Tres planes cerca de casa','Pasear, descubrir un rincón nuevo o compartir una tarde. Elige según tus ganas y posibilidades.','carousel','Tres tarjetas de actividades genéricas.'],
 ['La primera tarde de calor','Cuando sales pensando que la brisa será suficiente y descubres que la sombra tenía razón.','reel','Meme de contraste entre sol y sombra.'],
 ['Tu rincón de verano','¿Qué lugar cotidiano te ayuda a cambiar de ritmo?','story','Marco fotográfico y pregunta.'],
 ['Descubrir con otros ojos','Observa un detalle que siempre pasas por alto. Puede ser una textura, un sonido o una conversación.','reel','Tres clips macro y sonido natural.'],
 ['Preparar una salida sencilla','Revisa el tiempo, las necesidades del grupo y qué puedes llevar sin cargar de más.','carousel','Checklist de preparación sin datos meteorológicos inventados.'],
 ['Un momento sin pantalla','Prueba a reservar un rato para observar, leer o conversar sin mirar notificaciones.','feed','Libro abierto y móvil boca abajo.'],
 ['El sabor de una tarde','Una fruta, una bebida o una receta puede convertirse en un recuerdo de verano.','story','Pregunta con detalles gastronómicos.'],
 ['Una foto, tres encuadres','Prueba a contar el mismo momento desde lejos, desde cerca y desde un ángulo inesperado.','carousel','Tres marcos fotográficos con ejemplos.'],
 ['El plan B','Cuando el plan perfecto cambia y acabas disfrutando más de lo que habías previsto.','reel','Dos escenas y remate original.'],
 ['Viajar ligero','Haz una lista de lo imprescindible y otra de lo que puedes dejar en casa.','carousel','Maleta abierta y dos columnas.'],
 ['Un sonido que guardaría','El mar, una plaza, un ventilador o una conversación. ¿Qué sonido te recuerda al verano?','story','Onda sonora ilustrada y pregunta.'],
 ['Una historia en el barrio','Pregunta por una anécdota local y verifica sus detalles antes de compartirla.','feed','Calle autorizada y espacio de texto.'],
 ['La hora dorada','La luz cambia a lo largo del día. Prueba a observar el mismo lugar en dos momentos distintos.','reel','Mismo encuadre con dos luces.'],
 ['Aprender una cosa pequeña','Elige una habilidad que puedas probar sin exigirte dominarla: una receta, un dibujo o una palabra.','carousel','Tres tarjetas de aprendizaje.'],
 ['El objeto que siempre olvidas','La lista estaba lista. El objeto imprescindible decidió quedarse en casa.','reel','Meme original de salida y regreso.'],
 ['Un día de lluvia también cuenta','Cambia el plan, no la expectativa de disfrutar. ¿Qué actividad elegirías bajo techo?','story','Dos alternativas de interior.'],
 ['Compartir una recomendación','Un libro, una ruta o una actividad que realmente conozcas puede ayudar a otra persona a descubrir algo.','feed','Cuaderno de recomendaciones.'],
 ['Un mapa de pequeños descubrimientos','Marca tres lugares o detalles que te gustaría conocer mejor antes de que termine el verano.','carousel','Mapa ilustrado sin ubicaciones inventadas.'],
 ['El momento que no estaba planeado','Las mejores escenas a veces aparecen entre dos planes. Guarda un detalle de lo inesperado.','reel','Montaje de tres momentos espontáneos autorizados.'],
 ['Una mesa al aire libre','Preparar un encuentro sencillo puede empezar con una pregunta: ¿qué necesita cada persona para estar cómoda?','feed','Mesa exterior genérica y sombra.'],
 ['¿Qué receta repetirías?','Comparte una preparación que te guste en esta época y explica por qué.','story','Marco culinario y pregunta.'],
 ['Una idea de reutilización','Antes de comprar accesorios nuevos, revisa qué objetos ya tienes y cómo pueden servirte.','carousel','Tres ejemplos de reutilización.'],
 ['Turista en tu propia calle','Cuando visitas una esquina conocida con la atención que pondrías en una ciudad nueva.','reel','Planos de fachada, detalle y mirada.'],
 ['Un descanso que no necesita explicación','No hace falta llenar cada hueco. Un rato tranquilo también puede ser un buen plan.','feed','Hamaca o silla vacía y luz suave.'],
 ['Reto de colores','Busca tres colores de verano en lugares cotidianos y crea una pequeña composición con ellos.','carousel','Paleta y tres fotos de detalle.'],
 ['Una conversación pendiente','Piensa en alguien con quien hace tiempo que no hablas. Un mensaje breve puede abrir un encuentro.','story','Tarjeta de pregunta sin datos personales.'],
 ['El verano en miniatura','Cuenta una tarde con solo tres escenas: llegada, detalle y despedida.','reel','Storyboard de tres planos.'],
 ['Lo que cambia por la noche','Observa cómo cambia el ambiente de un mismo lugar cuando baja el sol.','feed','Comparación de luces sin afirmar datos horarios.'],
 ['Una alternativa al plan de siempre','Cambia un pequeño elemento de tu rutina y observa qué ocurre.','carousel','Tres alternativas cotidianas.'],
 ['El equipaje imaginario','Cuando preparas una bolsa para una tarde y parece que te mudas de continente.','reel','Meme de acumulación con remate.'],
 ['Tu pequeño ritual','¿Qué haces en verano que te gustaría conservar durante el resto del año?','story','Pregunta sobre fondo calmado.'],
 ['Una imagen sin filtros','Busca una escena con luz natural y deja que la composición cuente la historia.','feed','Fotografía editorial con espacio negativo.'],
 ['Mirar antes de fotografiar','Dedica un momento a observar antes de sacar el móvil. Después elige qué quieres recordar.','carousel','Tres pasos de observación.'],
 ['La última semana no es una carrera','No necesitas completar una lista de planes para que el verano haya valido la pena.','feed','Agenda con espacio libre.'],
 ['Un recuerdo en cinco segundos','Elige un clip breve que resuma una sensación: luz, sonido o movimiento.','reel','Montaje de clips autorizados.'],
 ['Una cosa que aprendiste','¿Qué detalle, habilidad o historia has descubierto estos meses?','story','Pregunta para comunidad.'],
 ['Lo que merece continuar','Elige un hábito agradable del verano y piensa cómo mantenerlo en la rutina.','carousel','Tres tarjetas de continuidad.'],
 ['Un álbum sin grandes titulares','No todos los recuerdos necesitan un acontecimiento extraordinario.','reel','Montaje de detalles cotidianos.'],
 ['Volver con calma','Prepara el cambio de ritmo reservando un pequeño espacio para descansar y organizarte.','feed','Mesa de trabajo con luz de final de verano.'],
 ['El último atardecer del calendario','El verano cambia de capítulo, pero los momentos compartidos pueden seguir acompañándonos.','feed','Atardecer autorizado, titular en capa.'],
 ],
 default=>[]};
}
function seasonal_long_event(string $title):array {
 return match($title){
 'Black Friday: condiciones reales y cierre de campaña'=>['Hoy es Black Friday. Si encuentras una opción que encaja con tu lista, revisa el precio final y las condiciones antes de decidir.','Cartel editorial con fecha y espacio para una oferta únicamente si está confirmada.','Consulta las condiciones reales.'],
 'Puente de diciembre'=>['Estos días pueden ser una ocasión para hacer una pausa, descubrir algo cerca o compartir tiempo.','Escena de paseo y luz de invierno.','¿Qué plan te apetece?'],
 'Festividad de diciembre'=>['Una pausa en el calendario puede servir para recuperar un pequeño momento que tenías pendiente.','Composición tranquila con taza y libreta.','Comparte tu idea.'],
 'Nochebuena'=>['Que esta noche haya espacio para compartir, descansar o vivirla a tu manera.','Mesa cálida y luz de velas sin productos ficticios.','Envía un saludo a alguien.'],
 'Navidad'=>['Feliz Navidad. Que no falten los pequeños gestos que hacen más amable el día.','Luz cálida y tarjeta tipográfica original.','Comparte estas palabras.'],
 'Sant Esteve / San Esteban'=>['Bon Sant Esteve. Hoy también podemos disfrutar de lo compartido, con un ritmo más tranquilo.','Mesa de sobremesa y detalles de invierno.','Cuéntanos tu tradición.'],
 'Fin de año'=>['Cerramos un capítulo. Quédate con lo aprendido, lo compartido y lo que quieres llevar contigo.','Luces nocturnas y composición de cierre.','¿Qué recuerdo conservarías?'],
 'Halloween y Castañada'=>['Entre historias, castañas y disfraces, cada persona encuentra su manera de celebrar el otoño.','Bodegón de castañas y calabazas, humor ligero.','¿Cómo lo celebras?'],
 'Todos los Santos'=>['Hoy puede ser una fecha de recuerdo, tradición y tiempo compartido. Cada persona la vive de forma distinta.','Luz natural y flores, composición respetuosa.','Comparte un recuerdo si te apetece.'],
 'Víspera de Sant Joan'=>['Una noche para compartir y celebrar con respeto a quienes la viven de otra manera.','Guirnaldas, mesa y luz de tarde.','¿Qué tradición conservas?'],
 'Sant Joan'=>['Bon Sant Joan. Que la celebración deje buenos recuerdos y tiempo para disfrutar.','Amanecer mediterráneo.','Comparte un momento de la verbena.'],
 default=>['Hoy puede ser un buen día para disfrutar de un pequeño descanso y compartir tiempo con quien elijas.','Paisaje estival tranquilo y titular breve.','¿Qué pequeño plan tienes?']};
}
