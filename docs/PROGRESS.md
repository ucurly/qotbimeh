# QOTBIME-001
Foundation implemented on foundation-001 after initializing the empty remote main branch. Both components, local Compose environment, CI and phase documentation are in review.

Local checks passed: Compose configuration validation, Bash syntax and font WOFF2 signature. The local Docker smoke run stopped extracting the WordPress image with “no space left on device” in the daemon's VFS store. Reproduce with scripts/check.sh on a Docker host with sufficient storage.

Next authorized planning item: 002, plugin selection and design system. Provider choices, brand palette, slogans, icons and homepage composition remain open.

[GitHub Actions integration run](https://github.com/ucurly/qotbimeh/actions/runs/46169138239) passed on WordPress 6.9.4, PHP 8.3 and MariaDB 11.4.10. It verified PHP syntax, plugin activation/deactivation/reactivation, schema marker persistence, theme activation, Persian RTL output and local font delivery. An additional local Playground attempt stopped during runtime fetch.

## QOTBIME-002
Built the interactive review library, six original illustrations, both icon samples and the plugin strategy on merged main (58aba73). Desktop/mobile captures are in preview/screenshots.
Chromium passed at 1440×1000, 390×844 and 320×720: RTL, no horizontal page overflow, local assets, theme persistence, keyboard tab switching, modal dismissal, form validation, synthetic file selection, success toast, pagination, empty search and all twenty comparison glyphs. Node syntax checks and preview launcher syntax passed. Local Docker foundation checks again stopped during layer extraction with “no space left on device”; CI runs the same foundation suite. Physical iOS Safari remains unverified.
Await visual approval of accent, icon family, illustrations and navigation before 003. Plan WordPress compatibility review before adopting commerce or Yoast.

## QOTBIME-002-R1
Revised all review surfaces on design-system-002 for existing PR #2. Added three realistic concepts, a review index, six replacement product images and an architectural cover. Solar is approved. The earlier composition and screenshots are superseded.
Chromium passed for all five pages at 1440×960, 390×844 and 320×720: RTL, page width, local resources, visible SVG geometry, theme persistence and keyboard search/dialog dismissal. Scrolling removed the header from view on content pages; narrow layouts retained their floating dock. Checked mobile sheet geometry and focus return, RTL tab keys and dropdown dismissal. Captured viewport and full-page images for all three concepts at 1440 and 390. Physical iOS Safari remains untested.
Local scripts/check.sh stopped extracting the WordPress image with “no space left on device” in Docker VFS. Existing GitHub Actions runs the same checks. Next step is client review of composition, palette, artwork and copy.

## QOTBIME-002-R2
Refined the approved R1 layouts on the existing review branch. Consolidated desktop navigation, removed breadcrumbs and repeated section labels, grouped case status and document actions, and added shared glass, button and feedback treatments. File selection is local; the download is a synthetic checklist.
Reviewed screenshots in light and dark, then corrected mobile copy wrapping, trust-item alignment and dashboard artwork cropping. Chromium passed all five pages at 320, 390, 768, 1024 and 1440px in both themes. Checked overflow, visible control sizes, dock separation, local assets, theme persistence, search focus and dismissal, file selection/download, tabs and busy feedback. A separate 320px check covered sheet placement, focus containment/return and reduced motion. Axe-core 4.14.1 returned zero violations for the selected WCAG A/AA rules on the ten settled 390px page/theme combinations. Physical iOS and assistive-technology review remain pending. Local Docker extraction stopped with “no space left on device”; the foundation workflow runs on GitHub.

## QOTBIME-003
Verified PR #2 merged the approved R2 commit into main at f5f85f1. Implemented the corporate theme, public service/campaign records, native brand controls, ordered homepage sections and explicit local fixtures. Production copy, contacts, partner permissions, legal text and final artwork require owner approval.

Verified on a running WordPress 6.9.4 / PHP 8.3.31 installation with MariaDB. Local PHP lint passed on 26 theme/plugin files. The corporate integration checks passed, a repeated seed preserved the post count, and runtime checks verified section visibility/order, campaign expiration, draft isolation, noindex and Customizer persistence. Chromium exercised 12 routes at 320, 390, 768, 1024 and 1440px, including search, no results, 404, archives and detail pages. All 14 collected internal destinations resolved. Checked keyboard dialog/disclosure behavior, RTL, dark-mode persistence and overflow. Inspected the actual WordPress desktop, mobile, dark and settings captures in docs/screenshots. Local browser verification used a local WordPress container image and a loopback port override. The repository CI exercises the pinned official images. No production deployment. Next roadmap item: 004, administration, authentication and customer portal.
