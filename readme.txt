=== RutinaWP ===
Contributors: joseprogrammer25
Tags: maintenance, backup, monitoring, log
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Daily maintenance log for WordPress: checks your site, records what needs attention, and creates backups.

== Description ==

RutinaWP is a daily maintenance and monitoring plugin for WordPress. It runs nine automatic checks, stores every run in a dedicated log table, and can create full backups of the database and `wp-content`.

= What it checks =
* WordPress core updates: flags major updates and updates pending for more than 30 days.
* Pending plugin and theme updates.
* Potentially abandoned active plugins (opt-in only): no publication for over two years or "Tested up to" two or more major WordPress versions behind. Disabled by default; when enabled, only the folder slugs of active plugins are sent to wordpress.org.
* New lines in the PHP error log since the last run: warns on new lines, reports a problem on a Fatal error or more than 20 new lines.
* SSL certificate expiration: opens a TLS connection to the site domain on port 443 and reads the certificate validity.
* Date of the last detectable backup: RutinaWP backups and known backup plugins and server folders.
* Server PHP version: recommends 8.1 as the minimum and 8.3 or higher as up to date.
* Disk space on the WordPress installation volume: warns below 20% free and reports a problem below 10%.
* Number of administrator accounts: warns when there are more than two.

Each check stores a status (OK, Warning, Problem, or Not checkable), a description of what is happening, and a suggested action in the `wp_rutinawp_bitacora` table (using your site's table prefix). The admin screen shows an overall status, cards for each area, the last 3 runs in detail (or up to 20), and a separate table of recent backup and restore events.

= Backups =
* Creates a ZIP containing a full SQL dump of the database in `database/` (table structures and data for tables that use the site's `$wpdb->prefix`) and a copy of `wp-content`, excluding `.git` files, `wp-content/cache`, and the plugin's own backup folder.
* Stored in `wp-content/rutinawp-backups/`, protected against direct web access (`.htaccess` deny, empty `index.php`, and `web.config` for IIS). If that folder cannot be created or protected, the backup fails with a clear error and a warning is shown on the plugin screen.
* Random file names; download and deletion are available only from the admin screen and require the `manage_options` capability.
* Configurable retention (1 to 20 backups, default 5); older backups are removed automatically.
* Manual creation and optional automatic backups (disabled, daily, weekly, monthly, or yearly via WP-Cron). You can also delegate backups to an external plugin: RutinaWP then stops creating its own backups and checks that the indicated plugin is active.
* Restore is intended for test environments. It validates the ZIP, creates a rescue backup before changing anything, replays only SQL statements for the exact tables of the current site built from `$wpdb->prefix` and the table names in the dump (tables from other sites in a multisite network are never dropped or modified, even if present in an old backup), and copies the `wp-content` files from the ZIP over the existing ones. **Restore overwrites the current site's database tables and files**: test it on a staging copy first and keep an external backup.

= Requirements =
* WordPress 6.0 or higher and PHP 8.1 or higher.
* PHP `ZipArchive` extension to create and restore backups.
* Administrator capability (`manage_options`) to use the admin screen and its actions.
* Some checks need outbound network access (port 443 for the SSL certificate, and the WordPress plugin directory for abandoned plugins only if you enable that opt-in setting) and a readable PHP error log.

== Installation ==

1. Install RutinaWP from the "Plugins" screen in WordPress, or upload the `rutinawp` folder to `/wp-content/plugins/`.
2. Activate the plugin through the "Plugins" menu. Activation creates the log table and does not contact external servers.
3. Open "RutinaWP" in the admin menu to review the status screen, run "Check now", and configure backups.
4. In the Backups section, choose a frequency and retention for automatic backups, or enable external backup mode if another plugin handles backups. The daily WP-Cron check is scheduled automatically on activation and runs every day while the plugin is active; the opt-in setting only controls whether active plugin slugs are sent to wordpress.org during that check.

== Frequently Asked Questions ==

= When do checks run? =

Once a day via WP-Cron (always scheduled while the plugin is active, independently of the abandoned-plugins opt-in setting), and on demand when you click "Check now" on the RutinaWP screen.

= Where are the results stored? =

In a dedicated database table, `wp_rutinawp_bitacora` (with your site's table prefix), with the date, check key, status, message, and type (check or operational event).

= What is included in a backup and where is it saved? =

Each ZIP contains a full SQL dump of the site's database tables (current `$wpdb->prefix`) in `database/` and a copy of `wp-content`. It is saved in `wp-content/rutinawp-backups/`, protected against direct web access. If that folder cannot be created or protected, the backup fails with a clear error.

= What does restore do? =

Restore is intended for test environments. It first creates a rescue backup, then replays only SQL statements for the exact tables of the current site (tables from other sites in a multisite network are never dropped or modified) and copies the `wp-content` files from the ZIP over the existing files. It overwrites the current site's database tables and files.

= What data is sent to wordpress.org? =

Nothing by default. Only if you enable "Send active plugin slugs to wordpress.org" on the plugin screen, one request per active plugin with its folder slug is sent to wordpress.org to check for abandoned plugins (WordPress core also adds standard locale and WordPress version parameters and includes the site URL in the `User-Agent` header, as detailed in External Services; no passwords, keys, or content are sent). The daily WP-Cron check is always scheduled while the plugin is active and simply skips querying wordpress.org when this option is disabled.

= Can I use my existing backup plugin? =

Yes. Enable "I use another plugin for backups" and enter its name in the Backups section. RutinaWP stops scheduling and creating its own backups and only checks that the plugin you indicated is active.

= What is removed when RutinaWP is uninstalled? =

Uninstalling the plugin deletes the `wp_rutinawp_bitacora` log table (with your table prefix), its stored options in `wp_options`, its scheduled WP-Cron hooks, and the `wp-content/rutinawp-backups/` folder including the backups and temporary SQL files stored inside it. Nothing outside that folder is removed.

== External Services ==

This plugin connects to one external service, the WordPress.org Plugin Directory API, and only when you explicitly opt in. It does not use any other third-party external service.

= WordPress.org Plugin Directory API =

* Service provider: WordPress.org (Automattic Inc.), service information at https://wordpress.org/plugins/
* Service URL: https://api.wordpress.org/plugins/info/1.2/ (queried via the WordPress core `plugins_api()` function with action `plugin_information`; see https://developer.wordpress.org/reference/functions/plugins_api/ )
* When it connects: only when you enable the opt-in setting "Send active plugin slugs to wordpress.org" on the RutinaWP screen (disabled by default). While enabled, it runs on "Check now" and on the daily WP-Cron check, at most once per day because results are cached for the day in the local `rutinawp_abandonados_cache` option. With the option disabled, RutinaWP makes no requests to this service.
* What RutinaWP sends: one `plugin_information` query per active plugin containing only that plugin's folder `slug` and requesting only the `last_updated` and `tested` fields, used to check its last publication date and its "Tested up to" WordPress version.
* Data added by WordPress core and standard HTTP: WordPress core `plugins_api()` automatically adds `request[locale]` (user locale) and `request[wp_version]` (major.minor WordPress version) to the query and sends the standard header `User-Agent: WordPress/VERSION; SITE_URL` (built with `home_url()`), just like WordPress's own plugin screens. As with any internet connection, wordpress.org servers also receive the public IP address your server connects from. RutinaWP itself does not send post content, user accounts, passwords, authentication keys, or salts.
* What is received back: public plugin directory metadata (last updated date and tested WordPress version) for each queried slug, stored only in the local option `rutinawp_abandonados_cache` and displayed on the plugin screen and in the checks log.
* Privacy policy: https://wordpress.org/about/privacy/

Additionally, the SSL certificate check opens a direct TLS connection on port 443 to your own site's domain (not to an external third-party service) to read the validity dates of the site's own certificate.

== Changelog ==

= 1.0.0 =
* First release on wordpress.org.
* Nine daily maintenance checks with status, description, and recommended action, recorded in a dedicated log table.
* Admin screen with overall status, cards per area, check history, and recent activity log.
* Full backups (database + wp-content) in ZIP format with configurable retention, manual and scheduled creation, download, deletion, and restore for test environments.
* Option to delegate backups to an external plugin.

== Upgrade Notice ==

= 1.0.0 =
First published version of RutinaWP. Activation creates the log table; review the Backups settings before enabling automatic backups, the optional wordpress.org abandoned-plugin check, or using restore.
