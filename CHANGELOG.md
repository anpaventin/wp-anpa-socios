# Changelog — ANPA Socios

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.137.0] - 2026-12-09

### Changed
- As confirmacións da área de socios (renovar o carné, rexeitar praza, solicitar baixa, retirar solicitude, dar de baixa un fillo/a), do portal de tendas (retirar cambios, versión antiga ou oferta, renovar o QR), da caixa (pechar a caixa, desfacer un uso) e do editor do acordo («Restablecer o texto orixinal») usan agora unha ventá na propia páxina en vez do cadro nativo do navegador. Mantense o texto da pregunta, o botón leva o verbo real (por exemplo «Renovar carné», «Retirar oferta») e «Cancelar» ten o foco inicial; Esc ou tocar fóra equivalen a cancelar. No móbil os botóns ocupan todo o ancho, un debaixo do outro. Se o navegador non admite a ventá, sae o cadro nativo de sempre. No panel de administración, a vista previa do acordo usa a ventá do panel.
- Quítanse restos do panel que xa non se usaban (o antigo espazo de mensaxes, unha folla de estilos sen cargar e unha lista de matrículas por grupo á que non se chegaba). Cando o actualizador rexeita unha versión sen pegada SHA-256, o rexistro di agora que versión era.

## [1.136.0] - 2026-12-09

### Changed
- Base común de aspecto para todo o panel (cores, botóns, avisos, táboas).
- As mensaxes do panel (gardado, erros, avisos) saen agora nun cadro flotante arriba á dereita: as de éxito e información desaparecen soas aos 5 segundos; as de erro e aviso quedan ata premer «Pechar». As táboas xa levan o aspecto común, e hai un distintivo opcional para o estado.
- Axustes xerais e Contidos da web: cabeceira con liña descritiva, cada grupo nunha caixa, formularios en filas comúns, o borrado da base de datos na caixa «Zona sensible» e sen estilos en liña.
- Colaboradores: cabeceira con liña descritiva, cada sección nunha caixa, táboas co aspecto común con desprazamento, estado con distintivo de texto, accións de rexeitar e dar de baixa como ligazón perigosa e sen estilos en liña. O mesmo para Captación (contactos, solicitudes, acordo), Difusión das vantaxes e Materiais: caixas por sección, táboas co aspecto común e as cores en clases (o contacto que xa colabora segue en verde).
- Socios e Extraescolares: pestanas de WordPress para os grupos (Familias, Operacións…) e, debaixo, as seccións como ligazóns (Socios/as | Fillos/as) co contador de pendentes nun distintivo; cabeceira común con liña descritiva; en Socios/as, as exportacións (CSV, folla .ods e Socios IBAN) agrúpanse no botón «Exportar ▾».
- Módulos, Estrutura escolar, Asistente, Xunta directiva e Plantillas dos correos: cada sección nunha caixa, táboas co aspecto común con desprazamento, o estado (Activo/Apagado, Editada/Orixinal) nun distintivo, «Eliminar» e «Restaurar» como ligazón perigosa e sen estilos en liña.
- Inicio e Axuda: cabeceira común con liña descritiva, cada caixa e sección nunha tarxeta, os estados en distintivos, a táboa de shortcodes co aspecto común e sen estilos en liña.
- Todas as confirmacións do panel de administración usan agora a ventá común (obxecto e consecuencia no texto, botón co verbo real e «Cancelar» con foco inicial) en vez do cadro nativo do navegador; a área de socios e o portal de tendas seguen igual.

### Fixed
- No móbil, os botóns das táboas (por exemplo en Extraescolares → Actividades) xa non se montan uns enriba doutros nin sobre as filas seguintes; a ficha do socio/a e o formulario «Engadir comercio» xa non se cortan polos lados.

## [1.135.0] - 2026-12-07

### Changed
- En «Inicio», «Cifras da ANPA» sepárase en grupos con título: «Socios» (familias socias e alumnado, sempre), «Extraescolares» (inscricións, prazas libres e lista de espera; desaparece enteiro se ese módulo está apagado) e «Colaboradores» (só co módulo activo). Así as cifras de socios seguen á vista aínda que se desactiven as extraescolares.
- Novo no grupo «Colaboradores»: «Empresas colaboradoras» (as que xa colaboran, non as candidatas nin os contactos de captación) e «Ofertas activas» (as publicadas e vixentes hoxe). Son as mesmas que ven as familias na lista pública.

## [1.134.0] - 2026-12-07

### Added
- Nova páxina «Inicio», a primeira do menú da ANPA: ao premer o menú do plugin ábrese ela (antes levaba directamente a «Socios») e «Socios» pasa a ser a segunda entrada. Os enlaces antigos a «Socios» seguen funcionando.
- «Inicio» amosa, de arriba abaixo: «Pendentes da xunta» (altas de socios, matrículas fóra de prazo, baixas de socios, baixas de extraescolares se ese módulo está activo e cambios por exportar á Lista Gmail, cada un co seu botón «Revisar» que leva á pestana exacta; se non hai nada, un «Nada pendente» en verde), «Cifras da ANPA» do curso activo (familias socias, alumnado, inscricións, prazas libres e lista de espera, co número real, sen o «menos de 5» da web pública), «Colaboradores» (só co módulo activo: solicitudes novas, vantaxes por revisar, logos por descargar e cantos contactos de captación hai en cada estado, cada estado co seu enlace á lista filtrada) e «Estado do sistema» (configuración obrigatoria, clave bancaria, última copia de seguridade, actualización do plugin e módulos activos). En móbil os bloques apílanse.
- O plugin lembra agora cando se descargou a última copia de seguridade (só esa data) e «Inicio» amósaa; se aínda non se fixo ningunha, di «Aínda non se fixo ningunha» e leva a Axustes xerais → Seguridade e copias.
- A fila «Actualización do plugin» di «Dispoñible X.Y.Z» (con enlace a Plugins) ou «Ao día», a partir do que WordPress xa sabe, sen facer ningunha consulta nova.

### Changed
- A páxina de inicio antiga, con tarxetas de explicación, desaparece: «Inicio» ocupa o seu lugar.

## [1.133.0] - 2026-12-07

### Changed
- A «Baixa comunicada pola empresa» é agora un único botón «Baixa» en cada fila (nas matrículas do grupo e no Listado de matrículas), e as filas xa non pasan a dúas liñas. Ao premelo ábrese unha ventá co alumno/a e a actividade, as opcións «Efectiva xa» e «Ao remate do trimestre» e unha explicación do que pasa; con «Rexistrar» (que non se activa ata escoller unha opción) queda rexistrada a baixa, igual que antes. Xa non sae a pregunta de confirmación do navegador: a propia ventá é a confirmación.
- Novo aviso emerxente reutilizable no panel (ventá nativa): pécha con Esc, con «Cancelar» ou premendo fóra, e o foco volve ao botón que a abriu.
- A sección «Xestión» do menú pasa a chamarse «Socios» (submenú, título da páxina, axuda e textos de axuda). O nome do menú principal («Xestión ANPA», configurable en Axustes) non cambia.
- A pestana interior «Socios» pasa a chamarse «Familias» (Socios/as e Fillos/as), e todas as rutas dos avisos, correos e axuda nomean o camiño real («Socios → Familias → Socios/as», «Extraescolares → Matrículas»). O asunto «Revisión semanal de Xestión» pasa a ser «Revisión semanal de aprobacións». As plantillas de correo que a xunta xa editou conservan o seu texto.
- Ao premer «Rexeitar» ou «Confirmar baixa» en «Baixas de actividades pendentes», a fila do Listado de matrículas actualízase soa, sen recargar a páxina.

## [1.132.0] - 2026-12-07

### Security
- O actualizador xa non instala unha actualización do plugin se o ficheiro de detalles non trae a pegada SHA-256 ou se a descarga non é a anunciada: non se instala nada e queda un aviso no rexistro de erros. As actualizacións doutros plugins e a subida manual do zip non cambian.
- Os contadores que aínda se lían e escribían sen bloqueo pasan ao mesmo bloqueo seguro que o resto: envíos do código de cambio de correo, espera entre reactivacións, intentos de contrasinal da clave bancaria e marca de fallo da descarga de logos. Os límites (cambio de correo, espera de reactivación) denegan se non se consegue o bloqueo; os fallos (contrasinal errado, logo que falla) rexístranse igualmente. O historial de códigos de acceso xa estaba baixo bloqueo.

### Changed
- Na caixa, se o bloqueo non responde ao usar unha oferta, avisa «Non se puido rexistrar agora. Téntao de novo nun momento.» (erro 503) en vez de dicir que a familia non ten usos. O caso real de non quedar usos mantén a súa mensaxe.
- Limpeza de código sen uso: a rama de erro de correo de «solicitar código», que xa nunca se alcanzaba, e as funcións antigas marcadas como obsoletas sen ningunha chamada.

## [1.131.0] - 2026-12-06

### Changed
- Na pantalla do código do panel dos comercios colaboradores, o botón «Pedir outro código» substitúese por «Reenviar código» (envía un código novo ao mesmo correo) e «Usar outro correo» (volve ao paso do correo), coma na área de socios.

### Security
- Os límites do panel dos comercios colaboradores (intentos, solicitudes por enderezo) e o tope global de solicitudes pasan a denegar se non conseguen o seu bloqueo interno, en vez de seguir sen bloqueo.
- Rexistrar o uso dunha vantaxe na caixa xa non se fai sen bloqueo: se non se consegue, non se rexistra e a caixa amosa o aviso de que a familia non ten usos.
- O rexistro das consultas da caixa non garda nada se non consegue o bloqueo, para non repetir filas; a consulta en si non cambia.

## [1.130.0] - 2026-12-06

### Security
- Cifras da área de socios: o número de baixas só lle envía o servidor á directiva, non ás familias.
- Reenvío da confirmación do 2º proxenitor: a comprobación e o rexistro do envío fanse nun único paso bloqueado, e o reenvío non conta dúas veces.
- O reenvío da confirmación do 2º proxenitor feito pola familia queda rexistrado na auditoría.
- O correo co código para entrar (área de socios/as e panel das empresas) envíase despois de responder á páxina, así que tarda o mesmo se o enderezo é de socio, de empresa ou descoñecido, e non se pode adiviñar quen está rexistrado polo tempo da resposta.
- Pedir o código no panel das empresas ten agora un límite por IP (o mesmo reparto de 30 solicitudes por hora que a área de socios/as).
- Entrar cunha ligazón do correo ou confirmar o correo do 2º proxenitor xa non gasta o límite de intentos por IP cando sae ben; só contan os intentos fallidos, así que varias familias na mesma rede (un colexio, unha oficina) non se bloquean entre si.
- Os contadores de límite (intentos, códigos, IP) pasan a denegar se non conseguen o seu bloqueo interno, en vez de seguir sen bloqueo; o fallo dun código incorrecto sigue contándose igual.
- Sesión da área de socios: se a sesión desaparece ou caduca mentres se atende unha chamada, esa chamada tamén se rexeita; as sesións anteriores a esta versión péchanse unha vez e hai que volver entrar. As empresas manteñen os 30 minutos de inactividade no navegador.
- Un intento fallido de ligazón do correo ou de confirmación do 2º proxenitor cóntase aínda que non se consiga o bloqueo interno.

### Changed
- Área de socios/as: ao abrir «Os meus datos» os datos pídense de novo ao servidor, así que cunha sesión caducada tamén se volve á entrada.
- Máis lixeiro e rápido: a páxina /socios/ xa non carga ao abrir o formulario de alta, o carné (con colab.css e o xerador de QR), a xanela de detalles das actividades nin as axudas das listaxes das empresas; cárganse só cando se usan. Os datos de «A ANPA en cifras» pídense unha soa vez e reutilízanse ao cambiar de pestana, e as chamadas independentes (entrar na área, fillos, apuntarse, avisos) saen xuntas en vez de unha tras outra.
- Extraescolares → «Actividades e prazas»: ao premer (ou co teclado, Enter ou espazo) o nome dunha actividade ábrese unha xanela cos seus detalles: descrición, grupos con horario e prazas, prezo, datas e empresa (coa súa web, se a ten). É a mesma xanela da páxina pública de extraescolares e só amosa datos que xa son públicos.
- Área de socios/as: o Inicio queda máis lixeiro (saúdo, avisos, unhas instrucións curtas e «A ANPA en cifras»). As actividades inscritas, a ocupación das actividades e o formulario para apuntarse pasan a Extraescolares, con tres subpestanas: «As miñas actividades», «Actividades e prazas» e «Apuntarse».
- Confirmación do 2º proxenitor: o primeiro correo tamén conta para o límite de 3 envíos por hora.
- O límite de intentos da alta usa o mesmo bloqueo compartido cós demais contadores.
- Área de socios/as: a sesión péchase tras 2 horas sen usar (cada vez que se usa a área, volve contar desde cero) e dura como moito 24 horas desde que se entra. Xa non hai límite de 100 accións por sesión, que facía saltar «Sesión inválida ou caducada» ao cambiar de sección. Se a sesión caduca, a páxina volve ao inicio de sesión co aviso «A túa sesión caducou. Volve entrar.» en vez de quedar a medio entrar.
- Xestión → Socios: a lista marca co aviso «pendente de confirmar» o correo do 2º proxenitor/titor que aínda non o confirmou, e a exportación CSV (e a folla .ods) leva unha columna nova ao final, «Correo confirmado» (si/non). Ao importar, esa columna ignórase.

## [1.129.0] - 2026-12-04

### Added

- **Enlace para entrar:** o correo co código para entrar na área de socios/as, no panel das empresas e no dos establecementos colaboradores leva agora tamén un botón con unha ligazón. Premelo abre unha páxina cun botón «Entrar»; só ao premer ese botón se entra, así que un antivirus ou unha vista previa do correo non gastan a ligazón. Caduca aos 15 minutos, como o código, e só se pode usar unha vez.
- **Código e ligazón son un só:** usar o código inutiliza a ligazón e usar a ligazón inutiliza o código. O código segue funcionando coma sempre.
- **Seguridade da ligazón:** o enlace nunca vai na dirección que ve o servidor (vai despois do `#`), bórrase da barra do navegador ao abrir a páxina e gárdase só cifrado. Se a ligazón é incorrecta, caducou ou xa se usou, móstrase unha mensaxe e o formulario normal para pedir un código. A sesión queda ligada ao navegador que preme «Entrar». Valen os mesmos límites de intentos que co código.
- **Cambio de correo:** o correo que chega ao novo enderezo leva tamén unha ligazón «Confirmar o novo correo». Se a persoa ten a sesión aberta nese navegador, preme o botón e o cambio aplícase como ao escribir o código; se non, a páxina di que entre primeiro e escriba o código.
- **Correos editables:** os correos do código (área, alta, empresas, establecementos e cambio de correo) teñen un dato novo, `{{enlace_html}}`, co botón e a ligazón. Se un texto gardado ou personalizado non o leva, a ligazón engádese sola despois do texto.

- **Contadores de intentos máis seguros:** os límites de intentos do acceso (área de socios/as, empresas, establecementos, comprobación de códigos e contador de códigos errados) agora len, comproban e gardan o contador dun só paso, co mesmo peche que xa usaban os establecementos. Así, moitas peticións á vez non poden pasar do límite. Os límites, as mensaxes e o feito de contar só os códigos incorrectos non cambian.

- **Segundo proxenitor/titor, pendente de confirmar:** cando se engade un segundo proxenitor/titor (na alta ou en «Os meus datos») ou se lle cambia o correo, o seu correo queda **pendente de confirmar**. Recibe só un correo («Confirma o teu correo», plantilla editable `confirmacion_segundo_proxenitor`) cunha ligazón que caduca en **72 horas** e vale unha soa vez. Abrila non fai nada: hai que premer «Confirmar o meu correo»; despois a web di «Xa podes entrar» e entra co código de sempre.
- **Mentres está pendente:** non pode entrar (non recibe código e a resposta é a mesma ca para quen non é socio/a) e non recibe ningún correo da asociación (avisos, listas de correo, exportación a Google Contactos, baixas, avisos de datos). A persoa titular non cambia en nada. Os segundos proxenitores que xa existían contan como confirmados.
- **Reenviar confirmación:** en «Os meus datos» aparece «pendente de confirmar» co botón «Reenviar confirmación» (máximo 3 por hora), e a xunta ve o estado e o mesmo botón na ficha do socio/a en Xestión. Cada reenvío inutiliza a ligazón anterior. Base de datos 1.52.0 (columna `email_sen_confirmar`, por defecto «confirmado»).

### Changed

- **Acceso:** na pantalla «Revisa o teu correo» o botón «Cambiar email» pasa a ser «Reenviar código», como no panel dos establecementos, e hai unha ligazón discreta «Usar outro correo» para volver cambiar o enderezo.
- **Menú das pestanas:** a pestana marcada xa non se ve cortada (o aro do foco xa non o recorta o contedor) e a liña gris debaixo da barra substitúese por unha separación máis limpa, na área de socios e no panel dos establecementos.
- **Axuda:** o procedemento e a pantalla de acceso explican a ligazón do correo.

## [1.128.0] - 2026-12-04

### Security

- **Seguridade:** o código de verificación temporal xa non se garda co valor en claro, senón cifrado.
- **Colaboradores:** a entrada con código bloquea un correo durante unha hora tras demasiados intentos fallidos, como xa facían as familias.
- **Colaboradores:** pedir un código dá a mesma resposta e tarda o mesmo se o correo é dun comercio ou non, e o correo envíase despois de responder.
- **Colaboradores:** ao descargar un logo desde unha ligazón bloqueamos as direccións internas ou privadas (tamén nas redireccións, ata 3).
- **Colaboradores:** os límites de peticións (caixa, solicitudes por correo, etc.) xa se len e se anotan dun só paso, así que moitas peticións á vez non poden pasar do límite.
- **Colaboradores:** unha vantaxe aprobada que empeza máis adiante xa non se marca como anunciada na publicación: anúnciase cando empeza.
- **Correo:** o nome e o enderezo do remitente límpanse e valídanse antes de montar as cabeceiras.
- **Actualizacións:** a migración automática da base de datos xa non pode lanzala un visitante anónimo, só o admin, o cron ou WP-CLI.
- **Actualizacións:** se a ficha da versión publica a pegada SHA-256 do paquete, comprobámola antes de instalar e, se non coincide, non se instala nada e móstrase un erro claro. Sen pegada publicada, todo segue como antes.
- **Área de socios:** os límites de peticións agrupan as IPv6 por /64, e recargar a páxina cunha sesión válida xa non conta para o límite.
- **Área de empresas:** a entrada con código conta para o límite só cando o código non abre sesión, como na área de socios; varias empresas tras a mesma conexión xa non se bloquean entre si.
- **Telegram:** o token do bot gárdase cifrado. Os que xa estaban gardados en claro cífranse sós a primeira vez que se len; nunca se amosa o token.
- **Axustes xerais:** se a clave dos datos cifrados non está definida e se usa a derivada das chaves de WordPress, aparece un aviso (só nesta páxina) que explica como definir `ANPA_SOCIOS_DATA_KEY` en `wp-config.php`.
- **Copias de seguridade:** ao recuperar unha copia compróbase primeiro o bloqueo de intentos da frase, só se acepta a extensión `.anpabak` e o tamaño mídese no ficheiro, non co dato que envía o navegador. Os intentos da frase seguen limitados a 5 cada 15 minutos por persoa.
- **Axustes xerais:** os totais do informe de importación escríbense como texto, non como HTML.
- **Desinstalar:** ao borrar o plugin desde WordPress bórranse tamén todas as imaxes que os establecementos subiron á mediateca (antes quedaban as aprobadas). A axuda di agora o que se borra.
- **Axuda:** a carpeta privada dos acordos asinados (`uploads/anpa-socios-privado`) xa leva un `index.php` e un `.htaccess`; en nginx, que ignora o `.htaccess`, hai que bloqueala na configuración do servidor e a axuda di como.
- **Reactivar socios/as:** comprobado e fixado con probas: unha persoa de baixa que pide volver pasa a «pendiente de alta» e nunca queda activa sen que alguén a active, con ou sen aprobación.

### Changed

- **Estilos:** a regra do aviso amarelo pasou ao ficheiro base de estilos.

## [1.127.0] - 2026-12-04

### Added

- **Interruptor de Extraescolares.** En Axustes xerais → Módulos, a tarxeta de Extraescolares xa ten o botón
  «Apagar» / «Activar», igual que Colaboradores. Vén activado, así que as webs que xa funcionan seguen igual.
  Se se apaga: desaparece a entrada Extraescolares do menú (se alguén abre unha ligazón vella ve «Este módulo está
  apagado…»), as súas páxinas públicas din «Esta sección non está dispoñible agora.», a área de socios/as non
  mostra a pestana Extraescolares nin nada delas en Inicio, e non corre a tarefa de cada hora das ofertas de praza.
  Non se borra nada: as matrículas, as actividades e os axustes quedan como estaban e, ao activalo de novo, está
  todo igual.

### Changed

- **A barra da área de socios/as móstrase segundo os módulos acendidos**, nesta orde: Inicio, Extraescolares (só se
  o módulo está activo), Fillos/as, Carné e colaboradores (só se Colaboradores está activo), Os meus datos e
  Conta / IBAN.
- **Pestana nova «Carné e colaboradores».** Aí está o carné, as vantaxes dos establecementos e unha ligazón ao
  directorio de comercios; antes era unha tarxeta dentro de Inicio. Ten ligazón directa (`#carne`).
- **Inicio é agora un resumo.** Quedan o saúdo, os avisos (faltan datos bancarios, falta a aula dun fillo/a, baixa
  pedida), as túas actividades extraescolares e as cifras da ANPA. Quitáronse os botóns que só repetían as
  pestanas («Nova matrícula», «Os meus fillos/as», «Os meus datos», «Conta / IBAN»). Os botóns dos avisos levan á
  pestana correspondente, coa súa ligazón directa e o botón de atrás.
- A Axuda explica a barra da área persoal e que Extraescolares xa se pode apagar.

### Notes

- **Se non tocas nada, non cambia nada** salvo a orde e o nome da pestana do carné e que Inicio perde os botóns
  repetidos. O axuste gárdase na opción `anpa_extraescolares_activo`; o borrado completo déixaa no valor de
  fábrica (activado).

## [1.126.0] - 2026-12-04

### Changed

- **As pestanas das tendas e a barra da área de socios son agora o mesmo compoñente.** Ambas usan o mesmo código para as pestanas: funcionan co teclado (frechas esquerda e dereita, Inicio e Fin), o botón de atrás do navegador volve á pestana anterior e cada sección ten unha ligazón directa (por exemplo `#fillos` ou `#conta` na área de socios). A orde e os nomes das pestanas non cambian.
- **«Pechar sesión» está só nun sitio, arriba.** Na área de socios queda un único botón, na parte de arriba, xunto a «Conectada/o como…», no mesmo sitio onde o panel das tendas ten «Saír». Quitouse o segundo botón da tarxeta da empresa.

## [1.125.0] - 2026-12-04

### Changed

- **Un só ficheiro de estilos para a área de socios e o panel das tendas.** As cores, os espazos, os botóns, as caixas e os avisos que antes estaban repetidos en tres ficheiros (área de socios, acceso e Colaboradores) pasan a un único ficheiro compartido, que as toma do tema de WordPress cando o tema as ten. Por fóra non cambia nada visible: as pantallas ven igual en ordenador e en móbil. A única diferenza posible é nas pantallas públicas de Colaboradores (listado, «Quero colaborar», carné e caixa): o gris das beiras, o branco e verde claro das caixas e o raio dos cantos agora seguen as cores e o raio do tema, como xa facía a área de socios; se o tema non as define, quedan os mesmos valores de antes.

## [1.124.0] - 2026-12-04

### Added

- **Cores e imaxe de fondo dos materiais.** En Colaboradores → Axustes, xunto a «Textos dos materiais», hai un bloque novo «Cores e imaxe dos materiais». Alí a xunta escolle unha combinación de cores para o distintivo, o cartel de captación, a imaxe para redes e a folla de mostrador: a actual (verde e terracota), azul mariño e mostaza, vermello e crema, petróleo e coral, negro e amarelo (alto contraste) e, se o tema de WordPress ten cores propias, «Cores do tema». Cada opción amosa as súas cores e todas manteñen o texto lexible. A mesma elección vale para os materiais que cada establecemento imprime dende o seu panel. Tamén se pode cambiar a ilustración do cartel e da imaxe para redes por unha imaxe da mediateca (JPG, PNG ou WebP, de 3 MB como moito), que enche o oco recortándose sen deformarse; coa opción de fábrica sae igual que ata agora. A elección entra na copia de seguridade (só a combinación de cores; as imaxes son da mediateca de cada sitio).

## [1.123.1] - 2026-12-03

### Changed

- **Un só filtro nos contactos de Captación.** Antes había dúas caixas de busca: o formulario «Estado / Buscar / Filtrar», que recargaba a páxina, e a busca nova da táboa. Agora só queda a barra da táboa, co desplegable «Estado» xunto a «Buscar…», e os dous aplícanse ao momento e xuntos (por exemplo, «Pendente» e «Bertamiráns»). Os contactos que xa son establecementos colaboradores seguen marcados en verde e saen co estado «Colaborador» aínda que o seu estado gardado sexa outro. Unha ligazón con `estado_contacto=…` abre a lista xa filtrada por ese estado. O texto buscado non se envía nunca ao servidor.

## [1.123.0] - 2026-12-03

### Added

- **Editar imaxe dos logos e das ofertas.** A xunta ten un botón «Editar imaxe» ao lado do logo do contacto, do
  establecemento e da imaxe da oferta: abre o editor de imaxes de WordPress (recortar, redimensionar, xirar) sobre a
  mesma imaxe, así que se manteñen o seu rexistro e as marcas dos colaboradores, e as listas amosan a versión editada.
  Só o ve quen administra os colaboradores; o comercio segue subindo o logo de novo no seu panel.
- **Enderezo estruturado nos Colaboradores.** Contactos, solicitudes «Quero colaborar» e establecementos gardan
  agora a `provincia`, o `concello`, a `parroquia` e o `lugar` (esquema colab 1.9.0), ademais do `enderezo`, que
  segue sendo a rúa e o número (os contactos non tiñan enderezo). Provincia e concello veñen cubertos coa
  provincia e a poboación da ANPA (Axustes), e pódense cambiar en cada rexistro. Para Ames hai as 11 parroquias
  oficiais (Agrón, A Ameixenda, Ames, Biduído, Bugallido, Covas, Lens, Ortoño, Piñeiro, Tapia, Trasmonte) e os
  lugares coñecidos coa súa parroquia (O Milladoiro → Biduído, Bertamiráns → Ortoño); noutros concellos a
  parroquia e o lugar son texto libre. Se o lugar é un dos coñecidos e non hai parroquia, énchese soa (tamén ao
  gardar e ao importar).
- **Formularios:** o contacto, a corrección da solicitude e a ficha do establecemento, o formulario público
  «Quero colaborar» e o panel do comercio levan Enderezo (rúa e número), Lugar, Parroquia, Concello e Provincia;
  só o enderezo segue sendo obrigatorio onde xa o era. Os cambios do comercio no seu panel quedan pendentes de
  aprobación como o enderezo.
- **Listados de Colaboradores máis áxiles.** Contactos (captación), solicitudes resoltas, establecementos e ofertas
  poden ordearse premendo na cabeceira (▲/▼), teñen un buscador «Buscar…» instantáneo, contador «N de M» e
  paxinación (10, 50, 100 ou todos), co mesmo código e aspecto dos listados de Xestión (`admin-table.js`). Sen
  JavaScript a táboa móstrase completa. «Consultas» mantén a paxinación do servidor.
- **Conversión:** ao pasar un contacto a establecemento ou aprobar unha solicitude, o enderezo, o lugar, a
  parroquia, o concello e a provincia pasan ao establecemento onde este non os teña (nunca por riba dos seus).
- **Importar CSV:** columnas `enderezo` (direccion, address, rua), `lugar` (localidade, nucleo), `parroquia`,
  `concello` (municipio, ayuntamiento, concelho) e `provincia`; actualizan só os valores que cambian e unha cela
  baleira nunca borra o que está gardado.
- **Listados:** o enderezo que ven as familias (só se o establecemento o amosa) é «rúa, lugar» e, se o concello non
  é o da ANPA, tamén o concello. A lista de contactos ten unha columna «Lugar» (o lugar, ou a parroquia se non hai).

## [1.122.0] - 2026-12-03

### Added

- **Logos por enlace.** Os contactos, as solicitudes «Quero colaborar», o panel do comercio e as ofertas aceptan o
  logo (ou a imaxe da oferta) como ficheiro ou como enlace a unha imaxe. O enlace descárgase unha soa vez
  (`wp_safe_remote_get`, 3 MB como máximo) e pasa polas mesmas comprobacións que unha subida: tipo real, volta a
  codificar a 800 px e sen metadatos. Un logo dubidoso (moi apaisado ou cun nome de captura) cárgase igual e o
  contacto queda marcado «Logo para revisar».
- **Contactos:** o formulario leva logo (ficheiro ou enlace), «Quitar o logo» e «Logo para revisar»; o CSV ten a
  columna `logo`, descargada nun tempo limitado, e o botón «Descargar logos pendentes» remata o que quedou.
  Un enlace está pendente se non coincide coa orixe do logo actual: o contacto conserva o logo vello ata que
  baixa o novo, e un enlace que falla volve intentarse co botón (os fallidos, cada 6 horas, indícanse á parte).
  A xunta ve o logo na lista de contactos, na solicitude e (como enlace) na vista previa do CSV; cada logo novo
  actualiza a marca «Logo para revisar». O formulario público móstrase o erro do logo xunto ao campo sen perder
  as respostas e comproba antes ficheiro (3 MB, JPG/PNG/WebP) e enlace (http/https).
- O logo do contacto ou da solicitude pasa ao establecemento ao facelo colaborador ou aprobar a solicitude (só se
  o establecemento non ten logo) e bórrase ao borrar o contacto, rexeitar a solicitude ou purgar as caducadas.
- A base de datos pasa á versión 1.8.0 (`logo_id` en contactos e solicitudes, `logo_orixe` e `logo_revisar` en contactos).

## [1.121.0] - 2026-12-02

### Added

- **Captación → Contactos: «Importar CSV».** Sobe unha folla de cálculo gardada como CSV (UTF-8, comas ou punto
  e coma, cabeceira na primeira fila, ata 500 filas e 1 MB) con nome e, se se quere, categoría, actividade,
  persoa, teléfono, correo, web, Instagram, descrición, observacións e fonte. Se non hai categoría, propóñese pola
  actividade. Primeiro vese unha vista previa e non se garda nada ata confirmar. Non se crea nada duplicado: os
  que xa son establecemento ou teñen solicitude e as filas repetidas no ficheiro son erros; os que xa están en
  captación só se actualizan se a xunta marca «Actualizar os datos» (mantense o estado e o historial; as
  observacións novas engádense ao final). Ao confirmar compróbase todo de novo.
- **Instagram do establecemento.** Pódese indicar no formulario «Quero colaborar», no panel do establecemento
  (revísao a xunta coma o resto dos datos), na revisión de datos pendentes e nos contactos de captación (que
  tamén gardan a web). Acéptase `@usuario`, `usuario` ou a ligazón ao perfil, e gárdase sempre como
  `https://www.instagram.com/usuario/`; un valor que non sexa un perfil dá un erro claro e non se garda nada.
- **Botón de contacto en cada establecemento** da páxina de establecementos (icona ao lado do nome, accesible
  co teclado): amosa a web e o Instagram sempre, e o teléfono, o enderezo e o correo só se o establecemento o
  autoriza. O mesmo no carné da área de socios e na publicación semanal (entrada e correo).
- **«Que ven as familias»** no panel do establecemento: «Amosar o teléfono / o enderezo / o correo ás familias»,
  desmarcados de inicio e gardados ao momento, sen revisión. A xunta tamén os pode cambiar ao editar o
  establecemento.

### Changed

- **Non se poden repetir establecementos.** Dar de alta un establecemento, aprobar unha solicitude ou pasar un
  contacto a colaborador co correo dun establecemento que xa existe (sen ter en conta maiúsculas nin espazos)
  dá un erro claro e non garda nada. Un contacto novo de captación co correo ou o nome dun establecemento
  colaborador («Xa é establecemento colaborador») ou doutro contacto («Xa está en captación») tampouco se garda.
- **Acordo de fábrica**: as cláusulas 6 e 8 din agora que o teléfono, o enderezo e o correo publícanse só se o
  establecemento o autoriza no seu panel.
- Esquema da Rede 1.7.0: `instagram` e `publicar_telefono` / `publicar_enderezo` / `publicar_email` nos
  establecementos, `instagram` nas solicitudes, `web` e `instagram` nos contactos. A depuración tras a baixa
  borra tamén o Instagram e desmarca o que se amosaba.

## [1.120.1] - 2026-12-02

### Changed

- **Novo deseño do distintivo «Establecemento colaborador»** (A5 e adhesivo de 12 × 12 cm), como a pegatina da
  campaña: fondo branco cun bordo verde escuro redondeado, o logo da ANPA centrado arriba, a liña da rede
  (o texto «Rede de colaboradores» de Axustes) en maiúsculas entre dúas liñas terracota, unha icona de tenda
  terracota, o titular grande en letra con serifa, o QR centrado e a web debaixo. Os catro textos editables do
  distintivo seguen tendo o seu sitio (o recordatorio do carné, máis pequeno).
- **Cartel de captación (A4 e A3) e imaxe para redes sen o oco arriba á esquerda.** O logo vai arriba á
  esquerda, o nome da ANPA e a liña da rede á dereita na mesma fila e unha liña fina debaixo; o titular (con
  serifa), o subtítulo, as etiquetas e o enderezo van aliñados á esquerda aproveitando todo o ancho. A franxa
  verde do pe do cartel non cambia.

## [1.120.0] - 2026-12-02

### Added

- **Cambios dunha vantaxe en vigor, pendentes de revisión.** Cando un establecemento edita unha vantaxe xa
  aprobada, os cambios quedan pendentes e a vantaxe aprobada segue publicada tal como estaba ata que a xunta
  aproba ou rexeita os cambios (en Vantaxes, só a versión que se está a ver; tamén se aproban sós polo prazo
  de aprobación automática, salvo os dun establecemento ao que xa se lle rexeitaron cambios, que agardan por
  unha persoa). O establecemento pode seguir retirando a vantaxe vella. Dous correos novos, editables en
  Plantillas: «Cambios dunha vantaxe aprobados» e «Cambios dunha vantaxe non aprobados» (co motivo).
- **Teléfono de contacto da ANPA** (opcional) en Axustes xerais → Asociación e no asistente de configuración
  (opción nova desde 1.120.0). Os establecementos ven no seu panel e na caixa o correo de contacto e, se o
  hai, este teléfono. Un número que non sexa español de 9 cifras gárdase igual, cun aviso. Bórrase co
  borrado completo de datos.
- **Colaboradores → Usos e consultas: «Anular este uso».** Cada uso do rexistro amosa o seu estado (conta,
  desfeito na caixa ou anulado por quen e cando) e, mentres conta, o botón «Anular este uso», cun paso de
  confirmación e un motivo opcional: a familia recupera ese uso e o uso queda anotado como anulado.

### Changed

- **Materiais: deseño da campaña «Rede de colaboradores · Rúa de Ames».** O cartel de captación e a imaxe para
  redes levan a ilustración nova da rúa con comercios de Ames, e as pezas xeradas usan as cores da campaña
  (crema e verde escuro). Os textos editables e os QR non cambian.
- O prazo para «Desfacer» un uso na caixa pasa de 10 a 15 minutos; despois, a caixa indica que se lle pida á
  ANPA que o anule e amosa o contacto.
- Esquema da base de datos dos colaboradores 1.6.0: columnas novas para os cambios pendentes das vantaxes, a
  anulación dun uso e o uso ao que se refire cada fila do rexistro (só se engaden columnas, con valores por
  defecto).

## [1.119.0] - 2026-12-02

### Added

- **Axuda → «Rede de colaboradores: procedemento para a xunta directiva».** Co módulo activo, unha sección nova,
  antes da referencia do módulo, co procedemento completo: que é a Rede, quen fai que, que preparar antes de
  empezar, os sete pasos (do primeiro contacto ao uso do carné no mostrador), as incidencias habituais, o
  seguimento e as baixas, e as decisións que ten que tomar a xunta. Leva índice con ligazóns a cada apartado e
  ás pestanas de Colaboradores, e o botón «Imprimir o procedemento» imprime só esta sección.

### Changed

- A sección de referencia da Rede mantén «O proceso completo, paso a paso» como resumo e remite ao procedemento.

## [1.118.0] - 2026-12-02

### Added

- **Texto de fábrica do acordo de colaboración.** Se aínda non hai acordo publicado, Colaboradores → Axustes →
  «Acordo de colaboración» vén cuberto cun texto proposto (título, introdución e 12 cláusulas), que se pode cambiar
  antes de publicalo. «Restablecer o texto orixinal» volve poñelo no formulario en calquera momento (pregunta antes
  se hai cambios e non publica nada; tamén funciona sen JavaScript). O formulario «Quero colaborar» segue pechado
  ata que a xunta publica un acordo.
- **Datos da ANPA no acordo.** O texto admite `{{anpa_nome}}`, `{{anpa_correo}}`, `{{anpa_nif}}`,
  `{{anpa_enderezo}}`, `{{anpa_rexistro}}` e `{{anpa_datos}}` (NIF, rexistro e enderezo nunha frase). Debaixo do
  texto están os botóns de cada variable co seu valor actual, e «Ver como quedará» amósaas xa substituídas. Os
  datos substitúense **ao publicar**: cada versión queda co texto dese día, que é o que aceptan os
  establecementos. Non se publica se falta un dato que usa o texto (co texto de fábrica, o NIF e o enderezo) ou se
  hai unha variable que non existe, e a pantalla avisa se os datos cambiaron dende a versión en vigor.
- **Axustes xerais → Asociación:** o enderezo (antes só no asistente de instalación), o **NIF** (gárdase en
  maiúsculas e sen espazos nin guións; se non ten a forma habitual gárdase igual, cun aviso) e os **datos de
  rexistro** (opcionais). Tamén no paso «Asociación» do asistente de configuración.
- **Correo de contacto en Axustes xerais → Asociación** (antes só no asistente de instalación): é o que ven familias e
  establecementos nos avisos, no acordo (`{{anpa_correo}}`) e nos materiais; un correo non válido non se garda e,
  baleiro, úsase o do administrador raíz. O borrado total bórraos; a
  copia `.anpabak` non os leva, coma o nome e o enderezo.

## [1.117.1] - 2026-12-01

### Fixed

- **Páxina de establecementos colaboradores:** os cadros de aviso («Aínda non hai establecementos…», «Tes un
  negocio?» e «Es un establecemento colaborador?») saían pegados uns aos outros e o botón «Quero colaborar» non se
  lía, porque o tema lle poñía ao texto a mesma cor verde do fondo. Agora os cadros levan separación e o botón
  ten o texto en branco.

## [1.117.0] - 2026-12-01

### Added

- **O acordo de colaboración lese mellor.** Segue gardándose como texto sen formato (coa mesma versión e o mesmo
  hash), pero agora amósase ordenado: a primeira liña é o título, cada liña «1. Título.» é unha cláusula co número
  e o título en negra, e o que vaia entre dous asteriscos (`**así**`) sae en negra. Vale no formulario «Quero
  colaborar» (caixa máis lexible e máis alta en escritorio), en «Ver o texto en vigor» e nas versións anteriores
  (que agora ensinan tamén o seu texto). Debaixo do texto hai unha axuda e «Ver como quedará» para velo antes de
  publicar. Non se admite HTML: todo vai escapado.

- **Máis materiais en Colaboradores → «Materiais».** Debaixo do distintivo, tres pezas novas con vista previa,
  «Descargar PNG», «Descargar SVG» e «Imprimir»: o **cartel de captación de establecementos** en A4 e A3 (co QR a
  «Quero colaborar» ou, se aínda non existe, á páxina de establecementos, e coa web e o correo de contacto da
  ANPA), a **folla de mostrador «Como comprobar o carné»** en A6, que cada establecemento tamén pode descargar
  dende o seu panel, e a **imaxe para redes** de 1080 × 1350 px. O PNG do A4 e do A6 sae a 300 ppp e o do A3 a
  250 ppp (o máximo que admiten todos os navegadores); para a imprenta está o SVG vectorial.
- **Textos dos materiais (Colaboradores → Axustes).** Todos os textos do distintivo, do cartel, da imaxe para redes
  e da folla son editables, agrupados por peza e co texto de fábrica á vista; un campo baleiro usa o de fábrica. O
  nome da ANPA e o correo de contacto saen dos Axustes xerais, a web do enderezo do sitio e o logo do «Logo do
  carné»: non se escriben nos textos. Gárdanse nunha soa opción e viaxan na copia `.anpabak`.

### Changed

- **Os textos dos materiais que non caben** saen máis pequenos e, só se aínda así non caben, recortados con «…»;
  nunca saen da súa caixa nin tapan o QR. O distintivo tamén se axusta así.
- **Axuda:** o apartado «Materiais» explica as pezas novas, onde se cambian os textos e de onde saen o nome, o
  correo e o logo.

### Security

- **«Quero colaborar» resiste mellor os bots e o spam.** Ademais dos límites por conexión e por correo, agora hai
  un tope para todo o sitio (20 solicitudes novas por hora e 60 ao día): ao pasalo, quen envía ve a resposta de
  sempre pero non se garda nada nin se manda ningún correo, e a xunta recibe un só aviso por período con como
  pechar o formulario. Tamén se rexeitan, cunha mensaxe clara, as solicitudes con máis de dúas ligazóns nos
  textos, código HTML ou BBCode, o mesmo texto en todos os campos ou nomes só con números ou case sen letras (o
  campo «Web» segue admitindo o enderezo do establecemento). Sen CAPTCHA nin servizos externos.

- **A alta xa non pode borrar datos doutra familia.** O correo do 2º proxenitor que se escribe na alta non se
  comproba con ningún código. Ata agora, se ese correo era dun ex-socio/a doutra familia que estaba toda de baixa,
  a alta borraba esa familia enteira. Agora só se borra a ficha antiga cando é da mesma familia que volve; se é
  doutra, non se toca nada (nin se borra, nin se cambia de familia, nin se reactiva) e a alta segue sen ligar ese
  correo.
- **Ninguén pode saber se un correo é de socio/a sen recibir o código.** A entrada da área xa non di nada do
  correo antes de verificalo: a calquera enderezo válido chégalle un código (co texto de acceso para socios/as e
  empresas, e co de alta para o resto) e a resposta é sempre a mesma. Despois de escribir o código, a web leva a
  cada quen ao seu sitio: área persoal, panel da empresa ou do comedor, formulario de alta, reactivación ou o
  aviso de alta pendente. No formulario de alta, o aviso «este correo xa é socio/a, entra na área» sae agora
  despois do código. Na pretempada, as empresas e o comedor seguen podendo entrar.
- **Pedir a reactivación esixe o código.** Un ex-socio/a só pode pedir volver despois de verificar o código
  enviado ao seu correo; sen el non se cambia nada.
- **Límites de intentos máis axustados.** Os límites por IP contan as IPv6 por rede /64 (como xa facía a Rede de
  colaboradores). Un correo pode pedir como moito 6 códigos por hora (antes 20) e cada IP 30 códigos por hora,
  sexa cal sexa o correo. Tras 10 códigos errados nun día para un mesmo correo, contando todos os seus códigos,
  ese correo queda bloqueado unha hora.
- **O correo xa non vai no enderezo da páxina** ao pasar da área de socios/as á páxina de alta: viaxa na memoria
  da lapela do navegador.
- **Recuperar unha copia só acepta campos que existen.** Se o ficheiro `.anpabak` trae un campo que non é unha
  columna da táboa (e non é dos campos retirados que as copias vellas levan), a recuperación detense, explica que
  campo é e non cambia nada. As copias lexítimas, tamén as antigas, recupéranse coma sempre.
- **Frase da clave bancaria:** ademais das 5 tentativas por persoa, despois de 15 frases erradas en 15 minutos
  entre todas as persoas a frase queda bloqueada para todos 15 minutos, e queda anotado na auditoría.
- **As tarefas de actualización (táboas, plantillas de correo, tarefas programadas) só as lanza un
  administrador** ao abrir o escritorio; un visitante anónimo xa non as pode disparar a través de
  `admin-ajax.php` ou `admin-post.php`. Se a web se actualiza soa e ninguén entra no escritorio, as táboas
  actualízanse igual na primeira visita.

### Fixed

- **Rede de colaboradores: as vantaxes con data de inicio futura xa se anuncian.** A publicación só marca como
  anunciadas as vantaxes que saen de verdade na entrada, e só despois de creala. Unha vantaxe que empeza máis
  adiante anúnciase na primeira publicación despois do seu inicio, e nada se anuncia dúas veces.
- **Rede de colaboradores:** cando a xunta corrixe ou recupera unha vantaxe, a súa imaxe queda aprobada e xa non
  se pode borrar estando publicada.
- **Rede de colaboradores:** ao dar de baixa un establecemento (pola xunta, a petición propia ou pola data de
  fin) o seu contacto de Captación volve a «Contactado» e pódese pasar de novo a establecemento colaborador; ao
  reactivalo volve a «Colaborador». Os contactos que quedaron mal en versións anteriores arránxanse unha vez.
- **Rede de colaboradores:** se un establecemento que se dera de baixa el mesmo, ou que rematara a súa
  colaboración, volve enviar «Quero colaborar», ao aprobar a solicitude reactívase a súa ficha cos datos e a
  aceptación do acordo novos, en vez de fallar por correo repetido. Se o dera de baixa a xunta, unha mensaxe
  explica que hai que reactivalo a man en Establecementos.
- **Rede de colaboradores:** «Borrar base de datos» e a desinstalación retiran da mediateca as imaxes dos
  establecementos que nunca se aprobaron.
- **Plantillas dos correos:** as que ata a 1.113.0 quedaron marcadas como «Editada» só por gardalas sen cambios
  volven a «Sen editar» e reciben os textos novos. Unha plantilla editada de verdade nunca se toca.
- **Plantillas dos correos:** «Restaurar» garda o texto orixinal no idioma da web, aínda que o perfil da persoa
  administradora estea noutro idioma.

## [1.116.0] - 2026-12-01

### Changed

- **Axuda ao día.** As rutas do menú son as de agora (por exemplo, *Xestión → Operacións → Auditoría* e
  *Extraescolares → Matrículas*); as pestanas de Axustes xerais e de Contidos da web; o asistente cos cargos da
  xunta; unha soa explicación dos correos a moitas familias (os do curso saen da web; os avisos libres, pola Lista
  Gmail; *Correos masivos* é o catálogo e o rexistro); que leva e que non leva a copia `.anpabak` e que hai que
  refacer ao recuperala noutro WordPress; e os shortcodes que faltaban na táboa.
- **Sección da Rede de colaboradores:** o proceso completo paso a paso, que hai en cada pestana, a páxina pública e
  os seus shortcodes, os estados dos contactos, a difusión (día e hora, regra das 72 horas, meses e correo), o
  comezo de curso e a privacidade. Co módulo activo, o manual das familias ten un apartado sobre o carné.
- **Carné de socio/a:** os textos que ven as familias din «vantaxes» en vez de «ofertas», e a casa do correo xa
  non promete un envío os xoves nin cada semana.

## [1.115.0] - 2026-12-01

### Added

- **Distintivo «Establecemento colaborador» (ANPA → Colaboradores → «Materiais»).** Unha pestana nova, entre
  «Usos e consultas» e «Axustes», co cartel para entregar a cada establecemento cando entra na Rede e que o poña
  á vista. **É igual para todos:** leva o logo e o nome da ANPA, «Establecemento colaborador», «Vantaxes para as
  familias socias da ANPA», «Amosa o teu carné de socio/a» e un QR á páxina pública de establecementos
  colaboradores, co enderezo da web debaixo. Non leva datos de ningún establecemento nin de ningunha familia,
  así que se pode imprimir en lote e non caduca. Ten as cores do carné e lese ben tamén impreso en branco e
  negro.
  - Dous formatos: **folla A5 vertical** (148 × 210 mm) e **adhesivo cadrado de 12 × 12 cm**, cada un con vista
    previa e cos botóns «Descargar PNG» (300 ppp, para a imprenta), «Descargar SVG» (vectorial) e «Imprimir»
    (sae á medida exacta; no diálogo escollede ese tamaño de papel e o 100 %).
  - **Só os QR:** na mesma pestana están o QR da páxina de establecementos colaboradores e o de «Quero
    colaborar», en PNG e SVG e co seu enderezo, para facer carteis propios. Se falta algunha desas páxinas, a
    pestana avisa e di onde se crea.
  - **Cada establecemento ten o distintivo tamén no seu panel** («O teu distintivo»), cos mesmos formatos e
    botóns.
  - A Axuda do módulo explica a pestana nova.

### Fixed

- **Ao recuperar unha copia de seguranza coa Rede de colaboradores acendida, a tarefa horaria do módulo volve
  programarse no momento.** Antes quedaba parada ata que alguén abría unha páxina do administrador, e mentres
  tanto non se aprobaban soas as vantaxes nin saían as publicacións programadas. Se a copia deixa o módulo
  apagado, non queda ningunha tarefa.

## [1.114.0] - 2026-12-01

### Added

- **Cargos da xunta directiva no asistente.** O paso «Asociación» do
  asistente de configuración inclúe os cargos da xunta (Contidos da web →
  Xunta directiva), que se cobren na xanela sen saír do asistente. Sae
  tamén aos sitios que xa remataran o asistente, como opción nova.
  A pestana «Xunta directiva» pasa a ser a primeira de Contidos da web e
  a que se abre por defecto.

- **Asistente de configuración sen saír del.**
  - **Primeiro paso novo, «Plugins de WordPress»:** comproba se a web ten o que precisa. Agora mira o servizo de
    correo (WP Mail SMTP, ou Post SMTP, FluentSMTP ou Easy WP SMTP se xa hai un deles activo): se está instalado,
    activo e configurado, e se non, explica os pasos e ten o botón para instalalo, activalo ou configuralo. O que
    falte volve saír no resumo, en «O obrigatorio que aínda falta».
  - **Os campos sinxelos cámbianse no propio paso:** nome da asociación, correo do administrador raíz, nome do
    menú, localidade (con país, provincia e código postal), páxina de socios, conta de Google da xunta, entrada
    de instrucións e firma dos correos. Son os mesmos campos da pantalla de Axustes (un só código para os dous
    sitios) e gárdanse con «Gardar e seguir» igual ca nela; o resumo amosa o que cambiou.
  - **O resto ábrese nunha xanela enriba do asistente** en vez dunha pestana nova (avisos á xunta, Telegram,
    clave bancaria, copia de seguridade, os axustes dos módulos…): é a mesma pantalla, sen o menú arredor. Ao
    gardar alí e pechar, o paso recárgase co valor novo e sen perder o que xa se escollera nel. Sen JavaScript
    abre unha pestana, coma antes.
  - Axustes → Asociación: un correo do administrador raíz mal escrito xa non se ignora en silencio; avisa.
- **«Envíame unha proba» nas plantillas dos correos.** Dende a pantalla de editar un correo, manda ese correo,
  tal como está gardado, **só ao teu propio correo**, co asunto empezando por «[PROBA]». Sae igual ca un envío de
  verdade (coa sinatura), co nome, o contacto e as ligazóns reais da asociación e con datos de exemplo inventados
  para as persoas, as actividades e as datas. Ao volver, a pantalla di se se enviou. Queda apuntado na Auditoría.
- **Cada correo leva tamén unha versión en texto sen formato**, que se xera soa a partir do texto do correo. Así
  o len ben os programas de correo que non amosan formato e os filtros de spam trátano mellor. Só se fai nos
  correos que envía este plugin.
- **Auditoría:** queda apuntado quen garda, restaura ou proba unha plantilla.
- **Editor novo das plantillas dos correos**, pensado para quen non sabe de programación:
  - Os datos que cambian en cada envío escríbense **entre dobres chaves**, por exemplo `{{alumno}}` ou
    `{{actividade}}`, en vez dos antigos `%s` e `%2$s`. Enriba do asunto e do texto hai **un botón por cada dato**,
    co seu nome e un exemplo; ao premelo escríbese onde está o cursor. Os datos pódense mover, repetir ou quitar.
  - **Datos obrigatorios:** os que fan que o correo sirva (o código de verificación, as ligazóns que hai que
    premer, o alumno/a, a actividade e o grupo dun aviso, a data dunha baixa…) van marcados. Se falta un, ou se
    se escribe un dato que non existe ou unhas chaves mal pechadas, **non se garda** e a pantalla di cal é o
    problema, **sen perder o que se escribiu**.
  - Tres botóns de formato para o texto: **parágrafo**, **negriña** e **ligazón** (rodean o texto escollido).
  - **Vista previa** debaixo do formulario: amosa o correo tal como sairía, coa sinatura, co nome, o contacto e
    as ligazóns reais da asociación e con datos de exemplo, **mentres se escribe e antes de gardar**. Non garda
    nin envía nada.
  - **«Desfacer ata o gardado»** volve ao último texto gardado. **«Ver o texto orixinal»** amosa o texto de
    fábrica e, liña a liña, o que cambiou.
  - Todo funciona co teclado. Sen JavaScript o formulario segue funcionando (sen vista previa).
- **Os correos da Rede de colaboradores pódense cambiar** dende as plantillas dos correos, nun grupo novo
  «Colaboradores» que só aparece co módulo Colaboradores activado: os correos aos establecementos (solicitude
  recibida, faltan datos, non aprobada, benvida, vantaxe aprobada, non aprobada, corrixida ou retirada, datos do
  establecemento, baixas, volta á Rede e os dous correos de comezo de curso) e o correo coas vantaxes ás
  familias. **Por defecto saen exactamente igual ca ata agora.** Algúns datos destes correos son **bloques que fai
  a web** (a lista das vantaxes, un botón, a ligazón ao panel cando existe): móvense ou quítanse enteiros. Co
  módulo apagado estes correos non se ven nin se poden cambiar nin probar, pero **o que editastes queda gardado**
  para cando o volvades acender.
- **Un correo do código para cada caso**, que di para que é e saúda con «Ola:» (antes saudaba co enderezo de
  correo): entrar na área de socios/as, facer a alta, entrar no panel das empresas e do comedor, entrar no panel
  dun establecemento colaborador (no grupo «Colaboradores») e confirmar un correo novo. **Se a vosa xunta cambiara
  o correo antigo do código, ese texto segue saíndo** en cada caso ata que editedes o correo novo dese caso; o
  antigo vese na lista, cunha nota, só mentres teña texto voso.

### Changed

- **A lista de plantillas explícase soa.** Cada correo di **cando se envía**, **a quen** e **que conta** nunha
  liña, agrupado por módulo; xa non se ven os códigos internos. Hai un **buscador** (por exemplo, «baixa» ou
  «empresa»). O correo interno que só serve de base dos avisos xa non aparece.
- **O estado di a verdade:** «Editada» se alguén cambiou o correo e «Orixinal» se non (antes dicía sempre
  «Personalizada»). Gardar sen cambiar nada xa non o marca como editado.
- **Na pantalla de editar** amósanse os datos reais de cada campo cun exemplo de cada un (antes amosaba uns
  `{{nome}}` que non funcionaban e unha vista previa con `%s` sen encher). O campo «Texto plano» desaparece: o
  texto sen formato xa se fai só e o que había gardado non se toca.
- **Os correos que xa cambiara a xunta seguen saíndo exactamente igual.** O que se garda non cambia de formato:
  o editor só traduce os `{{nome}}` ao gardar. Abrir un correo e premer «Gardar» sen tocar nada non cambia nada
  (segue «Orixinal» ou co texto editado de antes).
- **Un só nome para cada correo:** o rexistro de envíos masivos e os resumos de Telegram usan o mesmo título ca
  a lista de plantillas (por exemplo, «O grupo comeza: aviso á lista de espera» en vez de «Grupo creado: lista de
  espera»). Os envíos xa rexistrados seguen lendo ben.
- **Textos novos, máis claros, en seis correos:** nova alta pendente de aprobación e solicitudes de reactivación
  e de baixa (á xunta), alta aprobada, benvida e alta non aprobada (á familia). Os correos á familia explican
  que fai na área de socios/as e que para entrar non hai contrasinal. **Se a vosa xunta xa cambiara algún destes
  correos, o voso texto mantense**; os que nunca se tocaron pasan sós ao texto novo.
- O correo de **nova alta pendente** leva agora a ligazón a *Xestión → Operacións → Aprobacións* (antes abría os
  Axustes).
- A **Axuda** explica a proba e o editor novo (datos entre chaves, obrigatorios, vista previa), os correos da
  Rede de colaboradores e os correos do código para cada caso.
- O **correo coas vantaxes ás familias** e a súa proba saen agora polo mesmo camiño ca os demais correos do
  plugin, así que levan tamén a versión en texto sen formato. Segue indo á conta da xunta coas familias en copia
  oculta, en grupos de 50 coma antes.
- **Quedan sen plantilla, a propósito:** os avisos á xunta da Rede de colaboradores (tamén van por Telegram, que
  só leva un título fixo e unha liña sen nomes) e o código para confirmar unha solicitude de «Quero colaborar»
  (é unha clave, coma o QR de caixa dun establecemento).

### Fixed

- **«Restaurar» funciona.** Antes era unha ligazón a unha acción que non existía e non facía nada; agora volve
  ao texto orixinal (pide confirmación) e o correo segue recibindo os textos novos das próximas versións.
- Os correos de **alta aprobada** e de **benvida** levan a área de socios/as como ligazón que se pode premer (o
  texto orixinal só deixaba o enderezo escrito).
- **As pantallas que non están no menú volven abrir.** Dende a 1.111.0, as plantillas dos correos, o asistente de
  configuración e o aviso dun módulo apagado daban «Non tes permisos para acceder a esta páxina» aínda entrando
  como administrador/a. Agora abren e o menú da ANPA queda aberto con «Axustes xerais» marcado. (Só afectaba ás
  versións de proba posteriores á 1.109.0.)

## [1.113.0] - 2026-12-01

### Added

- **Asistente de configuración.** Repasa a configuración do plugin nun paso por tema, nesta orde: Asociación,
  Socios, Correos e avisos, Seguridade e copias, Módulos (que módulos usar) e un paso por cada módulo activo
  (Extraescolares e, se está activado, Colaboradores). Arriba indica en que paso se está («Paso 3 de 7») e, en
  cada paso, hai «Volver», «Gardar e seguir» e «Saltar este paso».
  - En cada opción di **que fai**, o **valor que ten agora** e o **valor recomendado co porqué**. Vén sempre
    marcado «Deixar como está»: **non se cambia nada que non se escolla**. Onde se pode, ofrece «Aplicar o
    recomendado»; en Módulos, ademais, activar ou apagar cada módulo.
  - **Cámbiase dende o propio asistente** só o sinxelo: a aprobación de socios novos, as versións de proba, os
    meses de conservación dos datos das baixas e da auditoría, a aprobación automática das inscricións e as súas
    horas, o interruptor de Colaboradores e as tres cifras de *Colaboradores → Axustes* (horas da aprobación
    automática, da caixa aberta e meses das consultas). Gárdase exactamente igual ca dende a súa pantalla.
  - **O resto ábrese na súa pantalla, nunha pestana nova**, co seu estado á vista: o que leva un segredo, un
    ficheiro ou varios datos á vez, ou unha decisión con consecuencias (a clave bancaria, as copias, os avisos á
    xunta, Telegram, o acordo de colaboración, o modo das inscricións, as páxinas e os textos). O asistente nunca
    le nin amosa a clave bancaria nin o token de Telegram: só di se están configurados.
  - Ao final, un **resumo** co que se cambiou, os pasos saltados e o obrigatorio que aínda falta (cunha ligazón
    a onde se configura cada cousa), e o botón «Rematar».
- **Onde se lanza:** botón «Lanzar o asistente» en *Axustes xerais → Estado e actualizacións* e en *Axustes
  xerais → Módulos*, e unha ligazón na Axuda (*Posta en marcha*). Lanzado a man, empeza sempre no paso 1 cos
  valores de agora.

### Changed

- **Nunha instalación nova**, o asistente ábrese só unha vez, xusto despois de crear a clave bancaria (a
  pantalla da frase segue sendo a mesma e ten agora o botón «Seguir co asistente de configuración»). Que un sitio
  é novo apúntase ao activar o plugin por primeira vez, antes de crear as táboas: un sitio que xa tiña o plugin
  nunca se toma por novo, aínda que lle falte a clave bancaria.
- **Nun sitio que se actualiza non se abre nada só.** Nas pantallas do plugin (e só nelas) aparece un aviso
  discreto que ofrece o asistente; «Non amosar máis este aviso» lémbrase. Despois dunha actualización que traia
  opcións novas, outro aviso ofrece repasar só esas.
- A Axuda explica o asistente.

### Notes

- **Se nunca se abre o asistente, non cambia nada:** os axustes, os formularios e o seu xeito de gardar son os
  mesmos. Só se ve o aviso nas pantallas do plugin ata descartalo.
- O estado do asistente (se se rematou e con que versión, os pasos saltados e o aviso descartado) gárdase na
  opción `anpa_socios_asistente`, que o borrado completo e a desinstalación eliminan. Cada opción do catálogo leva
  a versión que a trouxo (as de hoxe, a 1.113.0), para saber cales son novas despois de cada actualización.

## [1.112.0] - 2026-12-01

### Changed

- **Axustes xerais → Módulos, o único sitio dos interruptores.** Pestana nova entre «Seguridade e copias» e
  «Estado e actualizacións», cunha tarxeta por módulo: que fai, se está activo, a recomendación co porqué e, se se
  pode apagar, un botón «Activar» ou «Apagar». Os socios e socias son a base do plugin; Extraescolares e
  Colaboradores son módulos.
  - **Colaboradores** acéndese e apágase aquí. O interruptor marchou de *Colaboradores → Axustes*, que conserva o
    resto dos axustes do módulo e unha liña que leva a Módulos. O axuste gardado é o mesmo de sempre: cada sitio
    segue como estaba.
  - **Extraescolares** aparece como «Sempre activo»: o seu interruptor chega nunha versión seguinte.
  - Apagar un módulo non borra nada: os seus datos consérvanse e, ao activalo de novo, está todo como estaba.
- **Un módulo apagado non se ve.** Desaparece do menú; se alguén abre unha ligazón vella das súas pantallas, ve
  «Este módulo está apagado. Pódese activar en Axustes xerais → Módulos.» cunha ligazón á pestana, en lugar dun
  erro de permisos. As súas páxinas públicas din «Esta sección non está dispoñible agora.» (o directorio de
  comercios e «Quero colaborar») ou non amosan nada (o panel dos comercios e a caixa). Os seus avisos á xunta, a súa
  sección da Axuda e o carné da área de socios tampouco aparecen. O historial da Auditoría segue lexible.
- **Colaboradores funciona como un módulo independente:** ten a súa propia tarefa de cada hora (aprobacións
  automáticas, fin das colaboracións, correo de comezo de curso e difusión das vantaxes), que antes ía colgada da
  tarefa das extraescolares. Só está programada mentres o módulo está activo. A conservación dos datos dos
  comercios (borrado aos 24 meses da baixa) segue funcionando co módulo apagado, dende a tarefa diaria de
  conservación dos datos.
- **O correo de comezo de curso aos establecementos** sae cando a xunta fai «Notificar comezo do curso» en
  Extraescolares, como ata agora; se o curso xa se notificara antes de actualizar, o envío continúa igual e ningún
  establecemento o recibe dúas veces.
- **A Axuda** explica a pestana Módulos; a sección «Rede de colaboradores» só aparece mentres o módulo está
  activo.

### Notes

- **Se Colaboradores está activado, non cambia nada** agás o sitio do interruptor: o menú, as páxinas, o carné,
  os avisos e os correos seguen igual. Despois de actualizar, a tarefa de cada hora do módulo prográmase soa (unha
  vez).
- **Se Colaboradores está apagado,** a entrada «Colaboradores» desaparece do menú (antes ficaba para poder
  activalo) e as páxinas públicas do directorio e de «Quero colaborar» din «Esta sección non está dispoñible
  agora.» en lugar de quedar en branco. Para activalo: *Axustes xerais → Módulos*.
- Ao eliminar unha familia, o módulo esquece o seu carné, os seus usos e as súas consultas aínda que estea
  apagado (protección de datos), como ata agora.
- Prepárase (sen ningunha pantalla nova) o terreo dun futuro asistente de configuración: un catálogo de todos os
  axustes con recomendacións e o seu estado gardado (`anpa_socios_asistente`), que o borrado completo e a
  desinstalación tamén eliminan.

## [1.111.0] - 2026-12-01

### Changed

- **Menú novo, cunha entrada por módulo:** Xestión · Extraescolares · Colaboradores · Contidos da web · Axustes
  xerais · Axuda. Non cambia ningún dato nin ningún axuste: só onde se amosan.
- **Xestión** queda con Socios/as, Fillos/as e as operacións (Aprobacións, Lista Gmail, Correos masivos, Importar
  listados e Auditoría).
- **Extraescolares** ten entrada propia: Matrículas, Grupos e horarios, Actividades, Empresas, **Curso e prazos** e
  **Axustes**.
  - «Curso e prazos» é o curso paso a paso que antes estaba dentro de Matrículas: modo de inscrición, comezo do curso,
    prazo inicial, trimestres e fin de curso.
  - «Axustes» recolle o que antes estaba en *Axustes → Xeral → Configuración* e só serve para as extraescolares:
    aprobación automática das inscricións, correo do comedor, páxina pública e datas de comezo e remate das
    actividades.
- **Contidos da web** ten entrada propia: Transporte, Libros, Bos Días, Comedor, Tardes Divertidas e Xunta
  directiva (antes en *Axustes → Contido*).
- **Axustes xerais** (antes «Axustes») queda co que serve para todo o plugin, en seis pestanas:
  - Asociación: nome, menú, correo do administrador raíz, e localización e idioma.
  - Socios: aprobación de altas, conta de Google, entrada coas instrucións, páxina de socios e shortcodes.
  - Curso e centro: curso escolar, estrutura escolar e comedor, e as ferramentas do curso (comprobación da temporada
    e actualizar os niveis dos fillos).
  - Correos e avisos: firma, avisos á xunta (correo e Telegram) e ligazón ás plantillas.
  - Seguridade e copias: acceso, conservación dos datos, copias e borrado.
  - Estado e actualizacións.
- **Plantillas dos correos** agrupadas por módulo (Xerais, Socios/as, Extraescolares) e cun título comprensible
  diante do código interno. Ábrense dende *Axustes xerais → Correos e avisos* e xa non ocupan unha entrada do menú.
- **As ligazóns vellas seguen funcionando:** marcadores, correos e avisos de Telegram que xa se enviaron levan ao
  sitio novo (por exemplo, *Xestión → Matrículas* abre *Extraescolares → Matrículas*, e *Axustes → Contido* abre
  *Contidos da web*). A páxina de inicio oculta (`?page=anpa-socios`) leva agora a Xestión.
- Os textos de axuda e as descricións das pantallas indican os sitios novos.

### Fixed

- **Contidos da web: as listas dunha sección xa se gardan.** Os documentos, as ligazóns e os libros ou menús de
  cada sección estaban fóra do formulario dende que se engadiron: non se podían gardar e, ao gardar a sección,
  os documentos e as ligazóns que houbese quedaban baleiros. Agora van no mesmo formulario e gárdanse co botón
  «Gardar cambios».

### Notes

- As datas do curso e dos trimestres e o horario do comedor seguen gardándose en *Axustes xerais → Curso e
  centro*; dende *Extraescolares → Axustes* hai unha ligazón directa.
- O interruptor dos módulos (*Axustes xerais → Módulos*) chega na fase seguinte.

## [1.110.0] - 2026-12-01

### Added

- **Ligazón ao acordo asinado.** Para os establecementos que asinaron o acordo en papel, en lugar de subir o
  documento pódese pegar a ligazón onde está gardado (por exemplo, Google Drive): na ficha do establecemento, en
  «Rexistrar aceptación» e en «Subir o documento asinado» da columna «Acordo». Só se admiten ligazóns completas que
  empecen por https://. Gárdase o ficheiro ou a ligazón, non os dous: ao gardar un, bórrase o outro. A columna
  «Acordo» abre a ligazón nunha pestana nova. A xunta ten que comprobar que só ela poida abrir o documento.
- **Pasar un contacto a establecemento colaborador.** En *Captación → Contactos*, cada contacto que aínda non
  colabora ten «Pasar a establecemento colaborador»: créase o establecemento co nome, a categoría, a persoa e o
  teléfono do contacto e o correo que se indique para entrar no panel (o do contacto por defecto), e opcionalmente
  envíaselle o correo de benvida. Despois lévate a Establecementos para rexistrar o acordo.
- **Os contactos que xa son colaboradores destacan.** Na lista de contactos van en verde e co estado «Colaborador»,
  tanto os que se pasaron así como os que chegaron por unha solicitude aprobada.

### Changed

- **Copias de seguridade completas.** A copia `.anpabak` leva agora tamén os estados dos trimestres e o rexistro de
  transicións de Extraescolares e toda a Rede de colaboradores: establecementos, vantaxes, usos, carnés das
  familias, consultas, versións do acordo, solicitudes de «Quero colaborar» e contactos, cos axustes do módulo
  (activado ou non, aprobación automática, horas da caixa, meses que se conservan as consultas, formulario aberto,
  mensaxe de rexeitamento e correo de comezo de curso). Ao recuperala noutro sitio, as táboas do módulo créanse soas.
  Non leva as sesións nin os códigos de acceso dos establecementos (duran minutos ou horas), nin o logo do carné nin
  os axustes da Difusión (apuntan a imaxes, categorías e autores do sitio de orixe; a Difusión queda desactivada ata
  configurala de novo).
- **Os documentos do acordo asinado en papel non van na copia** (cada un pode pesar 5 MB). A copia garda quen asinou,
  o día e a versión; se o ficheiro non está no servidor, a columna «Acordo» dío e permite subilo de novo, en vez de
  amosar unha ligazón que non funciona. O orixinal en papel é o que conta.
- **Coa Rede de colaboradores desactivada, os formularios da administración non fan nada** agás os que se precisan
  para activala e preparala: os axustes do módulo, o texto do acordo, abrir ou pechar «Quero colaborar» e a mensaxe de
  rexeitamento. Calquera outro (un formulario que quedou aberto noutra pestana) volve a *Axustes* cun aviso.
- **«Borrar base de datos» borra de verdade todo**: tamén os trimestres e as transicións de Extraescolares, a táboa do
  comedor por curso e todas as opcións do plugin (modelos de correo, Telegram, datas, canle de actualizacións…), igual
  ca desinstalar o plugin.

### Fixed

- Crear as táboas dende cero (unha instalación nova, ou despois de «Borrar base de datos») daba un erro fatal dende a
  1.65.0: faltaba un método que usa unha migración antiga. As actualizacións normais non pasaban por aí.
- Recuperar unha copia nunca volve enviar o correo de comezo de curso aos establecementos, nin volve anunciar
  vantaxes que xa se anunciaron: despois de recuperar unha copia nova, a Difusión queda desactivada ata configurala de
  novo.
- Ao recuperar unha copia, as imaxes (logo do establecemento e imaxe da vantaxe) que non existen como imaxe no sitio
  quedan baleiras, para non amosar unha foto que non lle corresponde.

### Removed

- Código que xa non se usaba: a antiga pestana «Verificación», a antiga pestana «Actualizacións» (substituída pola
  subsección actual) e unha lectura dun axuste retirado da Difusión.

### Notes

- Formato da copia v9. **Unha copia feita con esta versión non se pode recuperar nunha versión anterior do plugin
  (1.109.x ou máis vella): rexéitase cun aviso e non se cambia nada.** Actualiza primeiro o plugin. As copias feitas
  con versións anteriores recupéranse como ata agora e deixan os trimestres, as transicións e a Rede de colaboradores
  tal como estean.
- Os carnés das familias e os QR dos establecementos van ligados ás chaves do WordPress (`wp-config.php`). Se se
  recupera a copia noutro WordPress con chaves distintas, as familias teñen que descargar o carné de novo e os
  establecementos recibir un QR novo (os QR impresos deixan de valer).
- Se a copia se recupera noutro WordPress, hai que volver escoller os logos dos establecementos e as imaxes das
  vantaxes: a copia non leva a mediateca.
- «Borrar base de datos» leva por diante calquera táboa ou opción que empece por `anpa_`, aínda que fose doutro plugin
  co mesmo prefixo.
- Esquema do módulo de colaboradores 1.5.0: columna nova `acordo_ligazon` nos establecementos. Actualízase só, sen perder datos.

## [1.109.0] - 2026-11-30

### Added

- **«Quero colaborar».** Formulario público para que un establecemento solicite sumarse á rede (páxina co shortcode
  `[anpa_colaboradores_adhesion]`). O establecemento confirma o seu correo cun código antes de que a xunta vexa
  nada; a alta apróbaa sempre a xunta e non existe ningunha conta ata entón. Ao aprobar, créase o establecemento
  e envíaselle o correo de benvida co acceso ao seu panel.
- **Acordo de colaboración con versións.** A xunta publica o texto en *ANPA → Colaboradores → Axustes*. De cada
  establecemento gárdase que versión aceptou, cando e quen. Se o texto cambia, os que xa aceptaron non teñen que
  aceptalo de novo. **O formulario queda pechado ata que haxa un texto publicado e a xunta o abra.**
- **Pestana «Captación».** As solicitudes recibidas (aprobar, corrixir, pedir correccións ou rexeitar con motivo) e
  o rexistro de contactos: negocio, quen contactou, cando, estado e observacións, con aviso cando xa hai un contacto
  ou establecemento co mesmo nome ou correo.
- **Duración da colaboración.** Sen data de fin por defecto. A xunta ou o establecemento poden pór a data «Colabora
  ata» (na ficha, na solicitude ou no panel do establecemento); ao pasar ese día, o establecemento sae da Rede só e
  recibe un correo.
- **Baixa con motivo.** «Dar de baixa» pide un motivo da lista ou un texto propio; o establecemento recibe sempre un
  correo co motivo e as súas vantaxes deixan de estar dispoñibles. O establecemento tamén pode darse de baixa dende
  o seu panel. Gárdase se a baixa foi da xunta, do establecemento ou por remate da data. «Reactivar» devólveo á Rede.
- **Mensaxe estándar de rexeitamento.** Ao rexeitar unha solicitude envíase un texto estándar que a xunta pode
  cambiar antes de enviar; o texto edítase en *Axustes*.
- **Correo de comezo de curso aos establecementos.** Cando a xunta fai «Notificar comezo do curso» en Extraescolares,
  cada establecemento activo recibe un correo co comezo do curso, as súas vantaxes en vigor e a invitación a crear
  outras novas e a anuncialo no establecemento. Os que se deron de baixa ou remataron pola data de fin reciben unha
  invitación con «Quero volver colaborar» (ligazón dun só uso, 30 días); os dados de baixa pola xunta, nada. Vén
  desactivado e ten vista previa, correo de proba e «Enviar agora» en *Axustes*. O establecemento pode deixar de
  recibilo dende o seu panel.
- **Avisos á xunta por correo e Telegram.** As solicitudes novas, as vantaxes e os datos pendentes, as baixas e voltas
  de establecementos e o resumo das publicacións e correos da Rede entran en *Axustes → Xeral → Avisos á xunta*, con
  correo e Telegram por aviso. Antes ían só por correo. En Telegram vai unha liña sen nomes.
- **Conservación.** Os datos dun establecemento bórranse sós aos 24 meses da baixa; dos dados de baixa pola xunta
  consérvanse só o nome, o correo, a categoría e o motivo.
- **Aceptación na web ou en papel.** En «Establecementos», a columna «Acordo» di que versión aceptou cada un, cando,
  quen e como. Para os que dá de alta a xunta a man pódese marcar «Asinou o acordo en papel» na propia ficha (ou
  «Rexistrar aceptación» despois), coa persoa, a data e, se se quere, o documento asinado (PDF, JPG ou PNG). O
  documento gárdase de forma privada: só a administración pode velo.
- Na páxina de establecementos colaboradores, a chamada «Tes un negocio? Quero colaborar» mentres o formulario
  estea aberto.

### Security

- O formulario público non di se un correo xa é dun establecemento ou dunha solicitude, limita os envíos por
  dispositivo e por correo, leva un campo trampa e un tempo mínimo, e non admite ficheiros. Os códigos e as chaves
  gárdanse só cifrados e non se garda a dirección IP.
- As solicitudes sen confirmar bórranse ás 48 horas e as rexeitadas aos 90 días.

### Notes

- Esquema do módulo 1.4.0: táboas novas `anpa_colab_acordos`, `anpa_colab_solicitudes` e `anpa_colab_contactos`, e
  o rexistro do acordo, da data de remate, da baixa e do correo de comezo de curso en cada establecemento. Actualízase só, sen perder datos.

## [1.108.0] - 2026-11-30

### Changed

- **ANPA → Colaboradores, reorganizado en pestanas.** A xestión dos establecementos xa non vai mesturada coas
  vantaxes. As pestanas seguen a orde do proceso:
  - **Resumo**: o que agarda pola xunta (vantaxes e datos de establecementos por aprobar, vantaxes sen anunciar e a
    próxima publicación) e catro cifras; cada aviso leva á pestana onde se resolve.
  - **Establecementos**: lista, alta e edición, e datos pendentes de aprobar.
  - **Vantaxes**: pendentes de aprobar, todas, corrixir, recuperar e renovar usos.
  - **Difusión**: a difusión das vantaxes, tal como estaba.
  - **Usos e consultas**: como estaba.
  - **Axustes**: acender o módulo, aprobación automática, horas de caixa, conservación, logo do carné e páxinas.
- As pestanas «Establecementos» e «Vantaxes» amosan cantas cousas hai pendentes.
- Despois de gardar ou aprobar algo, vólvese á pestana correspondente.

### Notes

- Só cambia a organización da pantalla: as funcións, os datos e as páxinas públicas son os mesmos.

## [1.107.0] - 2026-11-30

### Changed

- **A difusión das vantaxes é opcional.** En *ANPA → Colaboradores → Difusión das vantaxes* escóllese o modo:
  **Desactivada** (só se publica a man), **Semanal** ou **Mensual**. Ao actualizar queda en «Desactivada»: non se
  publica nada só ata que a xunta escolla un modo.
- **Modo mensual.** Publícase o primeiro día da semana escollido de cada mes, á hora fixada (por exemplo, o primeiro
  xoves ás 16:00), sempre que haxa vantaxes en vigor. En modo semanal segue publicándose só cando hai vantaxes novas.
- **Meses e correo.** Para cada mes dise se se publica e se esa publicación leva correo ás familias. O correo sae
  **como máximo unha vez ao mes**, coa primeira publicación dese mes, e respecta ás familias que o desactivaron.
- **Temas claros.** En modo mensual, cada mes ten asignado o seu tema (imaxe e texto): febreiro Entroido, outubro
  Samaín, decembro Nadal… e pódese cambiar. En modo semanal, cada campaña amosa as súas datas, que se poden editar,
  e unha marca «automática»; as que non a levan quedan só para escollelas a man.

### Added

- **Interruptor das imaxes e textos de cada época.** Apagado, todas as publicacións levan o tema xeral novo
  (comercio local e ANPA).
- **Títulos e textos editables** de cada tema, con volta ao orixinal.
- **Próximas publicacións**: lista coas seguintes datas previstas, o tema de cada unha e se leva correo.
- **«Ver como quedaría» e «Enviarme unha proba»**: vista previa da seguinte publicación e correo de proba só para
  quen o pide.
- Nas publicacións feitas a man («Publicar agora» e «Publicación especial») escóllese se van tamén por correo,
  dentro do límite dun correo ao mes.

### Notes

- Unha publicación automática só sae dentro das 72 horas seguintes ao seu momento; cambiar o modo, o día ou a hora
  nunca publica nada no momento.
- Sen cambios na base de datos: son axustes.

## [1.106.0] - 2026-11-30

### Added

- **Rede de colaboradores: comprobar o carné sen identificarse.** O comercio escanea o carné da familia coa cámara do
  móbil e a web di «Familia socia válida» ou «Carné non válido», coas vantaxes en vigor de todos os establecementos e
  un buscador. Para as vantaxes sen límite de usos non hai que facer nada máis. A resposta non leva ningún dato da
  familia e as comprobacións están limitadas por dispositivo.
- **Vantaxes con tipo e valor.** Porcentaxe de desconto, desconto en euros, prezo especial, agasallo ou outra
  vantaxe. O formulario do comercio queda nunha soa pantalla: tipo, valor, título e descrición; as datas, o máximo de
  usos por familia, «acumulable» e a imaxe pasan a «Máis opcións».
- **Categorías e buscador na páxina de establecementos colaboradores**, con distinción entre vantaxes permanentes e
  promocións con data de fin. A xunta ou o propio comercio escollen a categoría.
- **Usos e consultas (só a xunta).** *ANPA → Colaboradores → Usos e consultas* garda cada consulta dun carné (día,
  hora, familia, comercio cando a caixa está aberta e resultado) e cada uso aplicado ou desfeito, con resumo por
  período, filtros e descarga en CSV. Unha consulta consta como «posible uso de desconto», nunca como uso seguro. Non
  se garda a dirección IP; as consultas bórranse soas aos meses configurados (24 por defecto) e quedan anónimas cando
  a familia se elimina definitivamente. A pantalla do carné informa disto ás familias.
- **Un uso ao día por familia.** O límite de usos dunha vantaxe pode ser agora diario, ademais de total: «Sen límite»,
  «Un uso ao día por familia» ou un número de usos en total. O día cambia á medianoite da hora da web.
- **«Renovar usos».** A xunta pode devolver ás familias os usos dunha vantaxe con límite sen borrar o historial.
- **Axustes novos** en *ANPA → Colaboradores*: horas que a caixa queda aberta nun dispositivo (12 por defecto) e meses
  que se conservan as consultas.
- **Axuda.** Sección nova «Rede de colaboradores» coa guía completa para a xunta.

### Changed

- **Unha vantaxe aprobada está en vigor dende a aprobación.** Antes non valía ata saír na publicación semanal. O
  anuncio (entrada na web e correo) segue saíndo no momento configurado e só cando hai novidades.
- **Sen límite de usos por defecto.** As vantaxes novas son permanentes e sen límite salvo que o comercio indique
  outra cousa (antes, un uso por familia). As que xa existían non cambian.
- **As vantaxes sen límite xa non se «aplican» na caixa**: amósanse como «aplícaa directamente» e non restan nada.
  As que teñen límite seguen co botón «Aplicar» e os 10 minutos para desfacer.
- **Carné de familia socia redeseñado**: cabeceira verde co logo, nomes, curso, código alternativo e un QR con máis
  marxe para que as cámaras o lean mellor. «Imprimir» imprime só o carné. Se a xunta non escolle outro logo en
  *ANPA → Colaboradores*, o carné leva a icona redonda do sitio (a mesma da web) nun marco circular.
- **Menú do plugin.** «Documentación» pasa a chamarse «Axuda» e queda sempre a última entrada; «Colaboradores» vai
  enriba. A ligazón á páxina é a mesma.
- A caixa do comercio amosa sempre «Escanear outro carné» e «Pechar a caixa neste dispositivo».

### Notes

- Esquema do módulo 1.3.0: táboa nova `anpa_colab_consultas` e columnas novas en comercios (`categoria`) e ofertas
  (`tipo`, `valor`, `usos_dende_ts`, `usos_periodo`). Actualízase só ao instalar a versión, sen perder datos.
- O correo ás familias coas ofertas segue apagado ata que a xunta o active.

## [1.105.1] - 2026-11-27

### Changed

- **Entrada á área de socios.** As pantallas de entrada (correo, código, conta de baixa e erro) teñen agora a mesma
  imaxe que o panel dos establecementos colaboradores: tarxeta branca co borde verde, campos con borde e botóns
  iguais. Só cambian os estilos; o funcionamento e a área de socios unha vez dentro quedan como estaban.

## [1.105.0] - 2026-11-27

### Added

- **Rede de colaboradores: o comercio cobre os seus datos.** A xunta dá de alta o comercio só co nome e o correo de
  acceso. O comercio entra no seu panel, completa os datos e sobe o logo. Calquera cambio de datos ou de logo queda
  pendente: apróbao a xunta (*ANPA → Colaboradores → Datos pendentes de aprobación*) ou apróbase só ás horas
  configuradas. Mentres tanto a web amosa a última versión aprobada.
- **Ofertas máis completas.** Descrición breve, datas de inicio e de fin opcionais (sen datas, a oferta vale ata que o
  comercio a retire), «acumulable con outras ofertas» (por defecto non), usos por familia (1 por defecto, varios ou
  ilimitados) e unha imaxe pequena opcional (sen ela amósase o logo do comercio).
- **Publicación das ofertas novas.** Cando hai ofertas novas aprobadas, saen xuntas o día fixado, por defecto os xoves
  ás 16:00 (día e hora configurables en *ANPA → Colaboradores → Publicación semanal*). Créase unha entrada na web con
  todas as ofertas en vigor e o comercio que as ofrece, na categoría propia «Ofertas para socios» (nunca en «Novas»),
  e envíase o mesmo por correo ás familias socias. **Se esa semana non hai ningunha oferta nova, non se publica nin se
  envía nada.** A entrada e o correo rematan coa invitación á canle de Telegram (a ligazón ponse nos axustes).
- **Publicar agora as pendentes.** A xunta pode sacar no momento as ofertas aprobadas que aínda non saíron; o día
  fixado xa non sairá nada, agás que se aproben máis ofertas antes.
- **Publicación especial.** A xunta pode lanzar cando queira unha entrada (e o correo) con todas as ofertas en vigor,
  escollendo a imaxe e editando o título e o texto que se propoñen para esa época. As ofertas caducadas ou retiradas
  non se publican.
- **A xunta xestiona as ofertas.** En *Todas as ofertas* pode corrixir calquera oferta, retirala da web ou recuperar
  unha retirada, non aprobada ou caducada actualizándoa (queda aprobada e avísase ao comercio).
- **Imaxes e textos por época.** 28 ilustracións (os 12 meses e 16 festas e momentos do curso: Reis, Entroido, Día do
  pai, Pascua, Día do libro, Día da nai, Letras Galegas, fin de curso, San Xoán, verán, Día de Galicia, volta ao cole,
  Samaín, Magosto, ponte de decembro e Nadal). A xunta pode substituír calquera por unha imaxe súa. O título e o texto
  de cada publicación escóllense sós segundo a data, para calquera ano.
- **Carné de familia socia.** Cada familia ten un QR permanente. En «O meu carné de socio/a» vese e descárgase o carné
  co nome da asociación, o logo, os nomes dos proxenitores/titores e o QR; pódese imprimir e renovar (o anterior deixa
  de valer). Alí mesmo vense as ofertas e os usos que lle quedan á familia, e pódese desactivar o correo semanal.
- **Caixa do comercio.** Páxina `[anpa_colaboradores_caixa]`: o comercio escanea o QR do seu comercio (o dispositivo
  queda vinculado 12 horas), despois o da familia, escolle unha das ofertas que lle quedan a esa familia e preme
  «Aplicar»: réstaselle un uso. Pódese desfacer durante 10 minutos. O comercio ve só «Familia socia válida» e as
  ofertas dispoñibles: nunca o nome nin ningún outro dato da familia.
- O QR do comercio descárgase, imprímese e renóvase dende o seu panel. É a clave do comercio: non debe estar á vista do
  público.

### Changed

- Desaparecen o carné de 10 minutos e a comprobación pública do carné da 1.104.0. O shortcode
  `[anpa_colaboradores_verificar]` segue funcionando e amosa a caixa.
- Aprobar unha oferta xa non a publica ao momento: sae na seguinte publicación semanal. Unha oferta editada sae da
  lista pública ata que se aproba de novo e chega a seguinte publicación.
- Para poder restar usos, de cada uso gárdase a familia, a oferta, o comercio e a data. Ese dato non se lle amosa a
  ningún comercio e a xunta só ve as contas por oferta.
- Inclúese o lector de QR jsQR 1.4.0 (licenza Apache-2.0) para os móbiles que non traen un propio.

### Security

Correccións da segunda auditoría (feita sobre a 1.104.0):

- **Correo do outro proxenitor/titor.** Cando un adulto da familia pon ou cambia o correo do outro, o enderezo novo
  ten que confirmarse cun código que se lle envía, igual que o correo propio. Ata entón gárdase o resto dos datos e
  o correo queda como estaba. Así un enderezo mal escrito ou alleo non entra na área da familia.
- **Segundo proxenitor/titor engadido dende a área.** Queda rexistrado na Auditoría.
- Familias cuxo primeiro adulto non tiña identificador de familia: o segundo xa o atopa (antes podía crear un
  terceiro).
- **Ofertas dos comercios.** Unha oferta non aprobada que se envía de novo xa non se publica soa: ten que aprobala
  a xunta. O mesmo para as ofertas novas dun comercio ao que a xunta lle rexeitou ou retirou unha oferta nos
  últimos 30 días.
- A xunta aproba ou rexeita a versión que ten diante: se o comercio cambia a oferta mentres se revisa, non se fai
  nada e hai que revisala de novo.
- Editar unha oferta xa non recupera unha que a xunta retirou nese mesmo momento.
- Un comercio pode enviar ou cambiar ofertas 20 veces por hora como máximo, e a caché da web só se baleira cando
  cambia a lista pública.
- «Borrar base de datos» borra tamén as táboas e os axustes da rede de colaboradores.

## [1.104.0] - 2026-11-26

### Added

- **Rede de colaboradores (fase 1).** Módulo novo, desactivado ata que a xunta o active en *ANPA → Colaboradores*.
  - **Comercios.** A xunta dá de alta cada comercio co seu nome e correo. O comercio entra no seu panel con ese
    correo e un código (sen contrasinal), nunha páxina propia.
  - **Ofertas cun formulario guiado.** O comercio envía as súas ofertas en catro pasos (que ofrece, detalles,
    vixencia, revisar). A oferta queda pendente: a xunta pode aprobala ou non aprobala (co motivo), e se ninguén a
    revisa publícase soa ás 24 horas (configurable; con 0 só se publica a man). Cambiar unha oferta publicada
    devólvea a pendente. A xunta recibe un correo por cada oferta enviada e o comercio outro co resultado.
  - **Lista pública.** `[anpa_colaboradores]` amosa os comercios activos coas ofertas publicadas e en vigor.
  - **Carné de socio/a.** Na área, «O meu carné de socio/a» xera un código de 8 caracteres e un QR válidos 10
    minutos, un por familia.
  - **Comprobación.** O comercio escanea o QR (ou teclea o código) na páxina `[anpa_colaboradores_verificar]` e
    ve só «Socio/a válido» ou «Carné non válido»: non recibe o nome nin ningún outro dato da familia.
  - Shortcodes: `[anpa_colaboradores]`, `[anpa_colaboradores_acceso]` e `[anpa_colaboradores_verificar]`.
- O módulo ten táboas, sesións e códigos de acceso propios, e non usa as empresas das extraescolares. As copias de
  seguridade (`.anpabak`) aínda non inclúen os comercios nin as ofertas.

## [1.103.0] - 2026-11-26

### Changed

- **Datos do outro proxenitor/titor.** Os dous adultos dunha familia poden corrixirse os datos entre si na área
  (na 1.102.0 só podía o primeiro). Quen ve cambiados os seus datos recibe un correo coa lista de cambios e o nome
  de quen os fixo. Se o que cambia é o correo de acceso, o aviso vai ao enderezo antigo e indica que, se é un erro,
  hai que poñerse en contacto coa administración da ANPA.
- **Panel de inicio da área.** «Ocupación das actividades por grupo» é unha tarxeta propia e sae antes de «A ANPA
  en cifras».

### Security

- As páxinas da área envían cabeceiras que impiden cargalas dentro doutra web e limitan o que se comparte ao saír
  dela. As respostas con datos da área e do panel de empresas non se gardan en ningunha caché.
- **Web das empresas.** Só se aceptan enderezos que comecen por `http://` ou `https://`; en Xestión hai que
  escribila completa.
- **Modelos de correo.** Un `%` solto nun modelo editado xa non impide enviar o correo (nin os códigos de acceso):
  úsase o texto orixinal dese modelo.
- **Eliminar definitivamente.** O borrado manual dunha familia tamén retira os seus correos das entradas anteriores
  da Auditoría, como xa facía o borrado automático.
- **Auditoría.** Quedan rexistradas a descarga e a recuperación de copias de seguridade.

## [1.102.0] - 2026-11-26

### Security

- **Sesión da área.** O identificador da sesión xa non se engade ao enderezo das peticións (quedaba nos rexistros
  do servidor); viaxa só na cabeceira.
- **Cambio de correo na área.** O correo novo ten que confirmarse cun código enviado a ese enderezo antes de que a
  conta pase a el, e o enderezo antigo recibe un aviso. O cambio queda na Auditoría.
- **Segundo proxenitor.** Só o primeiro proxenitor/titor pode cambiar os datos do outro adulto da familia. Cando
  lle cambia o correo, o enderezo antigo recibe un aviso.
- **Códigos de acceso.** Cada intento cóntase antes de comprobar o código, de xeito que varias peticións á vez non
  poden pasar dos 5 intentos; un código só se pode usar unha vez. Hai un tope de 20 códigos por hora para un mesmo
  enderezo, veña a petición de onde veña, e outro de 60 comprobacións de correo por hora desde un mesmo equipo.
- **Fillo/a xa rexistrado.** O aviso xa non amosa o correo nin o nome da outra familia.
- **Frase da clave bancaria.** A frase que suxire o asistente ten agora 6 palabras dunha lista de 128. Tras 5
  frases erradas en 15 minutos quedan bloqueados á vez a exportación con IBAN, a consulta dunha domiciliación, a
  importación de IBAN, a copia de seguridade e a recuperación. A frase só se acepta no corpo da petición.
- **Actualizacións.** Só se aceptan paquetes das publicacións deste repositorio en GitHub (agás que se defina
  `ANPA_SOCIOS_UPDATE_URL`).

### Added

- **Cambiar a frase da clave bancaria.** En Axustes → Xeral → Mantemento pódese cambiar a frase sen borrar nin
  volver subir nada: os IBAN e o resto dos datos non se tocan. As copias de seguridade antigas seguen abríndose coa
  frase coa que se fixeron. O cambio queda na Auditoría.

## [1.101.1] - 2026-11-24

### Fixed

- A caixa «Data do evento» das entradas ten o mesmo ancho ca o texto, en lugar de saír máis ancha pola esquerda.

## [1.101.0] - 2026-11-24

### Added

- **Data do evento.** No editor das entradas hai unha caixa «Data do evento»: día e, se fai falta, hora e último día
  (para eventos de varios días). Se se deixa baleira, a entrada non é un evento.
- **Próximos eventos.** O shortcode `[anpa_proximos_eventos numero="3"]` amosa os seguintes eventos, cunha etiqueta
  de data (por exemplo «VEN 30 OUT») e a data completa en galego. Cada evento sae ata que pasa o seu último día, e
  se non hai ningún o bloque non se amosa.
- As entradas dun evento levan a data destacada ao principio do texto.

## [1.100.1] - 2026-11-24

### Fixed

- **Páxina da área de socios.** Cando varias páxinas teñen o formulario da área, as ligazóns do plugin («Ir á Área
  de socios», correos, panel) usan sempre a páxina configurada en Axustes (*/socios/*). Antes usaban a máis recente
  (*/socios/area-persoal/*).
- A reserva antiga da área persoal só usa unha páxina publicada, e a posta en marcha xa non crea */asociarse/*
  cando a alta está na páxina da área. Así pódense retirar as páxinas duplicadas sen romper o acceso nin a alta.

## [1.100.0] - 2026-11-24

### Added

- **Cargos da xunta directiva no plugin.** Nova sección *Axustes → Contido → Xunta directiva*, cunha fila por cargo
  (orde, cargo e nome). Suxire os cargos habituais (Presidencia, Vicepresidencia, Secretaría, Vicesecretaría,
  Tesourería, Vicetesourería, Vogal) e admite os que fagan falta, por exemplo varias vogalías.
- **Shortcode `[anpa_xunta_directiva]`.** Xera as tarxetas dos cargos coa mesma aparencia ca as anteriores e cunha
  icona segundo o cargo. Cando cambie a xunta só hai que actualizar a lista; a páxina actualízase soa.

## [1.99.0] - 2026-11-24

### Changed

- **Cores da ocupación.** As barras e os números de inscritos/as van en laranxa cando o grupo está «Sen grupo» ou
  por debaixo do mínimo, en verde cando o grupo está creado ou xa acadou o mínimo, e en vermello cando está
  completo. Igual nas tarxetas das actividades e na ocupación da área de socios/as.
- **Horario.** Cada actividade móstrase como «Bloques de Construción (legoteca) (4º, 5º, 6º) 10/15 Creado»: os
  cursos entre parénteses, as prazas coa cor da ocupación e a etiqueta do estado do grupo.
- Os grupos sen prazas nin mínimo (por exemplo, Patios coeducativos) non levan etiqueta de estado: sempre se fan.

### Added

- **Todas as etiquetas de estado explícanse** ao pasar o rato por riba ou ao tocalas no móbil: «Creado», «Aberto»,
  «Sen grupo» e «Para todo o alumnado» no horario e nas tarxetas; e tamén «Grupo formado», «Completo», «Non
  acadou o mínimo» e «Sen inscrición» na área de socios/as.

## [1.98.7] - 2026-11-24

### Fixed

- A explicación de «Sen grupo» xa non sae cortada no móbil: ábrese cara á dereita desde a etiqueta.

## [1.98.6] - 2026-11-24

### Added

- **Explicación de «Sen grupo».** Ao pasar o rato por riba da etiqueta, ou ao tocala no móbil, aparece: «O grupo
  aínda non acadou o mínimo de inscricións para crearse. Segue admitindo inscricións: se chega ao mínimo,
  fórmase.» Está no horario, nas tarxetas das actividades e na ocupación da área de socios/as, e os lectores de
  pantalla tamén a len.

## [1.98.5] - 2026-11-24

### Changed

- Na ocupación por grupos da área de socios/as, os grupos que aínda non chegan ao mínimo levan tamén «Sen grupo»
  (antes «Aínda sen mínimo»), igual que no horario e nas tarxetas.

## [1.98.4] - 2026-11-24

### Fixed

- Na ocupación por grupos da área de socios/as, un grupo que só repite o nome da actividade mostra os seus
  cursos («1º, 2º, 3º») en lugar de «Grupo único», coma nas tarxetas públicas.

## [1.98.3] - 2026-11-23

### Changed

- **O horario volve ser como na 1.98.1** (sen nomes repetidos, por días no móbil e sen as viñetas do tema): a
  xunta só quería cambiar a etiqueta.
- **«Sen grupo» en lugar de «Sen mínimo»** no horario e nas tarxetas das actividades: o grupo aínda non se
  formou porque non chega ao mínimo e segue admitindo inscricións. O panel da xunta mantén o nome do estado.

## [1.98.2] - 2026-11-23

### Changed

- **O horario semanal volve ser como antes da 1.96.0.** A xunta pediu cambiar só as tarxetas das actividades
  ofertadas: o horario volve á táboa tamén no móbil, co nome completo do grupo, o período e as prazas («Patios
  coeducativos (1º, 2º, 3º) — Mañá»). Segue arriba de todo na páxina.

## [1.98.1] - 2026-11-23

### Fixed

- Un grupo que só repite o nome da actividade mostra os seus cursos («1º, 2º, 3º») en lugar de «Grupo único».
- Os grupos da ventá «Máis información» xa non levan a sangría das tarxetas antigas.

## [1.98.0] - 2026-11-23

### Changed

- **Tarxetas das actividades extraescolares co novo formato.** Parécense ás de ocupación da área de socios/as:
  cabeceira coa icona, o nome, as datas e o prezo; a empresa; e un recadro por grupo co estado («Creado»,
  «Aberto», «Sen mínimo» ou «Para todo o alumnado»), os días e o horario, os cursos, as prazas e unha barra de
  ocupación (a marca é o mínimo para formar o grupo).
- **«Máis información» nunha ventá flotante.** A descrición e o resto de datos (empresa, datas, prezo e como
  inscribirse) ábrense nunha ventá, cos grupos e o horario. Péchase co botón, con Esc ou premendo fóra. Sen
  JavaScript a información desprégase na propia tarxeta.

## [1.97.2] - 2026-11-23

### Changed

- **Actividades sen inscrición na páxina de extraescolares.** Os seus grupos levan a etiqueta «Para todo o
  alumnado» en lugar de «Creado», porque non hai grupo que formar nin prazas.

## [1.97.1] - 2026-11-23

### Fixed

- **«Menos de 5» só para persoas.** A regra que oculta as cifras pequenas aplicábase tamén ás actividades e aos
  grupos: «menos de 5 actividades sen inscrición». Agora só se aplica a familias, alumnado e inscricións.

## [1.97.0] - 2026-11-23

### Changed

- **Ocupación por grupos na área de socios/as.** As prazas, o mínimo e o estado son de cada grupo, así que cada
  actividade mostra agora os seus grupos: nome, días e horario, inscritos/as de prazas cunha barra (a marca
  vertical é o mínimo), «faltan N para o mínimo», lista de espera e o estado: «Grupo formado», «Aberto»,
  «Aínda sen mínimo», «Non acadou o mínimo» ou «Completo». Unha actividade cuxos grupos non acadaron o mínimo
  indica «Non se forma este curso» e as súas prazas non suman.
- **Actividades sen inscrición (por exemplo, patios coeducativos).** Teñen a súa propia tarxeta («Para todo o
  alumnado»), cos grupos e o horario, e xa non contan como «grupos con prazas libres». Na portada saen nunha
  cifra propia: «actividade aberta a todo o alumnado, sen inscrición».
- **As matrículas da familia, en tarxetas.** Na área de socios/as as matrículas van agrupadas por fillo/a, cunha
  tarxeta por actividade: grupo, días, horario e o estado destacado en cor (matriculado/a, lista de espera coa
  posición, oferta de praza, pendente, baixa solicitada, baixa). Os botóns son os mesmos de antes.

## [1.96.3] - 2026-11-23

### Fixed

- **A ANPA en cifras sen tarxetas soltas.** O número de columnas depende do número de cifras: as cinco da portada
  van nunha fila e as oito da área en dúas filas de catro. No móbil van de dúas en dúas e, se sobra unha, ocupa
  toda a fila.

## [1.96.2] - 2026-11-23

### Changed

- **A ANPA en cifras, máis clara.** Cada cifra vai nunha tarxeta centrada cunha icona. Na área de socios/as,
  «Este curso» (altas, baixas, grupos con prazas, grupos completos e lista de espera) móstrase tamén en tarxetas,
  e a ocupación de cada actividade cunha barra («14 de 30») e as etiquetas «Completo» e «N en espera» en lugar
  da táboa.

### Fixed

- Na portada as cifras non saían centradas: o tema engade sangría e un punto a todas as listas do contido.

## [1.96.1] - 2026-11-23

### Fixed

- **As páxinas da área, da alta e das extraescolares nunca se serven desde unha caché de páxinas.** Os
  formularios de acceso levan a hora en que se mostrou a páxina, e o sistema antibot rexeita sen aviso as
  peticións de código feitas máis dunha hora despois. Se un plugin de caché servise unha copia vella, o código
  non chegaría. Agora calquera páxina con `[anpa_socios_area]`, `[anpa_socios_area_persoal]`,
  `[anpa_socios_asociarse]`, `[anpa_extraescolares_horario]` ou `[anpa_extraescolares_ofertadas]` márcase como
  «non cachear» (`DONOTCACHEPAGE` e cabeceiras no-cache), estea na URL que estea.

## [1.96.0] - 2026-11-23

### Changed

- **Horario de extraescolares en móbil, por días.** Nos teléfonos a grella de cinco columnas (había que movela
  de lado) substitúese por unha lista por día: hora, actividade e grupo. Os días sen actividades non saen.
- **Etiqueta do grupo máis curta no horario.** Xa non repite o nome da actividade nin o período: «Patios
  coeducativos (Patios coeducativos (1º, 2º, 3º) — Mañá)» pasa a «Patios coeducativos (1º, 2º, 3º)». As prazas
  ocupadas seguen ao lado.
- **Pantalla de acceso á área de socios.** O título é «Entra na área de socios/as» e o texto explica para que
  serve a área e como chega o código. Antes falaba só do formulario de alta.

### Fixed

- No horario xa non aparecen os puntos e a sangría que o tema pon nas listas do contido.

## [1.95.1] - 2026-11-23

### Fixed

- **A ANPA en cifras: sen puntos do tema nas cifras.** Algúns temas poñen un punto ou unha viñeta diante de cada
  elemento das listas do contido; agora non aparece nas tarxetas das cifras.

## [1.95.0] - 2026-11-23

### Added

- **A ANPA en cifras.** Shortcode novo `[anpa_cifras]` cos totais do curso activo, sen nomes nin datos persoais:
  - Familias socias. Cada familia cóntase unha vez, polo primeiro proxenitor (non se contan os correos do segundo).
  - Alumnado das familias socias.
  - Nenos/as en extraescolares (cada neno/a unha vez aínda que estea en varias actividades).
  - Actividades extraescolares do curso e grupos con prazas libres.

  As cifras públicas de 1 a 4 amósanse como «menos de 5», para que ninguén poida saber quen hai detrás. Opcións:
  `titulo="…"` (baleiro para non poñer título) e
  `mostrar="familias,alumnado,extraescolares,inscricions,actividades,empresas,prazas,comedor,tarde"`. As cifras
  coinciden coa oferta pública de extraescolares e actualízanse cada 10 minutos.
- **Cifras na área de socios.** En «Inicio», as familias socias ven as mesmas cifras con todos os números e
  ademais as altas e baixas de familias do curso, os grupos con prazas libres e completos, a lista de espera e a
  ocupación de cada actividade (inscritos/as, prazas e en espera).
- A documentación da xunta e Axustes → Xeral explican o shortcode novo.

## [1.94.0] - 2026-11-20

### Changed

- **Datas das actividades só con día e mes.** En *Axustes → Xeral*, «Comezo das actividades extraescolares» e
  «Remate das actividades extraescolares» pídense con día e mes. O ano tómase do curso activo: de xullo a decembro
  é o primeiro ano do curso e de xaneiro a xuño o segundo. Xa non hai que cambialas cada ano. As datas gardadas
  antes conservan o día e o mes.
- **Documentación da xunta actualizada coa 1.93.** Inclúe as inscricións abertas todo o curso, a aprobación
  automática, o correo único de comezo de curso e a baixa comunicada pola empresa. Tamén explica a oferta da praza
  co seu comezo e os listados coas baixas e a data en que teñen efecto.

## [1.93.1] - 2026-11-20

### Changed

- **Baixa comunicada pola empresa: a xunta indica se é efectiva xa ou ao remate do trimestre.** Ao premer o botón
  escóllese «Efectiva xa» ou «Ao remate do trimestre». En ambos casos a familia segue tendo 24 horas para dicir que é
  un erro. Os correos á familia e á empresa din cando terá efecto.
- **A praza ofrécese ao seguinte da lista en canto se confirma a baixa:**
  - Baixa efectiva xa: a oferta di que a praza comeza inmediatamente.
  - Baixa ao remate do trimestre: o alumno/a segue ata o último día do trimestre e a praza ofrécese xa. A oferta di
    que comeza a principios do trimestre seguinte, coa data; ao aceptala, a matrícula é dese trimestre e o correo
    de confirmación dio.
  - Unha praza ofrecida para comezar inmediatamente queda no trimestre actual ao aceptala, e así llo din á
    familia, á empresa e ao comedor (antes podía conservar o trimestre antigo da lista de espera).
  - No 3º trimestre, a baixa ao remate do trimestre non ofrece a praza.

  A mesma regra vale para as baixas que pide a familia e confirma a xunta.
- Rematado o 3º trimestre xa non se ofrecen prazas.

## [1.93.0] - 2026-11-20

### Added

- **Modo de inscrición** (Xestión → Extraescolares → Matrículas, paso 1):
  - **Abertas todo o curso** (por defecto). Ao comezo do curso hai un prazo inicial para formar os grupos. Toda
    inscrición nova queda pendente de aprobación, tamén durante ese prazo.
  - **Prazos por trimestre** (o modelo anterior). Co prazo do trimestre aberto a inscrición é directa; fóra del
    queda pendente e só a decide a xunta.
- **Aprobación automática das inscricións** (Axustes → Xeral, xunto á aprobación de socios). Se ninguén da xunta
  aproba ou rexeita a inscrición antes, apróbase soa pasadas as horas indicadas (por defecto 24). A aprobación fai o
  mesmo que o botón da xunta: praza ou lista de espera, correo de confirmación á familia e, se o grupo xa está en
  marcha, aviso á empresa e ao comedor. Unha oferta da lista de espera que acepta a familia apróbase ao momento.
  Só funciona no modo «todo o curso». Matrículas amosa o estado e unha ligazón para cambialo.
- **O estado real do grupo nos correos á familia** (inscrición recibida, matrícula confirmada, lista de espera e
  oferta de praza):
  - grupo en marcha;
  - grupo aínda non confirmado;
  - grupo sen mínimo («non comeza e non se cobra nada, a praza queda reservada»).

  Ás familias vai só o texto; á xunta, co número de prazas ocupadas, o mínimo e o máximo, e a hora da aprobación
  automática.
- **Correo de confirmación nas inscricións directas** do prazo libre (modo por trimestres). Antes non se enviaba
  ningún correo.
- Novo texto `grupo_sen_minimo_espera` para a lista de espera dun grupo sen mínimo.
- **Os listados levan todo o alumnado matriculado e marcan as baixas.** Nova columna «Baixa efectiva» co día en que a
  baixa é (ou foi) efectiva:
  - panel e exportación das empresas (CSV e folla de cálculo);
  - exportación de alumnado de Xestión: todas as matrículas do curso activo, co estado e o grupo.

  Unha baixa con efecto a fin de trimestre aparece como «Baixa ao remate do trimestre (segue ata o DD/MM/AAAA)».
  O botón «CSV: alumnado que asiste agora» (antes «só activos») e o listado do comedor inclúen tamén quen pediu a
  baixa e aínda asiste.

### Changed

- **Xestión → Extraescolares → Matrículas ordénase como o curso, en cinco pasos:**
  1. modo e aprobación;
  2. comezo do curso;
  3. peche do prazo inicial e formación dos grupos;
  4. trimestres;
  5. fin do curso.

  O listado de matrículas mantense.
- **Un só correo de comezo de curso** (`inicio_curso`). Leva a data de fin do prazo inicial, que serve para formar os
  grupos, e a de comezo das actividades. Desaparecen o botón e a plantilla `prazo_matriculas`.
- Os correos á familia xa non falan de «prazo pechado» nin de «fóra de prazo». Afecta a `matricula_pendente`,
  `matricula_aprobada_praza`, `matricula_aprobada_espera`, `oferta_extraescolar`, `matriculas_pechadas` e
  `matriculas_abertas`, e á mensaxe da área.
- **A oferta de praza vai aos dous proxenitores**, co nome do alumno/a e o grupo.
- O aviso de grupo sen mínimo vai ás familias con praza e á empresa. A lista de espera recibe un texto propio e as
  solicitudes pendentes xa non o reciben.
- Ao activar un trimestre no modo «todo o curso», as solicitudes pendentes quedan como están. No modo por
  trimestres, aprobalas todas avisa tamén á empresa e ao comedor dos grupos en marcha.
- O curso só se pecha dende o paso 5. O selector do trimestre xa non ten «Curso pechado».
- Elimínase a plantilla `oferta_aceptada`, que nunca se enviaba.

### Fixed

- **Co prazo pechado, as familias non podían pedir a baixa dunha actividade, saír da lista de espera nin anular
  unha baixa dende a área.** Agora poden facelo sempre que o curso estea activo.
- **Pechar o curso co selector, ao substituír o curso activo ou automaticamente na data de remate deixaba vivas as
  matrículas e os grupos.** O ano seguinte saía «xa está matriculado» e seguían enviándose ofertas do curso
  pechado. Agora as catro formas de pechar fan o mesmo peche completo. Ademais, nin se ofrecen prazas nin se
  aproban solicitudes nun curso que non está activo.
- **Os efectos da baixa dependían só da ventá.**
  - Nun grupo que aínda non comezou (sen confirmar ou sen mínimo), a baixa é inmediata e sen cobro.
  - Nun grupo en marcha, a baixa é efectiva ao remate do trimestre e a praza segue ocupada ata ese día. Antes
    ofrecíase ao momento.
- **Ao aprobar non se respectaba a lista de espera**: unha inscrición nova podía colarse por diante. A lista de
  Aprobacións xa mostra o destino correcto e o estado do grupo.
- **«Erro interno» ao aprobar** cando o alumno/a tiña unha baixa antiga na mesma actividade e no mesmo trimestre.
- Unha inscrición que reutiliza unha baixa antiga xa non herda datos dunha oferta vella e empeza a contar desde
  agora.
- Quen rexeita unha oferta ou a deixa caducar vai realmente ao final da lista.
- Xa non se pode abrir o prazo dun trimestre que non está activo.
- A subida de nivel ten en conta as solicitudes pendentes.
- O aviso do listado deixa de dicir «Matrículas PECHADAS» cando as inscricións seguen abertas todo o curso.
- **A creación de matrículas desde a API de administración pasa os mesmos controis que a área:**
  - o grupo ten que ser da actividade e do curso activo, e non estar deshabilitado;
  - o nivel do alumno/a ten que encaixar no grupo;
  - só pode haber unha matrícula viva por actividade;
  - as prazas deciden se vai a praza ou a lista de espera.

  O parámetro `notificar` (true ou false) é obrigatorio: o admin decide se se avisa á familia e, nun grupo en
  marcha, á empresa e ao comedor. Antes gardábase sen grupo, sen trimestre e sen ningún control.
- A aprobación non mete solicitudes en grupos deshabilitados. A aprobación automática só colle as que se poden
  aprobar, para que unha que falla non bloquee as seguintes.

## [1.92.0] - 2026-11-06

### Fixed

- **As inscricións en extraescolares pendentes de aprobación non avisaban á xunta.** Dúas aprobacións quedaban sen
  correo nin Telegram ata o resumo dos luns:
  - a inscrición que fai a familia fóra do prazo libre ou nun grupo xa en marcha (só se lle avisaba á familia);
  - a oferta da lista de espera que a familia acepta (a praza queda reservada á espera da xunta).

  Agora as dúas envían un correo á conta da xunta (plantillas novas `matricula_pendente_xunta` e
  `oferta_aceptada_xunta`, co alumno/a, a actividade, o grupo, quen o pediu e a ligazón a Aprobacións) e unha liña
  por Telegram sen datos das familias.

### Added

- **Axustes → Xeral → Avisos á xunta.** Táboa con todos os avisos que a web lle manda á xunta, en dous bloques
  («Aprobacións» e «Información»), e dúas caixas por aviso: **Correo** e **Telegram**. Cada aviso pode ir por
  correo, por Telegram, polos dous ou por ningún:
  - Aprobacións: novo socio/a pendente, reactivación, baixa de socio/a, nova inscrición nunha extraescolar, oferta
    de praza aceptada e baixa nunha extraescolar (por defecto, correo e Telegram).
  - Información: baixa comunicada pola empresa (o correo é a copia oculta á xunta), revisión semanal dos luns,
    correo de inicio de curso, avisos á empresa e ao comedor e correos masivos. Nos tres últimos o correo é o
    propio envío e non se pode desmarcar; só se escolle se van tamén a Telegram.
- A configuración do bot de Telegram (token, chat e mensaxe de proba) pasa a esta sección, cunha fila
  **«Estado dos envíos»** coa última mensaxe entregada e o último erro.

### Changed

- Desaparece a opción «Que correos á xunta van a Telegram» (só avisos / todo). Quen tiña «todo» conserva Telegram
  no inicio de curso, nos avisos á empresa e nos correos masivos ata que garde a táboa.
- Telegram xa non envía «dispara e esquece»: as mensaxes agárdanse ao final da petición (a familia non espera) e
  envíanse esperando a resposta de Telegram, para que un fallo quede rexistrado.

## [1.91.0] - 2026-10-28

### Added

- **Baixa comunicada pola empresa** (Xestión → Extraescolares → Matrículas, e na táboa de alumnado de cada grupo en
  Grupos e horarios). Para as familias que piden a baixa directamente á empresa e a empresa avisa á xunta por correo:
  - Botón «Baixa comunicada pola empresa» nas matrículas activas. A matrícula pasa a «baixa solicitada» (segue
    ocupando a praza) e a baixa faise efectiva soa **24 horas despois**.
  - No momento: correo á familia (os dous proxenitores, con copia oculta á xunta) que di que a empresa comunicou a
    baixa, cando será efectiva e que, se é un erro, o confirmen coa directiva ou anulen a baixa desde a área de socios
    («Anular baixa», que agora funciona tamén co prazo de inscrición pechado para estas baixas); aviso á empresa
    (destinatario visible a xunta, empresa en copia oculta) e aviso por Telegram.
  - Ás 24 horas (evento puntual, co cron horario de reserva): baixa definitiva co mesmo código que «Confirmar
    baixa». A praza ofrécese ao seguinte da lista de espera (o correo da oferta leva copia á xunta), a familia
    recibe a confirmación coa regra de efectos e cobro de sempre (prazo de inscrición aberto: inmediata e sen cobro;
    pechado: ao remate do trimestre), con copia á xunta, e avísase á empresa e ao comedor. Telegram indica se a praza
    se ofreceu á lista de espera.
  - Anulación: «Anular baixa» (familia) ou «Rexeitar» (xunta, en Baixas de actividades pendentes) devolven a
    matrícula a activa e avisan á empresa e por Telegram. «Confirmar baixa» faina efectiva no momento.
  - En Baixas de actividades pendentes estas baixas levan a marca «Comunicada pola empresa · efectiva o …».
  - Modelos de correo novos: `baixa_extraescolar_programada`, `matricula_baixa_programada_aviso` e
    `matricula_baixa_anulada_aviso` (editables en Axustes → Plantillas).
- Migración de esquema 1.51.0: columna `matriculas.baixa_efectiva_en` (só se engade; as baixas pedidas pola familia
  seguen o fluxo manual de sempre).

## [1.90.0] - 2026-10-27

### Added

- **Avisos por Telegram** (Axustes → Xeral → Configuración → «Avisos por Telegram»). Os correos que a web envía á
  conta da xunta cópianse tamén a un chat de Telegram (grupo, canle ou persoa):
  - **Token do bot**: o que se pega aquí (nunca se volve amosar; só o número do bot e os catro últimos caracteres)
    ou, se queda baleiro, o mesmo bot que xa publica as novas, definido en `wp-config.php` como
    `TELEGRAM_BOT_TOKEN` (ou `ANPA_SOCIOS_TELEGRAM_BOT_TOKEN`), ou compartido por un mu-plugin co filtro
    `anpa_socios_telegram_bot_token`.
  - **ID do chat**: número (os grupos e canles empezan por -100) ou `@canle` pública. Baleiro = sen Telegram.
  - **Que correos**: «Só os avisos da web» (por defecto: baixas de socio/a e de extraescolar, reactivacións, altas
    pendentes de aprobación e o resumo semanal dos luns) ou «Todo o que a web envía á xunta» (tamén o correo de
    inicio de curso e os correos masivos, cada envío nunha soa liña de resumo co número de enderezos).
  - Botón **«Enviar mensaxe de proba a Telegram»**, que amosa o erro de Telegram se non chega.
- Telegram non é un provedor contratado pola ANPA: a mensaxe leva só o tipo de aviso, unha liña curta e a ligazón a
  Xestión, nunca nomes, correos nin o asunto real (os avisos á empresa levan o nome do alumno no asunto). Os avisos
  envíanse sen esperar resposta, para non frear a petición da familia, e un fallo de Telegram nunca afecta ao correo.

## [1.89.0] - 2026-10-26

### Changed

- **Unha soa lista de espera por grupo** (esquema **1.50.0**, só datos). Ata agora a posición numerábase por grupo e
  trimestre, así que dúas matrículas en espera do mesmo grupo podían ler as dúas «1». Agora a cola é do grupo
  enteiro: primeiro o trimestre máis antigo e despois a orde de chegada, 1..N. A migración renumera as listas que xa
  existen. A quen se lle ofrece a praza non cambia (xa se collía da lista enteira do grupo).
- **Listado de matrículas de Xestión**: a columna chámase «Posto na lista de espera» e as matrículas con praza
  amosan «—» en vez de quedar en branco. Só as que están en espera teñen posto, como ata agora.

## [1.88.0] - 2026-10-10

### Changed

- **Listado das empresas e do comedor: datos dos dous proxenitores por separado.** O CSV leva agora oito columnas
  de contacto (`proxenitor1_nome`, `proxenitor1_apelidos`, `proxenitor1_telefono`, `proxenitor1_email` e as mesmas
  do 2º proxenitor; antes nome e apelidos ían xuntos nunha soa columna). A folla de cálculo (.ods) pasa de dúas
  celas «1º proxenitor» / «2º proxenitor» con tres liñas a oito columnas: nome, apelidos, teléfono e correo de cada
  proxenitor (baleiras cando a familia non ten 2º proxenitor). A guía do CSV describe as columnas novas.
- A táboa do panel de empresa e os correos á empresa e ao comedor seguen a amosar «Nome Apelidos · teléfono ·
  correo» de cada proxenitor (compoñen o nome a partir dos dous campos).

## [1.87.0] - 2026-10-03

### Added

- **Datas propias por actividade** (esquema **1.49.0**): casilla «Datas propias» na ficha da actividade con data de
  inicio e/ou de remate; na páxina pública esa tarxeta amosa as súas datas en vez das xerais (Axustes → Xeral).
- **«Non é necesaria inscrición»** (casilla na actividade): os seus grupos saen en verde «Creado» co texto «Non
  precisa inscrición» (sen prazas nin mínimo), non se ofrecen na área (a inscrición devolve 409) e non teñen avisos
  de grupo («Notificar grupo creado», «sen mínimo», «pechar» devolven 409 e os botóns non saen).
- **Grupos sen límite**: mínimo 0 = sen mínimo; máximo 0 = sen máximo (todos teñen praza, nunca lista de espera).
  Na web «Prazas: sen límite (N inscritos)», e en Xestión e na área «sen límite».

### Changed

- Prezo 0 → «**Gratuíta**» na páxina de extraescolares (antes «consultar condicións»).
- **Horario** público: os grupos «sen mínimo» saen sen o fondo verde e coa marca laranxa «Sen mínimo». En Xestión
  un grupo «sen mínimo» xa non amosa a liña verde de «notificado».

## [1.86.0] - 2026-10-03

### Added

- **Cambiar o estado dun grupo sen enviar correo.** En Xestión → Extraescolares → Grupos e horarios cada grupo leva a
  casilla «Enviar correo (familias e empresa)», marcada por defecto. Desmarcada, «Notificar grupo creado», «Deixar
  sen mínimo» e «Pechar por non acadar o mínimo» fan o cambio igual pero non avisan a ninguén (o corpo da petición
  leva `notificar: false`; auditoría `sen_correo`). A confirmación e a mensaxe final din cando non se envía nada.

## [1.85.0] - 2026-10-02

### Added

- **Estado de grupo «Sen mínimo»** (esquema **1.48.0**, laranxa en Xestión e na páxina pública). Un grupo aberto e
  sen crear que non chega ao mínimo pódese «Deixar sen mínimo» (`POST admin/grupo/<id>/sen-minimo`, co prazo de
  inscrición libre pechado): segue na oferta e na área, quen ten praza consérvaa (sen cobro mentres non se cree),
  as novas inscricións quedan pendentes de aprobación, e as familias e a empresa reciben `grupo_sen_minimo` (o
  comedor non). «Notificar grupo creado» ábreo como calquera outro. O fin de curso tamén o pecha.
- **Lista de espera** (`ANPA_Socios_Lista_Espera`):
  - Unha oferta reserva a praza; tamén a reserva unha oferta aceptada pendente de confirmar e unha baixa
    solicitada (`matriculas.oferta_aceptada_en`).
  - Aceptar a oferta na área deixa a matrícula **pendente de aprobación** coa praza reservada; ao aprobala
    (Operacións → Aprobacións) avísase á familia, á empresa e ao comedor.
  - Se a familia a rexeita (botón novo «Rexeitar a praza», `POST area/matricula/<id>/oferta/rexeitar`) ou non
    responde en 3 días, pasa **ao final da lista** (correo `oferta_final_lista`) e a praza ofrécese á seguinte;
    a mesma familia non recibe outra oferta ata pasados 3 días. Cada hora ofrécense as prazas libres dos grupos
    con xente esperando.
  - A oferta escolle entre toda a lista do grupo (non só o trimestre da praza liberada); con alguén esperando,
    unha inscrición nova vai detrás.
- Script de reparación de produción (monorepo `scripts/remote-repair-grupos-minimo.php`, simulación por defecto).

### Changed

- **Posición** = posición na lista de espera **do grupo** e trimestre (1, 2, 3…), renumerada en cada cambio; só a
  teñen as matrículas en espera (antes contábase por actividade).
- **Un só trimestre**: o trimestre activo de Xestión → Matrículas decide a que trimestre van as inscricións e as
  aprobacións (as datas operativas só se non hai ningún activo).
- **Matrículas**: o combo «Matrículas abertas para» substitúese por un interruptor «Prazo de inscrición libre (sen
  aprobación)» do trimestre activo; fóra del, cada inscrición queda pendente de aprobación.
- O correo `oferta_extraescolar` explica que pasa despois de aceptar ou rexeitar.

## [1.84.0] - 2026-10-01

### Added

- **«Cambiar correo»** na ficha do socio/a (Xestión → Socios → Editar; `POST admin/socio/<email>/email`,
  master). Comproba que o correo novo é válido (ata 100 caracteres) e que non é o da xunta, dunha empresa, do
  comedor nin doutro socio/a; os fillos/as desa familia que engadiu seguen co correo novo; péchanse as súas
  sesións e códigos do correo vello (entra de novo co novo). Auditoría `email_cambiado` / `email_substituido`.
- **Operacións → Correos masivos**: catálogo de todos os correos masivos. «Inicio de curso (para reenviar)» e
  «Prazo de matrículas» envíanse dende aquí; os que cambian o curso, as matrículas ou os grupos (comezo e fin de
  curso, matrículas abertas/pechadas, grupo creado, pechar por mínimo) levan ao seu sitio; os automáticos
  explícanse. Debaixo, o **rexistro de envíos** (data, correo, enviados, fallidos, lotes, quen) a partir da
  auditoría (`GET admin/correos-masivos`).

### Changed

- **Lista Gmail**: «Altas / Baixas desde a última exportación» van enriba de «Estado»; retírase a caixa de
  debaixo de «Baixas desde entón»; «Copiar os correos das baixas» e «poñer as baixas a 0» quedan debaixo da táboa
  de baixas. O correo de inicio de curso pasa a «Correos masivos» (botón para ir alí).
- O cambio do propio correo e do do 2º proxenitor na área (e en Xestión) usa as mesmas comprobacións, nunha
  transacción, e os fillos/as da familia seguen co correo novo (antes quedaban co vello e desaparecían da ficha).

## [1.83.0] - 2026-09-30

### Added

- **Conservación dos datos** (esquema **1.47.0**: `socios.baixa_en`, data en que a baixa se fixo efectiva). Unha
  tarefa diaria (`anpa_socios_retencion_diaria`):
  - elimina por completo, sen posibilidade de recuperación, os datos dos socios/as de baixa hai máis de **9 meses**:
    a familia enteira se todos os seus membros pasaron o prazo (fillos/as, matrículas, histórico de cursos,
    domiciliación, sesións e códigos, o mesmo borrado ca «Eliminar definitivamente»); se na familia queda alguén
    activo ou máis recente, só os datos desa persoa. Os seus correos quedan como «eliminado» na auditoría;
  - elimina os rexistros de **auditoría** de máis de **12 meses**;
  - mantén `baixa_en` ao día (tamén se garda en cada baixa e límpase ao volver).
  - As baixas que xa existían empezan a contar dende a actualización: nada se borra de golpe.
- Os dous prazos (1–120 meses) edítanse en **Axustes → Xeral → Mantemento → Conservación dos datos**.
- O correo **`baixa_socio_confirmada`** di ata que data se gardan os datos (variable nova `data_eliminacion`, ao final).
- **Alta con 2º proxenitor en baixa**: se era desta mesma familia, elimínase por completo e créase de novo; se era
  doutra familia toda en baixa, elimínase esa familia enteira; se a súa familia aínda ten alguén activo, non se toca.

### Changed

- As plantillas de correo gardadas que ninguén editou seguen a redacción por defecto nova (unha vez por versión e no
  idioma do sitio); as editadas pola xunta non se tocan.

### Fixed

- «Eliminar definitivamente» (e o borrado automático) xa non poden levar fillos/as doutra familia engadidos polo
  mesmo proxenitor: polo correo só se collen filas antigas sen familia.

## [1.82.0] - 2026-09-30

### Added

- **Lista Gmail**: no recadro «Estado», debaixo de «Baixas desde entón», os correos dados de baixa separados por comas
  (caixa de só lectura) e o botón «Copiar os correos», para eliminalos a man en Google Contactos cando son poucos.
- Botón **«Xa as eliminei en Google: poñer as baixas a 0»** (con confirmación): quita eses correos da última
  exportación gardada (`POST admin/contactos-google/baixas/eliminadas`, auditoría `baixas_eliminadas_google`), así que
  o contador de baixas e «Lista Gmail (N)» baixan; as altas novas seguen pendentes de exportar.

### Changed

- O botón «Copiar os correos das baixas» de debaixo da táboa (1.80.0) substitúese polo novo do recadro «Estado».

## [1.81.0] - 2026-09-30

### Added

- **Recuperar fillos/as dende a área de socios.** En Fillos/as aparece «Fillos/as de cursos anteriores» (os da
  familia en baixa, sen os que xa volven estar activos). «Recuperar» enche o formulario cos datos gardados e o curso
  proposto pola idade (mesma regra ca promoción anual; se pola idade xa rematou no colexio, avisa e non propón
  curso); a familia escolle a aula e garda. Rutas `GET fillos/recuperables` e `POST fillo/<id>/recuperar`, coa
  sesión de área (`permission_area_session`), só sobre fillos/as en baixa da propia familia; auditoría
  `fillo_recuperado`.
- «Engadir fillo/a» na área e a alta: se o nome e apelidos (e a data de nacemento, se consta) coinciden cun fillo/a
  da familia en baixa, recupérase esa fila (co seu historial) en vez de crear un duplicado.

  Só se miran fillos/as desta familia (ou filas antigas sen familia), nunca doutra; a comprobación de duplicados
  na alta mira agora toda a familia. O 2º proxenitor en baixa non se reactiva pola alta do 1º (só se verificou o
  correo do 1º): volve entrando co seu propio correo, e a alta conserva a súa familia.

### Fixed

- «Solicitar reactivación» na entrada unificada non enviaba os campos antibot e o servidor ignoraba a solicitude
  sen avisar.

## [1.80.0] - 2026-09-29

### Added

- **«Dar de baixa» na ficha do socio/a** (Xestión → Socios → Editar), para socios/as activos/as: mesmo efecto ca
  confirmar unha solicitude de baixa. Pide confirmación avisando de que é irreversible; se algún fillo/a ten unha
  matrícula vixente responde `409 anpa_baixa_matriculas_vixentes` coa lista (hai que darlle de baixa primeiro en
  Extraescolares → Matrículas); co curso en marcha pide a mesma confirmación de excepción ca 1.79.0. Ruta
  `POST admin/socio/<email>/baixa/directa`; auditoría `baixa_directa` / `baixa_directa_excepcion`.
- **Peche do curso**: tanto «Pechar curso» como o aviso de fin de curso confirman en cascada todas as baixas de
  socios/as pendentes (matrículas vixentes, fillos/as e os dous proxenitores, correo de baixa efectiva a cada un;
  auditoría `baixa_fin_curso`). A resposta trae `baixas_socios {familias, erros}`.
- **«Lista Gmail (N)»** no menú de Xestión: altas + baixas pendentes de exportar a Google Contactos, co botón
  destacado en cor cando N > 0 (actualízase tras aprobacións, baixas e peche do curso). En «Baixas desde a última
  exportación», botón «Copiar os correos das baixas» e indicacións para quitalos de Google.

### Changed

- Servizo único `ANPA_Socios_Baixa_Familia` para as tres vías de baixa. Confirmar unha solicitude agora dá tamén de
  baixa aos fillos/as e rexéitase mentres haxa matrículas vixentes.

### Fixed

- Lista Gmail: o recadro amarelo de confirmación da descarga víase baleiro (a clase con `display:flex` gañaba ao
  atributo `hidden`); agora só aparece cando hai unha descarga que confirmar.

## [1.79.0] - 2026-09-29

### Changed

- **Baixa de socio/a co curso en marcha** (entre `data_inicio` e `data_peche` do curso activo):
  - A familia recibe a plantilla nova **`baixa_socio_solicitada_curso`**: tal e como se indicaba na alta, unha vez
    iniciado o curso a baixa non é efectiva ata o seu remate (data do curso); se quere deixar de recibir correos pode
    manter a solicitude; pode anulala cando queira na área de socios («Anular»). Fóra do curso segue a
    `baixa_socio_solicitada` de sempre.
  - En Operacións → Aprobacións → Baixas de socios/as sae o aviso de curso en marcha e «Confirmar baixa» pide unha
    **confirmación de excepción** (o servidor responde `409 anpa_baixa_curso_en_marcha` se non chega `excepcion: true`).
    Se se acepta, a baixa faise efectiva, a familia recibe o correo de baixa efectiva e queda rexistrada como
    «Confirmada como excepción (curso en marcha)» (`baixa_confirm_excepcion`). Unha solicitude feita **antes do
    comezo** do curso en marcha (p. ex. do curso anterior, sen confirmar) confírmase sen excepción: xa se lle
    prometera á familia que sería efectiva ao remate daquel curso.

## [1.78.0] - 2026-09-29

### Changed

- **Límite anti-abuso do acceso: 10 intentos por hora** (antes 3), por correo e IP, na comprobación do correo da
  entrada unificada e no envío de códigos a socios/as, empresas e comedor (constante
  `ANPA_Socios_Rate_Limiter::INTENTOS_ACCESO_HORA`). Con 3, quen reintentaba varias veces acababa no formulario de
  alta sen aviso. Seguen igual: 5 intentos por código, 20 verificacións por hora e IP e 10 aperturas de sesión por
  hora e IP.

## [1.77.0] - 2026-09-29

### Fixed

- **O comedor (ou unha empresa) acababa no formulario de alta.** A entrada unificada decidía o panel da empresa ou do
  comedor só polo que gardara o navegador ao pedir o código (`localStorage`); se se verificaba noutro navegador,
  en modo privado ou tras perder ese dato, tratábase como socio/a e amosaba a alta («entra como un usuario normal»).
  Agora `anpa/v1/verificar-codigo` devolve `fluxo: 'empresa'` para o correo do comedor ou dunha empresa activa, e
  se a sesión de socio non se pode abrir próbase a da empresa/comedor antes de amosar a alta.

### Changed

- **Prioridade da empresa e do comedor.** Se un correo é dunha empresa activa ou é o do comedor, entra sempre no seu
  panel aínda que tamén figure como socio/a (antes gañaba o socio).
- **Aviso dos luns:** engade a «Revisión de correos»: socios/as (non a conta master) co correo dunha empresa, do
  comedor ou da xunta directiva (Axustes), para corrixilos en Xestión → Socios/as. O correo sae tamén se só a
  revisión atopa algo.

## [1.76.0] - 2026-10-01

### Changed

- **Historial de aprobacións completo.** Operacións → Aprobacións → «Historial de aprobacións (N)» amosa agora
  todas as decisións tomadas a man pola xunta, non só as altas: **Alta de socio/a** (aprobada / rexeitada),
  **Matrícula** (aprobada con praza / en lista de espera / rexeitada) e **Baixa de socio/a** (confirmada, confirmada
  para o resto da familia / rexeitada), coas columnas Tipo, Decisión, Persoa / alumno/a, Detalle (actividade e grupo
  ou correo), Solicitado, Resolto (hora local) e Resolto por, e un filtro por tipo. Sae do rexistro de auditoría
  (ata 300 decisións), así que se conserva aínda que a ficha cambie despois.
- **Auditoría.** Accións en texto lexible (código ao pasar o rato), tipo de obxecto e detalle (nome do socio/a,
  alumno/a + actividade e grupo, empresa, actividade, grupo), hora local, filtros no servidor (desde, ata, tipo,
  quen, texto), paxinación (100 por páxina) e **«Descargar rexistro (CSV / .ods)»** co filtro aplicado (ata 20000
  filas; columnas Data, Quen, Tipo de actor, Acción, Código da acción, Tipo, Identificador, Detalle). A descarga queda
  rexistrada (`export_auditoria`). `GET admin/audit` devolve agora `{ rows, total, pax, por_pax, tipos }`;
  `GET admin/audit/export`.

## [1.75.0] - 2026-09-30

### Added

- **Lista Gmail: teléfono e nota por proxenitor.** O CSV para Google Contactos enche agora «Phone 1» (etiqueta
  Mobile; un prefixo `+34` escríbese `0034` para que a protección contra fórmulas non o estrague) e «Notes» con que
  proxenitor é e de quen: «1º proxenitor/a de: Uxía Pérez Souto (3º A); Brais Pérez Souto (1º B)» (fillos/as activos
  da familia, curso e letra do curso activo). A lista gardada de cada exportación segue levando só correo, nome e
  apelidos. As altas e baixas seguen calculándose por correo: un cambio só de teléfono ou de curso non marca a lista
  como pendente, pero sae na seguinte exportación completa.

## [1.74.0] - 2026-09-30

### Added

- **Follas de cálculo (.ods).** Xerador propio (sen librarías; todas as celas como texto, sen fórmulas) que se abre en
  Excel, LibreOffice e Google Sheets.
  - **Empresa:** botón «Descargar folla de cálculo (.ods)» en cada actividade do panel (só as súas: comprobación
    `id + empresa_id`); todas as matrículas desa actividade co mesmo formato ca a táboa da web (Actividade, Grupo,
    Alumno/a, Curso, Estado, Opcións e autorizacións, 1º e 2º proxenitor con nome, teléfono e correo en liñas).
  - **Comedor:** «Descargar listado completo (.ods)» co alumnado activo de todas as empresas e a columna Empresa.
  - **Xestión:** «Exportar folla (.ods)» xunto a cada «Exportar CSV» (mesmas columnas; o CSV segue sendo o formato de
    importación). `GET …/export?formato=ods`.
  - Nomes descritivos: «Empresa - Actividade - AAAA-MM-DD.ods», «Comedor - Listado completo - AAAA-MM-DD.ods»,
    «Empresa - Activos - …csv», «ANPA - Matriculas - …ods» (cabeceira `filename*` UTF-8).
- **Guía do CSV** no panel de empresa e comedor: «Que significa cada columna do CSV?» con cada campo e os seus códigos
  (`si/non/na`, `comedor/familia/na`, `0/1`, estados).
- **Aviso semanal á xunta** os luns ás 10:00 (hora de WordPress) só se hai algo en Operacións → Aprobacións (plantilla
  editable `aprobacions_pendentes_semanal`, coas tres contas e a ligazón). Evento único que se reprograma cada semana
  (a hora non se despraza co cambio de hora). WP-Cron execútase coas visitas: sen visitas ás 10:00 sae coa primeira
  seguinte.
- **Menú:** Lista Gmail pasa a Operacións (tras Aprobacións); «Matrículas (N)» coas baixas de actividades pendentes;
  os botóns con pendentes (N > 0) destácanse en ámbar.

### Changed

- Exportación de matrículas de Xestión (CSV e .ods) e importación: engaden `autorizacion_comedor`,
  `tarde_transicion`, `tardes_divertidas_continua`, `recollida_autorizada` e `cesion_datos_empresa` (a importación
  valídaas: `Si`/` si` tamén valen; valor seguro por defecto).
- Os botóns CSV do panel pasan a secundarios («CSV: só activos», «CSV: listado completo»).

## [1.73.0] - 2026-09-29

### Changed

- **Xestión reorganizada.** Os recadros quedan así: **Socios** (Socios/as, Lista Gmail, Fillos/as), **Extraescolares**
  (Empresas, Actividades, Grupos e horarios, Matrículas) e **Operacións** (Aprobacións, Importar listados,
  Auditoría).
- **Aprobacións** reúne todo o que espera pola xunta, en tres bloques con conta: «Socios/as pendentes de aprobación
  (N)» (con descrición nova), «Matrículas pendentes de aprobación (N)» e «Baixas de socios/as pendentes (N)» (a antiga
  sección «Baixas de socios», que desaparece do menú; as ligazóns antigas `?section=baixas` levan a Aprobacións). O
  botón do menú amosa **«Aprobacións (N)»** coa suma dos tres (0 incluído), calculada ao cargar a páxina e
  actualizada tras cada aprobación, rexeitamento ou baixa.
- Textos de axuda e documentación apuntan a «Operacións → Aprobacións».

## [1.72.0] - 2026-09-29

### Changed

- **Cando se avisa á empresa e ao comedor.** A regra deixa de ser «matrículas pechadas» e pasa a ser **grupo xa
  creado**: dende que se enviou (ou marcou) o aviso «grupo creado» dun grupo, calquera cambio nel xera un correo Para:
  xunta, CCO: empresa + comedor, tamén co prazo aberto antes do 2º ou 3º trimestre. Antes da creación non se envía
  nada: a creación (no 1º trimestre ou no comezo do 2º/3º) é o aviso masivo de sempre.
- **Grupos creados reabertos.** Unha solicitude nun grupo xa creado queda **pendente de aprobación** da directiva
  aínda que o prazo estea aberto (igual ca fóra de prazo). O correo de «solicitude recibida» di agora «O prazo de
  matrícula está pechado ou o grupo xa está en marcha…».
- Páxina pública: un grupo creado e reaberto (aberto, notificado, con alumnado) mantén «Creado» e non amosa o mínimo.

### Added

- Avisos tamén en **Xestión**: alta de matrícula (`POST admin/matriculas`, se queda activa nun grupo creado; a API
  actual crea a matrícula sen grupo, así que o aviso sae ao movela a un grupo creado), eliminación
  (`DELETE admin/matricula/<id>`, se o alumno/a estaba no grupo) e **mover de grupo**: «Cambio de grupo» (plantilla
  nova `matricula_cambio_grupo_aviso`, co grupo de orixe e o de destino) se estaba no grupo de orixe e algún dos dous
  está creado; «Alta no grupo» se vén da lista de espera (ou dunha matrícula sen grupo) a un grupo creado. Mover ao
  mesmo grupo non envía nada. Quitar a marca de «notificado» avisa de que o grupo deixa de contar como creado.

## [1.71.0] - 2026-09-28

### Added

- **Avisos a metade de curso á empresa e ao comedor.** Coas matrículas pechadas e o curso activo, cando un alumno/a
  entra nun grupo (a xunta aproba unha solicitude e hai praza, ou a familia acepta unha praza ofrecida dende a lista
  de espera) ou sae del (a xunta confirma a baixa), sae un único correo **Para: xunta, CCO: empresa da actividade e
  comedor** cos datos do alumno/a (curso, actividade, grupo, trimestre, opcións e autorizacións) e o contacto dos dous
  proxenitores. Plantillas novas editables: `matricula_alta_aviso`, `matricula_baixa_aviso` e `oferta_aceptada` (á
  familia cando acepta a praza). A activación dun trimestre e o inicio de curso seguen cos avisos masivos, sen estes
  correos individuais. Aprobacións que quedan en lista de espera: só se avisa á familia.
- **Páxina pública de extraescolares.** Os grupos **pechados, notificados como «grupo creado»** (envío ou marca
  manual) **e con alumnado activo** seguen á vista co distintivo **«Creado»** (sen a liña do mínimo) e tamén no
  horario, co mesmo filtro de horario de comedor ca os abertos. Os pechados por debaixo do mínimo e os deshabilitados
  con «Pechar por non acadar o mínimo» (tiveron inscricións) van ao bloque informativo **«Non acadaron o mínimo»** (só
  actividade e grupos, sen descrición, horario nin prezo). Os deshabilitados sen inscricións nunca se amosan.
- **Datas das actividades** en *Axustes → Xeral*: «Comezo das actividades extraescolares» e «Remate das actividades
  extraescolares» (opcións `anpa_socios_data_inicio_actividades` / `anpa_socios_data_remate_actividades`, baleiras por
  defecto). A páxina pública amosa arriba «As actividades extraescolares comezan o … e rematan o …» e en cada
  actividade «Do … ao …»; unha data baleira non se amosa. O aviso de «prazo de matrículas» énchese co comezo.
- **Editar grupo** amosa arriba o estado e o aviso «grupo creado» (Notificado · trimestre · data / Sen notificar) co
  mesmo botón «Marcar notificado (sen correo)» / «Marcar sen notificar» ca lista de grupos da actividade.
- **Lista Gmail**: columna «Motivo» en «Altas / Baixas desde a última exportación» (alta nova, xa era socio/a con
  correo novo, 2º proxenitor, correo que xa non está na web, baixa confirmada) e nota: un correo cambiado conta como
  unha alta e unha baixa ata a seguinte exportación completa.

### Fixed

- **Ofertas de praza a metade de curso.** Ao confirmar unha baixa a praza ofrecíase ao primeiro da lista de espera,
  pero a familia non podía aceptala coas matrículas pechadas e a oferta caducaba en cadea. Agora pódese aceptar
  mentres o curso estea activo.
- **Auditoría**: `accion` pasa de 20 a 40 caracteres e `target_id` de 40 a 190 (esquema **1.46.0**);
  `baixa_confirm_familia` (21) e os correos longos perdíanse ou truncábanse.

## [1.70.0] - 2026-09-28

### Added

- **Contacto dos dous proxenitores no listado das empresas e do comedor.** O panel e o CSV amosan, para cada
  alumno/a inscrito/a, o **1º proxenitor** (nome e apelidos, teléfono e correo) e o **2º proxenitor** se a familia o
  ten. A columna «Contacto familia» (só o correo do fillo) pasa a ser dúas columnas, «1º proxenitor» e «2º
  proxenitor»; os teléfonos son ligazóns `tel:` e os correos `mailto:`, e ambos entran na busca e na ordenación. O
  alcance non cambia: cada empresa ve só as súas actividades e o comedor todo o alumnado activo. CSV: as columnas
  `proxenitor1_nome`, `proxenitor1_telefono`, `proxenitor1_email`, `proxenitor2_nome`, `proxenitor2_telefono` e
  `proxenitor2_email` substitúen a `socio_email`. A familia resólvese por `fillos.familia_id` (ou pola do socio do
  correo do fillo); 1º = `principal`, 2º = `secundario`, unha fila por matrícula.

### Changed

- **Cesión de datos á empresa sempre dada.** Segue marcada por defecto no formulario de matrícula da área; se a
  familia a desmarca aparece ao momento o aviso de por que é necesaria e o botón «Matricular» queda desactivado (o
  servidor segue rexeitándoa). As matrículas importadas por CSV ou creadas por API de Xestión gárdanse coa cesión
  dada, e a migración ao esquema **1.45.0** marca todas as existentes e pon 1 como valor por defecto da columna
  (decisión da xunta: todas as familias actuais deron o consentimento). «Cesión de datos: si/non» deixa de listarse
  en «Opcións e autorizacións».

### Fixed

- Alta de matrícula pola API de Xestión (`POST admin/matriculas`): os formatos de `wpdb->insert` ían desprazados e
  as observacións gardábanse como `0`.

## [1.69.1] - 2026-09-23

### Added

- **Marca de «notificado» editable.** Dende a ficha da actividade (lista de grupos, columna «Aviso») a xunta pode
  **marcar ou desmarcar a man** esa notificación sen enviar correo (`POST admin/grupo/<id>/aviso-comezo`), por
  exemplo se o aviso saíu dende Gmail ou se se enviou por erro.
- **Resumo por actividade** (opción A da proposta `openspec/changes/2026-09-23-resumo-actividades`). Cada fila de
  Xestión → Extraescolares → Actividades ten un botón **«Resumo»** que despliega debaixo unha táboa por grupo:
  mínimo/máximo, e por trimestre os activos ao remate do trimestre (hoxe no trimestre en curso), os que están en
  lista de espera agora e as baixas con data nese trimestre; ademais prazas libres, pendentes de aprobación e o
  estado do aviso «grupo creado». Os trimestres seguen as datas operativas de Axustes → Cursos (modelo mensual se
  non están configuradas). Só recontos, sen datos persoais. `GET admin/actividad/<id>/resumo`; helper puro
  `ANPA_Socios_Resumo_Actividade`. A opción B (bloque plegado con CSV en Matrículas) queda para máis adiante.


## [1.69.0] - 2026-09-23

### Added

- **Grupos e horarios lembra o aviso de «grupo creado».** Ao enviar «Notificar grupo creado (comezo do trimestre)» o
  grupo garda o ciclo de matrículas no que se avisou (a última transición «ventá → pechada» do curso), o trimestre e a
  data (esquema **1.44.0**, tres columnas novas en `grupos`). A tarxeta píntase en verde con «Notificado: grupo creado ·
  Nº trimestre · data» e o botón desaparece ata que as matrículas se abran e se pechen de novo; entón volve aparecer
  para avisar do trimestre seguinte.

### Changed

- **Páxina pública de extraescolares en bloques.** As tarxetas de actividades amósanse agora en seccións con título e
  barra divisoria segundo o horario dos seus grupos: «Actividades no horario de comedor (mediodía)» e «Actividades de
  tarde» (e «de mañá» se as houber). Cada actividade vai ao bloque do seu primeiro grupo e a tarxeta segue listando
  todos os seus grupos. A grella pasa a un **máximo de tres tarxetas por fila** (antes catro en pantallas anchas); en
  móbil e tableta segue igual. Helper puro `ANPA_Socios_Oferta_Seccions`. Substitúe o PR #1 (`fix/extraescolares-card-grid`),
  que se pecha sen fusionar.

## [1.68.1] - 2026-09-23

### Changed

- **Xestión → Extraescolares → Matrículas en tres bloques.** Primeiro «Estado do curso e matrículas» (para o curso
  activo, ou o pendente máis recente se non hai activo), despois **«Baixas de actividades pendentes»** (movidas dende
  Socios → Baixas, cos mesmos botóns Confirmar baixa / Rexeitar e os mesmos correos á familia) e por último «Listado
  de matrículas» co seu selector «Mostrar matrículas de» e o aviso de prazo. O panel do estado amosa agora, a modo
  informativo, as **datas do curso** que se editan en Axustes → Cursos (comezo, fin do 1º e do 2º trimestre e
  remate), das que se deriva o trimestre actual.
- **Socios → «Baixas solicitadas» pasa a chamarse «Baixas de socios»** e queda só coas baixas da asociación.
  Documentación e avisos de Lista Gmail actualizados.
- **Plantillas `inicio_curso` e `prazo_matriculas` reescritas** a partir dos correos reais que a xunta enviou en
  setembro de 2026: o de inicio de curso é breve e pon as ligazóns primeiro (instrucións paso a paso, oferta e
  horarios, área de socios/as) cun calendario relativo; o de prazo explica a fase final de revisión (viabilidade de
  cada grupo e mínimo de participantes, inscricións en grupos activos, listas de espera, revisión dos datos), a data
  de peche e o envío da lista definitiva ás empresas antes do comezo das clases. As personalizacións xa gardadas en
  Axustes → Plantillas non se tocan; «Restaurar» devolve o texto novo.
- **Grupos e horarios: os avisos por grupo só aparecen coas matrículas pechadas** (antes vían-se desactivados). O
  botón «Notificar comezo do trimestre» pasa a chamarse **«Notificar grupo creado (comezo do trimestre)»**. «Pechar
  por non acadar o mínimo» só aparece cando non se acada o mínimo e deixa o grupo **deshabilitado** en vez de
  pechado: desaparece da oferta e da área (as matrículas pasan a baixa antes, así que o estado cumpre a súa regra) e
  pódese reactivar dende a ficha da actividade. «Notificar grupo creado» aparece sempre para os grupos abertos,
  porque a empresa pode formar un grupo aínda sen o mínimo. Os grupos pechados ou deshabilitados seguen na grella,
  sombreados e só con «Editar».

## [1.68.0] - 2026-09-23

### Added

- **Xestión → Extraescolares → Matrículas: «Estado do curso e matrículas».** O interruptor das matrículas deixa
  Axustes → Cursos (que conserva só as datas do curso) e pasa a un panel con dous combos: **«Trimestre activo»**
  (1º / 2º / 3º / Curso pechado) e **«Matrículas abertas para»** (1º / 2º / 3º / Pechadas; como moito unha ventá
  aberta á vez). Cada cambio segue pasando polo rexistro de transicións (quen, cando, orixe, correlación) e pola regra
  única de matrículas de 1.51.0. Botóns de aviso ás familias: **«Notificar comezo do curso»** (activa o curso se está
  pendente, pon o 1º trimestre activo, abre a súa ventá e envía `inicio_curso`), **«Notificar prazo de matrículas»**
  (data de peche e de comezo das actividades; `prazo_matriculas`), apertura e peche das matrículas con aviso opcional
  (`matriculas_abertas` / `matriculas_pechadas`) e **«Notificar fin de curso»** (pecha trimestres, ventás e curso;
  os grupos abertos pasan a pechados e as matrículas vixentes a baixa; `fin_curso`). Rutas só para a xunta:
  `GET admin/trimestres`, `POST admin/trimestres/{inicializar,estado,ventana}`,
  `POST admin/avisos/{comezo-curso,prazo-matriculas,fin-curso}` (`ANPA_Socios_Admin_Trimestres_Handler`; planificador
  puro `ANPA_Socios_Trimestre_Combo`).
- **Correo masivo ás familias, sempre igual.** `ANPA_Socios_Email::enviar_masivo()`: destinatario visible = correo da
  xunta, familias en **CCO por lotes de 50** (`ANPA_Socios_Envio_Masivo`, por baixo do límite de 100 destinatarios por
  mensaxe de Gmail e dos relés SMTP habituais), unha soa renderización por envío e unha entrada de auditoría `masivo`
  con `plantilla:lotes/enviados/fallidos`. Nunca lanza: os lotes fallidos cóntanse e amósanse á xunta.
- **Matrículas pendentes de aprobación.** Novo estado `pendente_aprobacion` (esquema **1.43.0**, só amplía o `enum`).
  Co curso activo e a ventá pechada, a área segue amosando a oferta (con aviso ámbar) e a solicitude da familia
  créase **pendente**, sen ocupar praza, con correo `matricula_pendente` aos dous proxenitores. Xestión → Socios →
  Aprobacións gaña o bloque «Matrículas pendentes de aprobación» con **Aprobar** (praza se o grupo está aberto e ten
  sitio, se non lista de espera; correos `matricula_aprobada_praza` / `matricula_aprobada_espera`) e **Rexeitar**
  (pasa a baixa; `matricula_rexeitada`, que remite á directiva). Ao activar un trimestre con pendentes o servidor esixe
  confirmación expresa e apróbaas todas coas mesmas regras. A familia pode **retirar** unha solicitude pendente dende a
  área. Rutas `GET admin/matriculas/pendentes`, `POST admin/matricula/<id>/{aprobar,rexeitar}`. Listados, exportación
  e panel de empresa/comedor recoñecen o estado (cor azul clara en Xestión → Matrículas).
- **Grupos e horarios: ocupación e avisos por grupo.** Cada tarxeta amosa inscritos/máximo, lista de espera, pendentes
  e mínimo (en vermello por baixo do mínimo). **Só coas matrículas pechadas**, dous botóns por grupo: **«Notificar
  comezo do trimestre»** (`grupo_comezo_trimestre` aos inscritos e á empresa; `grupo_comezo_espera` aos de lista de
  espera) e **«Pechar por non acadar o mínimo»** (só se activos < mínimo: o grupo pasa a `pechado`, as súas matrículas
  vixentes a baixa e envíase `grupo_pechado_minimo` ás familias e á empresa). Rutas
  `POST admin/grupo/<id>/{notificar-comezo,pechar-minimo}`.
- **11 plantillas novas** en Axustes → Plantillas de email (28 en total), todas en galego e editables.

### Changed

- Axustes → Cursos xa non amosa «Estado dos trimestres» (ligazón a Xestión); o aviso de «fin do trimestre alcanzado»
  leva a Xestión → Matrículas. Documentación de Axustes, `docs/calendario-trimestres.md` e README actualizados.

### Fixed

- **Capacidade contada só por trimestre.** A matrícula da área contaba as prazas ocupadas do grupo só no trimestre
  actual, mentres a oferta pública e o panel de empresa contaban todas as activas: no 2º e 3º trimestre un grupo cheo
  admitía novas matrículas. Agora conta todas as matrículas activas do grupo, e a comprobación de duplicado (o alumno/a
  xa está na actividade) tampouco depende do trimestre.
- **Trimestre da matrícula.** Derivábase do mes natural; agora das datas operativas do curso, a mesma regra que decide o
  prazo (`ANPA_Socios_Trimestre::actual_por_datas`).

Tests: RED→GREEN `Test_ANPA_Socios_Envio_Masivo`, `Test_ANPA_Socios_Trimestre_Combo`, `Test_ANPA_Socios_Matricula_Estado`,
`Test_ANPA_Socios_Extraescolares_Control_Emails`; contratos de Axustes, gate, grupos e plantillas actualizados.

## [1.67.0] - 2026-09-19

### Changed

- **A firma dos correos admite ligazóns.** «Firma dos correos» (Axustes → Xeral e o asistente inicial) era texto plano: ao
  gardar quitábase calquera etiqueta e ao enviar escapábase todo, así que «Facebook | Instagram | Telegram» saía sen
  ligazóns. Agora o campo admite HTML limitado: `<a href="…">`, `<strong>`/`<b>`, `<em>`/`<i>` e `<br>` (saneado con
  `wp_kses` ao gardar e ao enviar; scripts, imaxes e estilos elimínanse). O texto normal e os saltos de liña do campo
  seguen respectándose (`white-space: pre-line`), polo que as firmas existentes non cambian. Campo máis alto e texto de
  axuda cun exemplo. Tests: `Test_ANPA_Socios_Email_Signature_Html` (etiquetas permitidas, saneado, contratos de
  gardado e envío). Sen cambios de esquema.

## [1.66.0] - 2026-09-16

### Changed

- **Lista Gmail: a exportación só se anota cando confirmas que o ficheiro se gardou.** Ata agora, ao pulsar «Descargar
  CSV para Google Contactos» ou «Descargar só as altas novas» a web anotaba a exportación no momento de servir o
  ficheiro (as altas e baixas pasaban a cero e saía «CSV descargado»), aínda que o navegador non chegase a gardar nada:
  algúns equipos de empresa bloquean as descargas sen avisar (así se detectou o 2026-09-16; noutro equipo o mesmo
  navegador descargaba ben). Agora a descarga queda **pendente de confirmar**: baixo os botóns aparece «Gardou o
  navegador o ficheiro …?» con «Si, gardouse: anotar a exportación» (anota a exportación e actualiza altas/baixas) e
  «Non se descargou» (non cambia nada). Se se pecha a páxina sen responder, a seguinte visita volve preguntar e os
  botóns de descarga quedan bloqueados ata decidir. Rutas novas (só xunta) `POST contactos-google/exportacion/confirmar`
  e `…/descartar`; opción `anpa_socios_contactos_google_pendente`; auditoría `export_confirmada` / `export_descartada`
  (`export_csv` segue anotándose ao servir o ficheiro, que xa saíu do servidor). Paso 2 das instrucións actualizado.
  Tests: `Test_ANPA_Socios_Lista_Gmail_Confirmacion` (helper puro `snapshot_desde_pendente` + contratos). Sen cambios
  de esquema.

## [1.65.5] - 2026-09-16

### Fixed

- **Os botóns de descarga de CSV non gardaban ningún ficheiro.** «Descargar CSV para Google Contactos» e «Descargar só as
  altas novas» (Lista Gmail), os «Exportar CSV» de Xestión e a descarga de alumnado do panel de empresa/comedor amosaban a
  mensaxe de éxito pero o navegador non gardaba nada, tanto en produción como no LXC 103. O ficheiro chegaba ben do
  servidor (comprobado coa petición REST real: 200, `text/csv`): o problema estaba no navegador, porque a ligazón temporal
  (`blob:`) anulábase no mesmo instante de pulsar, e Firefox e as versións recentes de Chromium cancelan a descarga se a
  ligazón desaparece antes de comezar. Agora a ligazón mantense un minuto e bórrase despois (nos dous ficheiros,
  `admin-management.js` e `area.js`). Test de contrato `Test_ANPA_Socios_Csv_Download_Blob`. Só JavaScript: sen cambios
  no servidor nin no esquema. Nota: cada intento fallido xa quedou anotado como exportación; tras actualizar, fai unha
  exportación completa e importa o CSV en Google Contactos.

## [1.65.4] - 2026-09-16

### Fixed

- **Área → Nova matrícula: alumno, actividade e grupo saían xuntos na mesma liña.** O formulario constrúeo o
  JavaScript nun contedor sen disposición propia, así que as etiquetas e os tres desplegables quedaban en liña. Agora
  o contedor vai en columna coa mesma separación que o resto de tarxetas: cada etiqueta enriba do seu desplegable,
  desplegables coa anchura dos demais campos, e o botón a ancho completo en pantallas pequenas. Só CSS.

## [1.65.3] - 2026-09-16

### Fixed

- **Desplegables da área co texto cortado pola metade** (curso e aula ao editar ou engadir un fillo/a; alumno,
  actividade e grupo en «Nova matrícula»), tanto antes como despois de escoller. Regresión da 1.65.2: o tema
  Blocksy fixa unha altura para os `select` e o espazado novo facía que o texto sobresaíse. Agora os desplegables e
  os campos de teléfono, data e número dentro das tarxetas teñen altura automática (mínimo 2,75 rem) e un espazado
  menor que deixa sitio á frecha. Só CSS.

## [1.65.2] - 2026-09-16

### Fixed

- **Área → Os meus datos: o bloque «Segundo proxenitor / titor» saía apelotoado.** Era un contedor normal dentro
  da tarxeta (que coloca os campos en columna con separación), así que as súas etiquetas quedaban en liña e os
  campos sen espazo entre eles; ademais o campo de teléfono (`type="tel"`) non tiña as regras de anchura dos
  campos de texto. Agora o bloque usa a mesma disposición en columna, con separador superior, as etiquetas van en
  bloque, e teléfono, data e desplegables comparten anchura, bordes e tamaño de letra co resto (16 px en móbil para
  evitar o zoom de iOS; botón a ancho completo en pantallas pequenas). Só CSS: sen cambios de comportamento.

## [1.65.1] - 2026-09-15

### Fixed

- **A sinatura da ANPA non ía no correo do código de acceso** (nin na oferta de praza nin nos avisos á xunta). Eses
  cinco envíos pegaban a sinatura buscando un `</body>` que as plantillas do almacén (fragmentos HTML) non teñen,
  así que dende a fase 36 saían sen ela. Agora todos os correos do plugin saen por un único punto
  (`send_from_master`), que envolve o contido nun documento HTML completo coa sinatura de Axustes → Xeral. Un test
  garante que só hai unha chamada a `wp_mail()` en toda a clase.

## [1.65.0] - 2026-09-15

### Removed

- **Elimínase o código da cola de correo (fase 35) e as súas táboas.** Tras retirala da interface na 1.64.0,
  desaparecen as quince clases da cola (campañas, destinatarios, intentos, procesador, cron, purga, retención,
  accións admin, pantalla «Rexistro de envíos» e os provedores de renderizado), os seus tests de unidade e de
  integración e a excepción de `uninstall.php` que conservaba as táboas. A migración de esquema **1.42.0** fai
  `DROP TABLE IF EXISTS` de `anpa_email_campaigns`, `anpa_email_recipients` e `anpa_email_attempts` (baleiras
  en produción: nunca se creou unha campaña), borra as opcións propias da cola (retención, último run, bloqueo,
  borrado ao desinstalar) e anula os seus eventos de cron; `migrate_to_1_39_0` pasa a non facer nada para que
  unha instalación antiga non cree as táboas só para borralas. Non toca as plantillas de email
  (`anpa_socios_email_templates`) nin a sinatura. `ANPA_Socios_Email_Ownership` (exclusividade de correos entre
  socios e empresas) non ten que ver coa cola e mantense. Probado primeiro no LXC 103; ver
  `openspec/changes/2026-09-15-retirada-cola-comunicacions`.

### Changed

- **Lista Gmail: familias e correos por separado.** O estado amosaba «Socios/as activos: 400», que sumaba os dous
  proxenitores. Agora di «Familias socias activas: N (unha cota por familia)» e «Correos na lista: M (os dous
  proxenitores de cada familia)». A exportación non cambia: xa incluía os dous proxenitores de cada familia, cada
  un coa súa alta, para que ambos reciban os avisos; a cota cóbrase unha soa vez por familia.

## [1.64.0] - 2026-09-15

### Removed

- **«Rexistro de envíos» e o cron da cola de correo (fase 35) retíranse da interface.** A cola de campañas
  (1.49.0) estaba completa por dentro, pero nunca existiu a pantalla «Enviar desde a directiva» que debía crear
  as campañas (quedou para unha fase 39 que non se fixo), así que o «Rexistro de envíos» sempre estivo baleiro e
  o tick de cada cinco minutos e a purga diaria non tiñan nada que procesar. Na 1.64.0 desaparecen do menú a
  pantalla e a subsección Axustes → Comunicacións, e os dous eventos de cron anúlanse na seguinte visita ao
  admin. O código e as tres táboas (`anpa_email_campaigns`, `_recipients`, `_attempts`, baleiras en produción)
  consérvanse: a súa eliminación vai nun paso separado que se proba antes no LXC 103. Os envíos masivos ás
  familias seguen o camiño de Lista Gmail (reenvío dende a conta da xunta). Documentado en
  `openspec/changes/2026-09-15-retirada-cola-comunicacions`.

## [1.63.1] - 2026-09-15

### Fixed

- **«Check for updates» en galego.** Na pantalla de Plugins, a ligazón do comprobador de actualizacións e o aviso
  de resultado saían en inglés porque a biblioteca (plugin-update-checker) trae castelán pero non galego. Agora
  a ligazón di «Comprobar actualizacións» e o aviso indica se o plugin está actualizado, se hai versión nova ou
  se non se puido comprobar (con tradución ao castelán no catálogo es_ES). Corríxense de paso dúas entradas
  corrompidas do catálogo es_ES («Rexistro de e\nvíos») que non traducían nada.

## [1.63.0] - 2026-09-15

### Fixed

- **Baixa dunha actividade: a regra do trimestre miraba o dato equivocado.** O correo de confirmación decidía
  polo estado do trimestre («activo» só significa que é o trimestre en curso), así que o 15/09 unha familia
  recibiu que a baixa sería efectiva o 22/12 cando a inscrición do 1º trimestre aínda estaba aberta e as clases
  sen confirmar. Agora a regra mira a **ventá de matrícula** (Axustes → Cursos → Estado dos trimestres), en
  calquera dos tres trimestres: coa ventá ABERTA a baixa é efectiva desde ese momento e sen ningún cobro («as
  clases aínda non están confirmadas»); coa ventá PECHADA é efectiva ao remate do trimestre, coa data de peche
  operativo, e a cota mantense ata entón. Se o estado é descoñecido nunca se anuncia un cobro.

### Changed

- **Correo de inicio de curso reescrito** sobre o modelo do correo que a xunta enviou en setembro: saúdo ás
  familias, prazo aberto para facerse socio/a e inscribirse, tres ligazóns (entrada coas instrucións paso a paso,
  oferta de actividades e horarios, área de socios/as), calendario relativo (as actividades comezan o 1 de
  outubro; cinco días antes péchase a inscrición e envíase o listado ás empresas, deixando dous días para dar de
  baixa ou cambiar de actividade), aviso de que a web avisa por correo en cada paso, e o aviso sobre os pagos (o
  cobro faino cada empresa). Sen días da semana nin datas concretas para que non caduque.
- **Axustes → Xeral: dúas ligazóns novas** para ese correo: «Entrada coas instrucións para as familias» e
  «Páxina pública de extraescolares» (se queda baleira, búscase a páxina co shortcode
  `[anpa_extraescolares_ofertadas]`). Lista Gmail avisa se a entrada de instrucións aínda non está configurada.

## [1.62.1] - 2026-09-15

### Added

- **Acuse de recibo ao solicitar unha baixa.** Cando a familia solicita desde a área a baixa como socio/a ou a
  baixa dunha actividade, ademais do aviso á xunta recibe un correo (`baixa_socio_solicitada`,
  `baixa_extraescolar_solicitada`) que explica que a baixa non é automática, que unha persoa da directiva ten que
  confirmala e pode tardar uns días, que recibirá outro correo ao confirmarse, e lembra que o traballo da ANPA fano
  nais e pais no seu tempo libre. Todas as plantillas novas están en galego (17 en total).
- **A baixa de socio/a aplícase a toda a unidade familiar.** Ao confirmala, tanto o/a proxenitor/a principal como
  o/a secundario/a (cada un coa súa alta) pasan a «baixa» e perden o acceso á área; cada un recibe o correo
  `baixa_socio_confirmada`, que inclúe a lista dos enderezos dados de baixa (variable `emails_baixa`). Xestión
  amosa eses enderezos e cantos correos saíron; a auditoría rexistra `baixa_confirm` para quen solicitou e
  `baixa_confirm_familia` para o resto. Antes só se daba de baixa a conta que fixera a solicitude.

### Fixed

- **Enter no acceso.** Na entrada de socios (páxina unificada e área), pulsar Enter no campo do correo equivale a
  «Enviar código» e no campo do código a «Verificar»/«Entrar»; antes non facía nada porque os pasos non son un
  formulario e os botóns son `type="button"`.

## [1.62.0] - 2026-09-15

### Added

- **Correos ás familias ao resolver as baixas solicitadas.** En Xestión → Socios → Baixas solicitadas, «Confirmar
  baixa» e «Rexeitar» envían agora un correo automático á familia con catro plantillas novas (Axustes →
  Plantillas de email): `baixa_socio_confirmada`, `baixa_socio_rexeitada`, `baixa_extraescolar_confirmada` e
  `baixa_extraescolar_rexeitada`. Os de rexeitamento din que a solicitude non se aceptou e que, se cren que houbo
  un erro, escriban á directiva ao correo de contacto. A pantalla indica se o correo saíu (ou avisa se non se puido
  enviar). Os avisos á xunta cando a familia solicita a baixa (`baixa_socio`, `baixa_extraescolar`) non cambian.
- **Regra do trimestre na baixa dunha actividade.** O correo de confirmación explica os efectos segundo o estado do
  trimestre en curso (Axustes → Cursos → Estado dos trimestres): se xa comezou («activo»), a baixa é efectiva ao
  remate do trimestre (coa data de peche operativo cando está configurada), a cota mantense ata entón e non se
  cobra o seguinte; se aínda estamos en período de inscrición (trimestre pendente, grupos sen pechar), é inmediata e
  non se pasa ningún cobro. Helper puro `ANPA_Socios_Baixa_Extraescolar_Efectos`.
- **Correo de inicio de curso.** Nova plantilla `inicio_curso` (iniciar sesión como socio/a co código ao correo,
  darse de alta, modificar datos, inscribirse nas extraescolares, ligazóns á área de socios e á web, correo de
  contacto). En Xestión → Socios → Lista Gmail, «Enviar o correo de inicio de curso á conta da xunta» mándao UNHA
  soa vez á conta da xunta (`POST admin/contactos-google/inicio-curso`), que o reenvía dende Gmail á etiqueta
  «Socios Web ANPA» en CCO para non saturar o WordPress. Ligazón directa para editar a plantilla.

### Fixed

- **As plantillas personalizadas perdían a sinatura da ANPA.** As plantillas editadas en Axustes son fragmentos
  HTML sen `<body>`, así que o envío non lles engadía a sinatura de Axustes → Xeral. Agora todo correo enviado
  dende a conta da asociación vai nun documento HTML completo coa sinatura (`ANPA_Socios_Email::wrap_html()`).
- **Os correos de contacto nas plantillas saían como ligazóns rotas** (`http://directiva@…`): o renderizador
  tratábaos como URL. Agora só as variables `*_url` se escapan como URL; os correos van como texto.

## [1.61.0] - 2026-09-14

### Added

- **Lista Gmail: exportar só as altas novas.** Xestión → Socios → Lista Gmail ten un segundo botón, «Descargar só as
  altas novas (N) (CSV)», que xera o CSV de Google Contactos só cos socios/as dados de alta desde a última
  exportación (`GET admin/contactos-google/export?ambito=novas`), para importalos na conta de Google da xunta
  **sen eliminar a etiqueta** «Socios Web ANPA» (os correos súmanse á que xa existe). Desactívase se aínda non
  houbo unha exportación completa ou se non hai altas novas. A anotación da última exportación modela o que hai
  en Google: tras unha exportación só de altas conserva os correos anteriores e engade os novos, así que as
  baixas seguen aparecendo en «Baixas desde a última exportación» ata facer o proceso completo (eliminar a
  etiqueta e importar todo). O estado indica se a última exportación foi completa ou só de altas. Auditoría:
  `export_csv_novas`. Documentación (Axustes → Documentación) actualizada.

## [1.60.1] - 2026-09-14

### Changed

- **Lista de espera en amarelo nos listados de matrículas.** En Xestión → Matrículas as filas en «lista de espera»
  píntanse en amarelo (fondo e texto), xunto ás baixas en vermello e as baixas solicitadas en ámbar da 1.60.0. No
  panel da empresa e do comedor a fila de lista de espera leva o mesmo fondo amarelo (o texto xa ía en ámbar).

## [1.60.0] - 2026-09-14

### Added

- **Trimestre actual e estado do prazo de matrícula nos listados.** O panel da empresa, o panel do comedor e
  Xestión → Matrículas amosan agora, xusto enriba do listado e dos botóns de descarga, un aviso destacado co
  trimestre en curso e se as matrículas están **ABERTAS** (ámbar: «O listado pode variar: mentres o prazo estea
  aberto admítense altas e baixas») ou **PECHADAS** (verde: «O listado é estable: o prazo de matriculación está
  pechado»). Cando o prazo está pechado por outro motivo (trimestre sen inicializar, curso non activo, curso sen
  configurar) o aviso sae en verde co texto que explica a causa. En Xestión, se se escolle un curso distinto do
  activo no selector «Mostrar matrículas de», o aviso pasa a gris e indica que ese listado é doutro curso e non
  varía. Novo helper puro `ANPA_Socios_Matricula_Gate::aviso_listado()` sobre a regra única de matrículas
  (1.51.0); `/empresa/me` devolve `matriculas` e `GET admin/cursos` engade `trimestre` e `matriculas_aviso` a
  cada curso.
- **Aviso ao descargar os listados en CSV, só se as matrículas están abertas.** Tras unha descarga correcta
  (panel da empresa, panel do comedor e «Exportar CSV» de Xestión → Matrículas) aparece un aviso ámbar: «as
  matrículas do Nº trimestre están abertas; este listado pode cambiar por altas e baixas». Co prazo pechado non
  se amosa nada máis. O CSV non cambia (sen filas de aviso, para non romper importacións).

### Changed

- **Xestión → Matrículas: as baixas en vermello.** As filas das matrículas en estado «baixa» píntanse en vermello
  (fondo e texto) e as «baixa solicitada» en ámbar, o mesmo esquema que xa usan os listados de socios e grupos,
  para distinguilas de contado do alumnado activo (nas baixas a columna «Trimestre inscripción» queda en branco
  cando a baixa cae no mesmo trimestre da alta).

## [1.59.0] - 2026-09-14

### Changed

- **Panel da empresa e do comedor: descargas arriba, alumnado antes da oferta.** Os botóns «Descargar … (CSV)» e
  «Pechar sesión» pasan ao principio do panel, xusto baixo a descrición, para que se vexan ao entrar sen ter que
  baixar todo o listado. A sección «Actividades ofertadas» vai agora despois de «Alumnado matriculado e baixas»,
  que é o que o persoal de comedor e as empresas veñen consultar.
- **Listado de alumnado con busca e ordenación por columnas** nos dous paneis (empresa e comedor), igual que nos
  listados de Xestión: caixa «Buscar…» que filtra por calquera columna visible (sen distinguir maiúsculas) e
  cabeceiras clicables que ordenan ▲/▼ (orde alfabética local e numérica: «1º A» antes de «10º»). Reutiliza os
  mesmos helpers puros de Xestión (`admin-table.js` e `anpa-utils.js`), que agora tamén se cargan na área e na
  páxina unificada como dependencias de `area.js`. A busca filtra sen redibuxar a caixa, así que non se perde o
  foco ao escribir. Sen busca, mantense a orde do servidor (actividade, empresa, grupo, estado, apelidos).
- **Listados de Xestión homoxéneos.** Os seis listados con busca (socios, fillos, empresas, actividades,
  matrículas, auditoría) seguen agora o mesmo esquema: filtrar → ordenar → conectar a busca → «sen resultados»
  con `emptyEl()` → paxinar → táboa → paxinación. Elimínase a segunda chamada redundante a `wireSearchInput()`
  ao final de cada render e o restablecemento do foco na caixa de busca é dun só uso: ordenar por unha columna ou
  cambiar de páxina xa non devolve o foco á caixa despois de ter buscado algo.

## [1.58.0] - 2026-09-14

### Added

- **Xestión → Socios → Lista Gmail.** Procedemento manual, sen credenciais de Google nin tarefas en segundo plano,
  para manter en Gmail a etiqueta de contactos «Socios Web ANPA» cos socios/as activos: botón «Descargar CSV para
  Google Contactos» (formato CSV de Google, columnas `First Name`, `Last Name`, `E-mail 1 - Value` e `Labels` con
  `Socios Web ANPA ::: * myContacts`; UTF-8 sen BOM), botón «Abrir Google Contactos» (con `authuser=` cando se
  configura a conta da xunta), instrucións paso a paso (confirmar baixas → descargar → abrir → eliminar etiqueta cos
  seus contactos → importar) e aviso explícito de que as baixas sen confirmar en Baixas solicitadas seguen na lista.
- A exportación gárdase como referencia (`anpa_socios_contactos_google_snapshot`): o panel amosa a última exportación,
  as altas e baixas desde entón (con nome e correo) e se fai falta importar de novo. Queda na auditoría.
- REST admin: `GET /contactos-google/estado`, `GET /contactos-google/export` (`ANPA_Socios_Admin_Contactos_Google_Handler`).
- Axustes → Xeral → Configuración: «Conta de Google da xunta (Lista Gmail)», opcional.

### Changed

- Documentación: nova entrada «Lista de correo en Gmail» na sección Socios.

## [1.57.0] - 2026-09-14

### Added

- **Xestión → Socios → Baixas solicitadas.** Panel novo coas dúas colas que as familias abren desde a área:
  baixas de socio/a (`baixa_estado = solicitada`, con fillos activos e matrículas vixentes da familia) e baixas de
  actividade (`matriculas.estado = baixa_solicitada`, con alumno/a, curso/aula, actividade, grupo e correo da familia),
  ordenadas pola data da solicitude e con botóns «Confirmar baixa» e «Rexeitar». Ata agora só chegaba o correo á
  xunta e os endpoints de confirmación existían sen botón; a documentación remitía a un paso que non estaba na
  interface.
- REST admin: `GET /baixas-pendentes`, `POST /socio/<email>/baixa/reject` e `POST /matricula/<id>/baixa/reject`
  (novo handler `ANPA_Socios_Admin_Baixas_Handler`). Rexeitar devolve a matrícula a «activo» ou limpa a solicitude do
  socio/a; ambos quedan na auditoría (`baixa_reject`). A confirmación segue nos handlers existentes (garda do
  administrador raíz; liberación da praza para a lista de espera).

### Changed

- Documentación: os pasos de fin de curso e de «Baixas e reactivacións» apuntan á nova sección.

## [1.56.4] - 2026-09-14

### Fixed

- **«O curso do alumno/a non encaixa neste grupo» para fillos engadidos pola familia.** A vía do área
  (POST /fillos e PATCH /fillo/<id>) escribía `fillos_cursos` só con curso e aula, sen `nivel_id`/`aula_id`.
  Como o filtro de grupos non se aplica con nivel 0 pero a matrícula exixe un nivel enlazado ao grupo, todo
  intento de matrícula dun fillo engadido ou editado dende o área fallaba (13 fillos en produción dende o
  12-09). A corrección D94 (fase 23) aplicárase só ao handler de Xestión; agora o área usa o mesmo
  `upsert_fillo_curso_assignment()`, que resolve `nivel_id`/`aula_id`, e alta/edición son atómicas
  (transacción, fallo pechado). Un cambio de curso dende o área xa non deixa un `nivel_id` desfasado.
- Auditoría «fillo_engadido»: gardaba o id da fila de `fillos_cursos` en vez do id do fillo.
- Script de reparación de datos (monorepo `scripts/remote-repair-fillos-cursos-nivel.php`, dry-run por
  defecto) que resolve o nivel das filas do curso activo sen nivel ou co nivel desfasado.

## [1.56.3] - 2026-09-14

### Fixed

- **Listas de matrículas baleiras en Xestión (regresión de 1.56.2).** Xestión → Matrículas e o alumnado por
  grupo devolvían 0 filas con HTTP 200. O SQL de 1.56.2 levaba o literal «º» e un `TRIM(TRAILING 'º' FROM …)`:
  ao non ser ASCII, `wpdb` executa a súa comprobación de texto inválido e o seu analizador de táboas
  (`get_table_from_query()`) tomaba ese FROM interior como o principal, resolvía a táboa como «COALESCE» e
  rexeitaba a consulta enteira («non se puido realizar a consulta porque contén datos non válidos»). A etiqueta
  «Curso/Aula» calcúlase agora en PHP (`ANPA_Socios_Admin_Shared::curso_completo()`, «3ºD» ou «3º»; baleira
  sen nivel) e as dúas consultas quedan en ASCII puro, de xeito que `wpdb` nin sequera entra nese camiño.
  Test de contrato: o SQL dos dous handlers debe seguir sendo ASCII. Reproducido e verificado en LXC103
  (WP 7.1) con `wpdb` real.

## [1.56.2] - 2026-09-12

### Fixed

- **«3ººD» en Xestión.** As columnas «Curso/Aula» do listado de matrículas (Xestión → Matrículas) e do
  alumnado por grupo engadían «º» a un curso que xa é canónico («3º» desde 1.51.x), e quedaban en
  branco (NULL) cando o fillo/a aínda non ten letra (1.54.0). O SQL retira o «º» final antes de engadilo
  e trata a letra baleira como cadea vacía: «3ºD» ou «3º». Non hai máis puntos afectados (os demais
  listados e CSV amosan curso e aula en columnas separadas).
## [1.56.1] - 2026-09-12

### Fixed

- **As matrículas da familia non se vían na área.** `GET /area/me/matriculas` devolve
  `{ matriculas, current, available_courses }` desde a importación inicial, pero `area.js` lía a resposta
  como se fose un array, polo que «Extraescolares» e o panel amosaban sempre «Aínda non tes ningunha
  matrícula» aínda que o fillo/a estivese matriculado (e a actividade xa non aparecía na oferta). Nova
  `matriculasList()` nos dous puntos de lectura; cada matrícula amosa o curso escolar. Incidencia
  comunicada por unha familia o 2026-09-12.
- **Conta do comedor:** a descarga do CSV devolvía 500 porque o gardián do export rexeitaba o id 0 da
  conta sintética.
## [1.56.0] - 2026-09-12

### Added

- **Conta do comedor.** En Axustes → Configuración, campo «Correo da persoa responsable do comedor»
  (`anpa_socios_comedor_email`, `ANPA_Socios_Config::comedor_email()`). Ese correo entra pola entrada
  unificada como conta de empresa sintética (`ANPA_Socios_Empresa_REST::comedor_profile()`, id 0 =
  todas as empresas): o preflight devolve `empresa`, o código pídese por `/empresa/solicitar-codigo` e
  a sesión por `/empresa/session`. O panel («Panel do comedor») lista o alumnado con matrícula activa en
  todas as actividades do curso, clasificado por actividade e empresa, coas opcións e autorizacións das
  familias (autorización ao persoal de comedor, transición tras o comedor, Tardes divertidas, recollida,
  cesión de datos) e o contacto da familia; a descarga é sempre o listado completo sen baixas
  (`alumnos-comedor.csv`, columnas `columns_panel_comedor()`, auditada como `export_alumnos_comedor`).
- **Exclusividade do correo:** o correo do comedor non pode ser o dun socio/a nin dunha empresa
  (Axustes rexeita o cambio cun aviso e garda o resto), e a alta, a área, Xestión → Empresas e as
  importacións rexeitan o correo do comedor (`ANPA_Socios_Email_Ownership`, 409).
- **Panel da empresa e CSV:** nova columna «Opcións e autorizacións» (e as columnas
  `autorizacion_comedor`, `tarde_transicion`, `tardes_divertidas_continua`, `recollida_autorizada`,
  `cesion_datos_empresa` no CSV).
## [1.55.1] - 2026-09-12

### Fixed

- **Correo de empresa na entrada unificada.** O formulario de entrada de «Socios → Área persoal»
  (`[anpa_socios_area]` / unified.js) só coñecía os fluxos de socio/a e alta: un correo de empresa
  recibía o código de alta e acababa no formulario de alta de socio/a. Agora, cando o preflight devolve
  `empresa`, pídese o código polo endpoint da empresa (`/empresa/solicitar-codigo`), tras verificalo
  intercámbiase pola sesión de empresa (`/empresa/session`) e ábrese o panel da empresa no shell da
  área (`window.AnpaArea.openEmpresa`). Nunca se amosa o formulario de alta a un correo de empresa.
  Ensaiado no LXC103 cunha empresa sintética con dúas matrículas (activa + baixa).
## [1.55.0] - 2026-09-12

### Added

- **Un correo, un rol.** `ANPA_Socios_Email_Ownership`: un correo asignado a un socio/a non pode usarse para
  unha empresa nin ao revés. Compróbase ao crear ou editar empresas (Xestión), na importación CSV de empresas
  e socios, na alta pública (titular e segundo proxenitor), no cambio de correo do perfil e do segundo
  proxenitor na área. Mensaxe clara nos dous sentidos (409 `anpa_email_reservado_socio` /
  `anpa_email_reservado_empresa`). O formulario de alta público, se o correo é de empresa, amosa a ponte
  «Este correo pertence a unha empresa…» co acceso á área en vez do formulario.
- **Panel da empresa ampliado.** Ao entrar cun correo de empresa (o fluxo xa o detectaba) móstranse os
  datos da empresa e o curso escolar activo, as actividades ofertadas cos seus grupos (horario, días, estado,
  prazas activas/máximo, lista de espera, baixas) e a táboa de alumnado con estado (activo, lista de espera,
  oferta, baixa solicitada, baixa) e contacto da familia. Dúas descargas CSV: só activos ou listado completo
  (`GET /empresa/me/export?ambito=activos|todos`, columnas `columns_panel_empresa()`, auditadas).
- **Navegación da área.** Ao pulsar unha sección (Inicio, Extraescolares, Fillos/as, Os meus datos,
  Conta / IBAN, atallos do panel) a páxina despraza ao inicio dese apartado; «Editar» un fillo/a leva ao
  formulario e pon o foco no nome; gardar ou cancelar volve ao inicio da lista; o panel da empresa tamén.
- **Matrícula:** a autorización de cesión de datos á empresa vén marcada por defecto (segue sendo
  obrigatoria).
## [1.54.0] - 2026-09-11

### Changed

- **A letra da aula pode estar vacía.** A asignación anual (`upsert_fillo_curso_assignment`) acepta aula
  vacía e o plan de niveis xa non falla por «fillo sen aula». **«Actualizar niveis dos fillos» borra a letra
  aos fillos que cambian de nivel** (a letra antiga era doutro curso); os que non cambian conservan a súa.
  A táboa de cambios e a descrición de Mantemento explícano.
- **Área de socios:** a lista de fillos marca en vermello os que non teñen aula, o resumo do panel avisa
  á familia, e o formulario de matrícula non deixa escoller un fillo sen aula (o servidor tamén o rexeita
  con `anpa_extra_sen_aula`, 409). A familia arránxao en Fillos/as → Editar → curso e aula → Gardar.
- Operación única en produción (2026-09-11): baleiráronse as letras de aula de todos os fillos activos do
  curso 2026/2027 (a migración asignara letras provisionais), con copia previa (`scripts/remote-clear-aulas.php`).
## [1.53.0] - 2026-09-11

### Added

- **Contido administrativo (fase 37).** Nova pestana **Axustes → Contido** con cinco categorías fixas
  (transporte, libros, bos días, comedor, tardes divertidas). Para cada unha a directiva edita título,
  texto (HTML básico), icona, orde, documentos e ligazóns; comedor e libros admiten listas de elementos.
  Todo gárdase en `wp_options` (`anpa_socios_contenido_admin`), sen cambios de esquema. Shortcode público
  `[anpa_contenido categoria="comedor"]` que pinta a categoría en tarxetas (estilos en
  `assets/css/contenido-shortcode.css`). Gardado con nonce por categoría e sanitización por campo.
  Inclúe `SECURITY.md` e un workflow de release estable de execución manual. 190 tests novos.
  Rama `feature/fase37-contenido-rebase` (Hermes, rebaseada sobre 1.52.0) + corrección da fila duplicada
  de categorías; retirado o `package.json` de Playwright que non pertence ao plugin.
## [1.52.0] - 2026-09-11

### Changed

- **Erros dos formularios das familias, por campo e á vista (E8).**
  `ANPA_Socios_Admin_Payload::validar_fillo_con_erros()` explica cada campo rexeitado dun fillo/a (nome,
  apelidos, data de nacemento con formato esperado, curso ou aula inexistentes no ano escolar). A alta pública
  devolve eses erros como `fields` (`fillo_<n>_<campo>` + resumo `fillos`) co texto «Corrixe os campos
  marcados»; o formulario marca o campo en vermello dentro da fila do fillo/a, escribe a mensaxe debaixo e
  despraza e pon o foco no primeiro campo inválido. Os endpoints da área `POST/PATCH /fillos` devolven os
  mesmos `fields`; a área marca os campos e centra o aviso na pantalla en todos os fluxos. A matrícula sen
  actividade ou grupo di «Escolle a actividade e o grupo» en vez de «Datos inválidos».
  `validar_fillo()` mantén o seu contrato (devolve o fillo ou `null`).
## [1.51.2] - 2026-09-11

### Fixed

- **Alta pública con fillos: fallaba sempre con «Datos inválidos».** O formulario de alta non enviaba o
  `curso_escolar` de cada fillo e o servidor validaba entón o curso contra a lista fixa antiga (`1`…`6`),
  mentres o desplegable envía os códigos reais (`1º`…`6º`). Dende a estrea da web (2026-09-10) ningunha
  familia nova con fillos podía completar a alta. Agora `ANPA_Socios_REST::normalizar_fillos_alta()` asigna
  a cada fillo o curso escolar activo antes de validar (contra os niveis e aulas reais, como fai a área),
  a lista fixa acepta tamén os códigos canónicos (`CURSO_VALIDOS_CANONICOS`), a páxina unificada localiza
  `curso_escolar` e o formulario envíao. O desplegable de reserva usa os códigos canónicos.
- Formulario de alta: o aviso de erro desprázase á vista ao aparecer; eliminada unha opción en branco
  duplicada no desplegable de aula.
## [1.51.1] - 2026-09-11

### Changed

- **«Comunicacións» → «Rexistro de envíos»** (E4). A pantalla é o monitor da cola de correo dos envíos masivos
  («Enviar desde a directiva»); agora dío na propia páxina e aclara que os correos automáticos dun só
  destinatario non pasan por aquí (as súas plantillas están en «Plantillas de Email»). O slug do menú non cambia.
- **Documentación reescrita** (E7) en nove seccións: posta en marcha (con shortcodes); ciclo anual con regra
  única de matrículas, checklist de setembro e de fin de curso; socios/as (alta e aprobación, segundo
  proxenitor, baixas e reactivacións, auditoría, importación CSV); extraescolares (estados dos grupos con
  cores, eliminar, comedor, lista de espera e ofertas de tres días); comunicacións; exportacións e copias;
  privacidade e seguridade; **manual das familias** (texto reutilizable da entrada do blog); e **checklist
  para administradores/as novos**. Retirados os textos obsoletos («Importar listados é só unha guía»,
  «casilla Matrículas abertas», «lista CCO»).

## [1.51.0] - 2026-09-11

### Changed

- **Regra única de matrículas (E3).** As matrículas, baixas e solicitudes das familias están abertas **só**
  cando o curso está `activo` **e** a ventá do trimestre actual está `aberta`. O trimestre actual derívase
  das datas operativas do curso (con recurso ao modelo por meses se non están configuradas). Desaparece a
  casilla «Matrículas abertas» de Axustes → Cursos: o formulario amosa o estado derivado en só lectura e o
  único interruptor son os botóns «Abrir/Pechar matrículas (ventá)» do panel «Estado dos trimestres»
  (renomeado e explicado: estado lectivo informativo vs. ventá que abre as matrículas). O «Estado» da
  pestana Xeral e a listaxe de cursos (`GET /admin/cursos`) devolven o estado derivado
  (`matriculas_abertas`, `matriculas_motivo`, `matriculas_etiqueta`).
- A área de socios comproba a regra nas dúas gardas (lectura e baixo bloqueo): a fila do trimestre actual
  bloquéase `FOR UPDATE` xunto coa do curso, así unha directiva que pecha a ventá non pode cruzarse cunha
  matrícula. Sen filas de trimestre → pechado (fail-closed).
- `PUT /admin/curso` ignora `matriculas_abertas` do corpo; o asistente de posta en marcha, se se marca
  «abrir matrículas», inicializa os trimestres e abre a ventá do trimestre actual (transición auditada).
- A columna `cursos.matriculas_abertas` queda como caché derivada (listaxes/exportacións) e sincronízase
  en cada transición de ventá e cambio de ciclo. Ningún código decide sobre ela.

### Added

- `ANPA_Socios_Matricula_Gate` (regra pura) e `ANPA_Socios_Matricula_Gate_Repo` (lectura/bloqueo/sincronización).
- **Migración de datos 1.41.0**: cada curso activo coa casilla antiga marcada inicializa os trimestres e abre
  a ventá do trimestre actual (orixe `migracion`, rexistrada), de modo que as familias seguen podendo
  matricularse exactamente igual; despois reescríbese a caché para todos os cursos. Idempotente.
- Test `Test_ANPA_Socios_Matricula_Gate`.
## [1.50.0] - 2026-09-11

### Added

- **Grupos de extraescolares: estado «deshabilitado»** (E5). Ademais de `aberto` (visible e con matrícula) e
  `pechado` (oculto; as matrículas existentes seguen e unha nova iría a lista de espera), un grupo pode quedar
  `deshabilitado`: oculto en todas partes, **non admite matrículas** (a área devolve 409) e consérvase para o
  histórico ou para reutilizalo. Só se pode escoller cando o grupo non ten ningunha matrícula vixente
  (activa, en lista de espera, con oferta ou con baixa solicitada); a comprobación faise dentro da
  transacción, tanto no interruptor de estado como ao gardar o formulario (`anpa_admin_grupo_en_uso`).
- **Cores e etiquetas** nas filas de grupos de Xestión: verde aberto, vermello pechado, amarelo deshabilitado,
  con lenda e recontos de matrículas na etiqueta. O selector do formulario explica cada estado e bloquea
  «deshabilitado» cando hai matrículas vixentes.
- **Botón «Eliminar»** (E6) nas filas de grupos do curso activo sen ningunha matrícula nin histórico, con
  confirmación. O servidor segue rexeitando o borrado de grupos con rexistros (agora indica cantos).
- Test de contrato `Test_ANPA_Socios_Grupo_Estado_Deshabilitado`.

### Changed

- **Esquema 1.40.0**: `anpa_grupos.estado` pasa a `enum('aberto','pechado','deshabilitado')`. Migración
  idempotente en liña (só metadatos; os valores existentes non cambian) con postcondición.
- A listaxe de grupos de administración devolve `estado_label`, `matriculas_vixentes` e `matriculas_total`.
## [1.49.6] - 2026-09-11

### Changed

- **Axustes → Mantemento → «Actualizar niveis dos fillos»: un só botón.** Pulsalo calcula sempre primeiro
  sen gardar nada e amosa a distribución por curso e a lista de cambios. Só entón aparece o botón
  «Aplicar estes N cambios», ligado a unha pegada (`fingerprint`) do plan simulado: se algún dato cambiou
  desde a simulación, a aplicación párase sen escribir e pídese simular de novo. Desaparece o botón
  «Simular (non garda cambios)» separado (`ANPA_Socios_Nivel_Promotion_Service::run( false, $fingerprint )`).

### Added

- **Auditoría dos eventos iniciados polas familias**, independentemente de que estea activada ou non a
  aprobación de altas pola directiva. Rexístranse en `anpa_audit_log` con actor tipo `socio` (o correo da
  persoa que actúa) e sen ningún dato persoal adicional: `alta_activa` / `alta_pendente` /
  `alta_segundo_proxenitor`, `reactivacion_solicitada`, `baixa_solicitada` / `baixa_cancelada`,
  `iban_actualizado` (só o feito, nunca os datos bancarios), `fillo_engadido` / `fillo_actualizado` /
  `fillo_eliminado`, `matricula_creada_<estado>`, `matricula_baixa_solicitada` / `matricula_baixa` /
  `matricula_baixa_cancelada` e `oferta_aceptada`. Test de contrato `Test_ANPA_Socios_Member_Audit_Events`.

### Fixed

- Plantilla «Oferta de praza»: corrixido «Offerta» → «Oferta» no asunto por defecto (as instalacións que xa
  sementaran as plantillas deben pulsar «Restaurar» ou executar `restore_all()`).
- Tradución `es_ES` de 31 cadeas das plantillas de correo (só o texto por defecto en galego existía).
- Suite PHPUnit: `tests/bootstrap.php` rexistra as clases da cola de correo (fase 36) e un `$wpdb` mínimo;
  5 tests orfos engadidos a `phpunit.xml`; 4 tests dependentes do entorno (menú, capacidades, asunto do
  código de verificación) actualizados. Resultado: 0 erros, 0 fallos.

## [1.49.5] - 2026-09-11

### Fixed

- **Plantillas de email en galego.** Os textos por defecto das 10 plantillas transaccionais (código de
  verificación, benvida, aprobación, rexeitamento, baixas, oferta de praza, envío desde a directiva…)
  estaban en inglés en todas as releases publicadas: a tradución ao galego fixérase o 2026-09-05 no commit
  `6ccb39e` da rama `feature/fase36-plantillas-email` pero nunca chegou a `main`. Recupérase só ese cambio
  (46 cadeas) co seu test (`Test_ANPA_Socios_Email_Templates_Galego`, 10 tests). As instalacións que xa
  sementaran as plantillas en inglés deben pulsar «Restaurar» en cada plantilla (ou executar
  `ANPA_Socios_Email_Template_Store::restore_all()`) para recoller os textos galegos.

## [1.49.4] - 2026-09-10

### Fixed

- **Axustes → Mantemento → «Actualizar niveis dos fillos»**: os fillos que pola súa data de nacemento
  xa superarían o último nivel configurado **mantéñense nese nivel (6º)** en vez de quedar sen curso.
  Antes o botón quitáballes o curso («finalizados»); agora só a familia ou a directiva os dá de baixa.
- Novo botón **«Simular (non garda cambios)»**: executa exactamente a mesma validación e cálculo e amosa
  cantos fillos cambiarían de nivel, a distribución resultante por curso e a lista de cambios
  (fillo, idade, nivel actual → novo, aula), sen escribir nada.
- O aviso de resultado indica agora cantos fillos quedan no último nivel por idade e lista os correos
  das súas familias para comprobar se seguen no centro.
- A descrición do botón explica de onde sae a idade: o nivel cuxa «Idade alumnado» (Estrutura escolar)
  coincide coa idade que o alumno cumpre no ano final do curso activo.

## [1.49.3] - 2026-09-10

### Changed

- Área de socios, área unificada e formulario de alta: os campos de **correo electrónico** e de **código de 6 díxitos** amosan agora un exemplo en gris claro (`nome@exemplo.com`, `123456`) que desaparece ao escribir, para que as familias identifiquen mellor que teñen que introducir. Texto traducible (es_ES incluído).
- O campo do código no formulario de alta pasa a `inputmode="numeric"` e `autocomplete="one-time-code"` (teclado numérico e autocompletado do SMS/correo no móbil), como xa facían a área e a área unificada.
- `details.json` volve apuntar á release real (a metadata publicada en `main` quedara en 1.49.0 e a da etiqueta 1.49.2 en 1.48.0, polo que o actualizador nunca ofreceu 1.49.1/1.49.2).

## [1.49.2] - 2026-09-01

### Fixed

- Fix fatal error in Admin UX for Email Templates (`/wp-admin/admin.php?page=anpa-socios-templates`): replace undefined `admin_post_url()` with valid WordPress API `admin_url('admin-post.php?action=...')`.
  - Save action now correctly uses `admin-post.php?action=anpa_save_template`.
  - Restore action now correctly uses `admin-post.php?action=anpa_restore_template_<id>`.
- Add regression tests (`Test_ANPA_Socios_Admin_URL_Correctness`) to prevent re-introduction of `admin_post_url()`.

## [1.49.1] - 2026-08-30

### Changed

- Release preparation for FASE36 (Plantillas de Email).

## [1.49.0] - 2026-08-25

### Added

- **Email queue (Fase 35):** Persistent campaign/recipient/attempt queue with atomic row leases, bounded WP-Cron batch processing, exponential backoff retries, idempotent enqueue, orphan recovery, retention purging, and a read-only communications admin screen.
- **F35-SEC-001:** Email addresses are now redacted from persisted transport errors before storage.
- **Integration CI:** GitHub Actions workflow for real-database integration tests against MySQL 8.0 and MariaDB 10.6 (ephemeral services, never touches production).

### Fixed

- **Clean-install migration:** Historical migration 1.6.0 now skips cleanly when base columns already exist, preventing "Duplicate column name" errors on fresh installs.
- **Composer PHP 8.3:** `doctrine/instantiator` pinned to `^2.0` (PHP 8.1+) for PHP 8.3.33 compatibility.
- **WpCli-Remote portability:** Path resolution fix for non-Windows runners.

### Security

- Full security audit (Fase 33): 0 P0, 0 P1, 1 P2 (server hardening), 3 P3 (server hardening). `SECURITY.md` published.
- 8 controls verified: libsodium SEPA encryption, session HMAC+UA binding, prepared SQL, escaped output, CSRF nonces, updater HTTPS+SHA-256, zero secrets in releases, PII encrypted at rest.

## [1.48.0] - 2026-08-20

### Added

- Member area session management with HMAC-SHA256, User-Agent binding, and atomic usage counters.
- Company passwordless access via one-time codes.
- Backup/restore system with `.anpabak` encrypted format.

### Security

- One-time codes hashed with `wp_hash_password` before storage.
- Rate limiting on all public endpoints (3 requests/hour per email+IP).

## [1.47.0] - 2026-07-15

### Added

- Initial public release for WordPress.org preparation.
- SEPA banking data encryption via `sodium_crypto_secretbox`.
- Self-hosted updater from GitHub releases with SHA-256 integrity verification.

[1.49.0]: https://github.com/anpaventin/wp-anpa-socios/releases/tag/v1.49.0
[1.48.0]: https://github.com/anpaventin/wp-anpa-socios/releases/tag/v1.48.0
[1.47.0]: https://github.com/anpaventin/wp-anpa-socios/releases/tag/v1.47.0

## [1.49.1] - 2026-09-01

### Added

- **FASE36 — Sistema de Plantillas de Email:** sistema completo de plantillas
  transaccionales con 10 templates canónicos (verification_code, baixa_socio,
  reactivacion, baixa_extraescolar, oferta_extraescolar, pendente_aprobacion,
  aprobacion, benvida_alta, rexeitamento, send_from_master).
- **Renderizado de plantillas:** `ANPA_Socios_Email_Template_Renderer` con
  sustitución de variables, HTML/texto plano, subject, escaping/sanitización
  y fallback legacy.
- **Proveedor de plantillas:** `ANPA_Socios_Email_Template_Render_Provider`
  implementando `ANPA_Socios_Email_Render_Provider_Interface` (FASE35),
  registrado mediante filter `anpa_socios_email_render_provider`.
- **Integración transaccional:** los 10 métodos `enviar_*` de
  `ANPA_Socios_Email` integrados con `render_with_template()`.
- **Admin UX:** página "Plantillas de Email" bajo "Axustes" con lista,
  edición, preview, restore, gestión de capability y nonce.
- **Migración/Seed:** `ANPA_Socios_Email_Template_Migration` con activation
  hook y admin_init upgrade, idempotente, sin nuevas tablas.
- **Compatibilidad hacia atrás:** tests de retrocompatibilidad para los
  10 métodos transaccionales con fallback legacy.
- **Fix crítico:** `require_once` faltantes para
  `class-anpa-socios-email-template-store.php` y
  `class-anpa-socios-email-template-renderer.php` en `anpa-socios.php`.

### Fixed

- Corrección crítica: las clases del sistema de plantillas no se cargaban
  en producción por require_once faltantes.

### Notas técnicas

- Sin cambios de esquema de base de datos (DB 1.39.0).
- Sin nuevas dependencias, cola, scheduler, ni tablas.
- Suite PHPUnit: FASE36 tests pasan; errores/failures legacy preexistentes.
