/**
 * Xaviercode AI-Friendly Content Blocks: the editing side of the three blocks.
 *
 * Plain JavaScript with no build step. What visitors see is drawn by PHP (includes/); the
 * comparison table and the breadcrumb show that same server output as their preview here.
 */
( function ( wp, settings ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var registerBlockType = wp.blocks.registerBlockType;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PlainText = wp.blockEditor.PlainText;
	var components = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var DOMAIN = 'xaviercode-content-blocks';

	var limits = ( settings && settings.summaryWords ) || { min: 40, max: 80 };

	/** Drawn entirely by the server, so nothing is saved into the post but the block's settings. */
	function save() {
		return null;
	}

	function countWords( text ) {
		var trimmed = String( text || '' ).trim();
		return trimmed ? trimmed.split( /\s+/ ).length : 0;
	}

	/** Server preview. POST keeps long tables out of the address. */
	function preview( name, attributes, postId ) {
		if ( ! ServerSideRender ) {
			return null;
		}
		var args = { block: name, attributes: attributes, httpMethod: 'POST' };
		if ( postId ) {
			args.urlQueryArgs = { post_id: postId };
		}
		return el( ServerSideRender, args );
	}

	/* ------------------------------------------------------------------ Short Summary */

	registerBlockType( 'xaviercode/summary', {
		edit: function ( props ) {
			var text = props.attributes.text || '';
			var count = countWords( text );
			var warn = count > 0 && ( count < limits.min || count > limits.max );
			var status;

			if ( ! count ) {
				/* translators: 1: fewest words, 2: most words */
				status = sprintf( __( 'Aim for %1$d to %2$d words.', DOMAIN ), limits.min, limits.max );
			} else if ( count < limits.min ) {
				/* translators: 1: number of words, 2: fewest words, 3: most words */
				status = sprintf( _n( '%1$d word. Summaries of %2$d to %3$d words work best.', '%1$d words. Summaries of %2$d to %3$d words work best.', count, DOMAIN ), count, limits.min, limits.max );
			} else if ( count > limits.max ) {
				/* translators: 1: number of words, 2: most words */
				status = sprintf( __( '%1$d words. Only the first %2$d are shown on the page.', DOMAIN ), count, limits.max );
			} else {
				/* translators: %d: number of words */
				status = sprintf( _n( '%d word. Good length.', '%d words. Good length.', count, DOMAIN ), count );
			}

			return el(
				'div',
				useBlockProps( { className: 'xaviercode-summary' } ),
				el( PlainText, {
					className: 'xaviercode-summary__input',
					value: text,
					placeholder: __( 'Write a short summary that answers the main question of this page…', DOMAIN ),
					'aria-label': __( 'Summary', DOMAIN ),
					onChange: function ( value ) {
						props.setAttributes( { text: value } );
					},
				} ),
				props.isSelected
					? el( 'p', { className: 'xaviercode-summary__meter' + ( warn ? ' is-warning' : '' ), 'aria-live': 'polite' }, status )
					: null
			);
		},
		save: save,
	} );

	/* --------------------------------------------------------------- Comparison Table */

	function blank( n ) {
		var cells = [];
		for ( var i = 0; i < n; i++ ) {
			cells.push( '' );
		}
		return cells;
	}

	function tableHasText( headers, rows ) {
		return headers.join( '' ).trim() !== '' || rows.some( function ( row ) {
			return row.join( '' ).trim() !== '';
		} );
	}

	registerBlockType( 'xaviercode/comparison-table', {
		edit: function ( props ) {
			var a = props.attributes;
			var headers = Array.isArray( a.headers ) && a.headers.length ? a.headers.slice() : blank( 2 );
			var columns = headers.length;
			var rows = ( Array.isArray( a.rows ) ? a.rows : [] ).map( function ( row ) {
				row = Array.isArray( row ) ? row.slice( 0, columns ) : [];
				while ( row.length < columns ) {
					row.push( '' );
				}
				return row;
			} );
			var blockProps = useBlockProps( { className: 'xaviercode-comparison-editor' } );

			if ( ! props.isSelected && tableHasText( headers, rows ) ) {
				return el( 'div', blockProps, preview( 'xaviercode/comparison-table', a ) );
			}

			function setTable( nextHeaders, nextRows ) {
				props.setAttributes( { headers: nextHeaders, rows: nextRows } );
			}
			function setHeader( column, value ) {
				var next = headers.slice();
				next[ column ] = value;
				setTable( next, rows );
			}
			function setCell( row, column, value ) {
				var next = rows.map( function ( r ) {
					return r.slice();
				} );
				next[ row ][ column ] = value;
				setTable( headers, next );
			}
			function addRow() {
				setTable( headers, rows.concat( [ blank( columns ) ] ) );
			}
			function removeRow( index ) {
				setTable( headers, rows.filter( function ( r, i ) {
					return i !== index;
				} ) );
			}
			function addColumn() {
				setTable( headers.concat( [ '' ] ), rows.map( function ( r ) {
					return r.concat( [ '' ] );
				} ) );
			}
			function removeColumn( index ) {
				if ( columns < 2 ) {
					return;
				}
				function without( list ) {
					return list.filter( function ( v, i ) {
						return i !== index;
					} );
				}
				setTable( without( headers ), rows.map( without ) );
			}

			// A cell grows to show all its text; it stays one line of data, so Enter adds nothing.
			function input( value, label, onChange, placeholder ) {
				return el( PlainText, {
					className: 'xaviercode-comparison-editor__input',
					value: value,
					placeholder: placeholder || '',
					'aria-label': label,
					onKeyDown: function ( event ) {
						if ( 'Enter' === event.key ) {
							event.preventDefault();
						}
					},
					onChange: function ( text ) {
						onChange( String( text ).replace( /[\r\n]+/g, ' ' ) );
					},
				} );
			}

			var head = el(
				'tr',
				null,
				headers.map( function ( heading, c ) {
					return el(
						'th',
						{ key: 'h' + c, scope: 'col' },
						input(
							heading,
							/* translators: %d: column number */
							sprintf( __( 'Heading of column %d', DOMAIN ), c + 1 ),
							function ( value ) {
								setHeader( c, value );
							},
							0 === c ? __( 'Feature', DOMAIN ) : __( 'Option', DOMAIN )
						),
						columns > 1
							? el( components.Button, {
								className: 'xaviercode-comparison-editor__remove',
								icon: 'no-alt',
								/* translators: %d: column number */
								label: sprintf( __( 'Remove column %d', DOMAIN ), c + 1 ),
								onClick: function () {
									removeColumn( c );
								},
							} )
							: null
					);
				} ),
				el( 'th', { className: 'xaviercode-comparison-editor__tools', 'aria-hidden': 'true' } )
			);

			var body = rows.map( function ( row, r ) {
				return el(
					'tr',
					{ key: 'r' + r },
					row.map( function ( cell, c ) {
						return el(
							'td',
							{ key: 'c' + c },
							input(
								cell,
								/* translators: 1: row number, 2: column number */
								sprintf( __( 'Row %1$d, column %2$d', DOMAIN ), r + 1, c + 1 ),
								function ( value ) {
									setCell( r, c, value );
								}
							)
						);
					} ),
					el(
						'td',
						{ className: 'xaviercode-comparison-editor__tools' },
						el( components.Button, {
							className: 'xaviercode-comparison-editor__remove',
							icon: 'trash',
							/* translators: %d: row number */
							label: sprintf( __( 'Remove row %d', DOMAIN ), r + 1 ),
							onClick: function () {
								removeRow( r );
							},
						} )
					)
				);
			} );

			return el(
				'div',
				blockProps,
				el( components.TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					label: __( 'Caption', DOMAIN ),
					help: __( 'Says what is being compared. Shown above the table.', DOMAIN ),
					value: a.caption || '',
					onChange: function ( value ) {
						props.setAttributes( { caption: value } );
					},
				} ),
				el(
					'div',
					{ className: 'xaviercode-comparison-editor__scroll' },
					el( 'table', { className: 'xaviercode-comparison-editor__grid' }, el( 'thead', null, head ), el( 'tbody', null, body ) )
				),
				el(
					'div',
					{ className: 'xaviercode-comparison-editor__actions' },
					el( components.Button, { variant: 'secondary', onClick: addRow }, __( 'Add row', DOMAIN ) ),
					el( components.Button, { variant: 'secondary', onClick: addColumn }, __( 'Add column', DOMAIN ) )
				),
				el(
					'p',
					{ className: 'xaviercode-comparison-editor__help' },
					__( 'The first column names each row. Click outside the block to see it as visitors will.', DOMAIN )
				)
			);
		},
		save: save,
	} );

	/* --------------------------------------------------------------- Breadcrumb Trail */

	registerBlockType( 'xaviercode/breadcrumb', {
		edit: function ( props ) {
			var a = props.attributes;
			var source = 'custom' === a.source ? 'custom' : 'auto';
			var items = Array.isArray( a.items ) ? a.items : [];
			var postId = props.context && 'number' === typeof props.context.postId ? props.context.postId : 0;

			function setItems( next ) {
				props.setAttributes( { items: next } );
			}
			function setItem( index, key, value ) {
				setItems( items.map( function ( item, i ) {
					var copy = { label: item && item.label ? item.label : '', url: item && item.url ? item.url : '' };
					if ( i === index ) {
						copy[ key ] = value;
					}
					return copy;
				} ) );
			}

			var list = items.map( function ( item, i ) {
				return el(
					'div',
					{ key: i, className: 'xaviercode-breadcrumb-editor__item' },
					el( components.TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						/* translators: %d: position in the trail */
						label: sprintf( __( 'Step %d text', DOMAIN ), i + 1 ),
						value: ( item && item.label ) || '',
						onChange: function ( value ) {
							setItem( i, 'label', value );
						},
					} ),
					el( components.TextControl, {
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
						label: __( 'Links to', DOMAIN ),
						help: i === items.length - 1 ? __( 'Usually left empty for the last step: it is the page itself.', DOMAIN ) : '',
						type: 'url',
						value: ( item && item.url ) || '',
						onChange: function ( value ) {
							setItem( i, 'url', value );
						},
					} ),
					el(
						components.Button,
						{
							variant: 'link',
							isDestructive: true,
							onClick: function () {
								setItems( items.filter( function ( x, j ) {
									return j !== i;
								} ) );
							},
						},
						__( 'Remove this step', DOMAIN )
					)
				);
			} );

			var panel = el(
				components.PanelBody,
				{ title: __( 'Trail', DOMAIN ) },
				el( components.SelectControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					label: __( 'Build the trail', DOMAIN ),
					value: source,
					options: [
						{ value: 'auto', label: __( 'Automatically from the page', DOMAIN ) },
						{ value: 'custom', label: __( 'From my own list', DOMAIN ) },
					],
					onChange: function ( value ) {
						var next = { source: value };
						if ( 'custom' === value && ! items.length ) {
							next.items = [ { label: __( 'Home', DOMAIN ), url: ( settings && settings.homeUrl ) || '/' }, { label: '', url: '' } ];
						}
						props.setAttributes( next );
					},
				} ),
				'custom' === source
					? el(
						Fragment,
						null,
						list,
						el(
							components.Button,
							{
								variant: 'secondary',
								onClick: function () {
									setItems( items.concat( [ { label: '', url: '' } ] ) );
								},
							},
							__( 'Add a step', DOMAIN )
						)
					)
					: el( 'p', { className: 'components-base-control__help' }, __( 'Home, then the parent pages or the category, then the page itself.', DOMAIN ) )
			);

			return el(
				Fragment,
				null,
				el( InspectorControls, null, panel ),
				el( 'div', useBlockProps(), preview( 'xaviercode/breadcrumb', a, postId ) )
			);
		},
		save: save,
	} );
} )( window.wp, window.xaviercodeContentBlocks );
