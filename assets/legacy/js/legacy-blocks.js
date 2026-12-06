/**
 * Xaviercode Content Blocks: editor for converted Otter layouts (xaviercode/legacy-*).
 *
 * Each block keeps the exact HTML Otter saved (attribute "xaviercode") and Otter's own settings (attribute "otter").
 * Containers keep their opening and closing HTML around ordinary inner blocks; headings, buttons and icons keep their
 * whole HTML. save() returns the kept HTML, so nothing on the page moves unless you edit it.
 *
 * The sidebar offers Otter's settings for each block (layout, spacing, colours, backgrounds, borders, shadows, text,
 * links, icons, visibility). A setting that Otter writes into the HTML (columns, layouts, heading level, alignment
 * class, link target, icon) is changed in the kept HTML; a setting that Otter turns into CSS is saved with the block
 * and the page's CSS is rewritten for that block when the page is saved (server side, with Otter's own CSS rules).
 * The canvas previews the new CSS at once.
 * Plain JavaScript, no build step.
 */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var RawHTML = wp.element.RawHTML;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var C = wp.components;
	var data = wp.data;
	var cfg = window.xaviercodeLegacy || {};

	var LABELS = {
		'xaviercode/legacy-section': __( 'Section (Otter layout)', 'xaviercode-content-blocks' ),
		'xaviercode/legacy-column': __( 'Column (Otter layout)', 'xaviercode-content-blocks' ),
		'xaviercode/legacy-heading': __( 'Heading (Otter layout)', 'xaviercode-content-blocks' ),
		'xaviercode/legacy-buttons': __( 'Buttons (Otter layout)', 'xaviercode-content-blocks' ),
		'xaviercode/legacy-button': __( 'Button (Otter layout)', 'xaviercode-content-blocks' ),
		'xaviercode/legacy-icon': __( 'Icon (Otter layout)', 'xaviercode-content-blocks' )
	};
	var ICONS = {
		'xaviercode/legacy-section': 'columns',
		'xaviercode/legacy-column': 'align-center',
		'xaviercode/legacy-heading': 'heading',
		'xaviercode/legacy-buttons': 'button',
		'xaviercode/legacy-button': 'button',
		'xaviercode/legacy-icon': 'star-filled'
	};
	var OTTER = {
		'xaviercode/legacy-section': 'advanced-columns',
		'xaviercode/legacy-column': 'advanced-column',
		'xaviercode/legacy-heading': 'advanced-heading',
		'xaviercode/legacy-buttons': 'button-group',
		'xaviercode/legacy-button': 'button',
		'xaviercode/legacy-icon': 'font-awesome-icons'
	};

	/* ---------- HTML helpers ---------- */

	function attrsToProps( node ) {
		var props = {};
		Array.prototype.forEach.call( node.attributes, function ( a ) {
			var n = a.name;
			if ( 'class' === n ) {
				props.className = a.value;
			} else if ( 'style' === n ) {
				var st = {};
				a.value.split( ';' ).forEach( function ( decl ) {
					var i = decl.indexOf( ':' );
					if ( i > 0 ) {
						var k = decl.slice( 0, i ).trim();
						if ( 0 !== k.indexOf( '--' ) ) {
							k = k.replace( /-([a-z])/g, function ( m, c ) { return c.toUpperCase(); } );
						}
						st[ k ] = decl.slice( i + 1 ).trim();
					}
				} );
				props.style = st;
			} else if ( 'for' === n ) {
				props.htmlFor = a.value;
			} else if ( /^on/i.test( n ) ) {
				// Never bring event handlers into the editor.
			} else {
				props[ n ] = a.value;
			}
		} );
		return props;
	}

	// Turn "open + <marker> + close" into React elements with the inner blocks at the marker.
	function wrapToElements( open, close, inner, rootProps ) {
		var doc = new window.DOMParser().parseFromString( '<body>' + open + '<xaviercode-inner-blocks></xaviercode-inner-blocks>' + close + '</body>', 'text/html' );
		var root = doc.body.firstElementChild;
		if ( ! root ) {
			return el( 'div', rootProps, inner );
		}
		function build( node, isRoot ) {
			if ( 3 === node.nodeType ) {
				return node.nodeValue;
			}
			if ( 1 !== node.nodeType ) {
				return null;
			}
			if ( 'xaviercode-inner-blocks' === node.nodeName.toLowerCase() ) {
				return inner;
			}
			var props = attrsToProps( node );
			var kids = Array.prototype.map.call( node.childNodes, function ( c ) { return build( c, false ); } );
			if ( isRoot ) {
				props = Object.assign( {}, props, rootProps, { className: [ props.className, rootProps.className ].filter( Boolean ).join( ' ' ) } );
			}
			return el.apply( null, [ node.nodeName.toLowerCase(), props ].concat( kids ) );
		}
		return build( root, true );
	}

	function firstTag( html ) {
		var m = /^\s*<([a-z0-9]+)\b[^>]*>/i.exec( html || '' );
		return m ? { tag: m[ 1 ].toLowerCase(), open: m[ 0 ] } : null;
	}

	function escAttr( v ) {
		return String( v ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
	}

	// Change the class list of the first element: drop tokens matching "drop", add "add" (string or list).
	function setClasses( html, drop, add ) {
		var t = firstTag( html );
		if ( ! t ) {
			return html;
		}
		var m = /\sclass="([^"]*)"/i.exec( t.open );
		var list = m ? m[ 1 ].split( /\s+/ ).filter( Boolean ) : [];
		list = list.filter( function ( c ) { return ! drop( c ); } );
		( Array.isArray( add ) ? add : [ add ] ).forEach( function ( c ) {
			if ( c && list.indexOf( c ) < 0 ) {
				list.push( c );
			}
		} );
		var cls = ' class="' + escAttr( list.join( ' ' ) ) + '"';
		// Replacement functions, never strings: a typed "$&" or "$1" must stay text.
		var openNew = m ? t.open.replace( m[ 0 ], function () { return cls; } ) : t.open.replace( /^(\s*<[a-z0-9]+)/i, function ( a, o ) { return o + cls; } );
		var at = html.indexOf( t.open );
		return html.slice( 0, at ) + openNew + html.slice( at + t.open.length );
	}

	// A section's classes for one device, as Otter writes them: has-<device>-<layout>-layout unless hidden there,
	// hide-in-<device> when hidden, has-reverse-columns-<device> when reversed on a stacked (collapsedRows) layout.
	function deviceClasses( html, o, dev ) {
		var suf = 'desktop' === dev ? '' : dev.charAt( 0 ).toUpperCase() + dev.slice( 1 );
		var lay = o[ 'layout' + suf ];
		if ( ( undefined === lay || null === lay ) && suf ) {
			lay = 'equal';
		}
		var hidden = !! o[ 'hide' + suf ];
		html = setClasses( html, function ( c ) { return 0 === c.indexOf( 'has-' + dev + '-' ) && /-layout$/.test( c ); }, ! hidden && lay ? 'has-' + dev + '-' + lay + '-layout' : '' );
		html = setClasses( html, function ( c ) { return 'hide-in-' + dev === c; }, hidden ? 'hide-in-' + dev : '' );
		if ( suf ) {
			html = setClasses( html, function ( c ) { return 'has-reverse-columns-' + dev === c; }, o[ 'reverseColumns' + suf ] && ! hidden && 'collapsedRows' === lay ? 'has-reverse-columns-' + dev : '' );
		}
		return html;
	}

	/* ---------- edits inside the kept HTML ---------- */

	function headingParts( html ) {
		var t = firstTag( html );
		if ( ! t ) {
			return null;
		}
		var rest = html.slice( html.indexOf( t.open ) + t.open.length );
		var closeAt = rest.lastIndexOf( '</' + t.tag + '>' );
		if ( closeAt < 0 ) {
			return null;
		}
		return { before: html.slice( 0, html.indexOf( t.open ) + t.open.length ), text: rest.slice( 0, closeAt ), after: rest.slice( closeAt ), tag: t.tag };
	}
	function setTag( html, tag ) {
		var p = headingParts( html );
		if ( ! p || ! /^(h[1-6]|p|div|span)$/.test( tag ) ) {
			return html;
		}
		var open = p.before.replace( new RegExp( '<' + p.tag + '\\b', 'i' ), '<' + tag );
		return open + p.text + p.after.replace( '</' + p.tag + '>', '</' + tag + '>' );
	}

	function getHref( html ) {
		var m = /<a\b[^>]*\shref="([^"]*)"/i.exec( html );
		return m ? m[ 1 ].replace( /&amp;/g, '&' ) : '';
	}
	function setHref( html, url ) {
		if ( /<a\b[^>]*\shref="[^"]*"/i.test( html ) ) {
			return html.replace( /(<a\b[^>]*\shref=")[^"]*(")/i, function ( a, o, c ) { return o + escAttr( url ) + c; } );
		}
		return html.replace( /<a\b/i, function () { return '<a href="' + escAttr( url ) + '"'; } );
	}
	function getNewTab( html ) {
		return /<a\b[^>]*\starget="_blank"/i.test( html );
	}
	function setNewTab( html, on ) {
		if ( /<a\b[^>]*\starget="[^"]*"/i.test( html ) ) {
			html = html.replace( /(<a\b[^>]*\starget=")[^"]*(")/i, '$1' + ( on ? '_blank' : '_self' ) + '$2' );
		} else if ( on ) {
			html = html.replace( /<a\b/i, '<a target="_blank"' );
		}
		if ( on && ! /<a\b[^>]*\srel="/i.test( html ) ) {
			html = html.replace( /<a\b/i, '<a rel="noopener noreferrer"' );
		}
		return html;
	}
	function getLabel( html ) {
		var m = /<span>([\s\S]*?)<\/span>/i.exec( html );
		return m ? m[ 1 ] : null;
	}
	function setLabel( html, label ) {
		return html.replace( /(<span>)[\s\S]*?(<\/span>)/i, function ( a, o, c ) { return o + label + c; } );
	}
	function getIcon( html ) {
		var m = /<i class="([^"]*)"/i.exec( html );
		return m ? m[ 1 ] : null;
	}
	function iconClass( prefix, icon, fw ) {
		var p = String( prefix || 'fab' ).replace( /[^a-z]/g, '' );
		var i = String( icon || '' ).replace( /[^a-z0-9-]/gi, '' );
		return p + ( fw ? ' fa-fw' : '' ) + ' fa-' + i;
	}
	function setIcon( html, cls ) {
		return html.replace( /(<i class=")[^"]*(")/i, function ( a, o, c ) { return o + escAttr( cls.replace( /[^a-z0-9 _-]/gi, '' ) ) + c; } );
	}
	// Button inside: Otter's order (icon left/only, text, icon right).
	function buttonInner( o, text ) {
		var type = o.iconType || 'none';
		var i = o.icon ? '<i class="' + escAttr( iconClass( o.prefix, o.icon, true ) ) + '"></i>' : '';
		var out = '';
		if ( i && ( 'left' === type || 'only' === type ) ) {
			out += i;
		}
		if ( 'only' !== type || ! i ) {
			out += '<span>' + ( text || '' ) + '</span>';
		}
		if ( i && 'right' === type ) {
			out += i;
		}
		return out;
	}
	function setButtonInner( html, inner ) {
		return html.replace( /(<a\b[^>]*>)[\s\S]*?(<\/a>)/i, function ( a, o, c ) { return o + inner + c; } );
	}
	// Icon block: link around the <i>, or none.
	function setIconLink( html, url, newTab ) {
		var i = /<i\b[^>]*><\/i>/i.exec( html );
		if ( ! i ) {
			return html;
		}
		var bare = html.replace( /<a\b[^>]*>\s*(<i\b[^>]*><\/i>)\s*<\/a>/i, '$1' );
		if ( ! url ) {
			return bare;
		}
		return bare.replace( i[ 0 ], function () { return '<a href="' + escAttr( url ) + '"' + ( newTab ? ' target="_blank" rel="noopener noreferrer"' : '' ) + '>' + i[ 0 ] + '</a>'; } );
	}

	/* ---------- CSS helpers (editor preview) ---------- */

	// Split CSS into rules, keeping @media wrappers: [{media:'@media ...'|'', sel:'...', body:'...'}].
	function cssRules( css ) {
		var out = [];
		var i = 0;
		var s = String( css || '' ).replace( /\/\*[\s\S]*?\*\//g, '' );
		function block( media ) {
			while ( i < s.length ) {
				var open = s.indexOf( '{', i );
				var close = s.indexOf( '}', i );
				if ( close >= 0 && ( open < 0 || close < open ) ) {
					i = close + 1;
					return;
				}
				if ( open < 0 ) {
					i = s.length;
					return;
				}
				var sel = s.slice( i, open ).trim();
				i = open + 1;
				if ( 0 === sel.indexOf( '@media' ) || 0 === sel.indexOf( '@supports' ) ) {
					block( sel );
					continue;
				}
				var end = s.indexOf( '}', i );
				if ( end < 0 ) {
					end = s.length;
				}
				out.push( { media: media, sel: sel, body: s.slice( i, end ) } );
				i = end + 1;
			}
		}
		block( '' );
		return out;
	}
	// Rules of one Otter block, with its id swapped for the editor's id.
	function scopedCss( css, otterId, editorId ) {
		if ( ! otterId ) {
			return '';
		}
		var esc = otterId.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		var re = new RegExp( '#' + esc + '(?![\\w-])', 'g' );
		return cssRules( css ).filter( function ( r ) { return re.test( r.sel ) && ( ( re.lastIndex = 0 ) || true ); } ).map( function ( r ) {
			re.lastIndex = 0;
			var rule = r.sel.replace( re, '#' + editorId ) + '{' + r.body + '}';
			return r.media ? r.media + '{' + rule + '}' : rule;
		} ).join( '' );
	}

	/* ---------- Otter settings per block ---------- */

	var LAYOUTS = {
		1: [ 'equal' ],
		2: [ 'equal', 'oneTwo', 'twoOne', 'oneThree', 'threeOne' ],
		3: [ 'equal', 'oneOneTwo', 'twoOneOne', 'oneTwoOne', 'oneThreeOne' ],
		4: [ 'equal' ],
		5: [ 'equal' ],
		6: [ 'equal' ]
	};
	function opts( list ) {
		return list.map( function ( v ) { return { value: v, label: v }; } );
	}
	var ALIGN = opts( [ '', 'left', 'center', 'right', 'justify' ] );
	var FLEX = opts( [ '', 'unset', 'flex-start', 'center', 'flex-end' ] );
	var BOX4 = [ 'top', 'right', 'bottom', 'left' ];
	var BOX2 = [ 'top', 'bottom' ];
	var devices = function ( key, label, type, extra ) {
		return [
			Object.assign( { k: key, l: label, t: type }, extra || {} ),
			Object.assign( { k: key + 'Tablet', l: label + ' ' + __( '(tablet)', 'xaviercode-content-blocks' ), t: type }, extra || {} ),
			Object.assign( { k: key + 'Mobile', l: label + ' ' + __( '(mobile)', 'xaviercode-content-blocks' ), t: type }, extra || {} )
		];
	};
	var BACKGROUND = [
		{ k: 'backgroundType', l: __( 'Background type', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'color', 'image', 'gradient' ] ) },
		{ k: 'backgroundColor', l: __( 'Background colour', 'xaviercode-content-blocks' ), t: 'color' },
		{ k: 'backgroundImage', l: __( 'Background image', 'xaviercode-content-blocks' ), t: 'image' },
		{ k: 'backgroundAttachment', l: __( 'Background attachment', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'scroll', 'fixed', 'local' ] ) },
		{ k: 'backgroundRepeat', l: __( 'Background repeat', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'repeat', 'no-repeat' ] ) },
		{ k: 'backgroundSize', l: __( 'Background size', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'auto', 'cover', 'contain' ] ) },
		{ k: 'backgroundPosition', l: __( 'Background focal point (x, y from 0 to 1)', 'xaviercode-content-blocks' ), t: 'xy' },
		{ k: 'backgroundGradient', l: __( 'Background gradient (CSS)', 'xaviercode-content-blocks' ), t: 'text' }
	];
	var BORDER = [
		{ k: 'border', l: __( 'Border width', 'xaviercode-content-blocks' ), t: 'box', s: BOX4 },
		{ k: 'borderColor', l: __( 'Border colour', 'xaviercode-content-blocks' ), t: 'color' },
		{ k: 'borderRadius', l: __( 'Border radius', 'xaviercode-content-blocks' ), t: 'box', s: BOX4 }
	];
	var SHADOW = [
		{ k: 'boxShadow', l: __( 'Box shadow', 'xaviercode-content-blocks' ), t: 'toggle' },
		{ k: 'boxShadowColor', l: __( 'Shadow colour', 'xaviercode-content-blocks' ), t: 'color' },
		{ k: 'boxShadowColorOpacity', l: __( 'Shadow opacity (0-100)', 'xaviercode-content-blocks' ), t: 'num' },
		{ k: 'boxShadowBlur', l: __( 'Shadow blur', 'xaviercode-content-blocks' ), t: 'num' },
		{ k: 'boxShadowSpread', l: __( 'Shadow spread', 'xaviercode-content-blocks' ), t: 'num' },
		{ k: 'boxShadowHorizontal', l: __( 'Shadow horizontal', 'xaviercode-content-blocks' ), t: 'num' },
		{ k: 'boxShadowVertical', l: __( 'Shadow vertical', 'xaviercode-content-blocks' ), t: 'num' }
	];

	var PANELS = {
		'xaviercode/legacy-section': [
			{ title: __( 'Layout', 'xaviercode-content-blocks' ), fields: [
				{ k: 'columns', l: __( 'Columns', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '1', '2', '3', '4', '5', '6' ] ), num: true, markup: 'columns' },
				{ k: 'layout', l: __( 'Layout (desktop)', 'xaviercode-content-blocks' ), t: 'layout', markup: 'has-desktop-' },
				{ k: 'layoutTablet', l: __( 'Layout (tablet)', 'xaviercode-content-blocks' ), t: 'layout', collapse: true, markup: 'has-tablet-' },
				{ k: 'layoutMobile', l: __( 'Layout (mobile)', 'xaviercode-content-blocks' ), t: 'layout', collapse: true, markup: 'has-mobile-' },
				{ k: 'columnsGap', l: __( 'Column gap', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'default', 'nogap', 'narrow', 'extended', 'wide', 'wider' ] ), markup: 'gap' },
				{ k: 'verticalAlign', l: __( 'Vertical alignment', 'xaviercode-content-blocks' ), t: 'select', o: FLEX, markup: 'vertical' },
				{ k: 'reverseColumnsTablet', l: __( 'Reverse the column order on tablets (stacked layout)', 'xaviercode-content-blocks' ), t: 'toggle', markup: 'device' },
				{ k: 'reverseColumnsMobile', l: __( 'Reverse the column order on phones (stacked layout)', 'xaviercode-content-blocks' ), t: 'toggle', markup: 'device' }
			].concat( devices( 'columnsWidth', __( 'Maximum content width (px)', 'xaviercode-content-blocks' ), 'num' ) ).concat( [
				{ k: 'horizontalAlign', l: __( 'Horizontal alignment', 'xaviercode-content-blocks' ), t: 'select', o: FLEX },
				{ k: 'columnsHeight', l: __( 'Height', 'xaviercode-content-blocks' ), t: 'select', o: [ { value: '', label: '' }, { value: 'auto', label: __( 'Default', 'xaviercode-content-blocks' ) }, { value: '100vh', label: __( 'Fit to screen', 'xaviercode-content-blocks' ) }, { value: 'custom', label: __( 'Custom (minimum height below)', 'xaviercode-content-blocks' ) } ] }
			] ).concat( devices( 'columnsHeightCustom', __( 'Minimum height (px)', 'xaviercode-content-blocks' ), 'num' ) ) },
			{ title: __( 'Hide on devices', 'xaviercode-content-blocks' ), fields: [
				{ k: 'hide', l: __( 'Hide on desktops', 'xaviercode-content-blocks' ), t: 'toggle', markup: 'device' },
				{ k: 'hideTablet', l: __( 'Hide on tablets', 'xaviercode-content-blocks' ), t: 'toggle', markup: 'device' },
				{ k: 'hideMobile', l: __( 'Hide on phones', 'xaviercode-content-blocks' ), t: 'toggle', markup: 'device' }
			] },
			{ title: __( 'Spacing', 'xaviercode-content-blocks' ), fields: devices( 'padding', __( 'Padding', 'xaviercode-content-blocks' ), 'box', { s: BOX4 } ).concat( devices( 'margin', __( 'Margin', 'xaviercode-content-blocks' ), 'box', { s: BOX2 } ) ) },
			{ title: __( 'Background', 'xaviercode-content-blocks' ), fields: BACKGROUND },
			{ title: __( 'Background overlay', 'xaviercode-content-blocks' ), fields: [
				{ k: 'backgroundOverlayType', l: __( 'Overlay type', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'color', 'image', 'gradient' ] ) },
				{ k: 'backgroundOverlayColor', l: __( 'Overlay colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'backgroundOverlayOpacity', l: __( 'Overlay opacity (0-100)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'backgroundOverlayImage', l: __( 'Overlay image', 'xaviercode-content-blocks' ), t: 'image' },
				{ k: 'backgroundOverlayPosition', l: __( 'Overlay focal point', 'xaviercode-content-blocks' ), t: 'xy' },
				{ k: 'backgroundOverlayGradient', l: __( 'Overlay gradient (CSS)', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'backgroundOverlayBlend', l: __( 'Overlay blend mode', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity' ] ) }
			] },
			{ title: __( 'Border and shadow', 'xaviercode-content-blocks' ), fields: BORDER.concat( SHADOW ) },
			{ title: __( 'Shape dividers', 'xaviercode-content-blocks' ), fields: devices( 'dividerTopWidth', __( 'Top divider width (%)', 'xaviercode-content-blocks' ), 'num' )
				.concat( devices( 'dividerTopHeight', __( 'Top divider height (px)', 'xaviercode-content-blocks' ), 'num' ) )
				.concat( devices( 'dividerBottomWidth', __( 'Bottom divider width (%)', 'xaviercode-content-blocks' ), 'num' ) )
				.concat( devices( 'dividerBottomHeight', __( 'Bottom divider height (px)', 'xaviercode-content-blocks' ), 'num' ) )
				.concat( [ { k: 'dividerTopColor', l: __( 'Top divider colour', 'xaviercode-content-blocks' ), t: 'color' }, { k: 'dividerBottomColor', l: __( 'Bottom divider colour', 'xaviercode-content-blocks' ), t: 'color' } ] ) }
		],
		'xaviercode/legacy-column': [
			{ title: __( 'Column', 'xaviercode-content-blocks' ), fields: [
				{ k: 'columnWidth', l: __( 'Width (%)', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'verticalAlign', l: __( 'Vertical alignment', 'xaviercode-content-blocks' ), t: 'select', o: FLEX }
			] },
			{ title: __( 'Spacing', 'xaviercode-content-blocks' ), fields: devices( 'padding', __( 'Padding', 'xaviercode-content-blocks' ), 'box', { s: BOX4 } ).concat( devices( 'margin', __( 'Margin', 'xaviercode-content-blocks' ), 'box', { s: BOX4 } ) ) },
			{ title: __( 'Background', 'xaviercode-content-blocks' ), fields: BACKGROUND },
			{ title: __( 'Border and shadow', 'xaviercode-content-blocks' ), fields: BORDER.concat( SHADOW ) }
		],
		'xaviercode/legacy-heading': [
			{ title: __( 'Heading', 'xaviercode-content-blocks' ), fields: [
				{ k: 'tag', l: __( 'Level', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p', 'span' ] ), markup: 'tag' }
			].concat( devices( 'align', __( 'Alignment', 'xaviercode-content-blocks' ), 'select', { o: ALIGN } ) ) },
			{ title: __( 'Text', 'xaviercode-content-blocks' ), fields: [
				{ k: 'headingColor', l: __( 'Text colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'highlightColor', l: __( 'Highlight colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'highlightBackground', l: __( 'Highlight background', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'fontFamily', l: __( 'Font family', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'fontVariant', l: __( 'Font weight', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'fontStyle', l: __( 'Font style', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'normal', 'italic' ] ) },
				{ k: 'textTransform', l: __( 'Letter case', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'none', 'uppercase', 'lowercase', 'capitalize' ] ) },
				{ k: 'letterSpacing', l: __( 'Letter spacing', 'xaviercode-content-blocks' ), t: 'num' }
			].concat( devices( 'fontSize', __( 'Font size', 'xaviercode-content-blocks' ), 'text' ) ).concat( [
				{ k: 'lineHeight', l: __( 'Line height', 'xaviercode-content-blocks' ), t: 'num' }
			] ) },
			{ title: __( 'Spacing', 'xaviercode-content-blocks' ), fields: [
				{ k: 'marginTop', l: __( 'Margin top (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'marginBottom', l: __( 'Margin bottom (px)', 'xaviercode-content-blocks' ), t: 'num' }
			] }
		],
		'xaviercode/legacy-buttons': [
			{ title: __( 'Buttons', 'xaviercode-content-blocks' ), fields: [
				{ k: 'align', l: __( 'Alignment', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'left', 'center', 'right', 'full' ] ), markup: 'align' },
				{ k: 'spacing', l: __( 'Space between buttons (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'paddingTopBottom', l: __( 'Padding top and bottom (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'paddingLeftRight', l: __( 'Padding left and right (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'fontSize', l: __( 'Font size (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'fontFamily', l: __( 'Font family', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'fontVariant', l: __( 'Font weight', 'xaviercode-content-blocks' ), t: 'text' },
				{ k: 'fontStyle', l: __( 'Font style', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'normal', 'italic' ] ) },
				{ k: 'textTransform', l: __( 'Letter case', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'none', 'uppercase', 'lowercase', 'capitalize' ] ) },
				{ k: 'lineHeight', l: __( 'Line height', 'xaviercode-content-blocks' ), t: 'num' }
			] }
		],
		'xaviercode/legacy-button': [
			{ title: __( 'Button', 'xaviercode-content-blocks' ), fields: [
				{ k: 'iconType', l: __( 'Icon', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ 'none', 'left', 'right', 'only' ] ), markup: 'button' },
				{ k: 'prefix', l: __( 'Icon set (fab, fas, far)', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'fab', 'fas', 'far' ] ), markup: 'button' },
				{ k: 'icon', l: __( 'Icon name (e.g. facebook-f)', 'xaviercode-content-blocks' ), t: 'text', markup: 'button' }
			] },
			{ title: __( 'Colours', 'xaviercode-content-blocks' ), fields: [
				{ k: 'color', l: __( 'Text colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'background', l: __( 'Background', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'border', l: __( 'Border colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'hoverColor', l: __( 'Text colour on hover', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'hoverBackground', l: __( 'Background on hover', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'hoverBorder', l: __( 'Border colour on hover', 'xaviercode-content-blocks' ), t: 'color' }
			] },
			{ title: __( 'Border and shadow', 'xaviercode-content-blocks' ), fields: [
				{ k: 'borderSize', l: __( 'Border width (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'borderRadius', l: __( 'Border radius (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'boxShadowColor', l: __( 'Shadow colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'hoverBoxShadowColor', l: __( 'Shadow colour on hover', 'xaviercode-content-blocks' ), t: 'color' }
			] }
		],
		'xaviercode/legacy-icon': [
			{ title: __( 'Icon', 'xaviercode-content-blocks' ), fields: [
				{ k: 'prefix', l: __( 'Icon set (fab, fas, far)', 'xaviercode-content-blocks' ), t: 'select', o: opts( [ '', 'fab', 'fas', 'far' ] ), markup: 'icon' },
				{ k: 'icon', l: __( 'Icon name (e.g. app-store)', 'xaviercode-content-blocks' ), t: 'text', markup: 'icon' },
				{ k: 'align', l: __( 'Alignment', 'xaviercode-content-blocks' ), t: 'select', o: ALIGN },
				{ k: 'fontSize', l: __( 'Size (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'padding', l: __( 'Padding (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'margin', l: __( 'Margin (px)', 'xaviercode-content-blocks' ), t: 'num' }
			] },
			{ title: __( 'Colours and border', 'xaviercode-content-blocks' ), fields: [
				{ k: 'textColor', l: __( 'Icon colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'backgroundColor', l: __( 'Background', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'borderColor', l: __( 'Border colour', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'textColorHover', l: __( 'Icon colour on hover', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'backgroundColorHover', l: __( 'Background on hover', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'borderColorHover', l: __( 'Border colour on hover', 'xaviercode-content-blocks' ), t: 'color' },
				{ k: 'borderSize', l: __( 'Border width (px)', 'xaviercode-content-blocks' ), t: 'num' },
				{ k: 'borderRadius', l: __( 'Border radius (%)', 'xaviercode-content-blocks' ), t: 'num' }
			] }
		]
	};

	/* ---------- markup changes for settings Otter writes into the HTML ---------- */

	function applyMarkup( name, d, o, key, value, clientId ) {
		var html = 'wrap' === d.kind ? d.open : d.html;
		var f = function ( fn ) {
			var n = fn( html );
			return 'wrap' === d.kind ? Object.assign( {}, d, { open: n } ) : Object.assign( {}, d, { html: n } );
		};
		if ( 'xaviercode/legacy-section' === name ) {
			if ( 'columns' === key ) {
				return f( function ( h ) {
					h = setClasses( h, function ( c ) { return /^has-\d+-columns$/.test( c ); }, 'has-' + value + '-columns' );
					return setClasses( h, function ( c ) { return /^has-desktop-\S+-layout$/.test( c ); }, 'has-desktop-equal-layout' );
				} );
			}
			var dm = /^(layout|hide|reverseColumns)(Tablet|Mobile)?$/.exec( key );
			if ( dm ) {
				return f( function ( h ) { return deviceClasses( h, o, dm[ 2 ] ? dm[ 2 ].toLowerCase() : 'desktop' ); } );
			}
			if ( 'columnsGap' === key ) {
				return f( function ( h ) { return setClasses( h, function ( c ) { return /^has-\S+-gap$/.test( c ); }, value ? 'has-' + value + '-gap' : '' ); } );
			}
			if ( 'verticalAlign' === key ) {
				return f( function ( h ) { return setClasses( h, function ( c ) { return /^has-vertical-/.test( c ); }, 'has-vertical-' + ( value || 'unset' ) ); } );
			}
		}
		if ( 'xaviercode/legacy-heading' === name && 'tag' === key ) {
			return f( function ( h ) { return setTag( h, value ); } );
		}
		if ( 'xaviercode/legacy-buttons' === name && 'align' === key ) {
			return f( function ( h ) { return setClasses( h, function ( c ) { return /^align-/.test( c ); }, value ? 'align-' + value : '' ); } );
		}
		if ( 'xaviercode/legacy-button' === name ) {
			return f( function ( h ) {
				var lab = getLabel( h );
				return setButtonInner( h, buttonInner( o, null === lab ? '' : lab ) );
			} );
		}
		if ( 'xaviercode/legacy-icon' === name ) {
			return f( function ( h ) { return setIcon( h, iconClass( o.prefix, o.icon, false ) ); } );
		}
		if ( 'className' === key ) {
			var old = String( ( d.prevClass || '' ) ).split( /\s+/ ).filter( Boolean );
			return f( function ( h ) {
				return setClasses( h, function ( c ) { return old.indexOf( c ) >= 0; }, String( value || '' ).split( /\s+/ ).filter( Boolean ) );
			} );
		}
		return d;
	}

	/* ---------- field controls ---------- */

	function themeColors() {
		var s = data.select( 'core/block-editor' ).getSettings();
		return ( s && s.colors ) || [];
	}

	function Field( props ) {
		var f = props.f;
		var v = props.value;
		var set = props.onChange;
		switch ( f.t ) {
			case 'select':
				return el( C.SelectControl, { label: f.l, value: undefined === v || null === v ? '' : String( v ), options: f.o, onChange: function ( x ) { set( '' === x ? undefined : ( f.num ? parseInt( x, 10 ) : x ) ); } } );
			case 'layout':
				var cols = props.otter.columns || 1;
				var list = ( LAYOUTS[ cols ] || [ 'equal' ] ).slice();
				if ( f.collapse ) {
					list.push( 'collapsedRows' );
				}
				return el( C.SelectControl, { label: f.l, value: v || '', options: opts( [ '' ].concat( list ) ), onChange: function ( x ) { set( x || undefined ); } } );
			case 'toggle':
				return el( C.ToggleControl, { label: f.l, checked: !! v, onChange: function ( x ) { set( !! x ); } } );
			case 'num':
				return el( C.TextControl, { label: f.l, type: 'number', value: undefined === v || null === v ? '' : String( v ), onChange: function ( x ) { set( '' === x ? undefined : Number( x ) ); } } );
			case 'color':
				return el( 'div', { className: 'xaviercode-legacy-color' },
					el( C.TextControl, { label: f.l, help: __( 'A colour (#ffffff) or a theme colour variable, e.g. var(--nv-primary-accent).', 'xaviercode-content-blocks' ), value: v || '', onChange: function ( x ) { set( x || undefined ); } } ),
					el( C.ColorPalette, { colors: themeColors(), value: v || undefined, onChange: function ( x ) { set( x || undefined ); }, clearable: true } )
				);
			case 'box':
				var box = v && 'object' === typeof v ? v : {};
				return el( 'fieldset', { className: 'xaviercode-legacy-box' },
					el( 'legend', null, f.l ),
					f.s.map( function ( side ) {
						return el( C.TextControl, { key: side, label: side, value: undefined === box[ side ] || null === box[ side ] ? '' : String( box[ side ] ), onChange: function ( x ) {
							var n = Object.assign( {}, box );
							n[ side ] = '' === x ? null : ( /^\d+(\.\d+)?$/.test( x ) ? x + 'px' : x );
							set( n );
						} } );
					} )
				);
			case 'xy':
				var xy = v && 'object' === typeof v ? v : {};
				return el( 'fieldset', { className: 'xaviercode-legacy-box' },
					el( 'legend', null, f.l ),
					[ 'x', 'y' ].map( function ( a ) {
						return el( C.TextControl, { key: a, label: a, value: undefined === xy[ a ] ? '' : String( xy[ a ] ), onChange: function ( x ) {
							var n = Object.assign( {}, xy );
							n[ a ] = x;
							set( n );
						} } );
					} )
				);
			case 'image':
				var img = v && 'object' === typeof v ? v : {};
				var Upload = be.MediaUpload;
				return el( 'div', { className: 'xaviercode-legacy-image' },
					el( C.TextControl, { label: f.l, type: 'url', value: img.url || '', onChange: function ( x ) { set( x ? Object.assign( {}, img, { url: x } ) : undefined ); } } ),
					Upload ? el( be.MediaUploadCheck || Fragment, null, el( Upload, {
						allowedTypes: [ 'image' ],
						onSelect: function ( m ) { set( { id: m.id, url: m.url } ); },
						render: function ( r ) { return el( C.Button, { variant: 'secondary', onClick: r.open }, __( 'Choose image', 'xaviercode-content-blocks' ) ); }
					} ) ) : null
				);
			default:
				return el( C.TextControl, { label: f.l, value: undefined === v || null === v ? '' : String( v ), onChange: function ( x ) { set( '' === x ? undefined : x ); } } );
		}
	}

	/* ---------- visibility conditions (Otter's format) ---------- */

	var COND_TYPES = [
		[ 'loggedInUser', __( 'Logged-in visitors', 'xaviercode-content-blocks' ) ],
		[ 'loggedOutUser', __( 'Logged-out visitors', 'xaviercode-content-blocks' ) ],
		[ 'userRoles', __( 'User roles', 'xaviercode-content-blocks' ) ],
		[ 'postAuthor', __( 'Post author', 'xaviercode-content-blocks' ) ],
		[ 'postType', __( 'Post type', 'xaviercode-content-blocks' ) ],
		[ 'postCategory', __( 'Post category', 'xaviercode-content-blocks' ) ],
		[ 'postTag', __( 'Post tag', 'xaviercode-content-blocks' ) ],
		[ 'postMeta', __( 'Post meta', 'xaviercode-content-blocks' ) ],
		[ 'loggedInUserMeta', __( 'Logged-in user meta', 'xaviercode-content-blocks' ) ],
		[ 'screenSize', __( 'Screen size (hide on)', 'xaviercode-content-blocks' ) ],
		[ 'dateRange', __( 'Date range', 'xaviercode-content-blocks' ) ],
		[ 'dateRecurring', __( 'Days of the week', 'xaviercode-content-blocks' ) ],
		[ 'timeRecurring', __( 'Time of day', 'xaviercode-content-blocks' ) ],
		[ 'queryString', __( 'Address parameters', 'xaviercode-content-blocks' ) ],
		[ 'cookie', __( 'Cookie', 'xaviercode-content-blocks' ) ]
	];
	var COMPARE = [ [ 'is_true', __( 'is true', 'xaviercode-content-blocks' ) ], [ 'is_false', __( 'is false', 'xaviercode-content-blocks' ) ], [ 'is_empty', __( 'is empty', 'xaviercode-content-blocks' ) ], [ 'if_equals', __( 'is equal to', 'xaviercode-content-blocks' ) ], [ 'if_contains', __( 'contains', 'xaviercode-content-blocks' ) ] ];
	var DAYS = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];
	function pairs( list ) {
		return list.map( function ( p ) { return { value: p[ 0 ], label: p[ 1 ] }; } );
	}
	function listField( c, key, label, upd ) {
		return el( C.TextControl, { key: key, label: label, help: __( 'Separate with commas.', 'xaviercode-content-blocks' ), value: ( c[ key ] || [] ).join( ', ' ), onChange: function ( x ) { upd( key, x.split( ',' ).map( function ( s ) { return s.trim(); } ).filter( Boolean ) ); } } );
	}
	function conditionFields( c, upd ) {
		var vis = el( C.ToggleControl, { key: 'vis', label: __( 'Show when this is met (off: hide when met)', 'xaviercode-content-blocks' ), checked: false !== c.visibility, onChange: function ( x ) { upd( 'visibility', !! x ); } } );
		var text = function ( k, l ) { return el( C.TextControl, { key: k, label: l, value: c[ k ] || '', onChange: function ( x ) { upd( k, x ); } } ); };
		switch ( c.type ) {
			case 'userRoles': return [ listField( c, 'roles', __( 'Roles (e.g. administrator, editor)', 'xaviercode-content-blocks' ), upd ), vis ];
			case 'postAuthor': return [ listField( c, 'authors', __( 'Author user names', 'xaviercode-content-blocks' ), upd ), vis ];
			case 'postType': return [ listField( c, 'post_types', __( 'Post types (e.g. post, page)', 'xaviercode-content-blocks' ), upd ), vis ];
			case 'postCategory': return [ listField( c, 'categories', __( 'Category slugs (all must match)', 'xaviercode-content-blocks' ), upd ), vis ];
			case 'postTag': return [ listField( c, 'tags', __( 'Tag slugs', 'xaviercode-content-blocks' ), upd ), vis ];
			case 'postMeta':
			case 'loggedInUserMeta':
				return [ el( 'p', { key: 'only', className: 'description' }, __( 'Only names an administrator lists on Tools > Otter layouts are read. Any other name is never met.', 'xaviercode-content-blocks' ) ), text( 'meta_key', __( 'Meta key', 'xaviercode-content-blocks' ) ), el( C.SelectControl, { key: 'cmp', label: __( 'Compare', 'xaviercode-content-blocks' ), value: c.meta_compare || 'is_true', options: pairs( COMPARE ), onChange: function ( x ) { upd( 'meta_compare', x ); } } ), text( 'meta_value', __( 'Value', 'xaviercode-content-blocks' ) ), vis ];
			case 'cookie':
				return [ el( 'p', { key: 'only', className: 'description' }, __( 'Only names an administrator lists on Tools > Otter layouts are read. Any other name is never met.', 'xaviercode-content-blocks' ) ), text( 'cookie_key', __( 'Cookie name', 'xaviercode-content-blocks' ) ), el( C.SelectControl, { key: 'cmp', label: __( 'Compare', 'xaviercode-content-blocks' ), value: c.cookie_compare || 'is_true', options: pairs( COMPARE ), onChange: function ( x ) { upd( 'cookie_compare', x ); } } ), text( 'cookie_value', __( 'Value', 'xaviercode-content-blocks' ) ), vis ];
			case 'queryString':
				return [ el( C.TextareaControl, { key: 'qs', label: __( 'One per line: name or name=value', 'xaviercode-content-blocks' ), value: c.query_string || '', onChange: function ( x ) { upd( 'query_string', x ); } } ), el( C.SelectControl, { key: 'm', label: __( 'Match', 'xaviercode-content-blocks' ), value: c.match || 'any', options: pairs( [ [ 'any', __( 'any of them', 'xaviercode-content-blocks' ) ], [ 'all', __( 'all of them', 'xaviercode-content-blocks' ) ] ] ), onChange: function ( x ) { upd( 'match', x ); } } ), vis ];
			case 'dateRange':
				return [ text( 'start_date', __( 'From (YYYY-MM-DD HH:MM, this website\'s time)', 'xaviercode-content-blocks' ) ), text( 'end_date', __( 'To', 'xaviercode-content-blocks' ) ), vis ];
			case 'timeRecurring':
				return [ text( 'start_time', __( 'From (HH:MM)', 'xaviercode-content-blocks' ) ), text( 'end_time', __( 'To (HH:MM)', 'xaviercode-content-blocks' ) ), vis ];
			case 'dateRecurring':
				return DAYS.map( function ( day ) {
					return el( C.CheckboxControl, { key: day, label: day, checked: ( c.days || [] ).indexOf( day ) >= 0, onChange: function ( on ) {
						var list = ( c.days || [] ).filter( function ( x ) { return x !== day; } );
						if ( on ) { list.push( day ); }
						upd( 'days', list );
					} } );
				} ).concat( [ vis ] );
			case 'screenSize':
				return [ 'mobile', 'tablet', 'desktop' ].map( function ( s ) {
					return el( C.CheckboxControl, { key: s, label: s, checked: ( c.screen_sizes || [] ).indexOf( s ) >= 0, onChange: function ( on ) {
						var list = ( c.screen_sizes || [] ).filter( function ( x ) { return x !== s; } );
						if ( on ) { list.push( s ); }
						upd( 'screen_sizes', list );
					} } );
				} );
			case 'loggedInUser':
			case 'loggedOutUser':
				return [];
			default:
				return [ el( 'p', { key: 'kept', className: 'description' }, __( 'Kept as Otter saved it. Checked by the website when it can (see the plugin\'s notes).', 'xaviercode-content-blocks' ) ) ];
		}
	}
	function ConditionsPanel( props ) {
		var groups = Array.isArray( props.value ) ? props.value : [];
		var set = props.onChange;
		var types = pairs( COND_TYPES );
		var copy = function () { return JSON.parse( JSON.stringify( groups ) ); };
		return el( C.PanelBody, { title: __( 'Visibility conditions', 'xaviercode-content-blocks' ), initialOpen: groups.length > 0 },
			el( 'p', { className: 'description' }, __( 'The block shows when every condition of at least one group is met.', 'xaviercode-content-blocks' ) ),
			groups.map( function ( g, gi ) {
				return el( 'div', { key: gi, className: 'xaviercode-legacy-cond-group' },
					el( 'strong', null, __( 'Group', 'xaviercode-content-blocks' ) + ' ' + ( gi + 1 ) ),
					g.map( function ( c, ci ) {
						var upd = function ( k, v ) { var n = copy(); n[ gi ][ ci ][ k ] = v; set( n ); };
						var known = types.some( function ( t ) { return t.value === c.type; } );
						return el( 'div', { key: ci, className: 'xaviercode-legacy-cond' },
							el( C.SelectControl, { label: __( 'Condition', 'xaviercode-content-blocks' ), value: c.type || '', options: known ? types : types.concat( [ { value: c.type, label: c.type } ] ), onChange: function ( x ) { var n = copy(); n[ gi ][ ci ] = { type: x }; set( n ); } } ),
							conditionFields( c, upd ),
							el( C.Button, { variant: 'link', isDestructive: true, onClick: function () { var n = copy(); n[ gi ].splice( ci, 1 ); if ( ! n[ gi ].length ) { n.splice( gi, 1 ); } set( n ); } }, __( 'Remove condition', 'xaviercode-content-blocks' ) )
						);
					} ),
					el( C.Button, { variant: 'secondary', onClick: function () { var n = copy(); n[ gi ].push( { type: 'loggedInUser' } ); set( n ); } }, __( 'Add condition (and)', 'xaviercode-content-blocks' ) )
				);
			} ),
			el( C.Button, { variant: 'secondary', onClick: function () { var n = copy(); n.push( [ { type: 'loggedInUser' } ] ); set( n ); } }, __( 'Add group (or)', 'xaviercode-content-blocks' ) )
		);
	}

	/* ---------- the blocks ---------- */

	function otterOf( attributes ) {
		var o = attributes.otter;
		return o && 'object' === typeof o && ! Array.isArray( o ) ? o : {};
	}
	function idOf( attributes ) {
		var o = otterOf( attributes );
		if ( o.id ) {
			return o.id;
		}
		var d = attributes.xaviercode || {};
		var h = 'wrap' === d.kind ? d.open : d.html;
		var m = /\sid="([^"]*)"/i.exec( h || '' );
		return m ? m[ 1 ] : '';
	}
	function newId( name ) {
		var hex = Math.random().toString( 16 ).slice( 2, 10 );
		while ( hex.length < 8 ) { hex += '0'; }
		return 'wp-block-themeisle-blocks-' + OTTER[ name ] + '-' + hex;
	}
	// Give a copied block its own id (in the HTML, its classes and its settings), as Otter does on duplicate.
	function withId( name, attributes, id ) {
		var old = idOf( attributes );
		var d = Object.assign( {}, attributes.xaviercode || {} );
		var swap = function ( h ) { return old ? String( h || '' ).split( old ).join( id ) : h; };
		if ( 'wrap' === d.kind ) {
			d.open = swap( d.open );
		} else {
			d.html = swap( d.html );
		}
		return { xaviercode: d, otter: Object.assign( {}, otterOf( attributes ), { id: id } ) };
	}
	function idUsedElsewhere( clientId, id ) {
		if ( ! id ) {
			return false;
		}
		var found = false;
		( function walk( blocks ) {
			blocks.forEach( function ( b ) {
				if ( b.clientId !== clientId && 0 === b.name.indexOf( 'xaviercode/legacy-' ) && idOf( b.attributes ) === id ) {
					found = true;
				}
				if ( b.innerBlocks ) { walk( b.innerBlocks ); }
			} );
		} )( data.select( 'core/block-editor' ).getBlocks() );
		return found;
	}

	function IdNote( attributes ) {
		var id = idOf( attributes );
		return id ? el( 'p', { className: 'description' }, __( 'Id on the page (its CSS rules start with #id):', 'xaviercode-content-blocks' ) + ' ' + id ) : null;
	}

	// Settings panels, live CSS preview and the id rules, shared by every block.
	function useLegacy( props ) {
		var name = props.name;
		var a = props.attributes;
		var o = otterOf( a );
		var st = useState( null );
		var css = st[ 0 ];
		var setCss = st[ 1 ];
		var tt = useState( false );
		var touched = tt[ 0 ];
		var setTouched = tt[ 1 ];

		// A copy (duplicate, paste, reusable converted) gets its own id.
		useEffect( function () {
			var id = idOf( a );
			if ( ! id || idUsedElsewhere( props.clientId, id ) ) {
				quietly();
				props.setAttributes( withId( name, a, newId( name ) ) );
				setTouched( true );
			}
		}, [] );

		// Preview: Otter's CSS for the edited settings.
		useEffect( function () {
			if ( ! touched || ! wp.apiFetch ) {
				return;
			}
			var t = setTimeout( function () {
				wp.apiFetch( { path: '/xaviercode-content-blocks/v1/legacy-css', method: 'POST', data: { name: name, attrs: o } } ).then( function ( r ) { setCss( r && r.css ? r.css : '' ); } ).catch( function () {} );
			}, 250 );
			return function () { clearTimeout( t ); };
		}, [ touched, JSON.stringify( o ) ] );

		var setOtter = function ( key, value ) {
			var n = Object.assign( {}, o );
			if ( undefined === value ) {
				delete n[ key ];
			} else {
				n[ key ] = value;
			}
			var f = null;
			( PANELS[ name ] || [] ).forEach( function ( p ) { p.fields.forEach( function ( x ) { if ( x.k === key ) { f = x; } } ); } );
			if ( 'xaviercode/legacy-section' === name && 'columns' === key ) {
				n.layout = 'equal';
			}
			var d = a.xaviercode || {};
			if ( ( f && f.markup ) || 'className' === key ) {
				d = applyMarkup( name, Object.assign( {}, d, { prevClass: o.className } ), n, key, value, props.clientId );
				delete d.prevClass;
			}
			props.setAttributes( { otter: n, xaviercode: d } );
			setTouched( true );
			if ( 'xaviercode/legacy-section' === name && 'columns' === key ) {
				syncColumns( props.clientId, parseInt( value, 10 ) || 1 );
			}
		};

		var panels = ( PANELS[ name ] || [] ).map( function ( p, i ) {
			return el( C.PanelBody, { key: p.title, title: p.title, initialOpen: 0 === i },
				p.fields.map( function ( f ) {
					return el( Field, { key: f.k, f: f, value: o[ f.k ], otter: o, onChange: function ( v ) { setOtter( f.k, v ); } } );
				} )
			);
		} );
		panels.push( el( C.PanelBody, { key: 'adv', title: __( 'Advanced', 'xaviercode-content-blocks' ), initialOpen: false },
			IdNote( a ),
			el( C.TextControl, { label: __( 'Additional CSS class(es)', 'xaviercode-content-blocks' ), value: o.className || '', onChange: function ( v ) { setOtter( 'className', v || undefined ); } } )
		) );
		if ( cfg.conditions ) {
			panels.push( el( ConditionsPanel, { key: 'cond', value: o.otterConditions, onChange: function ( v ) { setOtter( 'otterConditions', v && v.length ? v : [] ); } } ) );
		}
		var editorId = 'block-' + props.clientId;
		var source = null !== css ? css : ( cfg.pageCss || '' );
		var style = el( 'style', null, scopedCss( source, idOf( a ), editorId ) + ( null !== css ? scopedCss( source, idOf( a ), idOf( a ) ) : '' ) );
		return { panels: panels, style: style, otter: o };
	}

	// Columns count: add or remove trailing columns, as Otter does.
	function syncColumns( clientId, n ) {
		var sel = data.select( 'core/block-editor' );
		var dis = data.dispatch( 'core/block-editor' );
		var kids = sel.getBlocks( clientId );
		if ( kids.length < n ) {
			var add = [];
			for ( var i = kids.length; i < n; i++ ) {
				var id = newId( 'xaviercode/legacy-column' );
				add.push( wp.blocks.createBlock( 'xaviercode/legacy-column', {
					xaviercode: { kind: 'wrap', open: '<div id="' + id + '" class="wp-block-themeisle-blocks-advanced-column">', close: '</div>' },
					otter: { id: id, columnWidth: String( Math.round( 10000 / n ) / 100 ) }
				} ) );
			}
			dis.insertBlocks( add, kids.length, clientId, false );
		} else if ( kids.length > n ) {
			dis.removeBlocks( kids.slice( n ).map( function ( b ) { return b.clientId; } ), false );
		}
		sel.getBlocks( clientId ).forEach( function ( b ) {
			var o = Object.assign( {}, otterOf( b.attributes ), { columnWidth: String( Math.round( 10000 / n ) / 100 ) } );
			dis.updateBlockAttributes( b.clientId, { otter: o } );
		} );
	}

	function wrapEdit( props ) {
		var d = props.attributes.xaviercode || {};
		var L = useLegacy( props );
		var blockProps = be.useBlockProps();
		var inner = el( be.InnerBlocks, {
			templateLock: false,
			allowedBlocks: 'xaviercode/legacy-section' === props.name ? [ 'xaviercode/legacy-column' ] : undefined,
			renderAppender: 'xaviercode/legacy-section' === props.name ? false : undefined
		} );
		var tree = wrapToElements( d.open || '<div>', d.close || '</div>', inner, blockProps );
		return el( Fragment, null,
			el( be.InspectorControls, null, L.panels,
				el( C.PanelBody, { title: __( 'Layout HTML', 'xaviercode-content-blocks' ), initialOpen: false },
					el( C.TextareaControl, {
						label: __( 'Opening HTML (advanced)', 'xaviercode-content-blocks' ),
						help: __( 'Classes and the id here decide the layout. Keep the tags balanced with the closing HTML.', 'xaviercode-content-blocks' ),
						value: d.open || '',
						onChange: function ( v ) { props.setAttributes( { xaviercode: Object.assign( {}, d, { open: v } ) } ); }
					} ),
					el( C.TextareaControl, {
						label: __( 'Closing HTML (advanced)', 'xaviercode-content-blocks' ),
						value: d.close || '',
						onChange: function ( v ) { props.setAttributes( { xaviercode: Object.assign( {}, d, { close: v } ) } ); }
					} )
				)
			),
			L.style,
			tree
		);
	}

	function htmlEdit( props ) {
		var d = props.attributes.xaviercode || {};
		var html = d.html || '';
		var L = useLegacy( props );
		var blockProps = be.useBlockProps();
		var set = function ( v ) { props.setAttributes( { xaviercode: Object.assign( {}, d, { html: v } ) } ); };
		var name = props.name;
		var controls = [];
		var canvas;

		if ( 'xaviercode/legacy-heading' === name && headingParts( html ) ) {
			var hp = headingParts( html );
			var t = firstTag( html );
			var hdoc = new window.DOMParser().parseFromString( '<body>' + t.open + '</' + t.tag + '></body>', 'text/html' ).body.firstElementChild;
			var own = attrsToProps( hdoc );
			var hprops = Object.assign( {}, own, blockProps );
			hprops.className = [ own.className, blockProps.className ].filter( Boolean ).join( ' ' );
			canvas = el( be.RichText, Object.assign( {}, hprops, {
				tagName: hp.tag,
				value: hp.text,
				allowedFormats: [ 'core/bold', 'core/italic', 'core/link', 'core/strikethrough', 'core/text-color', 'core/subscript', 'core/superscript' ],
				onChange: function ( v ) { var p = headingParts( html ); set( p.before + v + p.after ); }
			} ) );
		} else {
			if ( /<a\b/i.test( html ) ) {
				controls.push( el( C.TextControl, { key: 'url', label: __( 'Link', 'xaviercode-content-blocks' ), type: 'url', value: getHref( html ), onChange: function ( v ) { set( setHref( html, v ) ); } } ) );
				controls.push( el( C.ToggleControl, { key: 'tab', label: __( 'Open in a new tab', 'xaviercode-content-blocks' ), checked: getNewTab( html ), onChange: function ( v ) {
					props.setAttributes( { xaviercode: Object.assign( {}, d, { html: setNewTab( html, v ) } ), otter: Object.assign( {}, L.otter, { newTab: !! v } ) } );
				} } ) );
			} else if ( 'xaviercode/legacy-icon' === name ) {
				controls.push( el( C.TextControl, { key: 'url', label: __( 'Link', 'xaviercode-content-blocks' ), type: 'url', value: '', onChange: function ( v ) {
					props.setAttributes( { xaviercode: Object.assign( {}, d, { html: setIconLink( html, v, false ) } ), otter: Object.assign( {}, L.otter, { link: v } ) } );
				} } ) );
			}
			if ( 'xaviercode/legacy-icon' === name && /<a\b/i.test( html ) ) {
				controls.push( el( C.Button, { key: 'unlink', variant: 'link', onClick: function () {
					var o = Object.assign( {}, L.otter ); delete o.link; delete o.newTab;
					props.setAttributes( { xaviercode: Object.assign( {}, d, { html: setIconLink( html, '', false ) } ), otter: o } );
				} }, __( 'Remove link', 'xaviercode-content-blocks' ) ) );
			}
			if ( null !== getLabel( html ) ) {
				controls.push( el( C.TextControl, { key: 'label', label: __( 'Text', 'xaviercode-content-blocks' ), value: getLabel( html ).replace( /<[^>]+>/g, '' ), onChange: function ( v ) { set( setLabel( html, v.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ) ) ); } } ) );
			}
			if ( null !== getIcon( html ) ) {
				controls.push( el( C.TextControl, { key: 'icon', label: __( 'Icon classes (Font Awesome, e.g. fab fa-facebook-f)', 'xaviercode-content-blocks' ), value: getIcon( html ), onChange: function ( v ) { set( setIcon( html, v ) ); } } ) );
			}
			controls.push( el( C.TextareaControl, { key: 'html', label: __( 'HTML (advanced)', 'xaviercode-content-blocks' ), value: html, onChange: set } ) );
			// The block itself must take clicks (else a button or icon cannot be selected on the page); only the
			// copied HTML inside ignores them, so its links do not navigate away from the editor.
			canvas = el( 'div', blockProps, el( 'div', { className: 'xaviercode-legacy-inert', style: { pointerEvents: 'none' } }, el( RawHTML, null, html ) ) );
		}
		return el( Fragment, null,
			el( be.InspectorControls, null, el( C.PanelBody, { title: LABELS[ name ] }, controls ), L.panels ),
			L.style,
			canvas
		);
	}

	/* ---------- new blocks (Otter's markup) ---------- */

	function template( name ) {
		var id = newId( name );
		switch ( name ) {
			case 'xaviercode/legacy-section':
				return { xaviercode: { kind: 'wrap', open: '<div id="' + id + '" class="wp-block-themeisle-blocks-advanced-columns has-2-columns has-desktop-equal-layout has-tablet-equal-layout has-mobile-collapsedRows-layout has-vertical-unset"><div class="wp-block-themeisle-blocks-advanced-columns-overlay"></div><div class="innerblocks-wrap">', close: '</div></div>' }, otter: { id: id, columns: 2, layout: 'equal', layoutTablet: 'equal', layoutMobile: 'collapsedRows' } };
			case 'xaviercode/legacy-column':
				return { xaviercode: { kind: 'wrap', open: '<div id="' + id + '" class="wp-block-themeisle-blocks-advanced-column">', close: '</div>' }, otter: { id: id, columnWidth: '50' } };
			case 'xaviercode/legacy-heading':
				return { xaviercode: { kind: 'html', html: '<h2 id="' + id + '" class="wp-block-themeisle-blocks-advanced-heading wp-block-themeisle-blocks-advanced-heading-' + id.slice( -8 ) + '">' + __( 'Heading', 'xaviercode-content-blocks' ) + '</h2>' }, otter: { id: id, tag: 'h2' } };
			case 'xaviercode/legacy-buttons':
				return { xaviercode: { kind: 'wrap', open: '<div id="' + id + '" class="wp-block-themeisle-blocks-button-group wp-block-buttons">', close: '</div>' }, otter: { id: id } };
			case 'xaviercode/legacy-button':
				return { xaviercode: { kind: 'html', html: '<div id="' + id + '" class="wp-block-themeisle-blocks-button wp-block-button"><a href="" target="_self" rel="noopener noreferrer" class="wp-block-button__link"><span>' + __( 'Button', 'xaviercode-content-blocks' ) + '</span></a></div>' }, otter: { id: id } };
			default:
				return { xaviercode: { kind: 'html', html: '<div id="' + id + '" class="wp-block-themeisle-blocks-font-awesome-icons"><span class="wp-block-themeisle-blocks-font-awesome-icons-container"><i class="fab fa-themeisle"></i></span></div>' }, otter: { id: id, prefix: 'fab', icon: 'themeisle' } };
		}
	}

	// Changes the editor makes by itself (markup of a new block, a fresh id) join the step that caused them, so one
	// "Undo" takes back an inserted block or a paste, as with WordPress's own blocks.
	function quietly() {
		var d = data.dispatch( 'core/block-editor' );
		if ( d && d.__unstableMarkNextChangeAsNotPersistent ) {
			d.__unstableMarkNextChangeAsNotPersistent();
		}
	}

	// Fresh from the inserter: write Otter's markup first, then edit as usual.
	function FreshEdit( props ) {
		useEffect( function () {
			quietly();
			props.setAttributes( template( props.name ) );
		}, [] );
		return el( 'div', be.useBlockProps(), LABELS[ props.name ] );
	}

	Object.keys( LABELS ).forEach( function ( name ) {
		var settings = {
			apiVersion: 3,
			title: LABELS[ name ],
			icon: ICONS[ name ],
			category: 'design',
			attributes: {
				xaviercode: { type: 'object', default: {} },
				otter: { type: 'object', default: {} }
			},
			supports: { inserter: !! cfg.inserter, html: false, className: false, customClassName: false, reusable: true },
			edit: function ( props ) {
				var d = props.attributes.xaviercode || {};
				if ( ! d.kind ) {
					return el( FreshEdit, props );
				}
				return 'wrap' === d.kind ? el( wrapEdit, props ) : el( htmlEdit, props );
			},
			save: function ( props ) {
				var d = props.attributes.xaviercode || {};
				if ( 'wrap' === d.kind ) {
					return el( Fragment, null, el( RawHTML, null, d.open || '' ), el( be.InnerBlocks.Content ), el( RawHTML, null, d.close || '' ) );
				}
				return el( RawHTML, null, d.html || '' );
			}
		};
		if ( 'xaviercode/legacy-column' === name ) {
			settings.parent = [ 'xaviercode/legacy-section' ];
		}
		if ( 'xaviercode/legacy-button' === name ) {
			settings.parent = [ 'xaviercode/legacy-buttons' ];
		}
		if ( 'xaviercode/legacy-section' === name ) {
			settings.variations = [ 1, 2, 3, 4 ].map( function ( n ) {
				return {
					name: 'cols-' + n,
					title: n + ' ' + __( 'column section (Otter layout)', 'xaviercode-content-blocks' ),
					isDefault: 2 === n,
					attributes: {},
					innerBlocks: Array.apply( null, Array( n ) ).map( function () { return [ 'xaviercode/legacy-column', {} ]; } ),
					scope: [ 'inserter' ]
				};
			} );
		}
		if ( 'xaviercode/legacy-buttons' === name ) {
			settings.variations = [ { name: 'one', title: LABELS[ name ], isDefault: true, innerBlocks: [ [ 'xaviercode/legacy-button', {} ] ], scope: [ 'inserter' ] } ];
		}
		wp.blocks.registerBlockType( name, settings );
	} );

	// Otter's visibility conditions on every other block too (Otter put them on all blocks).
	if ( cfg.conditions && wp.hooks && wp.compose ) {
		wp.hooks.addFilter( 'blocks.registerBlockType', 'xaviercode/legacy-conditions-attr', function ( s, name ) {
			if ( 0 === name.indexOf( 'xaviercode/legacy-' ) || ( s.attributes && s.attributes.otterConditions ) ) {
				return s;
			}
			return Object.assign( {}, s, { attributes: Object.assign( {}, s.attributes, { otterConditions: { type: 'array', default: [] } } ) } );
		} );
		wp.hooks.addFilter( 'editor.BlockEdit', 'xaviercode/legacy-conditions-panel', wp.compose.createHigherOrderComponent( function ( BlockEdit ) {
			return function ( props ) {
				if ( 0 === props.name.indexOf( 'xaviercode/legacy-' ) || ! props.isSelected ) {
					return el( BlockEdit, props );
				}
				return el( Fragment, null,
					el( BlockEdit, props ),
					el( be.InspectorControls, null, el( ConditionsPanel, { value: props.attributes.otterConditions, onChange: function ( v ) { props.setAttributes( { otterConditions: v } ); } } ) )
				);
			};
		}, 'withOtterConditions' ) );
	}

	// Shared with the editor of the other Otter blocks (otter-blocks.js, loaded only when they are switched on).
	window.xaviercodeLegacyLib = {
		wrapToElements: wrapToElements,
		attrsToProps: attrsToProps,
		setClasses: setClasses,
		escAttr: escAttr,
		scopedCss: scopedCss,
		themeColors: themeColors,
		ConditionsPanel: ConditionsPanel,
		quietly: quietly
	};

	// A page that still holds Otter's own blocks: offer the conversion.
	if ( cfg.hasOtterRaw && data.dispatch( 'core/notices' ) ) {
		wp.domReady && wp.domReady( function () {
			data.dispatch( 'core/notices' ).createNotice( 'info', __( 'This page uses Otter layouts. Convert them to Xaviercode blocks to edit them here. The page stays exactly the same for visitors.', 'xaviercode-content-blocks' ), {
				id: 'xaviercode-legacy-convert',
				isDismissible: true,
				actions: [ { label: __( 'Convert this page', 'xaviercode-content-blocks' ), url: cfg.convertUrl } ]
			} );
		} );
	}
} )( window.wp );
