=== UA Report Builder ===
Contributors: uaserver
Tags: reports, reporting, project-management, analytics
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual report builder for UA Project Manager. Includes saved report layouts, form/table views, print layout and guarded editing of approved project fields.

== Description ==

UA Report Builder is an independent plugin. It creates only its own table using the WordPress prefix plus uarb_reports. It does not create, alter, truncate or delete UA Project Manager tables.

Project data is read through UAPM_Projects::get_all(). Approved project field updates are delegated to UAPM_Projects::update(). Internal identifiers, slugs, project keys, project type, project status and payment/Freemius values are not accepted as editable input.

Payment reports are read-only and query the documented UAPM payments table. Payment records are never changed.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate UA Report Builder.
3. Open UA Project Manager > Конструктор звітів (or Tools if UAPM is unavailable).

== Important testing notes ==

Version 1.0.0 is the initial real-site test build. Payment reports are read-only and show up to 500 latest payment rows. Project reports read up to 5,000 projects. Date-range analytics, Excel export, field resizing/free positioning and bulk editing are not included in this initial build and should be added after live-site validation.

== Changelog ==

= 1.0.0 =
* Initial independent report builder.
* Own uarb_reports table.
* Project and payment report sources.
* Form and table display modes.
* Print button and print stylesheet.
* Guarded editing of approved project fields through UAPM API.
