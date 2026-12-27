<p align="center">
  <img src="assets/logo.jpeg" alt="Vital Web" width="180">
</p>

# Vital Web

Bitácora diaria de mantenimiento para WordPress: revisa el estado del sitio, apunta lo que necesita atención y genera copias de seguridad. Pensado para developers y agencias que gestionan mantenimiento.

## Estado del proyecto

**En desarrollo activo (versión 0.8.0).**

**Ya funciona**
- Nueve comprobaciones diarias: núcleo de WordPress, actualizaciones de plugins y temas, plugins abandonados, errores de PHP, certificado SSL, última copia, versión de PHP, espacio en disco y usuarios administradores.
- Bitácora con tabla propia en la base de datos (`wp_vital_web_bitacora`) que registra cada pasada y los eventos operativos.
- Ejecución diaria automática mediante WP-Cron y ejecución manual desde la pantalla de administración.
- Pantalla de administración propia en el escritorio de WordPress, con resumen por área y detalle de las últimas pasadas.
- Copias de seguridad manuales de la base de datos y de `wp-content` en un archivo ZIP, con retención configurable.
- Opción para indicar que las copias las gestiona un plugin externo (Vital Web deja de programar y crear las suyas).

**En pruebas / en camino**
- Copias automáticas por programación (diaria, semanal, mensual o anual).
- Restauración de copias desde el panel.
- `readme.txt` y publicación en el directorio de wordpress.org.

## Características

- **Comprobaciones:** núcleo de WordPress, actualizaciones de plugins y temas, plugins potencialmente abandonados, errores recientes de PHP (`debug.log`), estado del certificado SSL/HTTPS, antigüedad de la última copia, versión de PHP del servidor, espacio en disco y cuentas administradoras.
- **Bitácora:** cada revisión se guarda con fecha, estado y mensaje. La pantalla muestra las últimas pasadas reales y separa la actividad operativa (copias/restauraciones) de las comprobaciones.
- **Copias de seguridad:** genera un ZIP con un volcado SQL de la base de datos y una copia de `wp-content`. El archivo se guarda, cuando es posible, fuera de la raíz web (`vital-web-backups/` junto a la instalación); si no, en `wp-content/uploads/vital-web-backups/` con protección (`.htaccess`, `index.php`, `web.config`). Los nombres de archivo son aleatorios, la descarga se hace solo desde el panel y la retención es configurable (de 1 a 20 copias; por defecto, 5).
- **Pantalla de administración:** vista de estado general, tarjetas por área, botón de revisión manual, historial de comprobaciones y apartado de copias.

## Requisitos

- WordPress actual.
- PHP 8.x.
- Extensión PHP `ZipArchive` (ZIP) activa para crear copias.
- Permisos de administrador (`manage_options`) para usar la pantalla y las acciones.

## Instalación

1. Descarga o clona este repositorio en `wp-content/plugins/vital-web/`.
2. Activa **Vital Web** desde el menú *Plugins* de WordPress.
3. Tras actualizar el plugin, desactiva y vuelve a activar para asegurar que las tareas programadas (cron) queden registradas correctamente.

## Uso

1. Ve a **Vital Web** en el menú de administración de WordPress.
2. Pulsa **Revisar ahora** para ejecutar las comprobaciones al momento y registrar el resultado en la bitácora.
3. En el apartado de copias, pulsa **Crear copia ahora** para generar una copia manual (base de datos + `wp-content`).
4. Para copias automáticas, elige la frecuencia (desactivado, diaria, semanal, mensual o anual) y la retención, y guarda los ajustes. Si marcas que un plugin externo se encarga de las copias, Vital Web desactiva sus copias automáticas propias.

## Aviso

Plugin probado en laboratorio local. Úsalo primero en entornos de prueba y **no lo despliegues todavía en producción**. La restauración sobrescribe la base de datos y `wp-content`: pruébala solo en una copia/laboratorio y mantén siempre una copia externa.

## Hoja de ruta

- Pulir y validar la restauración de copias.
- Añadir `readme.txt` compatible con wordpress.org.
- Publicación gratuita en el directorio de wordpress.org.
- A futuro: planes Pro / Agencia / Ultimate.

## Licencia

GPL v2 o posterior. Ver [GPL-2.0](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html).

## Autor

Jose Antonio Becerra Morilla (GitHub: [JoseProgrammer25](https://github.com/JoseProgrammer25)).

## Contribuir

Las incidencias (*issues*) y los *pull requests* son bienvenidos.
