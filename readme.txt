=== Vital Web ===
Contributors: joseprogrammer25
Tags: maintenance, backup, monitoring, log
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Daily maintenance log for WordPress: checks your site, records what needs attention, and creates backups.

== Description ==

Vital Web is a daily maintenance and monitoring tool for WordPress site owners, developers, and agencies. It runs a set of automatic checks, stores the results in a dedicated log, and can create full backups of the database and `wp-content`.

= What it checks =
* WordPress core updates.
* Pending plugin and theme updates.
* Potentially abandoned plugins (no publication for over two years or two major WordPress versions behind).
* New entries in the PHP error log since the last run.
* SSL certificate expiration.
* Date of the last detectable backup.
* Server PHP version.
* Disk space.
* Number of administrator accounts.

= Backups =
Creates a ZIP containing a SQL dump of the database and a copy of `wp-content`. Backups are stored outside the public web root when possible, otherwise in a protected `wp-content/uploads` folder. Includes configurable retention, manual creation, download, deletion, and restore for test environments. You can also delegate backups to an external plugin.

== Installation ==

1. Upload the `vital-web` folder to the `/wp-content/plugins/` directory, or install it from the Plugins screen.
2. Activate the plugin through the "Plugins" menu in WordPress.
3. Open "Vital Web" in the admin menu to review the status screen and configure backups.
4. The daily check runs automatically via WP-Cron; you can also trigger it with "Check now".

== Packaging ==

When preparing the distribution ZIP for WordPress.org, exclude local development files such as `.git/`, `.gitignore`, and any dotfiles. These are kept in the development repository only and are not part of the released plugin.

== Changelog ==

= 0.8.0 =
* Added full backups (database + wp-content), retention, download, deletion, and restore for test environments.
* Added option to delegate backups to an external plugin.
* Added nine daily maintenance checks and a dedicated log table.
* Added Plugin Check compatibility fixes (translator comments, WordPress file APIs, prepared database queries, and wordpress.org readme).
