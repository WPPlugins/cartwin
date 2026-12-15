/*
 * CartWin: checkout tracking.
 *
 * Works on the classic checkout and on the block checkout. It has no
 * dependencies and never throws: nothing in here may break the checkout.
 */
(function () {
	'use strict';

	var NO_TRACK_COOKIE = 'cartwin_no_track';
	var CONSENT = { email: 'cartwin_consent', phone: 'cartwin_phone_consent' };
	var ADDRESS_KEYS = ['company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'];

	var cfg = window.cartwinParams;
	if (!cfg || !cfg.ajaxUrl || !window.fetch || !window.URLSearchParams || !window.JSON) {
		return;
	}

	var timer = null;
	var observerTimer = null;
	var lastPayload = '';
	var inFlight = false;
	var pending = false;

	/* ------------------------------------------------------------------ *
	 * Reading the form
	 * ------------------------------------------------------------------ */

	function cookie(name) {
		var parts = document.cookie ? document.cookie.split(/;\s*/) : [];
		for (var i = 0; i < parts.length; i++) {
			var pair = parts[i].split('=');
			if (pair[0] === name) {
				return decodeURIComponent(pair[1] || '');
			}
		}
		return '';
	}

	function optedOut() {
		return cookie(NO_TRACK_COOKIE) === '1';
	}

	function field(id) {
		var element = document.getElementById(id);
		if (!element || element.value === null || element.value === undefined) {
			return '';
		}
		return String(element.value).trim();
	}

	function first(idA, idB) {
		return field(idA) || field(idB);
	}

	function checked(id) {
		var element = document.getElementById(id);
		return !!(element && element.checked);
	}

	function address(prefix) {
		var result = {};
		for (var i = 0; i < ADDRESS_KEYS.length; i++) {
			var key = ADDRESS_KEYS[i];
			var value = first(prefix + key, prefix.slice(0, -1) + '-' + key);
			if (value) {
				result[key] = value;
			}
		}
		return result;
	}

	function collect() {
		var data = {};
		var email = first('billing_email', 'email');
		var phone = first('billing_phone', 'billing-phone') || first('shipping_phone', 'shipping-phone');

		if (email && /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) {
			data.email = email;
		}
		if (phone && phone.replace(/\D/g, '').length >= 7) {
			data.phone = phone;
		}
		data.first_name = first('billing_first_name', 'billing-first_name') || first('shipping_first_name', 'shipping-first_name');
		data.last_name = first('billing_last_name', 'billing-last_name') || first('shipping_last_name', 'shipping-last_name');
		data.consent = checked(CONSENT.email);
		data.phone_consent = checked(CONSENT.phone);
		data.billing = address('billing_');
		data.shipping = address('shipping_');
		if (!data.billing.address_1 && data.shipping.address_1) {
			data.billing = data.shipping;
		}
		return data;
	}

	/* ------------------------------------------------------------------ *
	 * Sending
	 * ------------------------------------------------------------------ */

	function send() {
		timer = null;
		if (inFlight) {
			pending = true;
			return;
		}
		if (optedOut()) {
			return;
		}

		var data = collect();
		// Each consent counts for its own channel: a shopper who agreed to texts but not to
		// emails is still captured, by phone only.
		if (cfg.gdpr && !data.consent) {
			delete data.email;
		}
		if (cfg.phoneGdpr && !data.phone_consent) {
			delete data.phone;
		}
		if (!data.email && !data.phone) {
			return;
		}

		var payload = JSON.stringify(data);
		if (payload === lastPayload) {
			return;
		}
		lastPayload = payload;
		inFlight = true;

		var body = new URLSearchParams();
		body.append('cartwin_fields', payload);
		// The nonce the checkout page printed for this script: the server only takes captures that carry it.
		body.append('cartwin_nonce', cfg.nonce || '');

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			// Lets the request of the "place order" click outlive the page it was sent from.
			keepalive: true,
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(done, failed);
	}

	function done() {
		inFlight = false;
		if (pending) {
			pending = false;
			schedule();
		}
	}

	function failed() {
		inFlight = false;
		lastPayload = '';
	}

	function schedule() {
		if (timer) {
			window.clearTimeout(timer);
		}
		timer = window.setTimeout(send, 1000);
	}

	/* ------------------------------------------------------------------ *
	 * Consent box on the block checkout
	 * ------------------------------------------------------------------ */

	function consentRow(id, text) {
		var row = document.createElement('p');
		var label = document.createElement('label');
		var input = document.createElement('input');
		var span = document.createElement('span');
		var link = document.createElement('a');

		row.className = 'cartwin-consent-row';
		input.type = 'checkbox';
		input.id = id;
		input.name = id;
		span.textContent = text;
		link.href = '#';
		link.className = 'cartwin-no-thanks';
		link.textContent = cfg.noThanks;

		label.appendChild(input);
		label.appendChild(span);
		row.appendChild(label);
		row.appendChild(link);

		return row;
	}

	function ensureConsentBox() {
		if ((!cfg.gdpr && !cfg.phoneGdpr) || optedOut() || !document.body) {
			return;
		}
		if (document.getElementById('cartwin_consent_box') || document.getElementById(CONSENT.email) || document.getElementById(CONSENT.phone)) {
			return;
		}
		var emailField = document.getElementById('email');
		if (!emailField) {
			return;
		}
		var anchor = emailField.closest('.wc-block-components-text-input') || emailField.parentElement;
		if (!anchor || !anchor.parentElement) {
			return;
		}

		var box = document.createElement('div');
		box.className = 'cartwin-consent cartwin-consent-blocks';
		box.id = 'cartwin_consent_box';
		if (cfg.gdpr) {
			box.appendChild(consentRow(CONSENT.email, cfg.gdprText));
		}
		if (cfg.phoneGdpr && (document.getElementById('billing-phone') || document.getElementById('shipping-phone'))) {
			box.appendChild(consentRow(CONSENT.phone, cfg.phoneText));
		}
		anchor.parentElement.insertBefore(box, anchor.nextSibling);
	}

	/* ------------------------------------------------------------------ *
	 * Wiring
	 * ------------------------------------------------------------------ */

	function onEdit(event) {
		var target = event.target;
		if (!target || !target.id || optedOut()) {
			return;
		}
		schedule();
	}

	function onClick(event) {
		var target = event.target;
		var link = target && target.closest ? target.closest('.cartwin-no-thanks') : null;
		var button = target && target.closest ? target.closest('.wc-block-components-checkout-place-order-button, #place_order') : null;

		if (link) {
			event.preventDefault();
			var expires = new Date(Date.now() + 365 * 24 * 60 * 60 * 1000).toUTCString();
			document.cookie = NO_TRACK_COOKIE + '=1; path=/; expires=' + expires + '; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
			var boxes = document.querySelectorAll('.cartwin-consent');
			for (var i = 0; i < boxes.length; i++) {
				boxes[i].style.display = 'none';
			}
			if (timer) {
				window.clearTimeout(timer);
			}
			return;
		}
		if (button) {
			// Capture what the shopper typed right before placing the order.
			if (timer) {
				window.clearTimeout(timer);
			}
			send();
		}
	}

	function onSubmit() {
		if (timer) {
			window.clearTimeout(timer);
		}
		send();
	}

	function start() {
		document.addEventListener('input', onEdit, true);
		document.addEventListener('change', onEdit, true);
		document.addEventListener('focusout', onEdit, true);
		document.addEventListener('click', onClick, true);
		document.addEventListener('submit', onSubmit, true);

		// A slow safety poll, like the plugin this one replaced: whatever sits in the fields
		// goes out even when the last keystroke was followed by closing the tab within the
		// debounce second. send() sends nothing while the payload is unchanged.
		window.setInterval(function () {
			if (!optedOut() && !document.hidden) {
				schedule();
			}
		}, 5000);

		ensureConsentBox();
		if (window.MutationObserver && (cfg.gdpr || cfg.phoneGdpr)) {
			new window.MutationObserver(function () {
				if (observerTimer) {
					return;
				}
				observerTimer = window.setTimeout(function () {
					observerTimer = null;
					ensureConsentBox();
				}, 400);
			}).observe(document.body, { childList: true, subtree: true });
		}
	}

	try {
		start();
	} catch (error) {
		// Tracking is optional; the checkout must keep working.
	}
})();
