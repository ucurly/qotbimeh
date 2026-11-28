# Design library · 002
Run `scripts/preview.sh` and open http://localhost:3000/preview/. Set PORT to change the port. Requires Bash and Python 3. The preview server copies only the showcase and theme assets into a temporary directory. Restart after edits. No WordPress route or external frontend dependency is required.

## Theme contract
Load style.css for the local Vazirmatn font, assets/system.css for tokens and components, and assets/system.js deferred for interactions. Place the qb class on the body. In WordPress templates, enqueue these assets through the registered qotbimeh-system handles. Production templates opt in when implemented. preview/index.html supplies Persian examples, while preview/showcase.js handles synthetic search, pagination and form feedback.

The light/dark surface, ink, muted, line, tint, accent, on-accent, danger and focus tokens are scoped to .qb. Override the accent pair together and retest contrast in both modes. Components share a spacing and type scale, radii, reduced-motion behavior and local variable font. The review palette uses a muted green accent. Explicit theme choice persists locally.

Use a qb-service element with label, detail and image attributes for an illustration card. Use a span with data-icon and a semantic name for the centralized SVG helper. Use data-dialog on a trigger with a native dialog and a labelled heading. The same dialog becomes a sheet on narrow screens. Native controls support keyboard input; tab lists use RTL arrows, Home and End. The file and OTP examples process synthetic values in memory.

## Visual decisions pending
Solar Linear has a restrained, geometric treatment at small sizes. Hugeicons Free Stroke gives the headset, documents and service grid more detail. Compare all ten pairs at the same size in the icon table. Solar is the provisional showcase default. Final selection applies to the entire product. See assets/icons/ATTRIBUTION.md for licenses and provenance.

The six local WebP illustrations are original Blender renders created for this review. They establish provisional material, lighting and scale. Approve palette, surface treatment, navigation geometry, illustration direction and one icon family before corporate-site design.
