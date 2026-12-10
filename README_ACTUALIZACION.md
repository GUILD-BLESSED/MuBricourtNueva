# MuBricourt — migración a PHP 8.5 y SQL Server 2019

## Requisitos

- PHP 8.5.
- Extensiones `pdo_sqlsrv`, `mbstring` y `dom`.
- Microsoft ODBC Driver para SQL Server compatible con PHP.
- SQL Server 2019 y la base de datos del servidor MU.

## Configuración

1. En `config.php`, revisa `$muSchema` y cambia los nombres de tablas y columnas para que coincidan con tu base de datos. Los valores incluidos son los encontrados en la página antigua; puedes editarlos sin modificar las consultas.
2. En la configuración del servidor web define estas variables de entorno; no guardes contraseñas en Git:
   - `MU_DB_HOST`, `MU_DB_PORT`, `MU_DB_NAME`, `MU_DB_USER`, `MU_DB_PASS`.
   - `MU_DB_TRUST_CERT=1` solo si tu SQL Server usa un certificado autofirmado.
   - `MU_GAME_HOST`, `MU_GAME_PORT`.
   - `MU_ADMIN_USER` y `MU_ADMIN_PASSWORD_HASH` para el gestor de noticias. Genera el hash con `password_hash('tu-clave', PASSWORD_DEFAULT)`.
3. En `$muCoinsConfig`, configura los nombres/columnas de las monedas que usa el servidor. Las tablas de créditos encontradas en la página antigua ya tienen valores iniciales.
4. Concede al usuario SQL solo los permisos necesarios para las funciones que habilites.

La compatibilidad de las cuentas existentes conserva el campo y formato de contraseña que usa el servidor de juego (`memb__pwd`). No cambies ese formato a `password_hash()` sin coordinarlo con el GameServer.

## Funciones migradas a esta base

- Inicio con estadísticas del servidor y estado del GameServer.
- Registro e inicio de sesión de cuentas.
- Rankings de personajes y guilds.
- Panel de cuenta con créditos, resets, master resets, asignación de puntos y habilidades.
- Gestión de personajes e inventario/baúl; cambio de clase y VIP según las condiciones configuradas.
- Catálogo y administración de objetos, chat autenticado, rifas y tickets.
- Gestores de noticias y administración protegidos con sesión, token CSRF y validación de entradas.

## Pendiente antes de reemplazar completamente la web antigua

La compra y entrega de objetos en el baúl, la aplicación de Seed/Spear a sockets, las misiones y algunos paneles administrativos antiguos aún no están migrados. Los flujos de donaciones/pagos de la página antigua no tenían una implementación completa que se pudiera portar. No reemplaces la página anterior en producción hasta configurar el esquema y validar estas operaciones en un entorno de staging.

La migración no se ha conectado a la base de datos SQL Server del servidor; las consultas y operaciones deben validarse en tu entorno de staging antes de publicarlas.
