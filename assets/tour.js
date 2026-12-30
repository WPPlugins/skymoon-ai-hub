/* A short guided tour of the plugin screens. Plain JavaScript, no libraries. */
(function () {
	'use strict';
	var data = window.skyaihTour;
	if (!data || !data.steps || !data.steps.length) {
		return;
	}
	var steps = data.steps.filter(function (step) {
		return !step.target || document.querySelector(step.target);
	});
	var at = 0;
	var shade, box, pop, title, text, count, back, next, skip, opener;

	function el(tag, cls, parent) {
		var node = document.createElement(tag);
		if (cls) { node.className = cls; }
		if (parent) { parent.appendChild(node); }
		return node;
	}

	function finish() {
		var body = new window.URLSearchParams({ action: 'skyaih_tour_done', nonce: data.nonce });
		window.fetch(data.ajax, { method: 'POST', credentials: 'same-origin', body: body });
		window.removeEventListener('resize', place);
		document.removeEventListener('keydown', keys, true);
		[shade, box, pop].forEach(function (node) { node.remove(); });
		if (opener && opener.focus) { opener.focus(); }
	}

	function place() {
		var step = steps[at];
		var target = step.target ? document.querySelector(step.target) : null;
		var pad = 6;
		var width = Math.min(340, window.innerWidth - 24);
		pop.style.width = width + 'px';
		if (!target) {
			box.style.display = 'none';
			shade.style.display = 'block';
			pop.style.left = Math.max(12, (window.innerWidth - width) / 2) + 'px';
			pop.style.top = Math.max(12, (window.innerHeight - pop.offsetHeight) / 3) + 'px';
			return;
		}
		shade.style.display = 'none';
		var r = target.getBoundingClientRect();
		box.style.display = 'block';
		box.style.left = (r.left - pad) + 'px';
		box.style.top = (r.top - pad) + 'px';
		box.style.width = (r.width + pad * 2) + 'px';
		box.style.height = (r.height + pad * 2) + 'px';
		var left = r.right + 16;
		var top = r.top + r.height / 2 - pop.offsetHeight / 2;
		if (left + width > window.innerWidth - 12) {
			left = Math.min(Math.max(12, r.left), window.innerWidth - width - 12);
			top = r.bottom + 14;
		}
		top = Math.min(Math.max(12, top), window.innerHeight - pop.offsetHeight - 12);
		pop.style.left = left + 'px';
		pop.style.top = top + 'px';
	}

	function show(index) {
		at = index;
		var step = steps[at];
		title.textContent = step.title;
		text.textContent = step.text;
		count.textContent = data.text.step.replace('%1$d', at + 1).replace('%2$d', steps.length);
		back.hidden = at === 0;
		next.textContent = at === steps.length - 1 ? data.text.finish : data.text.next;
		var target = step.target ? document.querySelector(step.target) : null;
		if (target && target.scrollIntoView) { target.scrollIntoView({ block: 'nearest', inline: 'center' }); }
		place();
		/* A sideways-scrolling menu on phones needs a moment to settle. */
		window.setTimeout(place, 120);
		next.focus();
	}

	function go(by) {
		var to = at + by;
		if (to >= steps.length) { finish(); return; }
		if (to >= 0) { show(to); }
	}

	function keys(event) {
		if (event.key === 'Escape') { event.preventDefault(); finish(); }
		else if (event.key === 'ArrowRight') { go(1); }
		else if (event.key === 'ArrowLeft') { go(-1); }
		else if (event.key === 'Tab') {
			var buttons = [back, next, skip].filter(function (button) { return !button.hidden; });
			var first = buttons[0];
			var last = buttons[buttons.length - 1];
			if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
			else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
		}
	}

	function start() {
		opener = document.activeElement;
		shade = el('div', 'skyaih-tour-shade', document.body);
		box = el('div', 'skyaih-tour-box', document.body);
		pop = el('div', 'skyaih-tour-pop', document.body);
		pop.setAttribute('role', 'dialog');
		pop.setAttribute('aria-modal', 'true');
		pop.setAttribute('aria-labelledby', 'skyaih-tour-title');
		count = el('p', 'skyaih-tour-count', pop);
		title = el('h2', '', pop);
		title.id = 'skyaih-tour-title';
		text = el('p', 'skyaih-tour-text', pop);
		var row = el('div', 'skyaih-tour-row', pop);
		skip = el('button', 'skyaih-tour-skip', row);
		skip.type = 'button';
		skip.textContent = data.text.skip;
		var group = el('span', 'skyaih-tour-buttons', row);
		back = el('button', 'skyaih-tour-back', group);
		back.type = 'button';
		back.textContent = data.text.back;
		next = el('button', 'skyaih-tour-next', group);
		next.type = 'button';
		skip.addEventListener('click', finish);
		back.addEventListener('click', function () { go(-1); });
		next.addEventListener('click', function () { go(1); });
		window.addEventListener('resize', place);
		document.addEventListener('keydown', keys, true);
		show(0);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
}());
