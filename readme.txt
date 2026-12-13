=== UA Report Builder ===
Contributors: uaserver
Tags: reports, reporting, project-management, analytics
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent WordPress report builder with a dedicated admin menu. Integrates with WordPress content, users, comments, custom post types, WooCommerce orders/products, HivePress listings and optional UA Project Manager sources.

== Description ==

UA Report Builder is an independent plugin. It creates only its own table using the WordPress prefix plus uarb_reports. It does not create, alter, truncate or delete UA Project Manager tables.

Project data is read through UAPM_Projects::get_all(). Approved project field updates are delegated to UAPM_Projects::update(). Internal identifiers, slugs, project keys, project type, project status and payment/Freemius values are not accepted as editable input.

Payment reports are read-only and query the documented UAPM payments table. Payment records are never changed.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate UA Report Builder.
3. Open the standalone UA Report Builder menu in the WordPress admin sidebar.

== Important testing notes ==

Version 1.1.0 adds a standalone top-level admin menu, WordPress content/users/comments/custom post type sources, WooCommerce CRUD-based order and product sources, and HivePress listing support. WooCommerce and HivePress sources appear only when their plugins are active. WordPress post reports include taxonomies and filtered public custom fields; HivePress reports include filtered HivePress metadata. Reports are read-only except for the existing allowlisted UAPM project edit flow. Date-range analytics, Excel export, field resizing/free positioning and bulk editing are not included yet.

== Changelog ==

= 1.1.0 =
* Initial independent report builder.
* Own uarb_reports table.
* Project and payment report sources.
* Form and table display modes.
* Print button and print stylesheet.
* Guarded editing of approved project fields through UAPM API.
