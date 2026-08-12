( function () {
	'use strict';

	const selectedList = document.getElementById( 'msfc-selected-list' );
	const availableList = document.getElementById( 'msfc-available-list' );
	const selectedInput = document.getElementById( 'msfc-selected-ids' );
	const accountSelect = document.getElementById( 'msfc-account-id' );

	if ( ! selectedList || ! availableList || ! selectedInput ) {
		return;
	}

	let draggedCard = null;

	function syncSelectedIds() {
		const ids = Array.from( selectedList.querySelectorAll( '.msfc-media-card' ) )
			.map( ( card ) => card.dataset.mediaId )
			.filter( Boolean );

		selectedInput.value = JSON.stringify( ids );
		selectedList.classList.toggle( 'is-empty', ids.length === 0 );
	}

	function setSelected( card, selected ) {
		const button = card.querySelector( '.msfc-toggle-item' );
		card.classList.toggle( 'is-selected', selected );
		card.draggable = selected;
		button.textContent = selected ? msfcAdmin.remove : msfcAdmin.add;
		( selected ? selectedList : availableList ).appendChild( card );
		syncSelectedIds();
	}

	document.querySelector( '.msfc-picker' ).addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '.msfc-toggle-item' );
		if ( ! button ) {
			return;
		}

		const card = button.closest( '.msfc-media-card' );
		setSelected( card, ! card.classList.contains( 'is-selected' ) );
	} );

	selectedList.addEventListener( 'dragstart', ( event ) => {
		draggedCard = event.target.closest( '.msfc-media-card' );
		if ( draggedCard ) {
			draggedCard.classList.add( 'is-dragging' );
			event.dataTransfer.effectAllowed = 'move';
		}
	} );

	selectedList.addEventListener( 'dragover', ( event ) => {
		event.preventDefault();
		if ( ! draggedCard ) {
			return;
		}

		const sibling = Array.from( selectedList.querySelectorAll( '.msfc-media-card:not(.is-dragging)' ) )
			.find( ( card ) => event.clientY <= card.getBoundingClientRect().top + card.offsetHeight / 2 );
		selectedList.insertBefore( draggedCard, sibling || null );
	} );

	selectedList.addEventListener( 'dragend', () => {
		if ( draggedCard ) {
			draggedCard.classList.remove( 'is-dragging' );
		}
		draggedCard = null;
		syncSelectedIds();
	} );

	if ( accountSelect ) {
		accountSelect.addEventListener( 'change', () => {
			accountSelect.setAttribute( 'aria-busy', 'true' );
			selectedInput.form.requestSubmit();
		} );
	}

	syncSelectedIds();
}() );
