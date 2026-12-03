---
title: "Tokens de API"
topic: account.api-tokens
version: 2
keywords:
    - clave API
    - token de acceso
    - token personal
    - API REST
    - crear token
    - revocar token
    - acceso programático
    - bearer token
audience: []
related:
    - account.profile
    - account.two-factor
---

Con los tokens de API, programas externos pueden acceder a la interfaz
de WorkDiary en su nombre sin usar su contraseña. Al crear un token le
asigna un nombre que le ayude a asociarlo a un propósito o
dispositivo. El valor del token se muestra una sola vez tras su
creación: cópielo de inmediato y guárdelo en un lugar seguro, porque
no podrá consultarse de nuevo. Un token es una llave de acceso completa
a su cuenta; no lo comparta nunca y revóquelo de inmediato si sospecha
un uso indebido o ya no lo necesita.

**Consultar periodos:** si filtra por un periodo a través de la interfaz, los días
cuentan en hora universal (UTC), no en la zona horaria de su organización. Esto
afecta a encargos, guardias, intervenciones de emergencia, pedidos y protocolos. Un
encargo a las 00:30 en Berlín pertenece allí al día anterior. Consulte por eso un
día más y compruebe la hora. Las fechas simples, como la fecha de factura, no tienen
zona horaria.
