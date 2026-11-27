=== Form Submissions Transfer for Bricks ===
Contributors: olivstudio
Tags: bricks, forms, submissions, export, import
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Export and import saved Bricks form entries between WordPress sites, with form mapping and import options.

== Description ==

**Form Submissions Transfer for Bricks** exports and imports rows from the Bricks `bricks_form_submissions` database table as JSON packages.

It is built for Bricks sites (parent theme or child theme) and appears under **Bricks → Form Submissions Transfer**.

Developed by [Olive Studio](https://www.olivestudio.net/).

= Requirements =

* WordPress 6.0+
* PHP 7.4+
* Bricks Theme 1.9.2+ (Form Submissions), active as parent or via a Bricks child theme
* Bricks → Settings → General → **Save form submissions in database** enabled so Bricks can create/maintain the submissions table

If the submissions table is missing, enable the setting above to let Bricks create it.

= How it differs from Bricks native CSV export =

Bricks exports submissions as CSV for use in spreadsheets. This plugin exports the stored entries in a structured format that you can import on another Bricks site.

This plugin’s JSON package can include:

* Form ID and Save submission title (Form name)
* Submission timestamps (`created_at`)
* Full `form_data` field payloads (including nested structures when present)
* Browser, OS, IP, referrer
* Status and favorite flags, plus optional `info`
* Source post ID (and optional remap on import)

The transfer includes submission data and any stored media references. Transfer the referenced media files separately.

Bricks displays imported entries using the destination form's field configuration. Map to a form with matching field IDs when you need the entries to display as they did on the source site.

= Features =

* Export one form, multiple forms, or all forms with submissions
* Import with per-form mapping (Save submission title first, then form ID)
* Modes: Skip duplicates, Append, Replace (with confirmation)
* Replace validates every destination and applies the whole import in one InnoDB transaction. Each destination needs at least one incoming entry.
* Multiple source forms can share one destination in Replace mode.
* Server-side upload validation (size, type, JSON format/version, row structure, destinations)
* Import results report imported, skipped, and failed counts separately
* Uninstall leaves Bricks submission data intact

== Installation ==

1. Upload the `form-submissions-transfer-for-bricks` folder to `/wp-content/plugins/`, or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **Form Submissions Transfer for Bricks**.
3. Ensure the Bricks theme (or a Bricks child theme) is active and Bricks is 1.9.2+.
4. Enable **Bricks → Settings → General → Save form submissions in database** if the table does not exist yet.
5. Open **Bricks → Form Submissions Transfer**.

== Frequently Asked Questions ==

= Does this work with a Bricks child theme? =

Yes. The plugin detects Bricks via the active parent template `bricks` and the `BRICKS_VERSION` constant.

= What if Bricks is missing or too old? =

An admin notice explains what to activate or update. Export and import are blocked on the server until requirements are met.

= Are uploaded files transferred? =

No. Only database rows are transferred.

= What is the maximum import size? =

An import can be up to 10 MB, or the destination site's upload limit if it is lower. Export smaller groups of forms if the combined package exceeds that limit.

= What happens on uninstall? =

Plugin files and this plugin’s notice transients are removed. The Bricks submissions table and its data remain.

== Screenshots ==

1. Export form submissions from Bricks → Form Submissions Transfer.
2. Import mapping: choose destination forms by Save submission title.
3. Import result showing imported, skipped, and failed counts.

== Changelog ==

= 1.0.0 =
* Initial release
* Bricks submenu + dependency gates (theme / version / table)
* JSON export/import with title-based mapping
* Skip duplicates, Append, and confirmed Replace with transactional rollback
* Upload and package validation; separate import stats

== Upgrade Notice ==

= 1.0.0 =
Initial public release.
