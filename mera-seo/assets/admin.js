/* Mera SEO admin — tabs, media picker, FAQ repeater, live SEO + AEO/GEO analysis. */
(function ($) {
	'use strict';

	/* ---------- Generic UI ---------- */
	$(document).on('click', '.vwseo-media', function (e) {
		e.preventDefault();
		var target = $('#' + $(this).data('target'));
		var frame = wp.media({ title: 'Choose image', multiple: false, library: { type: 'image' } });
		frame.on('select', function () {
			target.val(frame.state().get('selection').first().toJSON().url).trigger('input');
		});
		frame.open();
	});

	$(document).on('click', '.vwseo-tabs a', function (e) {
		e.preventDefault();
		var tab = $(this).data('tab');
		$(this).addClass('active').siblings().removeClass('active');
		$('.vwseo-tab').attr('hidden', true).filter('[data-tab="' + tab + '"]').removeAttr('hidden');
	});

	$(document).on('click', '#vwseo-faq-add', function () {
		$('#vwseo-faqs').append($('#vwseo-faq-tpl').html());
		schedule();
	});
	$(document).on('click', '.vwseo-faq-del', function () {
		$(this).closest('.vwseo-faq').remove();
		schedule();
	});
	$(document).on('click', '.vwseo-del', function (e) {
		if (!window.confirm('Delete this redirect?')) { e.preventDefault(); }
	});

	if (!window.vwseoPost || !$('#vwseo_box').length) { return; }
	var P = window.vwseoPost;

	/* ---------- Editor access (Gutenberg / Classic / fallback) ---------- */
	function gb() {
		return window.wp && wp.data && wp.data.select && wp.data.select('core/editor') ? wp.data.select('core/editor') : null;
	}
	function getContent() {
		var ed = gb();
		if (ed && ed.getEditedPostContent) {
			var c = ed.getEditedPostContent();
			if (c) { return c; }
		}
		if (window.tinymce && tinymce.get('content') && !tinymce.get('content').isHidden()) {
			return tinymce.get('content').getContent();
		}
		if ($('#content').length && $('#content').val()) { return $('#content').val(); }
		return P.content || '';
	}
	function getTitle() {
		var ed = gb();
		if (ed && ed.getEditedPostAttribute) { return ed.getEditedPostAttribute('title') || ''; }
		return $('#title').val() || '';
	}
	function getSlug() {
		var ed = gb();
		if (ed && ed.getEditedPostAttribute) {
			var s = ed.getEditedPostAttribute('slug');
			if (s) { return s; }
		}
		var el = $('#editable-post-name-full').text() || $('#post_name').val();
		if (el) { return el; }
		var m = (P.permalink || '').replace(/\/$/, '').split('/');
		return m[m.length - 1] || '';
	}
	function getExcerpt() {
		var ed = gb();
		if (ed && ed.getEditedPostAttribute) { return ed.getEditedPostAttribute('excerpt') || ''; }
		return $('#excerpt').val() || '';
	}
	function hasThumb() {
		var ed = gb();
		if (ed && ed.getEditedPostAttribute) { return !!ed.getEditedPostAttribute('featured_media'); }
		var v = $('#_thumbnail_id').val();
		return v ? v !== '-1' : !!P.hasThumb;
	}

	/* ---------- Helpers ---------- */
	function esc(s) { return $('<div>').text(s).html(); }
	function strip(html) {
		var d = document.createElement('div');
		d.innerHTML = (html || '').replace(/<(script|style)[^>]*>[\s\S]*?<\/\1>/gi, '').replace(/<\/(p|h[1-6]|li|div)>/gi, '$&\n');
		return (d.textContent || '').replace(/\[[^\]]+\]/g, ' ');
	}
	function words(text) { return (text.toLowerCase().match(/[\p{L}\p{N}][\p{L}\p{N}'’-]*/gu) || []); }
	function norm(s) { return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/&amp;|&/g, ' and ').replace(/[\u2019']/g, '').replace(/\s+/g, ' ').trim(); }
	// Light stemming so "podcasting"/"podcasts"/"podcast" and "dietitians"/"dietitian" match.
	function stem(w) { return w.replace(/(ings|ing|ies|es|s)$/, '').replace(/(.)\1$/, '$1'); }
	function toks(s) { return (norm(s).match(/[\p{L}\p{N}]+/gu) || []).map(stem); }
	// Counts keyword matches as a sequence of stemmed words (order kept; case, &/and and plurals ignored).
	function fuzzyCount(hay, kw) {
		var h = toks(hay), k = toks(kw), n = 0;
		if (!k.length) { return 0; }
		for (var i = 0; i + k.length <= h.length; i++) {
			var ok = true;
			for (var j = 0; j < k.length; j++) { if (h[i + j] !== k[j]) { ok = false; break; } }
			if (ok) { n++; i += k.length - 1; }
		}
		return n;
	}
	function has(hay, kw) { return fuzzyCount(hay, kw) > 0; }
	function slugify(s) { return norm(s).replace(/[^a-z0-9ऀ-ॿ]+/g, '-').replace(/^-|-$/g, ''); }
	function count(hay, needle) {
		if (!needle) { return 0; }
		var re = new RegExp('(^|[^\\p{L}\\p{N}])' + needle.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(?=$|[^\\p{L}\\p{N}])', 'gu');
		return (hay.match(re) || []).length;
	}
	function renderTitle(raw, title) {
		var t = raw || P.format;
		t = t.replace(/%title%/g, title).replace(/%sitename%/g, P.siteName).replace(/%sep%/g, P.sep)
			.replace(/%tagline%/g, P.tagline).replace(/%year%/g, String(new Date().getFullYear()))
			.replace(/%[a-z_]+%/gi, '');
		var sep = P.sep.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		return t.replace(new RegExp('^\\s*' + sep + '\\s*|\\s*' + sep + '\\s*$', 'g'), '').replace(/\s+/g, ' ').trim();
	}

	/* ---------- Analysis ---------- */
	function analyse() {
		var html = getContent();
		var text = strip(html);
		var w = words(text);
		var wc = w.length;
		var lc = norm(text);
		var title = getTitle();
		var seoTitle = renderTitle($('#vwseo-title').val(), title);
		var desc = $('#vwseo-desc').val() || '';
		var kws = ($('#vwseo-kw').val() || '').split(',').map(function (k) { return norm(k); }).filter(Boolean);
		var kw = kws[0] || '';
		var answer = $('#vwseo-answer').val() || '';
		var descShown = desc || $.trim(strip(getExcerpt())) || answer || $.trim(text.replace(/\s+/g, ' ')).slice(0, 160);
		var faqCount = $('#vwseo-faqs .vwseo-faq').filter(function () {
			return $.trim($(this).find('input').val()) && $.trim($(this).find('textarea').val());
		}).length;

		var $doc = $('<div>').html(html);
		var heads = $doc.find('h2,h3,h4').map(function () { return $(this).text(); }).get();
		var h1s = $doc.find('h1').length;
		var imgs = $doc.find('img');
		var noAlt = imgs.filter(function () { return !$.trim($(this).attr('alt') || ''); }).length;
		var links = $doc.find('a[href]').map(function () { return $(this).attr('href'); }).get();
		var internal = links.filter(function (h) { return h.indexOf('/') === 0 && h.indexOf('//') !== 0 || h.indexOf(P.host) !== -1; }).length;
		var external = links.filter(function (h) { return /^https?:\/\//.test(h) && h.indexOf(P.host) === -1; }).length;
		var paras = text.split(/\n\s*\n|\n/).map($.trim).filter(function (p) { return words(p).length > 3; });
		var firstPara = norm(paras.slice(0, 2).join(' ')).slice(0, Math.max(300, lc.length / 10));
		var sentences = text.split(/[.!?।]+\s/).filter(function (s) { return words(s).length > 2; });
		var avgSentence = sentences.length ? wc / sentences.length : 0;
		var avgPara = paras.length ? wc / paras.length : 0;
		var minWords = P.format && $('body').hasClass('post-type-page') ? 300 : 600;
		var density = kw && wc ? (fuzzyCount(text, kw) * toks(kw).length / wc) * 100 : 0;
		var hasList = $doc.find('ul,ol,table').length > 0;
		var stats = (text.match(/\b\d[\d,.]*\s?(%|percent|lakh|crore|million|billion|k\b|x\b|years?|months?|days|hours|₹|\$|€|£)|[₹$€£]\s?\d/gi) || []).length;
		var qHeads = heads.filter(function (h) { return /\?\s*$/.test(h) || /^(what|how|why|when|where|which|who|can|is|are|does|do|should|kya|kaise|kyun)\b/i.test($.trim(h)); }).length;
		var ageDays = (Date.now() / 1000 - (P.modified || 0)) / 86400;
		var definition = /\b(is|are|refers to|means)\b/.test(firstPara);

		var seo = [];
		function add(list, ok, weight, good, bad) { list.push({ ok: ok, w: weight, msg: ok ? good : bad }); }

		add(seo, !!kw, 2, 'Focus keyword set.', 'Set a focus keyword — the main phrase people search for.');
		if (kw) {
			add(seo, has(seoTitle, kw), 3, 'Keyword appears in the SEO title.', 'Add the keyword to the SEO title.');
			add(seo, has(toks(seoTitle).slice(0, toks(kw).length + 3).join(' '), kw), 1, 'Keyword near the start of the title.', 'Move the keyword closer to the start of the title.');
			add(seo, has(desc, kw), 2, 'Keyword in meta description.', 'Use the keyword in the meta description.');
			add(seo, toks(kw).filter(function (p) { return p.length > 2 && ['and', 'for', 'the', 'with'].indexOf(p) === -1; }).every(function (p) { return toks(getSlug().replace(/-/g, ' ')).some(function (w) { return w.indexOf(p) === 0 || (p.indexOf(w) === 0 && w.length > 3); }); }), 2, 'Keyword in the URL.', 'Put the keyword in the URL slug (keep it short).');
			add(seo, has(firstPara, kw), 2, 'Keyword in the introduction.', 'Use the keyword in the first paragraph.');
			add(seo, heads.some(function (h) { return has(h, kw); }), 2, 'Keyword in a subheading.', 'Use the keyword (or a variation) in an H2/H3.');
			add(seo, density >= 0.5 && density <= 2.5, 2, 'Keyword density ' + density.toFixed(1) + '% — natural.', density < 0.5 ? 'Keyword density ' + density.toFixed(1) + '% — use it a few more times.' : 'Keyword density ' + density.toFixed(1) + '% — looks stuffed, reduce it.');
			if (imgs.length) {
				add(seo, imgs.filter(function () { return has($(this).attr('alt') || '', kw); }).length > 0, 1, 'Keyword in an image alt text.', 'Use the keyword in at least one image alt text.');
			}
		}
		add(seo, seoTitle.length >= 35 && seoTitle.length <= 60, 2, 'Title length ' + seoTitle.length + ' chars — good.', 'Title is ' + seoTitle.length + ' chars — aim for 35–60.');
		add(seo, desc.length >= 120 && desc.length <= 160, 2, 'Meta description length is good.', desc ? 'Meta description is ' + desc.length + ' chars — aim for 120–160.' : 'Write a meta description (120–160 chars) that sells the click.');
		add(seo, wc >= minWords, 2, wc + ' words — good depth.', 'Only ' + wc + ' words — aim for ' + minWords + '+ for competitive topics.');
		add(seo, internal > 0, 2, internal + ' internal link(s).', 'Add links to other pages on your site.');
		add(seo, external > 0, 1, external + ' outbound link(s) to sources.', 'Link to at least one trustworthy external source.');
		add(seo, imgs.length > 0, 1, imgs.length + ' image(s) in content.', 'Add at least one image or graphic.');
		if (imgs.length) { add(seo, noAlt === 0, 1, 'All images have alt text.', noAlt + ' image(s) missing alt text.'); }
		add(seo, h1s <= 1, 1, 'Heading structure OK.', h1s + ' H1 tags in content — use only one H1 per page.');
		add(seo, heads.length >= (wc > 400 ? 2 : 0), 1, 'Content broken up with subheadings.', 'Add H2/H3 subheadings every 200–300 words.');
		add(seo, !wc || avgSentence <= 22, 1, 'Sentences are easy to read.', 'Average sentence is ' + Math.round(avgSentence) + ' words — shorten to under 20.');
		add(seo, hasThumb(), 1, 'Featured image set (used for sharing & Discover).', 'Set a featured image (1200px+ wide).');

		var geo = [];
		add(geo, answer.length >= 120 && answer.length <= 320, 3, 'Quick answer written — easy for AI to quote.', answer ? 'Quick answer is ' + answer.length + ' chars — aim for 120–320.' : 'Write a 2–3 sentence Quick answer — this is what ChatGPT / Google AI Overviews lift.');
		add(geo, /\d/.test(answer), 1, 'Quick answer includes a concrete number/fact.', 'Put a number, price, timeframe or fact in the Quick answer.');
		add(geo, faqCount >= 3, 2, faqCount + ' FAQs — matches conversational queries.', 'Add 3+ FAQs phrased the way people ask (currently ' + faqCount + ').');
		add(geo, qHeads > 0, 2, 'Has question-style subheadings.', 'Turn a subheading into a question (e.g. "How much does X cost?").');
		add(geo, definition, 1, 'Intro defines the topic plainly.', 'Open with a clear definition ("X is …") — AI engines love quotable definitions.');
		add(geo, hasList, 2, 'Uses lists or tables (easy to extract).', 'Add a bulleted list, steps or a comparison table.');
		add(geo, stats >= 3, 2, stats + ' statistics / figures found.', 'Add specific stats, prices or figures (found ' + stats + ', aim for 3+). Pages with data get cited more.');
		add(geo, external > 0, 2, 'Cites external sources.', 'Cite sources (studies, official sites) — builds trust with AI engines.');
		add(geo, !paras.length || avgPara <= 80, 1, 'Short, self-contained paragraphs.', 'Paragraphs average ' + Math.round(avgPara) + ' words — keep under 80 so each can stand alone.');
		add(geo, wc >= 500, 1, 'Enough depth to be a source.', 'Expand to 500+ words so it can be a primary source.');
		add(geo, ageDays < 365, 1, 'Recently updated.', 'Not updated in over a year — refresh facts and dates.');

		function score(list) {
			var tot = 0, got = 0;
			list.forEach(function (c) { tot += c.w; if (c.ok) { got += c.w; } });
			return tot ? Math.round(got / tot * 100) : 0;
		}
		function paint(id, list) {
			list.sort(function (a, b) { return a.ok - b.ok || b.w - a.w; });
			$(id).html(list.map(function (c) { return '<li class="' + (c.ok ? 'ok' : 'bad') + '">' + esc(c.msg) + '</li>'; }).join(''));
		}
		function badge(id, s) {
			$(id).removeClass('good ok bad').addClass(s >= 80 ? 'good' : s >= 50 ? 'ok' : 'bad').find('span').text(s);
		}
		var s1 = score(seo), s2 = score(geo);
		paint('#vwseo-checks-seo', seo);
		paint('#vwseo-checks-geo', geo);
		badge('#vwseo-score-seo', s1);
		badge('#vwseo-score-geo', s2);
		$('#vwseo-score-input').val(s1);
		$('#vwseo-geo-input').val(s2);

		// SERP preview.
		$('#vwseo-serp-title').text(seoTitle.length > 62 ? seoTitle.slice(0, 60) + '…' : seoTitle);
		$('#vwseo-serp-desc').text(descShown.length > 160 ? descShown.slice(0, 157) + '…' : descShown);
		var url = (P.permalink || '').replace(/^https?:\/\//, '').replace(/\/$/, '').split('/').join(' › ');
		$('#vwseo-serp-url').text(url);

		$('.vwseo-count').each(function () {
			var len = ($('#' + $(this).data('for')).val() || '').length;
			var ok = len >= $(this).data('min') && len <= $(this).data('max');
			$(this).text(len + ' / ' + $(this).data('max')).toggleClass('ok', ok).toggleClass('bad', len > 0 && !ok);
		});
	}

	var timer;
	function schedule() { clearTimeout(timer); timer = setTimeout(analyse, 400); }
	$(document).on('input change', '#vwseo_box input, #vwseo_box textarea, #title, #content, #post_name', schedule);
	if (window.wp && wp.data && wp.data.subscribe) {
		var last = '';
		wp.data.subscribe(function () {
			var ed = gb();
			if (!ed || !ed.getEditedPostContent) { return; }
			var sig = (ed.getEditedPostAttribute('title') || '') + (ed.getEditedPostAttribute('slug') || '') + ed.getEditedPostContent().length;
			if (sig !== last) { last = sig; schedule(); }
		});
	}
	$(function () { setTimeout(analyse, 600); });
	setInterval(function () { if (window.tinymce && tinymce.get('content') && tinymce.get('content').isDirty()) { schedule(); } }, 3000);
})(jQuery);

/* ---------- Block editor: score panel in the Post sidebar ---------- */
(function () {
	if (!window.wp || !wp.plugins || !wp.element || !document.getElementById('vwseo_box')) { return; }
	var el = wp.element.createElement, useState = wp.element.useState, useEffect = wp.element.useEffect;
	var Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
	if (!Panel) { return; }
	function cls(s) { return s === '' ? '' : (s >= 80 ? 'good' : s >= 50 ? 'ok' : 'bad'); }
	function openBox() {
		var box = document.getElementById('vwseo_box');
		var toggle = document.querySelector('.edit-post-meta-boxes-main__presenter button, .edit-post-layout__metaboxes button[aria-expanded="false"]');
		if (toggle && toggle.getAttribute('aria-expanded') === 'false') { toggle.click(); }
		setTimeout(function () { if (box) { box.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }, 300);
	}
	function VWPanel() {
		var st = useState({ seo: '', geo: '' }), s = st[0], set = st[1];
		useEffect(function () {
			var t = setInterval(function () {
				var a = document.getElementById('vwseo-score-input'), b = document.getElementById('vwseo-geo-input');
				set({ seo: a ? a.value : '', geo: b ? b.value : '' });
			}, 1000);
			return function () { clearInterval(t); };
		}, []);
		return el(Panel, { name: 'vwseo-panel', title: 'Mera SEO', className: 'vwseo-gb-panel', initialOpen: true },
			el('div', { className: 'vwseo-gb-scores' },
				el('div', { className: 'vwseo-score ' + cls(s.seo) }, el('span', null, s.seo || '–'), el('small', null, 'SEO')),
				el('div', { className: 'vwseo-score ' + cls(s.geo) }, el('span', null, s.geo || '–'), el('small', null, 'AEO / GEO'))
			),
			el('button', { type: 'button', className: 'components-button is-secondary', onClick: openBox, style: { marginTop: '10px', width: '100%', justifyContent: 'center' } }, 'Edit SEO, FAQs & schema ↓')
		);
	}
	wp.plugins.registerPlugin('vwseo-panel', { render: VWPanel });
})();
