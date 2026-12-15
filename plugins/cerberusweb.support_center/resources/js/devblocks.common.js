// This portal's own ajax URL prefix, from where this script was loaded (.../resource/... -> .../ajax/)
const scAjaxBase = (function() {
	const src = document.currentScript ? document.currentScript.src : '';
	const idx = src.indexOf('/resource/');
	return idx > -1 ? new URL(src.substring(0, idx) + '/ajax/').href : null;
})();

function ajaxHtmlGet(sel, url) {
	// Only load content from this portal, since the response is inserted as HTML
	let href;

	try {
		href = new URL(url, document.baseURI).href;
	} catch(e) {
		return;
	}

	if(!scAjaxBase || !href.startsWith(scAjaxBase))
		return;

	let xhttp = new XMLHttpRequest();
	let div = document.querySelector(sel);

	if(!div) return;

	div.style.opacity = 0.5;

	xhttp.onreadystatechange = function () {
		if (4 === this.readyState) {
			if (200 === this.status) {
				div.innerHTML = this.responseText;
				div.style.opacity = 1.0;
			}
		}
	};

	xhttp.open('GET', url);
	xhttp.send();
}

function createEvent(name, data) {
	return new CustomEvent(name, {
		detail: data
	});
}