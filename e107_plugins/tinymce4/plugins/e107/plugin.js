/**
 * plugin.js
 *
 * Copyright, Moxiecode Systems AB
 * Released under LGPL License.
 *
 * License: http://www.tinymce.com/license
 * Contributing: http://www.tinymce.com/contributing
 */

(function(plugin) {
	var answerWord = 'e107-' + Math.random().toString(36).slice(2);
	var heldPrefix = answerWord + '-';
	var heldValuePrefix = 'e107-' + Math.random().toString(36).slice(2) + '-';
	var tinymce = window.tinymce;
	var hugerte = window.hugerte;

	function register(engine) {
		var methods = plugin(engine, answerWord, heldPrefix, heldValuePrefix);

		if (engine.create)
		{
			engine.create('tinymce.plugins.e107Plugin', methods);
			engine.PluginManager.add('e107', engine.plugins.e107Plugin);

			return;
		}

		engine.PluginManager.add('e107', function() {
			return engine.extend({}, methods);
		});
	}

	if (tinymce && typeof tinymce.init === 'function' && tinymce.PluginManager)
	{
		register(tinymce);
	}

	if (hugerte && typeof hugerte.init === 'function' && hugerte !== tinymce)
	{
		register(hugerte);
	}
}(function(tinymce, answerWord, heldPrefix, heldValuePrefix) {
	var lookAtSourceCode = null;

	function registryOf(editor) {
		return editor.ui && editor.ui.registry;
	}

	function option(editor, name) {
		return editor.options ? editor.options.get(name) : editor.settings[name];
	}

	function addButton(editor, name, title, icons, action) {
		var registry = registryOf(editor);

		if (registry) {
			registry.addButton(name, {tooltip: title, icon: icons.registered, onAction: action});
			return;
		}

		editor.addButton(name, {text: '', title: title, icon: icons.tinymce4, onclick: action});
	}

	function addMediaManagerButton(editor, url, name, title, icons, query, height) {
		addButton(editor, name, title, icons, function () {
			var dialog = {
				title: 'Media Manager',
				url: url + '/mediamanager.php?' + query,
				width: 1050,
				height: height
			};

			if (registryOf(editor)) {
				editor.windowManager.openUrl(dialog);
				return;
			}

			dialog.id = 'media-manager';
			editor.windowManager.open(dialog);
		});
	}

	function insertBbcode(editor, url, code) {
		var s = code.trim();

		var html = $.ajax({
			type: 'POST',
			url: url +'/parser.php',
			data: { content: s, mode: 'tohtml' },
			async       : false,

			dataType: 'html',
			error: function (request, status, error) {
				console.log(request.responseText);
			}
		}).responseText;

		editor.insertContent('<x-bbcode alt="' + btoa(s) + '">' + html + '</x-bbcode>   ');
	}

	function openBbcodeDialog(editor, url) {
		if (registryOf(editor)) {
			editor.windowManager.open({
				title: 'Insert e107 BBcode',
				body: {
					type: 'panel',
					items: [
						{type: 'input', name: 'code', label: 'BbCode', placeholder: 'eg. [b]bold[/b]'}
					]
				},
				buttons: [
					{type: 'cancel', text: 'Cancel'},
					{type: 'submit', text: 'Ok', primary: true}
				],
				onSubmit: function (api) {
					insertBbcode(editor, url, api.getData().code);
					api.close();
				}
			});
			return;
		}

		editor.windowManager.open({
			title: 'Insert e107 BBcode',
			body: [
				{type: 'textbox', name: 'code', label: 'BbCode', text: 'widget', size: 80, tooltip: 'eg. [b]bold[/b]', autofocus: true}
			],
			onsubmit: function (e) {
				insertBbcode(editor, url, e.data.code);
			}
		});
	}

	function addAnimationMenu(editor, name, text, icons, toggles) {
		var registry = registryOf(editor);
		var items = [];
		var i;

		function toggle(format) {
			return function () {
				tinymce.activeEditor.formatter.toggle(format);
			};
		}

		for (i = 0; i < toggles.length; i++) {
			items.push(registry
				? {type: 'menuitem', text: toggles[i][0], onAction: toggle(toggles[i][1])}
				: {text: toggles[i][0], onclick: toggle(toggles[i][1])});
		}

		if (registry) {
			registry.addMenuButton(name, {text: text, icon: icons.registered, fetch: function (callback) {
				callback(items);
			}});
			return;
		}

		editor.addButton(name, {type: 'menubutton', text: text, icon: icons.tinymce4, menu: items});
	}

	function alertText(editor, text) {
		editor.windowManager.alert(registryOf(editor) ? tinymce.DOM.encode(text) : text);
	}

	/** Has look(e, close) called when the Source code window that asks for the text now is confirmed, before what is in e.data.code goes back to the editor; e.preventDefault() keeps it from there. */
	function onSourceCodeSubmit(editor, look) {
		var windows = editor.windowManager.windows;
		var win = windows && windows[windows.length - 1];

		if (registryOf(editor)) {
			lookAtSourceCode = look;
			setTimeout(function () {
				lookAtSourceCode = null;
			}, 0);
			return;
		}

		if (win && win.find('#code')[0]) {
			win.find('form')[0].on('submit', function (e) {
				look(e, function () {
					win.close();
				});
			}, true);
		}
	}

	function withALookAtTheSourceCode(dialog) {
		var look = lookAtSourceCode;

		if (!look || !dialog.initialData || typeof dialog.initialData.code !== 'string') {
			return dialog;
		}

		return tinymce.extend({}, dialog, {onSubmit: function (api) {
			var e = new Event('submit', {cancelable: true});

			e.data = api.getData();
			look(e, api.close);

			if (!e.defaultPrevented) {
				dialog.onSubmit(api);
			}
		}});
	}

	function withThePreviewKeptFromTheSite(dialog) {
		var preview = dialog.initialData && dialog.initialData.preview;
		var frames = tinymce.grep(dialog.body && dialog.body.items || [], function (item) {
			return item.type === 'iframe' && item.name === 'preview';
		});

		if (!preview || !frames.length) {
			return dialog;
		}

		return tinymce.extend({}, dialog, {initialData: tinymce.extend({}, dialog.initialData, {
			preview: '<iframe sandbox="allow-scripts" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; border: 0" srcdoc="' + tinymce.DOM.encode(preview) + '"></iframe>'
		})});
	}

	function changeDialogs(editor) {
		var open = editor.windowManager.open;

		editor.windowManager.open = function (dialog, params) {
			return open.call(this, withThePreviewKeptFromTheSite(withALookAtTheSourceCode(dialog)), params);
		};
	}

	function dropParagraphsTheParseMakesInAQuote(editor) {
		var textHoldsNoEmptyOne = false;

		editor.on('BeforeSetContent', function (e) {
			textHoldsNoEmptyOne = e.format !== 'raw' && !/<p\b[^<>]*(?:\/>|>[ \t\r\n\f]*<(?:\/p|br)\b)/i.test(e.content);
		});

		editor.on('SetContent', function () {
			textHoldsNoEmptyOne = false;
		});

		editor.on('PreInit', function () {
			editor.parser.addNodeFilter('p', function (paragraphs) {
				paragraphs.forEach(function (paragraph) {
					var only = paragraph.firstChild;
					var bare = paragraph.attributes.length === 0 && only === paragraph.lastChild && (!only || only.name === 'br');

					if (textHoldsNoEmptyOne && bare && paragraph.parent && paragraph.parent.name === 'blockquote') {
						paragraph.remove();
					}
				});
			});
		});
	}

	function readStrikesAsStyledSpans(editor) {
		editor.on('PreInit', function () {
			editor.parser.removeNodeFilter('strike');
			editor.parser.addNodeFilter('strike', function (strikes) {
				strikes.forEach(function (strike) {
					var style = editor.dom.parseStyle(strike.attr('style') || '');

					style['text-decoration'] = 'line-through';
					strike.name = 'span';
					strike.attr('style', editor.dom.serializeStyle(style));
				});
			});
		});
	}

	function keepTheClassOfATableWhosePropertiesChange(editor) {
		var table, was;

		editor.on('BeforeExecCommand', function (e) {
			if (e.command === 'mceTableProps' && !editor.options.get('table_class_list').length) {
				table = editor.dom.getParent(editor.selection.getStart(), 'table');
				was = table && editor.dom.getAttrib(table, 'class');
			}
		});

		editor.on('CloseWindow', function () {
			setTimeout(function () {
				table = undefined;
			}, 0);
		});

		editor.on('TableModified', function (e) {
			if (table && e.table === table) {
				editor.dom.setAttrib(table, 'class', was);
				editor.addVisual(table);
			}
		});
	}

	return {
		
		init : function(ed,url) {

			var t = this;
			var registry = registryOf(ed);
			var getContent = ed.getContent;
			var save = ed.save;
			var isKept = false;
			var isLoaded = false;
			var isReadAtLoad = false;
			var asLoaded;
			var unlist = function() {
				t['_e107_list'](ed, false);
			};
			var openDialog = function() {
				openBbcodeDialog(ed, url);
			};

            console.log('Initializing e107 TinyMce Plugin');

			if (ed.options)
			{
				tinymce.each(['e107_not_read', 'e107_not_converted', 'e107_not_saved', 'e107_not_kept', 'e107_not_kept_once_changed', 'e107_left_out', 'e107_as_source'], function(name) {
					ed.options.register(name, {processor: 'string[]'});
				});
			}

			ed.on('beforeSetContent', function(e)
			{
				var box = ed.getElement();

				if (e.format === 'raw')
				{
					return;
				}

				if (e.load && !isLoaded && box.value === box.defaultValue && box.hasAttribute('data-keeps-untouched'))
				{
					isKept = true;
					box.addEventListener('input', unlist);
					ed.on('remove', unlist);
				}

		        e.content = t['_e107_bbcode2html'](e.paste ? t['_e107_releaseHandlers'](e.content) : e.content, url, ed, e.selection === true, isKept && !isLoaded);

				if (typeof e.content === 'string')
				{
					e.content = e.content.replace(/<!--(?=mce:protected |\[CDATA\[)/g, '<!-- ');
				}

			});

			ed.on('BeforeSetContent', function(e) {
				if (e.paste && ed.dom.getParent(ed.selection.getStart(), 'td,th') && !t['_e107_isPlainTable'](e.content))
				{
					e.paste = false;
				}
			}, true);

			ed.on('LoadContent', function() {
				if (isLoaded)
				{
					return;
				}

				isLoaded = true;

				if (!isKept)
				{
					return;
				}

				isReadAtLoad = true;

				try
				{
					ed.getContent();
				}
				catch (error)
				{
					isKept = false;
				}
				finally
				{
					isReadAtLoad = false;
				}
			});

			if (!registry)
			{
				ed.on('ResolveName', function(e) {
					e.name = ed.dom.encode(e.name);
				});
			}

			ed.on('SetContent undo redo', function() {
				t['_e107_breakMarks'](ed);
			});

			ed.on('PreInit', function() {
				var doc = ed.getDoc();
				var hold = function() {
					t['_e107_holdHandlers'](doc);
				};

				var setHTML = ed.dom.setHTML;

				ed.dom.setHTML = function() {
					setHTML.apply(ed.dom, arguments);
					hold();
				};

				ed.parser.addAttributeFilter('id,name', function(nodes, attributeName) {
					tinymce.each(nodes, function(node) {
						node.attr(attributeName, t['_e107_heldValue'](node.name, attributeName, t['_e107_releaseHandlers'](node.attr(attributeName))));
					});
				});

				ed.on('SetContent undo redo', hold, true);
				new MutationObserver(hold).observe(doc, {childList: true, subtree: true});
			});

			ed.on('PostProcess', function(e) {
				e.content = t['_e107_releaseHandlers'](e.content);
			}, true);

			ed.getContent = function() {
				return t['_e107_releaseHandlers'](getContent.apply(ed, arguments));
			};

			ed.save = function(args) {
				try
				{
					return save.apply(ed, arguments);
				}
				catch (error)
				{
					if (error !== t['_e107_stopped'] && !(args && args.no_events))
					{
						t['_e107_stop'](ed, {}, option(ed, 'e107_not_read')[0]);
					}

					throw error;
				}
			};

			ed.on('dragstart', function(e) {
				try
				{
					var html = e.dataTransfer.getData('text/html');
					var released = t['_e107_releaseHandlers'](html);

					if (released !== html)
					{
						e.dataTransfer.setData('text/html', released);
					}
				}
				catch (error)
				{
					return;
				}
			});

			ed.on('BeforeAddUndo', function(e) {
				if (e.level.type === 'fragmented')
				{
					e.level.type = 'complete';
					e.level.content = e.level.fragments.join('');
					e.level.fragments = null;
				}
			});

			ed.on('PreInit', function() {
				ed.serializer.addNodeFilter('noscript', function(nodes) {
					tinymce.each(nodes, function(node) {
						if (node.firstChild && node.firstChild.value)
						{
							node.firstChild.value = node.firstChild.value.replace(/<(?=\/noscript)/gi, '&lt;');
							node.firstChild.raw = true;
						}
					});
				});
			});

			ed.on('change', function(e) {
			//	  console.log('the event object ', e);
			//	console.log(e);
           	//	console.log('the editor object ', ed);
           //		console.log('the content ', ed.getContent());
			});


		//	ed.contentCSS.push(url+'/e107.css');


			ed.on('postProcess', function(e) {

          //      console.log(e);
          //      alert(e.content); // remove comment to test.

				if (isReadAtLoad)
				{
					asLoaded = e.content;

					return;
				}

				if (isKept && e.get && e.save)
				{
					t['_e107_list'](ed, e.content === asLoaded);
				}

				if (e.set) {
					e.content = t['_e107_bbcode2html'](e.content, url, ed);
				}

				if (e.get) {
					e.content = t['_e107_html2bbcode'](e.content, url, ed, e);
				}

				if (e.source_view)
				{
					t['_e107_watchSourceCode'](ed, url);
				}


			});
			

			if (!tinymce.html.SaxParser)
			{
				dropParagraphsTheParseMakesInAQuote(ed);
				readStrikesAsStyledSpans(ed);
				keepTheClassOfATableWhosePropertiesChange(ed);
			}

			if (registry)
			{
				changeDialogs(ed);

				ed.on('PreInit', function() {
					var parse = ed.parser.parse;
					var serialize = ed.serializer.serialize;

					ed.parser.parse = function(html, args) {
						return parse(t['_e107_withNamesHeld'](html), args);
					};

					ed.serializer.serialize = function(node, args) {
						var page = document.implementation.createHTMLDocument('');
						var copy = page.body.appendChild(page.importNode(node, true));

						return serialize(t['_e107_holdNames'](page) ? copy : node, args);
					};
				});

				ed.on('PastePreProcess', function(e) {
					e.content = t['_e107_withNamesHeld'](e.content);
				});

				registry.addMenuItem('e107-bbcode', {text: 'e107 BBcode', icon: 'sourcecode', onAction: openDialog});
			}
			else
			{
				ed.addMenuItem('e107-bbcode', {text: 'e107 BBcode', context: 'insert', icon: 'code', onclick: openDialog});
			}

			addMediaManagerButton(ed, url, 'e107-image', 'Insert Media-Manager Image', {tinymce4: 'image', registered: 'image'}, 'image', 680);
			addMediaManagerButton(ed, url, 'e107-video', 'Insert Media-Manager Video', {tinymce4: 'media', registered: 'embed'}, 'video', 650);
			addMediaManagerButton(ed, url, 'e107-glyph', 'Insert Media-Manager Glyph', {tinymce4: 'charmap', registered: 'insert-character'}, 'glyph', 650);

			// TODO place animate.css options in here, get this working to toggle css classes, and add the 'e107-animate' button to templates/mainadmin.xml
			addAnimationMenu(ed, 'e107-animate', 'todo', {tinymce4: 'charmap', registered: 'insert-character'}, [
				['fadeIn', 'alignleft'],
				['fadeInDown', 'aligncenter'],
				['fadeInDownBig', 'alignright'],
				['fadeInLeft', 'alignjustify']
			]);
		},

		getInfo: function() {
			return {
				longname: 'e107 Parser Plugin',
				author: 'Moxiecode Systems AB',
				authorurl: 'http://www.tinymce.com',
				infourl: 'http://www.tinymce.com/wiki.php/Plugin:bbcode'
			};
		},

		// Private methods

		/**
		 * Tells the form's save whether to keep the stored text of the editor's box: listed under e-untouched[], the box was left as it was loaded.
		 */
		_e107_list : function(ed, isUntouched) {
			var box = ed.getElement();
			var listing = this['_e107_listing'];

			if (listing && listing.parentNode)
			{
				listing.parentNode.removeChild(listing);
			}

			this['_e107_listing'] = null;

			if (isUntouched)
			{
				listing = this['_e107_listing'] = document.createElement('input');
				listing.type = 'hidden';
				listing.name = 'e-untouched[]';
				listing.value = box.name;
				box.parentNode.insertBefore(listing, box.nextSibling);
			}
		},

		/**
		 * TinyMCE finds its own marks in the editor's HTML as text, when it keeps an undo step or inserts something, so content that spells one is respelled.
		 */
		_e107_breakMarks : function(ed) {
			var marks = new RegExp('(' + ed.serializer.getTempAttrs().concat('data-mce-bogus').join('|') + ')=', 'gi');
			var unescaped = ed.schema.getSpecialElements();
			var own = this['_e107_own'];
			var doc = ed.getDoc();
			var walker = own(doc, 'createTreeWalker').call(doc, own(doc, 'body'), NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT | NodeFilter.SHOW_COMMENT, null, false);
			var node;

			function respell(node, dropInvisible)
			{
				var value = node.nodeValue.replace(marks, '$1 =').replace(/(id="?)mce_marker/gi, '$1mce-marker');

				if (dropInvisible)
				{
					value = value.replace(/\ufeff/g, ' ');
				}

				if (value !== node.nodeValue)
				{
					node.nodeValue = value;
				}
			}

			while ((node = walker.nextNode()))
			{
				if (own(node, 'nodeType') === 1)
				{
					tinymce.each(tinymce.toArray(own(node, 'attributes')), function(attribute) {
						respell(attribute, false);
					});

					if (/^mce_marker$/i.test(own(node, 'getAttribute').call(node, 'id')) && !own(node, 'getAttribute').call(node, 'data-mce-type'))
					{
						own(node, 'setAttribute').call(node, 'id', 'mce-marker');
					}
				}
				else
				{
					respell(node, node.nodeType === 8 || !!unescaped[own(node.parentNode, 'nodeName').toLowerCase()]);
				}
			}
		},

		/**
		 * The table plugin merges a table pasted into a cell only when it holds nothing but text, tables, pictures, BBCode and simple formatting; any other goes into the cell as it is.
		 */
		_e107_isPlainTable : function(html) {
			var plainTag = /<\/?(?:table|caption|colgroup|col|thead|tbody|tfoot|tr|th|td|p|div|span|font|a|b|strong|i|em|u|s|strike|del|ins|mark|sub|sup|small|big|center|abbr|cite|q|time|code|kbd|samp|var|tt|pre|blockquote|h[1-6]|ul|ol|li|dl|dt|dd|hr|br|wbr|figure|figcaption|label|img|x-bbcode)(?:[ \t\r\n]+(?!on)[a-z][\w:.-]*(?:="[^"<>]*"|=[\w%#.-]+)?)*[ \t\r\n]*\/?>/gi;

			return html.replace(plainTag, '').indexOf('<') === -1;
		},

		/**
		 * Reads a property the way its type defines it, also on a form whose field has the same name; undefined when the browser doesn't know it.
		 */
		_e107_own : function(node, name) {
			var owner = Object.getPrototypeOf(node);
			var property;

			while (owner && !(property = Object.getOwnPropertyDescriptor(owner, name)))
			{
				owner = Object.getPrototypeOf(owner);
			}

			return property && (property.get ? property.get.call(node) : property.value);
		},

		/**
		 * While a text is in the editor its event attributes have another name, in the same place among the others; {@see _e107_releaseHandlers()} gives them their own back in HTML the editor hands over.
		 */
		_e107_holdHandlers : function(tree) {
			var t = this;
			var own = t['_e107_own'];

			tinymce.each(own(tree, 'querySelectorAll').call(tree, '*'), function(element) {
				var attributes = tinymce.toArray(own(element, 'attributes'));
				var tag = own(element, 'nodeName');
				var values = tinymce.map(attributes, function(attribute) { return t['_e107_heldValue'](tag, attribute.name, attribute.value); });
				var content = tag === 'TEMPLATE' && own(element, 'content');
				var isAfterHeld = false;

				tinymce.each(attributes, function(attribute) {
					var isHandler = /^on\w+$/i.test(attribute.name);

					isAfterHeld = isAfterHeld || isHandler;

					if (!isAfterHeld)
					{
						return;
					}

					own(element, 'removeAttributeNode').call(element, attribute);

					if (isHandler)
					{
						own(element, 'setAttribute').call(element, heldPrefix + attribute.name, attribute.value);
					}
					else
					{
						own(element, 'setAttributeNode').call(element, attribute);
					}
				});

				tinymce.each(attributes, function(attribute, i) {
					if (attribute.value !== values[i])
					{
						attribute.value = values[i];
					}
				});

				if (content)
				{
					t['_e107_holdHandlers'](content);
				}
			});
		},

		/**
		 * Returns the text with {@see _e107_holdNames()} done, or as it is where that finds nothing.
		 */
		_e107_withNamesHeld : function(html) {
			var own = this['_e107_own'];
			var page = new DOMParser().parseFromString('<body>' + html, 'text/html');

			if (!this['_e107_holdNames'](page))
			{
				return html;
			}

			tinymce.each(own(page, 'querySelectorAll').call(page, 'pre,textarea,listing'), function(element) {
				var first = element.firstChild;

				if (first && first.nodeType === 3 && first.nodeValue.charAt(0) === '\n')
				{
					first.nodeValue = '\n' + first.nodeValue;
				}
			});

			return own(page, 'body').innerHTML;
		},

		/**
		 * Gives every name and id that clashes, whatever element has it, the value {@see _e107_heldValue()} gives a form's, and returns whether there was one.
		 */
		_e107_holdNames : function(tree) {
			var t = this;
			var own = t['_e107_own'];
			var isHeld = false;

			tinymce.each(own(tree, 'querySelectorAll').call(tree, '*'), function(element) {
				tinymce.each(tinymce.toArray(own(element, 'attributes')), function(attribute) {
					var value = t['_e107_heldValue']('form', attribute.name, attribute.value);

					if (attribute.value !== value)
					{
						attribute.value = value;
						isHeld = true;
					}
				});
			});

			return isHeld;
		},

		/**
		 * The value an attribute has while the text is in the editor: another one for a name or id by which a form or the document would answer with this element instead of its own property.
		 */
		_e107_heldValue : function(tag, attributeName, value) {
			var isClash = /^(?:name|id)$/i.test(attributeName)
				&& /^(?:button|embed|fieldset|form|iframe|img|input|object|output|select|textarea)$/i.test(tag)
				&& (value in document || value in document.createElement('form'));

			return isClash ? heldValuePrefix + value : value;
		},

		_e107_releaseHandlers : function(html) {
			return typeof html === 'string' ? html.split(heldPrefix).join('').split(heldValuePrefix).join('') : html;
		},

		/**
		 * Script typed in the Source code window can't stay in the editor, so the text then goes on in the plain box.
		 */
		_e107_watchSourceCode : function(ed, url) {
			var t = this;

			onSourceCodeSubmit(ed, function(e, close) {
				var text = e.data.code;
				var answer = t['_e107_ask'](url, { content: text, mode: 'tobbcode' });

				if (!answer.failed && !answer.leftOut)
				{
					return;
				}

				e.preventDefault();
				e.stopImmediatePropagation();

				if (answer.failed)
				{
					alertText(ed, option(ed, 'e107_not_converted')[0]);

					return;
				}

				close();
				t['_e107_goOnAsSource'](ed, text);
			});
		},

		_e107_goOnAsSource : function(ed, text) {
			var box = ed.getElement();
			var note = document.createElement('div');

			ed.save = function() {};
			ed.remove();

			note.className = 'alert alert-warning';
			note.textContent = option(ed, 'e107_as_source')[0];
			box.parentNode.insertBefore(note, box);
			box.value = text.indexOf('[html]') === -1 ? '[html]' + text + '[/html]' : text;
			box.focus();
		},

		_e107_tellLeftOut : function(ed, message, leftOut) {
			var text = tinymce.DOM.encode(this['_e107_naming'](message, leftOut));
			var tell = function() {
				ed.notificationManager.open({ text: text, type: 'warning' });
			};

			if (ed.initialized)
			{
				tell();
			}
			else
			{
				ed.once('init', tell);
			}
		},

		_e107_naming : function(message, leftOut) {
			return message[0].replace('[x]', function() { return leftOut.split(' ').join(', '); });
		},

		/**
		 * Keeps the editor's text, and what the page would save of it, as they are.
		 */
		_e107_stop : function(ed, e, text) {
			var event = window.event;

			if (event && event.type === 'submit')
			{
				event.preventDefault();
			}

			if (e.source_view)
			{
				ed.windowManager.close();
			}

			alertText(ed, text);

			throw this['_e107_stopped'] = new Error('The text was not handed over');
		},

		/**
		 * The answer begins with the word it was asked with, so that a login page or an error isn't taken for one.
		 */
		_e107_ask : function(url, data) {
			var given = $.ajax({
				type: 'POST',
				url: url + '/parser.php',
				data: tinymce.extend({ word: answerWord }, data),
				async: false,
				dataType: 'html'
			}).responseText || '';
			var answer = new RegExp('^\\s*' + answerWord + '=([^\\n]*)\\n([\\s\\S]*)$').exec(given);

			return answer ? { leftOut: answer[1], text: answer[2] } : { failed: true, leftOut: '', text: given };
		},

		// HTML -> BBCode in PunBB dialect
		_e107_html2bbcode : function(s, url, ed, e) {
			s = tinymce.trim(s);

            if(s === '')
            {
                return '';
            }

			var answer = this['_e107_ask'](url, { content: s, mode: 'tobbcode' });
			var told = this['_e107_told'] || '';
			var isNew = tinymce.grep(answer.leftOut.split(' '), function(name) { return (' ' + told + ' ').indexOf(' ' + name + ' ') === -1; }).length;

			if (answer.failed)
			{
				if (e.selection)
				{
					return s;
				}

				this['_e107_stop'](ed, e, option(ed, 'e107_not_converted')[0]);
			}

			if (answer.leftOut && isNew && e.save && !this['_e107_listing'])
			{
				this['_e107_told'] = told + ' ' + answer.leftOut;
				this['_e107_stop'](ed, e, this['_e107_naming'](option(ed, 'e107_not_saved'), answer.leftOut));
			}

			return answer.text;
		},

		// BBCode -> HTML from PunBB dialect
		_e107_bbcode2html : function(s, url, ed, isHtml, isKeptUntouched) {
			s = tinymce.trim(s);

			if(s === '')
            {
                return '';
            }

		// FIXME mod-security might block the ajax call below with Rules: 942230, 949110, 980130 - reason yet unknown.
        //    console.log('bbcode2html '+ s);

			var answer = this['_e107_ask'](url, { content: s, mode: 'tohtml', html: isHtml ? 1 : 0 });

			if (answer.leftOut)
			{
				var ifSaved = isKeptUntouched ? option(ed, 'e107_not_kept_once_changed') : option(ed, 'e107_not_kept');

				this['_e107_tellLeftOut'](ed, isHtml ? option(ed, 'e107_left_out') : ifSaved, answer.leftOut);
			}

			if (answer.leftOut && isHtml)
			{
				this['_e107_told'] = (this['_e107_told'] || '') + ' ' + answer.leftOut;
			}

			return answer.failed && isHtml ? s : answer.text;
		}
	};
}));
