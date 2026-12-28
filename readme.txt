=== Vital Web ===
Contributors: joseprogrammer25
Tags: maintenance, backup, monitoring, log
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Daily maintenance log for WordPress: checks your site, records what needs attention, and creates backups.

== Description ==

Vital Web is a daily maintenance and monitoring plugin for WordPress. It runs nine automatic checks, stores every run in a dedicated log table, and can create full backups of the database and `wp-content`.

= What it checks =
* WordPress core updates: flags major updates and updates pending for more than 30 days.
* Pending plugin and theme updates.
* Potentially abandoned active plugins: no publication for over two years or "Tested up to" two or more major WordPress versions behind.
* New lines in the PHP error log since the last run: warns on new lines, reports a problem on a Fatal error or more than 20 new lines.
* SSL certificate expiration: opens a TLS connection to the site domain on port 443 and reads the certificate validity.
* Date of the last detectable backup: Vital Web backups and known backup plugins and server folders.
* Server PHP version: recommends 8.1 as the minimum and 8.3 or higher as up to date.
* Disk space on the WordPress installation volume: warns below 20% free and reports a problem below 10%.
* Number of administrator accounts: warns when there are more than two.

Each check stores a status (OK, Warning, Problem, or Not checkable), a description of what is happening, and a suggested action in the `wp_vital_web_bitacora` table (using your site's table prefix). The admin screen shows an overall status, cards for each area, the last 3 runs in detail (or up to 20), and a separate table of recent backup and restore events.

= Backups =
* Creates a ZIP containing a full SQL dump of the database in `database/` (table structures and data for tables that use the site's `$wpdb->prefix`) and a copy of `wp-content`, excluding `.git` files, `wp-content/cache`, and the plugin's own backup folder.
* Stored outside the public web root in `vital-web-backups/` next to the WordPress installation. If that folder cannot be created, the backup fails with a clear error and no copy is made.
* Random file names; download and deletion are available only from the admin screen and require the `manage_options` capability.
* Configurable retention (1 to 20 backups, default 5); older backups are removed automatically.
* Manual creation and optional automatic backups (disabled, daily, weekly, monthly, or yearly via WP-Cron). You can also delegate backups to an external plugin: Vital Web then stops creating its own backups and checks that the indicated plugin is active.
* Restore is intended for test environments. It validates the ZIP, creates a rescue backup before changing anything, replays only SQL statements for tables that use the current site's prefix (tables with other prefixes are never dropped or modified, even if present in an old backup), and copies the `wp-content` files from the ZIP over the existing ones. **Restore overwrites the current site's database tables and files**: test it on a staging copy first and keep an external backup.

= Requirements =
* WordPress 6.0 or higher and PHP 8.1 or higher.
* PHP `ZipArchive` extension to create and restore backups.
* Administrator capability (`manage_options`) to use the admin screen and its actions.
* Some checks need outbound network access (the WordPress plugin directory for abandoned plugins and port 443 for the SSL certificate) and a readable PHP error log.

== Installation ==

1. Install Vital Web from the "Plugins" screen in WordPress, or upload the `vital-web` folder to `/wp-content/plugins/`.
2. Activate the plugin through the "Plugins" menu. Activation creates the log table and schedules the daily check with WP-Cron.
3. Open "Vital Web" in the admin menu to review the status screen, run "Check now", and configure backups.
4. In the Backups section, choose a frequency and retention for automatic backups, or enable external backup mode if another plugin handles backups.

== Frequently Asked Questions ==

= When do checks run? =

Once a day via WP-Cron, and on demand when you click "Check now" on the Vital Web screen.

= Where are the results stored? =

In a dedicated database table, `wp_vital_web_bitacora` (with your site's table prefix), with the date, check key, status, message, and type (check or operational event).

= What is included in a backup and where is it saved? =

Each ZIP contains a full SQL dump of the site's database tables (current `$wpdb->prefix`) in `database/` and a copy of `wp-content`. It is saved in `vital-web-backups/` outside the public web root, next to the WordPress installation. If that folder cannot be created, the backup fails with a clear error.

= What does restore do? =

Restore is intended for test environments. It first creates a rescue backup, then replays only SQL statements for tables that use the current site's prefix (other prefixes are never dropped or modified) and copies the `wp-content` files from the ZIP over the existing files. It overwrites the current site's database tables and files.

= Can I use my existing backup plugin? =

Yes. Enable "I use another plugin for backups" and enter its name in the Backups section. Vital Web stops scheduling and creating its own backups and only checks that the plugin you indicated is active.

== Changelog ==

= 1.0.0 =
* First release on wordpress.org.
* Nine daily maintenance checks with status, description, and recommended action, recorded in a dedicated log table.
* Admin screen with overall status, cards per area, check history, and recent activity log.
* Full backups (database + wp-content) in ZIP format with configurable retention, manual and scheduled creation, download, deletion, and restore for test environments.
* Option to delegate backups to an external plugin.

== Upgrade Notice ==

= 1.0.0 =
First published version of Vital Web. Activation creates the log table and schedules the daily check; review the Backups settings before enabling automatic backups or using restore.
