/*!
This file is part of Live Carts for WooCommerce. For copyright and licensing information, please see ../../license/license.txt
*/

(function() {
	function CartsReport(props) {
		var charts = {
			convert_rate: {
				key: 'convert_rate',
				label: wp.i18n.__('Cart conversion rate', 'live-carts-for-woocommerce'),
				type: 'percent'
			},
			abandon_rate: {
				key: 'abandon_rate',
				label: wp.i18n.__('Cart abandonment rate', 'live-carts-for-woocommerce'),
				type: 'percent'
			},
			cart_value: {
				key: 'cart_value',
				label: wp.i18n.__('Average cart value', 'live-carts-for-woocommerce'),
				type: 'currency'
			}
		};
		var selectedChart = props.query && charts[props.query.chart] ? charts[props.query.chart] : charts.convert_rate;
		
		class ReportSummary extends React.Component {
			render() {
				var props = this.props;
				return React.createElement(
					wc.components.SummaryList,
					null,
					function() {	
						return Object.values(charts).map( function(chart) {
							var currentValue = props.summaryData && props.summaryData.totals.primary ? props.summaryData.totals.primary[ chart.key ] : 0;
							var prevValue = props.summaryData && props.summaryData.totals.secondary ? props.summaryData.totals.secondary[ chart.key ] : 0;
							var valueFormat = chart.type === 'percent'
								? function(val) {
									return (Math.round(val * 1000) / 10) + '%';
								  }
								: wc.currency.default().formatAmount;
							return React.createElement(
								wc.components.SummaryNumber,
								{
									key: chart.key,
									href: wc.navigation.getNewPath({ chart: chart.key }),
									value: valueFormat(currentValue),
									prevValue: valueFormat(prevValue),
									delta: wc.number.calculateDelta(currentValue, prevValue),
									label: chart.label,
									prevLabel: wp.i18n.__('Previous period:', 'live-carts-for-woocommerce'),
									selected: (props.query.chart ? props.query.chart : 'convert_rate') === chart.key,
									reverseTrend: chart.isReverseTrend,
									labelTooltipText: chart.labelTooltipText
								}
							);
						} );
					}
				);
			}
		}

		const NinjalyticsIcon = (props = {}) =>
			React.createElement(
				'svg',
				{
					xmlns: 'http://www.w3.org/2000/svg',
					viewBox: '0 0 28.22 20.33',
					width: 26,
					height: 26,
					'aria-hidden': 'true',
					focusable: 'false'
				},
				React.createElement(
					'g',
					null,
					React.createElement('path', { d: 'M16.77,20.33c-1.98,0-3.58-1.61-3.58-3.58s1.61-3.58,3.58-3.58,3.58,1.61,3.58,3.58-1.61,3.58-3.58,3.58ZM16.77,14.84c-1.05,0-1.91.85-1.91,1.91s.85,1.91,1.91,1.91,1.91-.85,1.91-1.91-.85-1.91-1.91-1.91Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M3.58,20.33c-1.98,0-3.58-1.61-3.58-3.58s1.61-3.58,3.58-3.58,3.58,1.61,3.58,3.58-1.61,3.58-3.58,3.58ZM3.58,14.84c-1.05,0-1.91.85-1.91,1.91s.85,1.91,1.91,1.91,1.91-.85,1.91-1.91-.85-1.91-1.91-1.91Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M9.28,11.52c-1.98,0-3.58-1.61-3.58-3.58s1.61-3.58,3.58-3.58,3.58,1.61,3.58,3.58-1.61,3.58-3.58,3.58ZM9.28,6.03c-1.05,0-1.91.85-1.91,1.91s.85,1.91,1.91,1.91,1.91-.85,1.91-1.91-.85-1.91-1.91-1.91Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M23.22,10c-2.76,0-5-2.24-5-5S20.46,0,23.22,0s5,2.24,5,5-2.24,5-5,5ZM23.22,1.68c-1.83,0-3.32,1.49-3.32,3.32s1.49,3.32,3.32,3.32,3.32-1.49,3.32-3.32-1.49-3.32-3.32-3.32Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M18.09,14.84c-.16,0-.33-.05-.47-.14-.38-.26-.48-.78-.22-1.16l3.5-5.17c.26-.38.78-.48,1.16-.22.38.26.48.78.22,1.16l-3.5,5.17c-.16.24-.43.37-.7.37Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M4.63,15.05c-.16,0-.33-.05-.47-.14-.38-.26-.48-.78-.22-1.16l2.79-4.11c.26-.38.78-.48,1.16-.22.38.26.48.78.22,1.16l-2.79,4.11c-.16.24-.43.37-.7.37Z', fill: 'currentColor' }),
					React.createElement('path', { d: 'M14.65,15.18c-.22,0-.45-.09-.61-.26l-3.67-3.89c-.32-.34-.3-.87.04-1.19.34-.32.87-.3,1.19.04l3.67,3.89c.32.34.3.87-.04,1.19-.16.15-.37.23-.57.23Z', fill: 'currentColor' })
				)
			);

		return [
			React.createElement(
				wc.components.ReportFilters,
				{
					query: props.query,
					path: props.path,
					report: 'phplugins-carts',
					filters: [{
						showFilters: function() {
							return false;
						},
					}]
				}
			),
			React.createElement(
				wp.compose.compose(
					wp.data.withSelect( function(sel, props) {
						var settings = sel(wc.data.SETTINGS_STORE_NAME).getSetting('wc_admin', 'wcAdminSettings');
						return {
							summaryData: wc.data.getSummaryNumbers({
								endpoint: 'phplugins-carts',
								query: props.query,
								select: sel,
								filters: [],
								defaultDateRange: settings.woocommerce_default_date_range,
								fields: Object.keys(charts)
							}),
							defaultDateRange: settings.woocommerce_default_date_range
						};
					} )
				)( ReportSummary ),
				{
					charts: charts,
					endpoint: 'phplugins-carts',
					isRequesting: props.isRequesting,
					query: props.query,
					selectedChart: selectedChart,
					filters: []
				}
			),
			React.createElement(
				'div',
				{ id: 'phplugins-live-carts-analytics-ninjalytics-promo' },
				[
					NinjalyticsIcon(),

					React.createElement(
						'span',
						{},
						[
							wp.i18n.__(
								'For more advanced Live Carts reporting (and much more!), check out our free ',
								'live-carts-for-woocommerce'
							),
							React.createElement(
								'strong',
								{},
								wp.i18n.__(
									'Ninjalytics plugin',
									'live-carts-for-woocommerce'
								)
							),
							wp.i18n.__(
								'!',
								'live-carts-for-woocommerce'
							)
						]
					),

					React.createElement(
						'a',
						{
							className: 'button-primary live-carts-ninjalytics-btn',
							href: 'plugin-install.php?s=Ninjalytics&tab=search&type=term'
						},
						wp.i18n.__('More Info', 'live-carts-for-woocommerce')
					)
				]
			)
		];
	}

	wp.hooks.addFilter('woocommerce_admin_reports_list', 'phplugins/liveCarts/wcReportsList', function(reports) {
		reports.push({
			report: 'phplugins-carts',
			title: wp.i18n.__('Carts', 'live-carts-for-woocommerce'),
			component: CartsReport,
			navArgs: {
				id: 'phplugins-carts-analytics'
			}
		});
		return reports;
	});
	
	/** Admin page tabs **/
	
	var STORAGE_KEY = 'phplugins_lc_settings_tab';
	var nav = document.getElementById( 'phplugins-lc-settings-tabs' );
	if ( ! nav ) return;
	var tabs   = nav.querySelectorAll( '.nav-tab' );
	var panels = document.querySelectorAll( '.phplugins-lc-settings-tab' );

	function activate( id ) {
		tabs.forEach( function ( t ) {
			t.classList.toggle( 'nav-tab-active', t.dataset.tab === id );
		} );
		panels.forEach( function ( p ) {
			p.style.display = p.dataset.tabPanel === id ? 'block' : 'none';
		} );
		try { localStorage.setItem( STORAGE_KEY, id ); } catch ( e ) {}
	}

	tabs.forEach( function ( tab ) {
		tab.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			activate( this.dataset.tab );
		} );
	} );

	var saved = null;
	try { saved = localStorage.getItem( STORAGE_KEY ); } catch ( e ) {}
	var valid = Array.from( tabs ).map( function ( t ) { return t.dataset.tab; } );
	activate( valid.indexOf( saved ) !== -1 ? saved : valid[0] );

	// Toggle Cart email source visibility when Track cart emails changes.
	var trackEmailsCb = document.getElementById( 'phplugins_carts_track_cart_emails' );
	var emailSourceWrap = document.getElementById( 'phplugins-lc-email-source-wrap' );
	if ( trackEmailsCb && emailSourceWrap ) {
		trackEmailsCb.addEventListener( 'change', function () {
			emailSourceWrap.hidden = ! this.checked;
		} );
	}

})();

document.addEventListener('DOMContentLoaded', function() {
	var btn = document.getElementById('phplugins-copy-shortcode');
	if (btn) {
		btn.addEventListener('click', function() {
			var text = btn.getAttribute('data-shortcode');
			if (btn.hasAttribute('data-label-copy')) {
				var labelCopy = btn.getAttribute('data-label-copy');
			} else {
				var labelCopy = btn.textContent;
				btn.setAttribute('data-label-copy', labelCopy);
			}
			var labelCopied = btn.getAttribute('data-label-copied');
			navigator.clipboard.writeText(text).then(function() {
				btn.textContent = labelCopied;
				setTimeout(function() { btn.textContent = labelCopy; }, 2000);
			});
		});
	}


	var debugToggle = document.getElementById('phplugins_carts_debug');
	var debugLevelField = document.getElementById('phplugins-carts-debug-level-field');
	if (debugToggle && debugLevelField) {
		debugToggle.addEventListener('change', function() {
			debugLevelField.style.display = debugToggle.checked ? '' : 'none';
		});
	}

	var conversionStatusList = document.getElementById('phplugins-carts-conversion-statuses');
	if (conversionStatusList) {
		var conversionStatusModeToggle = document.getElementById('phplugins_carts_conversion_status_mode');
		var manualConversionStatusSettings = document.getElementById('phplugins-carts-manual-conversion-statuses');
		var conversionStatusBoxes = conversionStatusList.querySelectorAll('input[type="checkbox"]');

		function hasSavedCustomSelection() {
			return Array.prototype.some.call(conversionStatusBoxes, function(box) {
				return box.getAttribute('data-custom-selected') === '1';
			});
		}

		function syncConversionStatusInputs() {
			var isCustom = conversionStatusModeToggle.checked;
			var useCustomSelection = isCustom && hasSavedCustomSelection();

			manualConversionStatusSettings.hidden = !isCustom;
			conversionStatusBoxes.forEach(function(box) {
				box.disabled = !isCustom;
				var selectedAttr = useCustomSelection ? 'data-custom-selected' : 'data-automatic-selected';
				box.checked = box.getAttribute(selectedAttr) === '1';
				if (isCustom && !useCustomSelection) {
					box.setAttribute('data-custom-selected', box.checked ? '1' : '0');
				}
			});
		}

		conversionStatusModeToggle.addEventListener('change', syncConversionStatusInputs);
		conversionStatusBoxes.forEach(function(box) {
			box.addEventListener('change', function() {
				box.setAttribute('data-custom-selected', box.checked ? '1' : '0');
			});
		});
		syncConversionStatusInputs();
	}
});

// Generic dropdown: .berrypress-dropdown-trigger toggles the .berrypress-dropdown-menu in its .berrypress-dropdown wrapper.
(function() {
	function closeAll() {
		document.querySelectorAll('.berrypress-dropdown-menu').forEach(function(menu) {
			menu.classList.add('berrypress-hidden');
		});
		document.querySelectorAll('.berrypress-dropdown-trigger').forEach(function(trigger) {
			trigger.setAttribute('aria-expanded', 'false');
		});
	}

	// position:fixed keeps the menu clear of the table wrapper's overflow:hidden.
	function position(trigger, menu) {
		var padding = 8, gap = 5;
		var t = trigger.getBoundingClientRect();
		menu.style.cssText = 'position:fixed;top:-9999px;left:-9999px;right:auto';
		var m = menu.getBoundingClientRect();
		var top = t.bottom + gap;
		if (top + m.height > window.innerHeight - padding) {
			var above = t.top - m.height - gap;
			top = above >= padding ? above : Math.max(padding, window.innerHeight - m.height - padding);
		}
		var left = Math.max(padding, Math.min(t.right - m.width, window.innerWidth - m.width - padding));
		menu.style.top = top + 'px';
		menu.style.left = left + 'px';
	}

	document.addEventListener('click', function(e) {
		var trigger = e.target.closest('.berrypress-dropdown-trigger');
		if (!trigger) {
			if (!e.target.closest('.berrypress-dropdown')) {
				closeAll();
			}
			return;
		}
		e.preventDefault();
		var menu = trigger.closest('.berrypress-dropdown').querySelector('.berrypress-dropdown-menu');
		var wasOpen = !menu.classList.contains('berrypress-hidden');
		closeAll();
		if (!wasOpen) {
			menu.classList.remove('berrypress-hidden');
			position(trigger, menu);
			trigger.setAttribute('aria-expanded', 'true');
		}
	});

	document.addEventListener('keydown', function(e) {
		if (e.key === 'Escape') {
			closeAll();
		}
	});

	// The menu is position:fixed, so it does not follow its row when the page (or a scroll
	// container) scrolls or the window is resized: close it rather than leave it next to another row.
	function closeIfOpen(e) {
		if (e && e.target && e.target.closest && e.target.closest('.berrypress-dropdown-menu')) {
			return;
		}
		if (document.querySelector('.berrypress-dropdown-menu:not(.berrypress-hidden)')) {
			closeAll();
		}
	}
	window.addEventListener('scroll', closeIfOpen, true); // capture: scroll does not bubble from containers
	window.addEventListener('resize', closeIfOpen);
})();

// Cancel button: closes the <details> it sits in (e.g. the "Add Webhook" form).
document.addEventListener('click', function(e) {
	var cancel = e.target.closest('[data-lc-close-details]');
	if (cancel) {
		cancel.closest('details').removeAttribute('open');
	}
});

// Modals (.berrypress-modal): opened by [data-lc-open-modal="<modal id>"], closed by .berrypress-modal-close or Esc.
// Focus moves into the modal, is kept inside while it is open, and returns to the opener on close.
(function() {
	var FOCUSABLE = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
	var lastTrigger = null;

	function visibleFocusable(modal) {
		return Array.prototype.filter.call(modal.querySelectorAll(FOCUSABLE), function(el) {
			return el.offsetParent !== null;
		});
	}

	function trapTab(e) {
		var modal = document.querySelector('.berrypress-modal.berrypress-active');
		if (!modal || e.key !== 'Tab') {
			return;
		}
		var items = visibleFocusable(modal);
		if (!items.length) {
			return;
		}
		var first = items[0], last = items[items.length - 1];
		if (e.shiftKey && document.activeElement === first) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	}

	function openModal(modal, trigger) {
		lastTrigger = trigger;
		modal.classList.add('berrypress-active');
		var items = visibleFocusable(modal);
		if (items.length) {
			// First real control, not the close button.
			(modal.querySelector('select, input:not([type="hidden"])') || items[0]).focus();
		}
		document.addEventListener('keydown', trapTab);
	}

	function closeModal(modal) {
		modal.classList.remove('berrypress-active');
		document.removeEventListener('keydown', trapTab);
		if (lastTrigger && document.contains(lastTrigger)) {
			lastTrigger.focus();
		}
		lastTrigger = null;
	}

	// "Send recovery email" modal: fill in the cart, nonce, recipient and which emails were already sent.
	function fillRecoveryModal(modal, trigger) {
		var form = modal.querySelector('form');
		if (!form) {
			return;
		}
		if (!trigger.getAttribute('data-cart-id')) {
			// An opener without cart data: don't leave the previous cart's id and nonce in the form.
			form.elements.cart_id.value = '';
			form.elements._wpnonce.value = '';
			return;
		}
		form.elements.cart_id.value = trigger.getAttribute('data-cart-id');
		form.elements._wpnonce.value = trigger.getAttribute('data-nonce') || '';
		form.elements.phplugins_lc_recovery_force.checked = false;
		modal.querySelector('.phplugins-lc-recipient').textContent = trigger.getAttribute('data-recipient') || '';

		var sent = {};
		try {
			sent = JSON.parse(trigger.getAttribute('data-sent') || '{}') || {};
		} catch (err) {
			sent = {};
		}
		var select = form.elements.phplugins_lc_recovery_email_id;
		var unsent = null;
		Array.prototype.forEach.call(select.options, function(option) {
			var title = option.getAttribute('data-title') || option.textContent;
			if (sent[option.value]) {
				option.textContent = title + ' \u2014 ' + wp.i18n.sprintf(wp.i18n.__('sent %s', 'live-carts-for-woocommerce'), sent[option.value]);
			} else {
				option.textContent = title;
				unsent = unsent || option;
			}
		});
		// Preselect the first email that has not been sent yet (all sent: keep the first).
		select.value = (unsent || select.options[0]).value;
		modal._lcSent = sent;
		toggleForceRow(modal);
	}

	// "Send again" only makes sense when the selected email was already sent for this cart.
	function toggleForceRow(modal) {
		var form = modal.querySelector('form');
		var row = modal.querySelector('.phplugins-lc-force-row');
		if (!form || !row) {
			return;
		}
		var wasSent = !!(modal._lcSent && modal._lcSent[form.elements.phplugins_lc_recovery_email_id.value]);
		row.classList.toggle('berrypress-hidden', !wasSent);
		if (!wasSent) {
			form.elements.phplugins_lc_recovery_force.checked = false;
		}
	}

	document.addEventListener('change', function(e) {
		if (e.target.name === 'phplugins_lc_recovery_email_id') {
			toggleForceRow(e.target.closest('.berrypress-modal'));
		}
	});

	document.addEventListener('click', function(e) {
		var opener = e.target.closest('[data-lc-open-modal]');
		if (opener) {
			var modal = document.getElementById(opener.getAttribute('data-lc-open-modal'));
			if (modal) {
				e.preventDefault();
				// Opened from a dropdown item: close the menu, and give focus back to the dropdown's button, since the item is hidden by then.
				var dropdown = opener.closest('.berrypress-dropdown');
				var focusTarget = opener;
				if (dropdown) {
					var menu = dropdown.querySelector('.berrypress-dropdown-menu');
					var menuTrigger = dropdown.querySelector('.berrypress-dropdown-trigger');
					if (menu) {
						menu.classList.add('berrypress-hidden');
					}
					if (menuTrigger) {
						menuTrigger.setAttribute('aria-expanded', 'false');
						focusTarget = menuTrigger;
					}
				}
				fillRecoveryModal(modal, opener);
				openModal(modal, focusTarget);
			}
			return;
		}

		var closer = e.target.closest('.berrypress-modal-close');
		if (closer) {
			closeModal(closer.closest('.berrypress-modal'));
		}
	});

	document.addEventListener('keydown', function(e) {
		if (e.key === 'Escape') {
			var open = document.querySelector('.berrypress-modal.berrypress-active');
			if (open) {
				closeModal(open);
			}
		}
	});
})();

// Copy to clipboard: a [data-lc-copy="<text>"] element (e.g. "Copy recovery link" in the cart list menu) copies its value,
// says so for a moment, then closes the dropdown it sits in.
(function() {
	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		// Plain-http admin screens have no async clipboard API.
		return new Promise(function(resolve, reject) {
			var field = document.createElement('textarea');
			field.value = text;
			field.setAttribute('readonly', '');
			field.style.position = 'fixed';
			field.style.opacity = '0';
			document.body.appendChild(field);
			field.select();
			var ok = false;
			try {
				ok = document.execCommand('copy');
			} catch (err) {
				ok = false;
			}
			document.body.removeChild(field);
			if (ok) {
				resolve();
			} else {
				reject();
			}
		});
	}

	document.addEventListener('click', function(e) {
		var item = e.target.closest('[data-lc-copy]');
		if (!item) {
			return;
		}
		e.preventDefault();
		var label = item.textContent;

		copyText(item.getAttribute('data-lc-copy')).then(function() {
			item.textContent = wp.i18n.__('Copied!', 'live-carts-for-woocommerce');
		}, function() {
			item.textContent = wp.i18n.__('Copy failed', 'live-carts-for-woocommerce');
		}).then(function() {
			setTimeout(function() {
				item.textContent = label;
				var dropdown = item.closest('.berrypress-dropdown');
				if (dropdown) {
					dropdown.querySelector('.berrypress-dropdown-menu').classList.add('berrypress-hidden');
					var trigger = dropdown.querySelector('.berrypress-dropdown-trigger');
					trigger.setAttribute('aria-expanded', 'false');
					trigger.focus();
				}
			}, 900);
		});
	});
})();

// Cart list: a second horizontal scrollbar above the table, kept in sync with the wrapper's own one at the bottom,
// so a wide table can be scrolled without first going to its end. Shown only while the table is wider than the wrapper.
(function() {
	function addTopScrollbar(scroller) {
		var bar = document.createElement('div');
		var spacer = document.createElement('div');
		bar.className = 'phplugins-lc-table-scroll-top';
		// The wrapper below keeps the real, keyboard-reachable scrolling; this is a mouse shortcut to the same thing.
		bar.setAttribute('aria-hidden', 'true');
		bar.hidden = true;
		bar.appendChild(spacer);
		scroller.parentNode.insertBefore(bar, scroller);

		function update() {
			spacer.style.width = scroller.scrollWidth + 'px';
			bar.hidden = scroller.scrollWidth <= scroller.clientWidth;
			bar.scrollLeft = scroller.scrollLeft;
		}

		// Each side copies the other's position; the echo event finds them equal and stops there.
		bar.addEventListener('scroll', function() {
			if (scroller.scrollLeft !== bar.scrollLeft) {
				scroller.scrollLeft = bar.scrollLeft;
			}
		});
		scroller.addEventListener('scroll', function() {
			if (bar.scrollLeft !== scroller.scrollLeft) {
				bar.scrollLeft = scroller.scrollLeft;
			}
		});

		if (window.ResizeObserver) {
			var observer = new ResizeObserver(update);
			observer.observe(scroller);
			if (scroller.firstElementChild) {
				observer.observe(scroller.firstElementChild);
			}
		} else {
			window.addEventListener('resize', update);
		}
		update();
	}

	document.addEventListener('DOMContentLoaded', function() {
		document.querySelectorAll('.phplugins-lc-table-scroll').forEach(addTopScrollbar);
	});
})();
