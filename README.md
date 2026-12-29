<p align="center">
  <img src="assets/logo.jpeg" alt="Vital Web" width="180">
</p>

# Vital Web

Bitácora diaria de mantenimiento para WordPress: revisa el estado del sitio, apunta lo que necesita atención y genera copias de seguridad completas. Versión 1.0.0.

## Qué hace

- **Nueve comprobaciones diarias**, ejecutadas automáticamente con WP-Cron y bajo demanda con el botón *Revisar ahora*:
  - Núcleo de WordPress (actualizaciones mayores o pendientes más de 30 días).
  - Actualizaciones pendientes de plugins y temas.
  - Plugins activos potencialmente abandonados (más de dos años sin publicación o «Tested up to» dos o más versiones mayores de WordPress atrás).
  - Líneas nuevas en el registro de errores de PHP desde la última revisión (aviso con líneas nuevas, problema con error *Fatal* o más de 20 líneas).
  - Caducidad del certificado SSL (conexión TLS al dominio del sitio en el puerto 443).
  - Fecha de la última copia detectable (copias de Vital Web y plugins/carpetas de copias conocidos).
  - Versión de PHP del servidor (mínimo recomendado 8.1, actualizado a partir de 8.3).
  - Espacio en disco del volumen de WordPress (aviso por debajo del 20 % libre, problema por debajo del 10 %).
  - Número de cuentas con rol de administrador (aviso si hay más de dos).
- **Bitácora propia**: cada comprobación guarda fecha, clave, estado, descripción de qué pasa y acción recomendada en la tabla `wp_vital_web_bitacora` (con el prefijo del sitio). La pantalla separa las comprobaciones de la actividad operativa (copias y restauraciones).
- **Pantalla de administración** propia en WordPress, con estado general, tarjetas por área, detalle de las últimas 3 pasadas (o hasta 20) y tabla de actividad reciente.
- **Copias de seguridad completas** en un ZIP y **restauración** para entornos de prueba.
- **Modo externo**: si otro plugin gestiona las copias, Vital Web deja de programar y crear las suyas y solo comprueba que el plugin indicado esté activo.

## Requisitos

- WordPress 6.0 o superior y PHP 8.1 o superior.
- Extensión PHP `ZipArchive` activa para crear y restaurar copias.
- Permisos de administrador (`manage_options`) para usar la pantalla y sus acciones.
- Algunas comprobaciones requieren conexiones salientes (directorio de plugins de WordPress.org y puerto 443 para el certificado SSL) y un registro de errores de PHP legible.

## Instalación

1. Descarga o clona este repositorio en `wp-content/plugins/vital-web/`, o instala el plugin desde la pantalla *Plugins* de WordPress.
2. Activa **Vital Web** desde el menú *Plugins*. Al activarse se crea la tabla de bitácora y se programa la comprobación diaria con WP-Cron.
3. Abre **Vital Web** en el menú de administración para ver el estado, ejecutar comprobaciones y configurar las copias.

## Uso

1. Ve a **Vital Web** en el menú de administración de WordPress.
2. Pulsa **Revisar ahora** para ejecutar las comprobaciones al momento y registrar el resultado en la bitácora.
3. En el apartado *Backups*, pulsa **Crear copia ahora** para generar una copia manual, o configura la frecuencia automática (desactivado, diaria, semanal, mensual o anual) y la retención (de 1 a 20 copias; por defecto, 5) y guarda los ajustes.
4. Si usas otro plugin para las copias, marca *I use another plugin for backups* e indica su nombre: Vital Web dejará de crear copias propias y comprobará que ese plugin esté activo.

### Qué incluyen las copias y dónde se guardan

Cada copia es un ZIP con nombre aleatorio (`vw-backup-...zip`) que contiene:

- `database/`: un volcado SQL completo de la base de datos (estructura y datos de las tablas que usan el prefijo `$wpdb->prefix` del sitio).
- `wp-content/`: una copia de `wp-content`, excluyendo `.git`, `.gitignore`, `.gitattributes`, `wp-content/cache` y la propia carpeta de copias del plugin.

Se guarda en `vital-web-backups/` fuera de la raíz pública (junto a la instalación de WordPress). Si esa carpeta no se puede crear, la copia falla con un error claro y no se realiza. La descarga y el borrado solo se permiten desde el panel de administración, y las copias más antiguas se eliminan según la retención configurada.

### Restauración

La restauración está pensada para **entornos de prueba**. Antes de modificar nada crea una copia de rescate y valida que el ZIP contenga el volcado SQL y `wp-content`. Después importa solo las sentencias SQL de tablas que usan el prefijo actual del sitio (`$wpdb->prefix`): nunca borra ni modifica tablas con otro prefijo, aunque aparezcan en una copia antigua. Luego copia los archivos de `wp-content` del ZIP sobre el `wp-content` actual.

**La restauración sobrescribe las tablas del sitio actual y los archivos actuales.** Pruébala primero en un entorno de pruebas o una copia del sitio y mantén siempre una copia externa.

## Licencia

GPL v2 o posterior. Ver [GPL-2.0](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html).

## Autor

Jose Antonio Becerra Morilla (GitHub: [JoseProgrammer25](https://github.com/JoseProgrammer25)).

## Changelog

### 1.0.0

- Primera versión publicada en el directorio de WordPress.org.
- Nueve comprobaciones diarias de mantenimiento con estado, descripción y acción recomendada, registradas en una tabla propia.
- Pantalla de administración con estado general, tarjetas por área, historial de comprobaciones y actividad reciente.
- Copias completas (base de datos + `wp-content`) en ZIP, con retención configurable, creación manual y programada, descarga, borrado y restauración para entornos de prueba.
- Opción para delegar las copias a un plugin externo.
