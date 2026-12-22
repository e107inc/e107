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

(function() {
	var heldPrefix = 'e107-' + Math.random().toString(36).slice(2) + '-';

	tinymce.create('tinymce.plugins.e107Plugin', {
		
		init : function(ed,url) {

			var t = this;
			var getContent = ed.getContent;

            console.log('Initializing e107 TinyMce Plugin');

			ed.on('beforeSetContent', function(e)
			{
				if (e.format === 'raw')
				{
					return;
				}

		        e.content = t['_e107_bbcode2html'](e.content, url, e.selection === true);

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

			ed.on('ResolveName', function(e) {
				e.name = ed.dom.encode(e.name);
			});

			ed.on('SetContent undo redo', function() {
				t['_e107_breakMarks'](ed);
			});

			ed.on('PreInit', function() {
				var doc = ed.getDoc();
				var hold = function() {
					t['_e107_holdHandlers'](doc);
				};

				ed.on('SetContent undo redo', hold, true);
				new MutationObserver(hold).observe(doc, {childList: true, subtree: true});
			});

			ed.on('PostProcess', function(e) {
				e.content = t['_e107_releaseHandlers'](e.content);
			}, true);

			ed.getContent = function() {
				return t['_e107_releaseHandlers'](getContent.apply(ed, arguments));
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

				if (e.set) {
					e.content = t['_e107_bbcode2html'](e.content, url);
				}

				if (e.get) {
					e.content = t['_e107_html2bbcode'](e.content, url);
				}


			});
			

		// Emoticons 
		//	ed.addButton('e107-bbcode', {
				ed.addMenuItem('e107-bbcode', {
				text: 'e107 BBcode',
				context: 'insert',
				icon: 'code',
				onclick: function() {
					// Open window
										
					ed.windowManager.open({
						title: 'Insert e107 BBcode',
						body: [
							{type: 'textbox', name: 'code', label: 'BbCode', text: 'widget', size: 80, tooltip: 'eg. [b]bold[/b]', autofocus: true} //,
                        //    {type: 'textbox', name: 'parm', label: 'Parameters'}
						],
						onsubmit: function(e) {

							s = e.data.code;
							s = s.trim(s);

							var html = $.ajax({
								type: 'POST',
								url: url +'/parser.php',
								data: { content: s, mode: 'tohtml' },
								async       : false,

								dataType: 'html',
								success: function(html) {
								  return html;
								},
								error: function (request, status, error) {
                                    console.log(request.responseText);
                                }
							}).responseText;

							html = '<x-bbcode alt=\"'+btoa(s)+'\">' + html + '</x-bbcode>   ' ;



							

							// Insert content when the window form is submitted
					//		console.log(url);
					//		console.log(html);
							ed.insertContent(html);
						}
					});
				}
			});
			

			// Media Manager Button 
			ed.addButton('e107-image', {
				text: '',
				title: 'Insert Media-Manager Image',
				icon: 'image',
				onclick: function() {
					
					ed.windowManager.open({
						title: 'Media Manager',
						url: url + '/mediamanager.php?image',
						width: 1050,
						height: 680,
						id: 'media-manager'
					});
				}
			});
			
					// Media Manager Button 
			ed.addButton('e107-video', {
				text: '',
				title: 'Insert Media-Manager Video',
				icon: 'media',
				resizable : 'no',
                inline : 'yes',
                close_previous : 'no',
                
				onclick: function() {
					
					ed.windowManager.open({
						title: 'Media Manager',
						url: url + '/mediamanager.php?video',
						width: 1050,
						height: 650,
						id: 'media-manager'
					});
				}
			});
			
			ed.addButton('e107-glyph', {
				text: '',
				title: 'Insert Media-Manager Glyph',
				icon: 'charmap',
				onclick: function() {
					
					ed.windowManager.open({
						title: 'Media Manager',
						url: url + '/mediamanager.php?glyph',
						width: 1050,
						height: 650,
						id: 'media-manager'

					});
				}
			});


		// TODO place animate.css options in here --------------
  		ed.addButton('e107-animate', { //TODO  MUST added 'e107-animate' button to templates/mainadmin.xml

            type: 'menubutton',

            text: 'todo',

           icon: 'charmap',

            menu: [

                { text: 'fadeIn', onclick: function() {tinymce.activeEditor.formatter.toggle('alignleft');}}, // TODO get this working to toggle css classes.

                { text: 'fadeInDown', onclick: function() {tinymce.activeEditor.formatter.toggle('aligncenter');}},

                { text: 'fadeInDownBig', onclick: function() {tinymce.activeEditor.formatter.toggle('alignright');}},

                { text: 'fadeInLeft', onclick: function() {tinymce.activeEditor.formatter.toggle('alignjustify');}},

            ]

        });

		// -------------------
			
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
				var values = tinymce.map(attributes, function(attribute) { return attribute.value; });
				var content = own(element, 'nodeName') === 'TEMPLATE' && own(element, 'content');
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

		_e107_releaseHandlers : function(html) {
			return typeof html === 'string' ? html.split(heldPrefix).join('') : html;
		},

		// HTML -> BBCode in PunBB dialect
		_e107_html2bbcode : function(s, url) {
			s = tinymce.trim(s);

            if(s === '')
            {
                return '';
            }
        //    console.log('html2bbcode '+ s);

			var p = $.ajax({
					type: "POST",
					url: url + "/parser.php",
					data: { content: s, mode: 'tobbcode' },
					async: false,

					dataType: "html",
					success: function(html) {
				      return html;
				    },
				     error: function (request, status, error) {
                        console.log(request.responseText);
                    }
				}).responseText;

			return p;

			
		},

		// BBCode -> HTML from PunBB dialect
		_e107_bbcode2html : function(s, url, isHtml) {
			s = tinymce.trim(s);

			if(s === '')
            {
                return '';
            }

		// FIXME mod-security might block the ajax call below with Rules: 942230, 949110, 980130 - reason yet unknown.
        //    console.log('bbcode2html '+ s);

			var p = $.ajax({
					type: "POST",
					url: url + "/parser.php",
					data: { content: s, mode: 'tohtml', html: isHtml ? 1 : 0 },
					async: false,

					dataType: "html",
					success: function(html) {
				      return html;
				    },
				    error: function (request, status, error) {
                        console.log(request.responseText);
                    }
				}).responseText;

				return p;

			
		}
	});

	// Register plugin
	tinymce.PluginManager.add('e107', tinymce.plugins.e107Plugin);
})();