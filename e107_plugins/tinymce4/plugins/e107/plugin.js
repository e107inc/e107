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
		if (e.format === 'raw') {
			return;
		}

		e.content = convert(e.content, 'tohtml', e.selection === true);
	});

	editor.on('PostProcess', function (e) {
		if (e.set) {
			e.content = convert(e.content, 'tohtml', false);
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
