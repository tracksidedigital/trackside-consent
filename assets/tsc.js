/* Trackside Consent 1.3.1 */
(function () {
	var el = document.getElementById('tsc');
	if (!el) return;

	var name = el.getAttribute('data-cookie') || 'tsc_consent';
	var days = parseInt(el.getAttribute('data-days'), 10) || 180;
	var marketing = el.getAttribute('data-marketing') === '1';
	var analyticsDefault = el.getAttribute('data-analytics-default') === '1';

	window.dataLayer = window.dataLayer || [];
	function gtag() { window.dataLayer.push(arguments); }

	function read() {
		var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
		return m ? m[1] : '';
	}

	function save(value) {
		var d = new Date();
		d.setTime(d.getTime() + days * 864e5);
		document.cookie = name + '=' + value + '; expires=' + d.toUTCString() + '; path=/; SameSite=Lax' +
			(location.protocol === 'https:' ? '; Secure' : '');
	}

	function ads(value) { return marketing ? value : 'denied'; }

	function push(event, value) {
		window.dataLayer.push({ event: event, tsc_analytics: value, tsc_marketing: ads(value) });
	}

	/* Remove Google Analytics cookies when someone withdraws consent. */
	function clearGoogleCookies() {
		var host = location.hostname.replace(/^www\./, '');
		document.cookie.split('; ').forEach(function (c) {
			var n = c.split('=')[0];
			if (/^(_ga|_gid|_gat|_gcl)/.test(n)) {
				['', host, '.' + host].forEach(function (domain) {
					document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (domain ? '; domain=' + domain : '');
				});
			}
		});
	}

	/* Remove Mailchimp for WooCommerce cookies when someone withdraws consent. */
	function clearMailchimpCookies() {
		var host = location.hostname.replace(/^www\./, '');
		document.cookie.split('; ').forEach(function (c) {
			var n = c.split('=')[0];
			if (/^mailchimp_/.test(n)) {
				['', host, '.' + host].forEach(function (domain) {
					document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (domain ? '; domain=' + domain : '');
				});
			}
		});
	}

	/* Switch WooCommerce order attribution (sbjs_* cookies) on or off. Off also removes its cookies. */
	function orderAttribution(allow) {
		var w = window.wc_order_attribution;
		if (w && typeof w.setOrderTracking === 'function') {
			try { w.setOrderTracking(allow); } catch (e) {}
		}
		if (!allow) {
			var host = location.hostname.replace(/^www\./, '');
			document.cookie.split('; ').forEach(function (c) {
				var n = c.split('=')[0];
				if (/^sbjs_/.test(n)) {
					['', host, '.' + host, location.hostname, '.' + location.hostname].forEach(function (domain) {
						document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + (domain ? '; domain=' + domain : '');
					});
				}
			});
		}
	}

	/* Run scripts the plugin held back (type="text/plain" data-tsc-hold) once consent is given. */
	function release() {
		orderAttribution(true);
		if (window.mailchimp_public_data) window.mailchimp_public_data.allowed_to_set_cookies = true;
		document.querySelectorAll('script[type="text/plain"][data-tsc-hold]').forEach(function (held) {
			var s = document.createElement('script');
			for (var i = 0; i < held.attributes.length; i++) {
				var a = held.attributes[i];
				if (a.name !== 'type' && a.name !== 'data-tsc-hold') s.setAttribute(a.name, a.value);
			}
			s.text = held.text;
			held.parentNode.replaceChild(s, held);
		});
	}

	function show() { el.hidden = false; }
	function hide() { el.hidden = true; }

	var saved = read();
	if (saved === 'granted' || saved === 'denied') {
		push('tsc_consent_ready', saved);
		if (saved === 'granted') release();
	} else {
		show();
	}

	el.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-tsc]');
		if (!btn) return;
		var value = btn.getAttribute('data-tsc') === 'granted' ? 'granted' : 'denied';
		var previous = read();
		save(value);
		gtag('consent', 'update', {
			analytics_storage: value,
			ad_storage: ads(value),
			ad_user_data: ads(value),
			ad_personalization: ads(value)
		});
		push('tsc_consent_update', value);
		if (value === 'granted') release();
		if (value === 'denied') {
			if (window.mailchimp_public_data) window.mailchimp_public_data.allowed_to_set_cookies = false;
			clearMailchimpCookies();
			orderAttribution(false);
			if (previous === 'granted' || analyticsDefault) clearGoogleCookies();
		}
		hide();
	});

	/* Any link to #cookie-settings reopens the banner. */
	document.addEventListener('click', function (e) {
		var link = e.target.closest('a[href$="#cookie-settings"]');
		if (!link) return;
		e.preventDefault();
		show();
		var first = el.querySelector('[data-tsc]');
		if (first) first.focus();
	});
})();
