---
title: "Reclamaciones y garantía"
topic: claims.overview
version: 6
keywords:
    - queja de cliente
    - reclamación de cliente
    - garantía legal
    - cortesía comercial
    - devolución
    - RMA
    - gestión de devoluciones
    - defecto de producto
    - denuncia de defectos
    - reclamación al proveedor
    - posventa
audience: []
modules:
    - module.claims
related:
    - documents.manage
---

El módulo gestiona reclamaciones, casos de garantía, decisiones de
cortesía comercial y devoluciones como expedientes trazables — desde la
entrada, pasando por la evaluación y la decisión, hasta las
consecuencias en almacén, servicio y facturación.

**Expediente:** Cada reclamación recibe su propio número (REK-…),
plazos, responsables y vínculos con encargo, proyecto, activo, artículo,
número de serie, factura y proveedor. Los módulos especializados siguen
siendo rectores — el expediente vincula, no sobrescribe nada.

**Vincular los objetos afectados:** En el diálogo «Nueva reclamación» y
mediante «Editar» en el expediente se eligen la factura, la orden, el
proyecto, el ticket de servicio, el activo, el acta y el proveedor, y con
el módulo de almacén también el artículo y el pedido. Con un cliente
seleccionado, las listas muestran solo sus objetos. Un número de serie
conocido en el almacén se vincula automáticamente al expediente. En la
factura, la orden, el activo y el ticket de servicio, «Abrir reclamación»
abre el diálogo con el objeto y el cliente ya rellenados.

**Evaluación y decisión:** Tipo de derecho (garantía comercial, garantía
legal o contractual, cortesía comercial, daño de transporte, uso
indebido, error del proveedor) con justificación obligatoria. La base
fáctica (verificación de números de serie, plazos, fecha de denuncia de
defectos según § 377 HGB en el caso B2B) se congela como snapshot. Las
decisiones requieren una evaluación activa y son auditables;
deliberadamente no existe una decisión automática sobre el derecho.

**Devoluciones (RMA):** Las devoluciones reciben un número RMA, la
entrada de mercancía queda en cuarentena (stock bloqueado/de
inspección) y la inspección documenta el dictamen y el cotejo de números
de serie. La decisión de destino (reincorporación al stock, reparación,
devolución al proveedor, desguace, eliminación) se contabiliza de forma
idempotente a través del diario de almacén.

**Referencia de almacén de la devolución:** El aviso y la entrada de
mercancía recogen la variante de artículo, la cantidad, el almacén, el
número de serie y el lote, rellenados a partir del artículo y del número
de serie del expediente. Con variante, almacén y cantidad, la entrada de
mercancía contabiliza las existencias en cuarentena; la decisión de uso
las traspasa o las da de baja. Sin variante o sin módulo de almacén, la
devolución solo se documenta y el mensaje indica «registrada sin asiento
de existencias». Las devoluciones del portal de clientes traen la variante
y el número de serie; el almacén se completa en la entrada de mercancía.

**Reparación y decisión siguiente:** «Reparación» no cierra la devolución. Su estado es entonces «En reparación» y la mercancía sigue en cuarentena. Después toma exactamente una decisión más: reingreso al almacén, de vuelta al cliente, devolución al proveedor, desguace o eliminación. «De vuelta al cliente» da de baja la mercancía en la cuarentena, el stock y el libro de valoración y pone el número de serie de nuevo en «Enviado»; también es posible sin reparación, por ejemplo en una reclamación rechazada. Un número de serie bloqueado solo vuelve al cliente después de desbloquearlo. Las devoluciones que «Reparación» cerró antes y cuya mercancía sigue en cuarentena las reabre su administrador con el comando `claims:returns:reopen-repairs` (véalo primero con `--dry-run`).

**Número de serie en la entrada de mercancía:** si la devolución lleva un número de serie, la entrada de mercancía comprueba su estado. Un número de serie con estado «Desechado» no entra como devolución, y tampoco uno para el que ya se ha registrado la entrada de otra devolución sobre la que aún no se ha decidido; el mensaje indica su número RMA. Un número de serie bloqueado (por ejemplo, por una retirada) sigue bloqueado tras la entrada y la reposición, hasta que usted lo desbloquee en la gestión de números de serie.

**Devoluciones en cuarentena: existencias y valor:** una devolución en «control de calidad» o «bloqueado» se registra físicamente en la entrada de mercancía y, a la vez, queda retenida en el estado de cuarentena. Las existencias físicas aumentan en la cantidad devuelta; la cantidad disponible del resto de existencias no cambia. La devolución se valora ya en la entrada: al coste unitario de la entrega original si la devolución la conoce (desde el portal del cliente por la entrega elegida allí, también sin número de serie; si no, por su número de serie); en otro caso, a la media del almacén (sin valoración, al precio de compra). La reincorporación al stock solo libera la cantidad; el desguace y la devolución al proveedor la dan de baja de las existencias y del libro de valoración; una reparación la mantiene retenida. El estado «dañado» sigue, como hasta ahora, junto a las existencias físicas y solo entra en ellas, valorado, con la reincorporación. Para las devoluciones recibidas antes de esta regla que siguen en cuarentena, su administrador registra las existencias físicas con el comando `inventory:returns:align-quarantine` (consulte antes `--dry-run`). La cantidad retenida cuenta en las existencias físicas de su lote (lista de lotes, inventario), pero hasta la decisión no se propone en la lista de picking ni se asigna a una salida, tampoco cuando el lote se elige expresamente.

**Medidas y orden de seguimiento:** El retrabajo, la reparación, la
sustitución o la intervención se crean en «Medidas» con plazo y persona
responsable. Cada medida puede indicar su orden de seguimiento: una orden del
cliente del expediente que usted puede abrir. La intervención pasa por la
planificación y las rutas a través de esa orden; el expediente la enlaza, y
puede cambiarla o quitarla junto con el estado de la medida.

**Consecuencias comerciales:** La reducción de precio, el abono, la
anulación, la corrección, la factura sustitutiva o el reembolso se
proponen, se aprueban según el principio de los cuatro ojos y solo
entonces se ejecutan. Los documentos se generan en el módulo de
facturación (abono/anulación como borrador) con un indicador de motivo
estructurado — no existe un tipo de documento propio.

**Factura de la consecuencia:** En el diálogo «Proponer consecuencia» se
elige la factura, rellenada con la del expediente. Si usted emite las
facturas, toda consecuencia con documento necesita esta factura: la
anulación requiere una factura emitida e impagada; el abono, una pagada.
Si un sistema externo gestiona las facturas, el documento rectificativo se
crea allí y usted anota después su número.

**Regreso contra el proveedor:** Derecho propio frente al proveedor
inicial, con referencia al pedido y a la factura de entrada, plazo de
respuesta y retorno de costes.

El diálogo «Crear regreso» recoge el proveedor, el pedido, la factura
recibida, el artículo, el número de serie, las condiciones de garantía, el
importe reclamado y un plazo de respuesta propio en días. Sin indicación
se aplica el plazo estándar; corre desde el estado «presentado».

**Análisis:** El informe de calidad muestra la tasa, las causas, los
artículos afectados, los proveedores, los costes, la duración de
tramitación y los defectos recurrentes; los estados del informe pueden
congelarse como constancia.

**Portal de clientes:** Los clientes ven el estado de sus propios casos
y pueden remitir documentación adicional — las evaluaciones internas y
los importes permanecen invisibles.

**Lote en el expediente:** para artículos gestionados por lotes, elija el lote afectado en el diálogo de reclamación. Sin artículo elegido, el expediente toma el artículo del lote; la detección de patrones «mismo lote» evalúa el campo.

## Rechazar una propuesta

Quien aprueba las consecuencias comerciales también puede **rechazar** una propuesta. Termina sin documento y no se puede aprobar ni ejecutar; sigue siendo posible una nueva propuesta.
