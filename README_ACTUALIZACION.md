# Paquete Actualizado MuBricourt (PHP 8.x + PDO + Noticias Estilo MuCore)

Este paquete contiene los archivos ya preparados para descargar, transferir a tu PC y reemplazar los archivos antiguos sin tener que copiar y pegar desde el teléfono:

- `config.php`: Configuración central con conexión **PDO** (`sqlsrv` / `mysql`) y espacios listos para que agregues el nombre de tabla de **WCoins**, **WPoints** y **Goblin Points** (`$muCoinsConfig`, `$tablaWCoins`, `$tablaWPoints`, `$tablaGoblinPoints`).
- `engine/coins.php`: Funciones con consultas preparadas PDO para consultar saldos de `wcoins`, `wpoints` y `goblin_points` de forma segura una vez que indiques los nombres de tabla.
- `news/mucore_news.php`: Lógica del gestor de noticias estilo **MuCore** (categorías como *Anuncio*, *Evento*, *Actualización*, *Mantenimiento*, etiquetas, noticias fijadas y almacenamiento JSON automático).
- `news.php`: Vista pública de noticias con filtro por categoría, etiquetas y buscador.
- `newsmaker.php`: Panel de creación y administración de noticias estilo **MuCore** con barra rápida de formato.

## Pasos rápidos al pasar a tu PC
1. Extrae el ZIP en tu carpeta de trabajo / servidor web.
2. Abre `config.php` y completa:
   - Datos de conexión (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).
   - Los nombres de tabla en `$muCoinsConfig` (o en `$tablaWCoins`, `$tablaWPoints`, `$tablaGoblinPoints`).
3. Reemplaza los archivos antiguos en tu proyecto y prueba `news.php` y `newsmaker.php` en PHP 8.x.
