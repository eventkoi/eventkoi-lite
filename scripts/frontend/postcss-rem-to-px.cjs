// Themes that set the root font size to 10px (OceanWP, Bricks, the Beaver
// Builder theme) shrank whatever our utilities still sized in rem: rounded
// corners went square and the calendar's round day marker went flat.
module.exports = () => ({
	postcssPlugin: 'eventkoi-rem-to-px',
	OnceExit( root ) {
		root.walkDecls( ( decl ) => {
			if ( decl.value.includes( 'rem' ) ) {
				decl.value = decl.value.replace(
					/(-?\d*\.?\d+)rem\b/g,
					( match, size ) =>
						`${ Number( ( size * 16 ).toFixed( 3 ) ) }px`
				);
			}
		} );
	},
});
module.exports.postcss = true;
