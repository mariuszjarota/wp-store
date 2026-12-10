/**
 * WP-Store administration loading and source selection interactions.
 *
 * @package WP_Store
 */

document.addEventListener(
	'DOMContentLoaded',
	function () {
		document.querySelectorAll( '.wp-store form' ).forEach(
			function (form) {
				form.addEventListener(
					'submit',
					function () {
						form.classList.add( 'is-processing' );
						var button = form.querySelector( '[type=submit]' );
						if (button && ! button.disabled) {
							button.disabled = true;
							button.setAttribute( 'aria-busy','true' );
							var label = button.tagName === 'INPUT' ? button.value : button.textContent;
							if (button.tagName === 'INPUT') {
								button.value = 'Przetwarzanie…';} else {
												button.textContent = 'Przetwarzanie…';}
								var spinner       = document.createElement( 'span' );
								spinner.className = 'wp-store-loading';
								spinner.setAttribute( 'aria-label','Ładowanie' );
								button.insertAdjacentElement( 'afterend',spinner );
						}
					}
				);
			}
		);
		document.querySelectorAll( '.wp-store-pin-form select' ).forEach(
			function (select) {
				select.addEventListener(
					'change',
					function () {
						var option = select.options[select.selectedIndex];
						var form   = select.closest( 'form' );
						var repo   = form ? form.querySelector( 'input[name=repo]' ) : null;
						if (repo && option) {
							repo.value = option.getAttribute( 'data-repo' ) || repo.value;}
					}
				);
			}
		);
	}
);
