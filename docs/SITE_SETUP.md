# Installing and maintaining Qotbimeh 0.8

## Installation

From a clean checkout of the intended release commit, run `python3 scripts/package.py dist`. Install `dist/qotbimeh-core.zip` under Plugins → Add New → Upload Plugin and `dist/qotbimeh.zip` under Appearance → Themes → Upload Theme. Activate either first. The Foundation workflow also publishes both ZIPs in its wordpress-install artifact. Extract the two individually installable ZIPs from that artifact. Packaging reads committed files, uses fixed timestamps and ordering, excludes the local payment simulator, and includes neither WordPress nor environment data. There is no runtime installer dependency.

Use WordPress 6.9+, 64-bit PHP 8.3+, MariaDB with InnoDB, intl, mbstring, fileinfo and sodium. Set the intended timezone in General Settings. See DEPLOYMENT.md for protected storage, credentials, workers and release controls. Schema stays at 7. Provisioning has its own version and never copies operational records.

## Automatic setup and preservation

Once both components are active, the first normal WordPress load runs the versioned registry under a database advisory lock. Stable per-destination options store page IDs. Owned pages carry a system key. A retry can recover a page created before its option was saved. No published demo article, legal policy or insurance product is installed.

| Destination | WordPress owner |
|---|---|
| Home, journal, about, contact, FAQ | Native Pages. The journal normally uses the native posts page. Its page template supports a standalone archive. |
| Privacy, terms, purchase terms, optional cancellation and refund information | Editable Pages. Existing native privacy mapping wins. Newly created legal pages start in draft. Publication requires editorial review. |
| Services, campaigns and their details | Existing public custom post types and archives. |
| Articles, categories, tags, search, missing and empty results | Native posts, taxonomy queries and theme templates. Education and news can be mapped to any native category. |
| Accounts, documents, staff, finance and payment return | Existing protected controllers and signed payment return. Record-specific URLs require authorized context. No public Page is created for these actions. |

Only a fresh WordPress installation with a newly installed core, default reading settings and no established content or menus is eligible for automatic homepage/posts-page assignment. Existing reading settings, customizations, titles, content and SEO metadata retain their values. If an unrelated page owns a required slug, choose the intended page explicitly. Never rename a conflicting page just to satisfy the installer.

Go to Settings → راه‌اندازی قطبیمه. Save and continue to remember your step. Each step links to the existing owner of its settings. The registry identifies missing pages, trash, draft status, name collisions and incompatible templates. Use the specific repair for the affected destination or enter an existing compatible Page ID. Review the indicated template before mapping. Mapping Home explicitly changes native front page settings. Publishing the selected native privacy Page remains an editorial decision. Reopening or finishing the wizard keeps existing choices. Unpublished legal pages are omitted from public navigation.

Unassigned primary, mobile and footer locations resolve their initial links dynamically. Assigning a native menu takes precedence. Disable the suggested navigation in the theme Customizer to leave an unassigned location empty. Social links use the native social menu. Contact methods, address, hours, logos and editorial presentation use the existing brand section. Support opens the existing support control. The contact page displays configured channels; there is no general-message submission or external transmission.

## Publishing articles

Create a native Post, select categories and tags, edit an excerpt and optionally set a featured image. Use sticky posts for the editorial selection. Categories, tags and paginated archives use native queries. Configure author visibility and the automatic contents list under Appearance → Customize. Four or more headings enable the optional contents list. Articles show Persian dates, estimated reading time, categories, tags and related articles, with a share or copy action when the browser supports it. Editorial downloads are public Media Library assets. Private case files continue to use the document controller.

## Upgrade and rollback

Rehearse upgrading a copy of the merged 0.7/schema 7 site with its original settings. Back up compatible code, database, environment credentials and private storage together. Upload replacement ZIPs and verify staging setup, customer identity, staff access, historical submissions and financial reconciliation before production approval. Roll back both code packages to the previous compatible versions if required. The new options and Pages can stay in place. Restoring data requires a coordinated checkpoint and reconciliation of later external payments. Routine deactivation retains data. Installation completion does not attest production readiness.

## Production acceptance checklist

- Approve brand assets, contact details, corporate content, actual insurance products and pricing rules.
- Obtain legal approval for privacy, purchase, cancellation and refund terms before publishing.
- Verify HTTPS, PHP extensions, storage isolation and permissions, including server aliases. Test the actual malware scanner and its failure behavior.
- Verify scheduled worker execution, credential recovery and a coordinated backup restoration.
- Perform live provider acceptance for OTP and notifications with approved accounts and templates.
- Select and integrate an approved commercial payment gateway. Verify real payment and refund reconciliation.
- Review RTL accessibility, keyboard behavior and physical iOS layouts on the intended hardware.

The wizard reads local configuration, scheduler timestamps and component checks. Live delivery, commercial settlement, restore effectiveness and scanner efficacy require separate evidence.
