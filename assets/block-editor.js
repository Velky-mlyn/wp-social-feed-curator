( function ( blocks, blockEditor, components, element, i18n ) {
	'use strict';

	var el = element.createElement;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var Placeholder = components.Placeholder;
	var TextControl = components.TextControl;
	var __ = i18n.__;

	blocks.registerBlockType( 'mlyn/social-feed', {
		edit: function ( props ) {
			var control = el( TextControl, {
				label: __( 'Feed ID', 'mlyn-social-feed-curator' ),
				type: 'number',
				min: 0,
				value: props.attributes.feedId,
				onChange: function ( value ) {
					props.setAttributes( { feedId: Math.max( 0, parseInt( value || '0', 10 ) ) } );
				}
			} );

			return el(
				element.Fragment,
				null,
				el( InspectorControls, null, el( PanelBody, { title: __( 'Feed settings', 'mlyn-social-feed-curator' ) }, control ) ),
				el(
					'div',
					useBlockProps(),
					el( Placeholder, {
						icon: 'instagram',
						label: __( 'Mlýn social feed', 'mlyn-social-feed-curator' ),
						instructions: __( 'The curated Instagram feed is rendered on the public page.', 'mlyn-social-feed-curator' )
					}, control )
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.components, window.wp.element, window.wp.i18n );
