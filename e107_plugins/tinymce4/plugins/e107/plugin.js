/**
 * plugin.js
 *
 * Copyright, Moxiecode Systems AB
 * Released under LGPL License.
 *
 * License: http://www.tinymce.com/license
 * Contributing: http://www.tinymce.com/contributing
 */

/*global tinymce:true */

tinymce.PluginManager.add('e107', function (editor, url) {
	var marked = false, pristine, listing, loaded = false, capturing = false;

	function list(untouched) {
		var field = editor.getElement();

		if (listing && listing.parentNode) {
			listing.parentNode.removeChild(listing);
		}

		listing = undefined;

		if (untouched) {
			listing = document.createElement('input');
			listing.type = 'hidden';
			listing.name = 'e-untouched[]';
			listing.value = field.name;
			field.parentNode.insertBefore(listing, field.nextSibling);
		}
	}

	function unlist() {
		list(false);
	}

	function convert(content, mode, isHtml) {
		var data = { content: tinymce.trim(content), mode: mode };

		if (data.content === '') {
			return '';
		}

		if (isHtml !== undefined) {
			data.html = isHtml ? 1 : 0;
		}

		// FIXME mod-security might block the ajax call below with Rules: 942230, 949110, 980130 - reason yet unknown.
		return $.ajax({
			type: 'POST',
			url: url + '/parser.php',
			data: data,
			async: false,
			dataType: 'html',
			error: function (request) {
				console.log(request.responseText);
			}
		}).responseText;
	}

	function addMediaManagerButton(name, title, icon, query, height) {
		editor.addButton(name, {
			text: '',
			title: title,
			icon: icon,
			onclick: function () {
				editor.windowManager.open({
					title: 'Media Manager',
					url: url + '/mediamanager.php?' + query,
					width: 1050,
					height: height,
					id: 'media-manager'
				});
			}
		});
	}

	function alignmentToggle(text, format) {
		return {
			text: text,
			onclick: function () {
				tinymce.activeEditor.formatter.toggle(format);
			}
		};
	}

	editor.on('BeforeSetContent', function (e) {
		var field = e.load && !loaded && editor.getElement();

		if (e.format === 'raw') {
			return;
		}

		if (field && field.value === field.defaultValue && field.hasAttribute('data-keeps-untouched')) {
			marked = true;
			field.addEventListener('input', unlist);
			editor.on('remove', unlist);
		}

		e.content = convert(e.content, 'tohtml', e.selection === true);
	});

	editor.on('LoadContent', function () {
		if (loaded) {
			return;
		}

		loaded = true;

		if (!marked) {
			return;
		}

		capturing = true;

		try {
			editor.getContent();
		} finally {
			capturing = false;
		}
	});

	editor.on('PostProcess', function (e) {
		if (capturing) {
			pristine = e.content;
			return;
		}

		if (e.set) {
			e.content = convert(e.content, 'tohtml', false);
		}

		if (e.get && e.save && marked) {
			list(e.content === pristine);
		}

		if (e.get) {
			e.content = convert(e.content, 'tobbcode');
		}
	});

	editor.addMenuItem('e107-bbcode', {
		text: 'e107 BBcode',
		context: 'insert',
		icon: 'code',
		onclick: function () {
			editor.windowManager.open({
				title: 'Insert e107 BBcode',
				body: [
					{type: 'textbox', name: 'code', label: 'BbCode', text: 'widget', size: 80, tooltip: 'eg. [b]bold[/b]', autofocus: true}
				],
				onsubmit: function (e) {
					var bbcode = tinymce.trim(e.data.code);

					editor.insertContent('<x-bbcode alt="' + btoa(bbcode) + '">' + convert(bbcode, 'tohtml') + '</x-bbcode>   ');
				}
			});
		}
	});

	addMediaManagerButton('e107-image', 'Insert Media-Manager Image', 'image', 'image', 680);
	addMediaManagerButton('e107-video', 'Insert Media-Manager Video', 'media', 'video', 650);
	addMediaManagerButton('e107-glyph', 'Insert Media-Manager Glyph', 'charmap', 'glyph', 650);

	editor.addButton('e107-animate', {
		type: 'menubutton',
		text: 'todo',
		icon: 'charmap',
		menu: [
			alignmentToggle('fadeIn', 'alignleft'),
			alignmentToggle('fadeInDown', 'aligncenter'),
			alignmentToggle('fadeInDownBig', 'alignright'),
			alignmentToggle('fadeInLeft', 'alignjustify')
		]
	});
});
