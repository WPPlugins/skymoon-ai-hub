/* Appearance screen: colour themes and a live preview of the chat. */
(function () {
	'use strict';
	var target = document.getElementById('skyaih-preview');
	if (!target || !window.skyaihPreview) {
		return;
	}
	target.inert = true;

	function field(key) {
		return document.getElementById('skyaih-' + key);
	}

	function value(key) {
		var input = document.querySelector('[name="skyaih_settings[' + key + ']"]:checked') || field(key);
		return input ? input.value : '';
	}

	function luminance(hex) {
		return [1, 3, 5].reduce(function (sum, at, i) {
			var c = parseInt(hex.slice(at, at + 2), 16) / 255;
			c = c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
			return sum + [0.2126, 0.7152, 0.0722][i] * c;
		}, 0);
	}

	function draw() {
		var config = Object.assign({}, window.skyaihPreviewBase);
		config.title = field('title').value || 'Ask us';
		config.greeting = field('greeting').value;
		config.color = field('color').value;
		config.color2 = field('color2').value;
		config.suggestions = field('suggestions').value.split('\n').map(function (line) {
			return line.trim();
		}).filter(Boolean).slice(0, 4);
		config.popup = document.querySelector('[name="skyaih_settings[popup_enabled]"]').checked ? field('popup_text').value : '';
		config.status = value('subtitle');
		config.placeholder = value('placeholder');
		config.theme = value('theme');
		config.header = value('header_style');
		config.corners = value('corners');
		config.logo = value('logo');
		config.position = value('position');
		config.launcher = value('launcher_style');
		config.launcherLabel = value('launcher_label');
		config.launcherIcon = value('launcher_icon');
		config.size = value('launcher_size');
		config.poweredBy = document.querySelector('[name="skyaih_settings[powered_by]"]').checked;
		var weak = [config.color, config.color2].some(function (c) { return 1.05 / (luminance(c) + 0.05) < 3.5; });
		document.getElementById('skyaih-contrast').hidden = !weak;
		window.skyaihPreview(config, target);
	}

	var timer;
	function later() {
		clearTimeout(timer);
		timer = setTimeout(draw, 150);
	}
	var form = field('title').form;
	form.addEventListener('input', later);
	form.addEventListener('change', later);
	document.querySelectorAll('.skyaih-swatch').forEach(function (swatch) {
		swatch.addEventListener('click', function () {
			field('color').value = swatch.getAttribute('data-c1');
			field('color2').value = swatch.getAttribute('data-c2');
			draw();
		});
	});
	var tabs = document.querySelectorAll('.skyaih-subtabs button');
	function open(id) {
		tabs.forEach(function (tab) { tab.setAttribute('aria-selected', String(tab.getAttribute('data-tab') === id)); });
		document.querySelectorAll('.skyaih-panel').forEach(function (panel) { panel.hidden = panel.getAttribute('data-panel') !== id; });
		try { window.sessionStorage.setItem('skyaih_tab', id); } catch (e) { /* storage blocked */ }
	}
	tabs.forEach(function (tab) {
		tab.addEventListener('click', function () { open(tab.getAttribute('data-tab')); });
	});
	var last = 'style';
	try { last = window.sessionStorage.getItem('skyaih_tab') || last; } catch (e) { /* storage blocked */ }
	open(last);

	var pick = document.getElementById('skyaih-pick');
	pick.addEventListener('click', function () {
		if (!window.wp || !window.wp.media) { return; }
		var frame = window.wp.media({ multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			var chosen = frame.state().get('selection').first().toJSON();
			field('logo').value = chosen.sizes && chosen.sizes.thumbnail ? chosen.sizes.thumbnail.url : chosen.url;
			draw();
		});
		frame.open();
	});
	draw();
}());
