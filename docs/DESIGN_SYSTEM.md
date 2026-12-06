# Design review · 002-R2
Run `scripts/preview.sh` and open http://localhost:3000/preview/. The index links to the homepage, service detail, customer desk and interactive component library. Bash and Python 3 are sufficient. Set PORT if needed. Restart after edits. Only preview material and theme assets are copied to the loopback server. Review pages use synthetic content and remain outside the deployable theme.

## Shared components
Load the local Vazirmatn stylesheet and the registered qotbimeh-system style/script handles. Use body classes qb and edition for the editorial shell. The preview shell supplies one shared navigation structure and local example destinations. The theme owns tokens, icon rendering, service tiles, tabs, theme preference and responsive dialogs. The showcase fixture owns its synthetic form, search and case data.

Use independent islands inside a normal-flow header. The compact mobile dock groups three destinations beside a separate support button. The current destination has aria-current and a tinted surface. Keep visible labels, keyboard focus and at least 44px action targets. Preserve safe-area clearance, solid-surface blur fallback and reduced-motion behavior. Native modal dialogs become bottom sheets on narrow screens. Use dark and light accent/on-accent pairs; olive and limestone are provisional.

## Controls and grouping
Use .btn with primary, secondary, glass, outline, tonal, ghost or danger. Add circle for a labelled icon-only action. Use anchors for destinations and downloads, buttons for interactions, and native file inputs inside a styled picker. Keep disabled and busy feedback visible. Use a 4px spacing unit, shared responsive insets and section gaps; align Persian text to the inline start.

The glass tokens define the translucent fill, solid fallback, edge, inner rim and elevation in each theme. Use glass on controls, the navigation dock and dialogs. Document lists use opaque surfaces for legibility. Group case progress with its current status and group file actions with their corresponding document. Editorial headings can stand alone.

## Artwork and icons
Solar Linear is approved for all icons. The data-icon helper renders local symbols. Use a surface change for selection. [Attribution and variant license](../wp-content/themes/qotbimeh/assets/icons/ATTRIBUTION.md).

The six new 512×512 WebP product studies were generated together with studio lighting and warm stone backgrounds. The separate 1920×640 architectural image is the homepage cover. Preserve the vehicle silhouette and the building’s shaded text area when cropping. These raster concept assets have no editable 3D scene files. Photography, illustration treatment and copy await client review.

Viewport and full-page captures for each concept are in preview/screenshots. Desktop is 1440×960 and mobile is 390×844. Light and dark images are available for both sizes. Check responsive behavior at 320, 768 and 1024px as well.

## Production theme · 003
The theme enqueues the approved shared system and local Solar sprite. assets/site.css adapts the existing components to native menu markup, block content, excerpts and responsive WordPress media. Native Details blocks and service disclosures get Solar indicators. Use full-width panoramic hero artwork, square service images and descriptive Media Library alt text. Both themes use validated accent pairs. Review the actual WordPress captures in docs/screenshots.

The live case portal uses the shared RTL shell, local typography, navigation and solid reading surfaces. Keep each file picker, review outcome, replacement action and version download together. Place the public timeline beside case status on wide screens and stack both on mobile. Staff-only forms use explicit Persian labels.

The staff route uses the shared RTL header, Solar symbols, local font and theme tokens. A role-filtered navigation rail becomes a horizontal scroll region on smaller screens. Column headers identify desktop case fields; the same data stacks into compact cards on phones. Filters use native disclosures and the overview meters have labels and numerical values. Administrator infrastructure links are separate from everyday case actions.

### Request screens and page shell

Keep short pages in a flexible viewport-height shell with a normal-flow footer. Let long pages scroll. Use dynamic viewport units with a fallback, logical gutters and one allowance for the mobile dock and safe area. Keep validation, consent and primary actions beside their inputs. Focused inputs and modal dialogs take precedence over floating navigation. Test landscape and short viewports, keyboard focus, 320–1440px widths and both themes.

Use persistent Persian labels, field-specific errors and a review step. Calendar fields accept keyboard input as well as the dialog picker. Format human-readable dates through PersianDate. Keep HTML datetime attributes and machine interfaces canonical.

## QOTBIME-006A

Use persistent Persian labels, synthetic message previews and explicit acceptance versus delivery states. Reuse normal-flow account settings for transactional channel consent. [Notification integration and provider matrix](NOTIFICATIONS.md)

## QOTBIME-007

Use readable editorial line lengths, native block layouts, scrollable wide tables, recognizable inline links, Persian dates and shared action styling. Keep role-specific navigation and the mobile dock clear of the reading surface. [Installation, provisioning and readiness](SITE_SETUP.md)

## Product workflows (009)

Use Persian labels, a step indicator, keyboard-accessible selectors and visible save feedback in product setup. Keep printed financial amounts and comparison units explicit. Preserve the normal-flow footer and mobile document-action clearance.
