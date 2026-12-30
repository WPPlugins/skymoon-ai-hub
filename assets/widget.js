(function () {
	'use strict';

	/* "target" is only used by the settings preview: an open chat that stores and sends nothing. */
	function mount(config, target) {
	if (!document.body.attachShadow) {
		return;
	}

	var host = document.createElement('div');
	var root = host.attachShadow({ mode: 'open' });
	host.style.setProperty('--c1', config.color);
	host.style.setProperty('--c2', config.color2);
	host.style.setProperty('--side', (config.side >= 0 ? config.side : 24) + 'px');
	host.style.setProperty('--bottom', (config.bottom >= 0 ? config.bottom : 24) + 'px');
	host.style.setProperty('--size', ({ small: 50, large: 66 }[config.size] || 58) + 'px');
	['theme-' + (config.theme || 'light'), 'header-' + (config.header || 'gradient'), 'corners-' + (config.corners || 'rounded'), 'pos-' + (config.position || 'right'), 'show-' + (config.showOn || 'all')].forEach(function (name) {
		host.classList.add(name);
	});

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		if (text) { node.textContent = text; }
		return node;
	}

	/* Fixed icon paths only; never built from page or visitor data. */
	var ICONS = {
		chat: 'M4 5h16v11H9l-5 4z',
		spark: 'M12 3l2 7 7 2-7 2-2 7-2-7-7-2 7-2z',
		close: 'M6 6l12 12M18 6L6 18',
		expand: 'M9 4H4v5M15 4h5v5M9 20H4v-5M15 20h5v-5',
		send: 'M3 11l18-8-8 18-2-8z',
		reset: 'M4 12a8 8 0 1 0 3-6M4 4v5h5',
		help: 'M9 9a3 3 0 1 1 4.5 2.6c-.9.5-1.5 1.2-1.5 2.4M12 18v.01',
		headset: 'M4 14v-2a8 8 0 0 1 16 0v2M4 14h3v5H5a1 1 0 0 1-1-1zM20 14h-3v5h2a1 1 0 0 0 1-1z'
	};
	function icon(name) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('class', 'icon icon-' + name);
		svg.setAttribute('aria-hidden', 'true');
		var path = document.createElementNS(ns, 'path');
		path.setAttribute('d', ICONS[name]);
		svg.appendChild(path);
		return svg;
	}
	/* The owner's logo when set, otherwise the spark icon. */
	function face(parent) {
		if (safeUrl(config.logo)) {
			var image = el('img');
			image.src = config.logo;
			image.alt = '';
			parent.appendChild(image);
		} else {
			parent.appendChild(icon('spark'));
		}
		return parent;
	}
	function button(className, iconName, label) {
		var node = el('button', className);
		node.type = 'button';
		node.setAttribute('aria-label', label);
		node.title = label;
		node.appendChild(icon(iconName));
		return node;
	}

	/* The chat is kept for this browser tab only, so it survives moving between pages. */
	var STORE = 'skyaih_chat';
	var state = { messages: [], leadSent: false, teaserSeen: false };
	try {
		var saved = target ? null : JSON.parse(window.sessionStorage.getItem(STORE));
		if (saved && Array.isArray(saved.messages)) { state = saved; }
	} catch (e) { /* storage blocked */ }
	function save() {
		if (target) { return; }
		try {
			state.messages = state.messages.slice(-30);
			window.sessionStorage.setItem(STORE, JSON.stringify(state));
		} catch (e) { /* storage blocked */ }
	}

	function safeUrl(url) {
		return /^https?:\/\//i.test(url || '');
	}

	/* Paragraphs, "- " lists, **bold** and web links, built as DOM nodes so nothing is parsed as HTML. */
	function addLink(parent, label, url) {
		var link = el('a', '', label);
		link.href = url;
		link.rel = 'noopener nofollow';
		parent.appendChild(link);
	}
	function inline(parent, text) {
		text.split(/(\*\*[^*]+\*\*|\[[^\]]+\]\(https?:\/\/[^\s()]+\)|https?:\/\/[^\s<>()]+[^\s<>().,!?])/g).forEach(function (part) {
			if (!part) { return; }
			var named = part.match(/^\[([^\]]+)\]\((https?:\/\/[^\s()]+)\)$/);
			if (part.slice(0, 2) === '**' && part.slice(-2) === '**' && part.length > 4) {
				parent.appendChild(el('strong', '', part.slice(2, -2)));
			} else if (named && safeUrl(named[2])) {
				addLink(parent, named[1], named[2]);
			} else if (safeUrl(part)) {
				addLink(parent, part, part);
			} else {
				parent.appendChild(document.createTextNode(part));
			}
		});
	}
	function format(parent, text) {
		var list = null;
		String(text).split(/\n+/).forEach(function (line) {
			var item = line.match(/^\s*[-•*]\s+(.*)$/);
			if (item) {
				if (!list) { list = parent.appendChild(el('ul')); }
				inline(list.appendChild(el('li')), item[1]);
			} else if (line.trim()) {
				list = null;
				inline(parent.appendChild(el('p')), line);
			}
		});
	}

	var css = el('link');
	css.rel = 'stylesheet';
	css.href = config.style;

	var toggle = el('button', 'toggle');
	toggle.type = 'button';
	toggle.setAttribute('aria-label', 'Open chat: ' + config.title);
	toggle.setAttribute('aria-expanded', 'false');
	var main = icon(ICONS[config.launcherIcon] ? config.launcherIcon : 'chat');
	main.classList.add('icon-main');
	toggle.appendChild(main);
	toggle.appendChild(icon('close'));
	if (config.launcher === 'pill' && config.launcherLabel) {
		toggle.classList.add('pill');
		toggle.appendChild(el('span', 'label', config.launcherLabel));
	}

	var panel = el('section', 'panel');
	panel.setAttribute('role', 'dialog');
	panel.setAttribute('aria-label', config.title);
	panel.hidden = true;

	var header = el('header', 'header');
	var avatar = face(el('span', 'avatar'));
	var names = el('span', 'names');
	names.appendChild(el('strong', 'name', config.title));
	var status = el('span', 'status');
	status.appendChild(el('i', 'dot'));
	status.appendChild(document.createTextNode(config.status));
	names.appendChild(status);
	var reset = button('tool', 'reset', 'Start a new chat');
	var expand = button('tool expand', 'expand', 'Make chat larger');
	var close = button('tool', 'close', 'Close chat');
	[avatar, names, reset, expand, close].forEach(function (n) { header.appendChild(n); });
	panel.appendChild(header);

	var callback = null;
	var auditOn = !!(config.auditEndpoint && config.leadEndpoint && !target);
	if (config.leadEndpoint) {
		callback = el('div', 'callback' + (auditOn ? ' two' : ''));
		callback.appendChild(el('span', 'lead-in', 'Prefer to talk to a person?'));
		var actions = el('span', 'actions');
		var ask = el('button', 'ghost', 'Request a callback');
		ask.type = 'button';
		if (auditOn) {
			var checkSite = el('button', 'ghost', 'Free website audit');
			checkSite.type = 'button';
			actions.appendChild(checkSite);
			checkSite.addEventListener('click', function () {
				if (sheet && sheet.className.indexOf('audit') < 0) { sheet.remove(); sheet = null; }
				openAudit();
				setAsking(true);
			});
		}
		actions.appendChild(ask);
		callback.appendChild(actions);
		panel.appendChild(callback);
		ask.addEventListener('click', function () {
			if (sheet && sheet.className.indexOf('audit') >= 0) { sheet.remove(); sheet = null; }
			state.leadSent = false;
			offerLead('');
			setAsking(true);
		});
	}

	var log = el('div', 'log');
	log.setAttribute('aria-live', 'polite');
	panel.appendChild(log);

	/* Suggested questions scroll with the conversation, so they never squeeze it. */
	var chips = el('div', 'chips');

	var form = el('form', 'form');
	var input = el('input', 'input');
	input.maxLength = 300;
	input.placeholder = config.placeholder || 'Type your question';
	input.setAttribute('aria-label', 'Your question');
	input.setAttribute('enterkeyhint', 'send');
	var send = button('send', 'send', 'Send');
	send.type = 'submit';
	form.appendChild(input);
	form.appendChild(send);
	panel.appendChild(form);

	var told = [config.disclaimer, config.historyNotice, config.aiNotice].filter(Boolean).join(' ');
	if (told || config.privacyUrl) {
		var notice = el('p', 'notice', told ? told + ' ' : 'Details you send us are handled as set out in our ');
		if (safeUrl(config.privacyUrl)) {
			var privacy = el('a', '', 'privacy policy');
			privacy.href = config.privacyUrl;
			notice.appendChild(privacy);
		}
		panel.appendChild(notice);
	}

	/* Only when the site owner has switched it on. */
	if (config.poweredBy) {
		var credit = el('p', 'credit', 'Powered by ');
		var company = el('a', '', 'Skymoon Infotech');
		company.href = 'https://skymooninfotech.com';
		company.target = '_blank';
		company.rel = 'noopener';
		credit.appendChild(company);
		panel.appendChild(credit);
	}

	var teaser = null;

	root.appendChild(css);
	root.appendChild(panel);
	root.appendChild(toggle);

	function clock(time) {
		return new Date(time).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
	}

	function draw(entry) {
		var row = el('div', 'row ' + entry.who);
		if (entry.who === 'bot') {
			row.appendChild(face(el('span', 'avatar small')));
		}
		var column = el('div', 'column');
		var bubble = el('div', 'message ' + entry.who);
		if (entry.who === 'bot') { format(bubble, entry.text); } else { bubble.textContent = entry.text; }
		(entry.sources || []).forEach(function (source) {
			if (!safeUrl(source.url)) { return; }
			var link = el('a', 'source', source.title);
			link.href = source.url;
			bubble.appendChild(link);
		});
		column.appendChild(bubble);
		var meta = clock(entry.time) + (entry.type === 'ai' ? ' · AI answer' : '');
		column.appendChild(el('span', 'time', meta));
		row.appendChild(column);
		log.appendChild(row);
		return row;
	}

	function add(who, text, extra) {
		var entry = { who: who, text: text, time: Date.now(), type: extra && extra.type, sources: extra && extra.sources };
		state.messages.push(entry);
		save();
		var row = draw(entry);
		log.scrollTop = who === 'bot' ? row.offsetTop - log.offsetTop - 8 : log.scrollHeight;
		return row;
	}

	function drawChips() {
		chips.textContent = '';
		chips.remove();
		var asked = state.messages.some(function (m) { return m.who === 'user'; });
		if (asked || state.leadSent) { return; }
		(config.suggestions || []).forEach(function (text) {
			var chip = el('button', 'chip', text);
			chip.type = 'button';
			chip.addEventListener('click', function () { submit(text); });
			chips.appendChild(chip);
		});
		log.appendChild(chips);
	}

	function start() {
		log.textContent = '';
		sheet = null;
		setAsking(false);
		if (!state.messages.length) {
			add('bot', config.greeting);
		} else {
			state.messages.forEach(draw);
		}
		drawChips();
		var asked = state.messages.some(function (m) { return m.who === 'user'; });
		log.scrollTop = asked ? log.scrollHeight : 0;
	}

	/* A requested callback gets the whole chat window; "Back to chat" returns. */
	function setAsking(on) {
		panel.classList.toggle('asking', on && !!sheet);
		if (on && sheet) {
			log.scrollTop = 0;
			sheet.querySelector('input').focus();
		}
	}

	function post(url, body, wait) {
		var controller = new AbortController();
		var timer = setTimeout(function () { controller.abort(); }, wait || 12000);
		return fetch(url, {
			method: 'POST',
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body),
			signal: controller.signal
		}).then(function (response) {
			return response.json().then(function (data) {
				clearTimeout(timer);
				return { ok: response.ok, status: response.status, data: data };
			});
		});
	}

	var sheet = null;

	function field(label, name, type, max) {
		var wrap = el('label', 'field', label);
		var control = el(type === 'textarea' ? 'textarea' : 'input', 'control');
		if (type !== 'textarea') { control.type = type; }
		control.name = name;
		control.maxLength = max;
		wrap.appendChild(control);
		sheet.appendChild(wrap);
		return control;
	}

	function offerLead(question) {
		if (!config.leadEndpoint || state.leadSent) { return; }
		if (sheet && sheet.className.indexOf('audit') >= 0) { return; }
		if (sheet) {
			log.appendChild(sheet);
			log.scrollTop = sheet.offsetTop - log.offsetTop - 8;
			return;
		}
		sheet = el('form', 'lead');
		sheet.noValidate = true;
		var back = el('button', 'back', '\u2190 Back to chat');
		back.type = 'button';
		back.addEventListener('click', function () {
			sheet.remove();
			sheet = null;
			setAsking(false);
			log.scrollTop = log.scrollHeight;
			input.focus();
		});
		sheet.appendChild(back);
		sheet.appendChild(el('strong', '', 'Leave your details and we will contact you'));
		var name = field('Name', 'name', 'text', 100);
		var email = field('Email', 'email', 'email', 190);
		var phone = field('or phone', 'phone', 'tel', 30);
		var message = field('Message', 'message', 'textarea', 1000);
		message.value = question;
		var trap = field('Website', 'website', 'text', 100);
		trap.tabIndex = -1;
		trap.autocomplete = 'off';
		trap.parentNode.className = 'trap';
		trap.parentNode.setAttribute('aria-hidden', 'true');
		var agree = el('label', 'consent');
		var box = el('input');
		box.type = 'checkbox';
		agree.appendChild(box);
		agree.appendChild(document.createTextNode(' ' + config.consent));
		sheet.appendChild(agree);
		var error = el('p', 'error');
		error.setAttribute('role', 'alert');
		sheet.appendChild(error);
		var sendLead = el('button', 'send wide', 'Send details');
		sendLead.type = 'submit';
		sheet.appendChild(sendLead);

		sheet.addEventListener('submit', function (event) {
			event.preventDefault();
			sendLead.disabled = true;
			error.textContent = '';
			post(config.leadEndpoint, {
				name: name.value,
				email: email.value,
				phone: phone.value,
				message: message.value,
				website: trap.value,
				consent: box.checked,
				page: window.location.href
			}).then(function (result) {
				if (result.ok) {
					state.leadSent = true;
					sheet.remove();
					sheet = null;
					setAsking(false);
					drawChips();
					add('bot', 'Thank you. We have your details.');
				} else {
					error.textContent = result.data.message;
					sendLead.disabled = false;
				}
			}).catch(function () {
				error.textContent = 'Could not send. Please try again.';
				sendLead.disabled = false;
			});
		});
		log.appendChild(sheet);
		log.scrollTop = sheet.offsetTop - log.offsetTop - 8;
	}


	/* Free website audit: a short score first, the full report once details are left. */
	function dotted(status, label, detail, tip) {
		var item = el('li', 'finding ' + status);
		item.appendChild(el('i', 'mark'));
		var text = el('span', 'finding-text');
		text.appendChild(el('strong', '', label));
		if (detail) { text.appendChild(el('span', '', detail)); }
		if (tip) { text.appendChild(el('em', '', tip)); }
		item.appendChild(text);
		return item;
	}

	function openAudit() {
		if (sheet) { return; }
		sheet = el('form', 'lead audit');
		sheet.noValidate = true;
		var back = el('button', 'back', '\u2190 Back to chat');
		back.type = 'button';
		back.addEventListener('click', function () {
			sheet.remove();
			sheet = null;
			setAsking(false);
			log.scrollTop = log.scrollHeight;
			input.focus();
		});
		sheet.appendChild(back);
		sheet.appendChild(el('strong', '', 'Free website audit'));
		sheet.appendChild(el('p', 'hint', 'Enter your website address. We check the basics of SEO, content and speed and give you a score.'));
		var address = field('Website address', 'url', 'text', 300);
		address.placeholder = 'www.yourbusiness.com';
		address.setAttribute('inputmode', 'url');
		var error = el('p', 'error');
		error.setAttribute('role', 'alert');
		sheet.appendChild(error);
		var go = el('button', 'send wide', 'Check my website');
		go.type = 'submit';
		sheet.appendChild(go);
		sheet.addEventListener('submit', function (event) {
			event.preventDefault();
			if (!address.value.trim()) { error.textContent = 'Please enter your website address.'; return; }
			go.disabled = true;
			error.textContent = '';
			go.textContent = 'Checking\u2026';
			post(config.auditEndpoint, { url: address.value }, 25000).then(function (result) {
				if (!result.ok) {
					error.textContent = result.data.message || 'Something went wrong.';
					go.disabled = false;
					go.textContent = 'Check my website';
					return;
				}
				showAudit(result.data);
			}).catch(function () {
				error.textContent = 'The check took too long. Please try again.';
				go.disabled = false;
				go.textContent = 'Check my website';
			});
		});
		log.appendChild(sheet);
		log.scrollTop = 0;
		address.focus();
	}

	/* A fresh form for each step, so earlier submit handlers do not run again. */
	function nextStep() {
		var keep = sheet.querySelector('.back');
		var fresh = sheet.cloneNode(false);
		sheet.parentNode.replaceChild(fresh, sheet);
		sheet = fresh;
		sheet.appendChild(keep);
	}

	function showAudit(data) {
		nextStep();
		sheet.appendChild(el('strong', '', 'Your website score'));
		var tone = data.score >= 80 ? 'good' : (data.score >= 50 ? 'fair' : 'poor');
		var top = el('div', 'score-row');
		var ring = el('div', 'score ' + tone);
		ring.appendChild(el('b', '', String(data.score)));
		ring.appendChild(el('small', '', 'out of 100'));
		top.appendChild(ring);
		var facts = el('div', 'score-facts');
		facts.appendChild(el('span', '', data.url.replace(/^https?:\/\//, '')));
		facts.appendChild(el('span', '', data.counts.fail + ' to fix \u00b7 ' + data.counts.warn + ' to improve \u00b7 ' + data.counts.pass + ' good'));
		var speed = el('span', 'speed', data.speed ? 'Checking speed with Google\u2026' : '');
		facts.appendChild(speed);
		top.appendChild(facts);
		sheet.appendChild(top);

		if (data.speed) { post(config.auditEndpoint + '-speed', { token: data.token }, 45000).then(function (result) {
			if (result.ok && result.data.speed) {
				speed.textContent = 'Google mobile speed: ' + result.data.speed.score + '/100';
			} else {
				speed.textContent = '';
			}
		}).catch(function () { speed.textContent = ''; }); }

		var list = el('ul', 'findings');
		data.preview.forEach(function (c) { list.appendChild(dotted(c.status, c.label)); });
		sheet.appendChild(list);
		if (data.more > 0) {
			sheet.appendChild(el('p', 'hint', '+ ' + data.more + ' more finding' + (data.more > 1 ? 's' : '') + ' and how to fix each one, in the full report.'));
		}
		if (!data.preview.length) {
			sheet.appendChild(el('p', 'hint', 'No problems found. Leave your details if you would like our team to review the page anyway.'));
		}
		sheet.appendChild(el('strong', '', 'Get the full report'));
		var name = field('Name', 'name', 'text', 100);
		var email = field('Email', 'email', 'email', 190);
		var phone = field('or phone', 'phone', 'tel', 30);
		var trap = field('Website', 'website', 'text', 100);
		trap.tabIndex = -1;
		trap.autocomplete = 'off';
		trap.parentNode.className = 'trap';
		trap.parentNode.setAttribute('aria-hidden', 'true');
		var agree = el('label', 'consent');
		var box = el('input');
		box.type = 'checkbox';
		agree.appendChild(box);
		agree.appendChild(document.createTextNode(' ' + config.consent));
		sheet.appendChild(agree);
		var error = el('p', 'error');
		error.setAttribute('role', 'alert');
		sheet.appendChild(error);
		var unlock = el('button', 'send wide', 'Show the full report');
		unlock.type = 'submit';
		sheet.appendChild(unlock);
		sheet.addEventListener('submit', function (event) {
			event.preventDefault();
			unlock.disabled = true;
			error.textContent = '';
			post(config.leadEndpoint, {
				name: name.value,
				email: email.value,
				phone: phone.value,
				message: '',
				audit: data.token,
				website: trap.value,
				consent: box.checked,
				page: window.location.href
			}).then(function (result) {
				if (!result.ok) {
					error.textContent = result.data.message;
					unlock.disabled = false;
					return;
				}
				state.leadSent = true;
				save();
				showReport(data, result.data.report || [], speed.textContent);
			}).catch(function () {
				error.textContent = 'Could not send. Please try again.';
				unlock.disabled = false;
			});
		});
		log.scrollTop = 0;
	}

	function showReport(data, report, speedText) {
		nextStep();
		sheet.appendChild(el('strong', '', 'Full report: ' + data.score + '/100'));
		if (speedText) { sheet.appendChild(el('p', 'hint', speedText)); }
		sheet.appendChild(el('p', 'hint', 'Thank you. We have your details and will be in touch.'));
		var order = { fail: 0, warn: 1, pass: 2 };
		report.sort(function (a, b) { return order[a.status] - order[b.status]; });
		var list = el('ul', 'findings');
		report.forEach(function (c) { list.appendChild(dotted(c.status, c.label, c.detail, c.status === 'pass' ? '' : c.tip)); });
		sheet.appendChild(list);
		log.scrollTop = 0;
	}

	var busy = false;

	function fail(question, text) {
		var card = el('div', 'failed');
		card.appendChild(el('span', '', text));
		var retry = el('button', 'retry', 'Retry');
		retry.type = 'button';
		retry.addEventListener('click', function () {
			if (busy) { return; }
			card.remove();
			request(question);
		});
		card.appendChild(retry);
		log.appendChild(card);
		log.scrollTop = log.scrollHeight;
	}

	function request(question) {
		busy = true;
		send.disabled = true;
		var typing = el('div', 'typing');
		typing.setAttribute('role', 'status');
		typing.setAttribute('aria-label', 'Looking for an answer');
		for (var i = 0; i < 3; i++) { typing.appendChild(el('i')); }
		log.appendChild(typing);
		log.scrollTop = log.scrollHeight;
		var slow = setTimeout(function () { typing.appendChild(el('span', '', 'Still working on it…')); }, 5000);
		var done = function () {
			clearTimeout(slow);
			typing.remove();
			busy = false;
			send.disabled = false;
		};

		/* A random code, so saved history can group one conversation. It identifies nobody. */
		if (!state.session) {
			state.session = Math.random().toString(36).slice(2, 12);
			save();
		}

		post(config.endpoint, { message: question, session: state.session, page: window.location.href }).then(function (result) {
			done();
			if (!result.ok) {
				fail(question, result.data.message || 'Something went wrong.');
				return;
			}
			var row = add('bot', result.data.answer, result.data);
			if (result.data.offer_lead) {
				offerLead(question);
				log.scrollTop = row.offsetTop - log.offsetTop - 8;
			}
		}).catch(function () {
			done();
			fail(question, 'Something went wrong. Please try again.');
		});
	}

	function submit(text) {
		var question = String(text).trim();
		if (!question || busy) { return; }
		add('user', question);
		input.value = '';
		drawChips();
		request(question);
	}

	function hideTeaser() {
		if (teaser) {
			teaser.remove();
			teaser = null;
		}
	}

	function show(open) {
		panel.hidden = !open;
		toggle.classList.toggle('open', open);
		toggle.setAttribute('aria-expanded', String(open));
		toggle.setAttribute('aria-label', open ? 'Close chat' : 'Open chat: ' + config.title);
		if (open) {
			hideTeaser();
			state.teaserSeen = true;
			save();
			if (!log.firstChild) { start(); }
			input.focus();
		} else {
			toggle.focus();
		}
	}

	toggle.addEventListener('click', function () { show(panel.hidden); });
	close.addEventListener('click', function () { show(false); });
	expand.addEventListener('click', function () {
		var large = panel.classList.toggle('large');
		expand.setAttribute('aria-label', large ? 'Make chat smaller' : 'Make chat larger');
	});
	reset.addEventListener('click', function () {
		if (busy) { return; }
		state.messages = [];
		state.session = '';
		state.leadSent = false;
		save();
		start();
		input.focus();
	});
	panel.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') { show(false); }
	});
	form.addEventListener('submit', function (event) {
		event.preventDefault();
		submit(input.value);
	});

	if (target) {
		host.classList.add('preview');
		panel.hidden = false;
		toggle.classList.add('open');
		target.textContent = '';
		target.appendChild(host);
		start();
		if (config.popup) {
			var sample = el('div', 'teaser');
			sample.appendChild(el('span', 'teaser-text', config.popup));
			root.insertBefore(sample, toggle);
		}
		return;
	}

	document.body.appendChild(host);

	if (config.popup && !state.teaserSeen) {
		setTimeout(function () {
			if (!panel.hidden || state.teaserSeen) { return; }
			teaser = el('div', 'teaser');
			var open = el('button', 'teaser-text', config.popup);
			open.type = 'button';
			var dismiss = button('teaser-close', 'close', 'Dismiss message');
			teaser.appendChild(open);
			teaser.appendChild(dismiss);
			root.appendChild(teaser);
			open.addEventListener('click', function () { show(true); });
			dismiss.addEventListener('click', function () {
				hideTeaser();
				state.teaserSeen = true;
				save();
			});
		}, (config.popupDelay >= 0 ? config.popupDelay : 3) * 1000);
	}
	}

	window.skyaihPreview = mount;
	if (window.skyaihConfig) {
		mount(window.skyaihConfig);
	}
}());
