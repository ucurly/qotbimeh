# Design review · 002-R1
Run `scripts/preview.sh` and open http://localhost:3000/preview/. The index links to the homepage, service detail, customer desk and interactive component library. Bash and Python 3 are sufficient. Set PORT if needed. Restart after edits. Only preview material and theme assets are copied to the loopback server. Review pages use synthetic content and remain outside the deployable theme.

## Shared components
Load the local Vazirmatn stylesheet and the registered qotbimeh-system style/script handles. Use body classes qb and edition for the editorial shell. The preview shell supplies one shared navigation structure and local example destinations. The theme owns tokens, icon rendering, service tiles, tabs, theme preference and responsive dialogs. The showcase fixture owns its synthetic form, search and case data.

Use independent islands inside a normal-flow header. The compact mobile dock groups three destinations beside a separate support button. The current destination has aria-current and a tinted surface. Keep visible labels, keyboard focus and at least 44px action targets. Preserve safe-area clearance, solid-surface blur fallback and reduced-motion behavior. Native modal dialogs become bottom sheets on narrow screens. Use dark and light accent/on-accent pairs; olive and limestone are provisional.

## Artwork and icons
Solar Linear is approved for all icons. The data-icon helper renders local symbols. Use a surface change for selection. [Attribution and variant license](../wp-content/themes/qotbimeh/assets/icons/ATTRIBUTION.md).

The six new 512×512 WebP product studies were generated together with studio lighting and warm stone backgrounds. The separate 1920×640 architectural image is the homepage cover. Preserve the vehicle silhouette and the building’s shaded text area when cropping. These raster concept assets have no editable 3D scene files. Photography, illustration treatment and copy await client review.

Viewport and full-page captures for each concept are in preview/screenshots. Desktop is 1440×960 and mobile is 390×844. The 320px width is checked separately.
