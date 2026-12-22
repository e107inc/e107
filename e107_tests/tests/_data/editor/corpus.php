<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Stored bodies the editor tests share: one fixture per thing e107's editor toolbar and glue produce and one per legacy shape, each as the path its note names stored it.
 *
 * stored: the stored body, exactly.
 * todb_identity: whether {@see e_parse::toDB()} gives it back byte for byte from what an admin edit form that shows it posts untouched, with no editor in the way; editorCorpusTest holds the flag to PHP.
 * rewritten_by_tinymce4: whether the text TinyMCE 4 posts is another than the form showed; EditorPassThroughCest holds the flag to the engine.
 * source: optional; true where the form shows the text as source, without an editor, to an author who has the preferences it needs.
 * image: whether it carries an image; until #5690 is settled no test holds such a fixture to how an image is filtered, converted or rendered.
 * needs: optional; under prefs the core preferences its author has to have, under outbound the hosts its markup makes a browser ask for.
 * note: what the fixture stands for.
 */

return array(
	'headings_and_paragraphs' => array(
		'stored' => <<<'STORED'
[html]<h2>A heading</h2>
<p>A paragraph with <strong>bold</strong>, <em>italic</em> and <span style=&quot;text-decoration: underline;&quot;>underlined</span> words.</p>
<p>A second paragraph.</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A heading and paragraphs with bold, italic and underlined words, formatted from the toolbar.',
	),
	'lists' => array(
		'stored' => <<<'STORED'
[html]<ul>
<li>First item</li>
<li>Second item</li>
<li>Third item</li>
</ul>
<ol>
<li>Step one</li>
<li>Step two</li>
</ol>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A bulleted and a numbered list made from the toolbar.',
	),
	'table' => array(
		'stored' => <<<'STORED'
[html]<table class=&quot;table table-striped table-bordered&quot; style=&quot;border-collapse: collapse; width: 100%;&quot;>
<tbody>
<tr>
<td style=&quot;width: 50%;&quot;>Name</td>
<td style=&quot;width: 50%;&quot;>Value</td>
</tr>
<tr>
<td style=&quot;width: 50%;&quot;>Engine</td>
<td style=&quot;width: 50%;&quot;>TinyMCE</td>
</tr>
</tbody>
</table>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A table inserted from the Table menu, carrying the default classes the configuration gives it.',
	),
	'button_link' => array(
		'stored' => <<<'STORED'
[html]<p><a href=&quot;https://example.com/more&quot; class=&quot;btn btn-primary&quot;>Read more</a> about it.</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A link given a button class from the link dialog\'s class list.',
	),
	'alignment' => array(
		'stored' => <<<'STORED'
[html]<div class=&quot;text-center&quot;>Centred text</div>
<div class=&quot;text-right&quot;>Right-aligned text</div>
<p style=&quot;text-align: center;&quot;>Centred by the toolbar</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'Two blocks aligned from the Formats menu and a paragraph centred from the toolbar.',
	),
	'highlighted_pre' => array(
		'stored' => <<<'STORED'
[html]<pre class=&quot;prettyprint linenums&quot;>echo &quot;Hello&quot;;</pre>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A code block from the Formats menu, carrying the highlighting classes.',
	),
	'glyph' => array(
		'stored' => <<<'STORED'
[html]<p>Liked<i class=&quot;fas fa-heart&quot;></i></p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A FontAwesome glyph inserted from the media manager.',
	),
	'emote' => array(
		'stored' => <<<'STORED'
[html]<p>Smile <img src=&quot;/e107_images/emotes/default/alien.png&quot; title=&quot;Alien!png&quot;></p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => true,
		'note' => 'An emote inserted from the smileys panel.',
	),
	'media_image' => array(
		'stored' => <<<'STORED'
[html]<p>Pictured:[img loading=lazy]{e_MEDIA_IMAGE}2026-11/editor_fixture.png[/img]</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => true,
		'note' => 'An image inserted from the media manager.',
	),
	'inserted_bbcode' => array(
		'stored' => <<<'STORED'
[html]<p>Before <x-bbcode alt=&quot;W2JdYm9sZFsvYl0=&quot;></x-bbcode>  </p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A bbcode inserted from Insert > e107 BBcode, which leaves a space and a no-break space (U+00A0) after the element.',
	),
	'page_break' => array(
		'stored' => <<<'STORED'
[html]<p>Page one</p>
<p>[newpage]Page two</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'A page break inserted from the Insert menu; the engine\'s own page break plugin rewrites the marker on load, before the e107 plugin sees the text.',
	),
	'video' => array(
		'stored' => <<<'STORED'
[html]<div class=&quot;video-responsive &quot;><iframe width=&quot;560&quot; height=&quot;315&quot; style=&quot;background-size: 100%; background-image: url(&#039;https://i1.ytimg.com/vi/dQw4w9WgXcQ/mqdefault.jpg&#039;); border: 0px;&quot; class=&quot;embed-responsive-item&quot; src=&quot;//www.youtube.com/embed/dQw4w9WgXcQ?&quot; allowfullscreen=&quot;allowfullscreen&quot;></iframe></div>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'needs' => array('outbound' => array('i1.ytimg.com')),
		'note' => 'A YouTube video inserted from the media manager; the editor draws its placeholder picture from i1.ytimg.com.',
	),
	'iframe' => array(
		'stored' => <<<'STORED'
[html]<p>An embed:</p>
<p><iframe width=&quot;560&quot; height=&quot;315&quot; src=&quot;https://www.youtube.com/embed/dQw4w9WgXcQ&quot; allowfullscreen=&quot;allowfullscreen&quot;></iframe></p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'An iframe embedded from Insert > Media.',
	),
	'object_and_embed' => array(
		'stored' => <<<'STORED'
[html]<p>A movie:</p>
<p><object></object></p>
<p><embed width=&quot;400&quot; height=&quot;300&quot; src=&quot;/e107_media/movie.swf&quot; type=&quot;application/x-shockwave-flash&quot;></p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'needs' => array('prefs' => array('post_script' => 250)),
		'note' => 'An object and an embed from Insert > Media, as stored for an author who may post script; the object keeps no attribute.',
	),
	'plain_text' => array(
		'stored' => <<<'STORED'
First line
Second line

A line after a blank one, with &quot;quotes&quot;, an &#039;apostrophe&#039; &amp; an ampersand.
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'Plain text with line breaks, typed with the visual editor off.',
	),
	'bbcode_text' => array(
		'stored' => <<<'STORED'
[b]Bold[/b] and [i]italic[/i] text.
[link=https://example.com/]A link[/link]
[list]
[*]One
[*]Two
[/list]
[center]Centred[/center]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'Text of the bbcode era, typed with the visual editor off.',
	),
	'html_without_marker' => array(
		'stored' => <<<'STORED'
<p>A paragraph with <strong>bold</strong> text and a <a href=&quot;https://example.com/&quot;>link</a>.</p>
<p>A second paragraph.</p>
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'HTML typed with the visual editor off, so stored without the [html] marker.',
	),
	'font' => array(
		'stored' => <<<'STORED'
[html]<p>A paragraph with <font color=&quot;#ff0000&quot; size=&quot;4&quot;>red text</font> in it.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A font element in a row an older editor saved; a save drops the tag and keeps its text, so this value is written by hand.',
	),
	'center' => array(
		'stored' => <<<'STORED'
[html]<p>A paragraph before it.</p>
<center>Centred the old way</center>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A center element in a row an older editor saved; a save drops the tag and keeps its text, so this value is written by hand.',
	),
	'script' => array(
		'stored' => <<<'STORED'
[html]<p>Before the script.</p>
<p>
<script>var answer = 42;</script>
</p>[/html]
STORED
		,
		'todb_identity' => true,
		'source' => true,
		'image' => false,
		'needs' => array('prefs' => array('post_script' => 250)),
		'note' => 'A script element entered in the source view by an author who may post script.',
	),
	'event_handler' => array(
		'stored' => <<<'STORED'
[html]<p>Hover over <span onmouseover=&quot;this.title = this.textContent;&quot;>this text</span> to see it as a tooltip.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'source' => true,
		'image' => false,
		'needs' => array('prefs' => array('post_script' => 250)),
		'note' => 'An element with an inline event handler entered in the source view by an author who may post script.',
	),
	'script_link' => array(
		'stored' => <<<'STORED'
[html]<p>A <a href=&quot;javascript:void(0);&quot;>link that does nothing</a> when clicked.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'needs' => array('prefs' => array('post_script' => 250)),
		'note' => 'A link with a javascript: address in a row an older editor saved for an author who may post script; a save replaces the address, so this value is written by hand.',
	),
	'struck_text' => array(
		'stored' => <<<'STORED'
[html]<p>Some <strike>struck</strike> text.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'Text struck through with the old strike element, as an older editor or a hand wrote it.',
	),
	'misnested_inline' => array(
		'stored' => <<<'STORED'
[html]<p>One <b>bold <i>both</b> italic</i> two.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'Two inline elements closed in the wrong order, written by hand.',
	),
	'link_around_blocks' => array(
		'stored' => <<<'STORED'
[html]<a href=&quot;/news.php&quot;><div class=&quot;card&quot;><h3>Head</h3><p>Text</p></div></a>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A link around a whole card, written by hand.',
	),
	'nested_paragraph' => array(
		'stored' => <<<'STORED'
[html]<p>One <div>two</div> three.</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A block inside a paragraph, written by hand.',
	),
	'padded_attributes' => array(
		'stored' => <<<'STORED'
[html]<p class=&quot; lead &quot; title=&quot; A title &quot;>Text.</p>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'Attribute values with blanks at their ends, written by hand.',
	),
	'element_ids' => array(
		'stored' => <<<'STORED'
[html]<h2 id=&quot;title&quot;>Title</h2>
<p id=&quot;images&quot;>Images</p>
<p><a name=&quot;links&quot;></a>Links</p>
<p id=&quot;about&quot;>About</p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'Ids and an old-style anchor for links into the page, written by hand.',
	),
	'noscript' => array(
		'stored' => <<<'STORED'
[html]<p>Text.</p>
<noscript><p>No script.</p></noscript>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => false,
		'image' => false,
		'note' => 'What a browser without script shows, written by hand.',
	),
	'object_fallback' => array(
		'stored' => <<<'STORED'
[html]<p><object data=&quot;/e107_media/manual.pdf&quot; type=&quot;application/pdf&quot; width=&quot;400&quot; height=&quot;300&quot;><p>No viewer.</p></object></p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'An object with a paragraph to show in its place, written by hand.',
	),
	'template_contents' => array(
		'stored' => <<<'STORED'
[html]<p>Text.</p>
<div><template><p class=&quot;card&quot;>A card.</p></template></div>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A template element that a script on the page copies from, written by hand.',
	),
	'drawing_title' => array(
		'stored' => <<<'STORED'
[html]<p>Text.</p>
<p><svg width=&quot;9&quot;><title>A <b>drawing</b></title></svg></p>[/html]
STORED
		,
		'todb_identity' => false,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'note' => 'A drawing whose title holds an element, written by hand.',
	),
	'contact_form' => array(
		'stored' => <<<'STORED'
[html]<p>Write to us.</p>
<form action=&quot;/contact.php&quot; method=&quot;post&quot;><p><input type=&quot;text&quot; name=&quot;name&quot;> <input type=&quot;text&quot; name=&quot;email&quot;> <input type=&quot;submit&quot; name=&quot;submit&quot; value=&quot;Send&quot;></p></form>[/html]
STORED
		,
		'todb_identity' => true,
		'rewritten_by_tinymce4' => true,
		'image' => false,
		'needs' => array('prefs' => array('post_script' => 250)),
		'note' => 'A form with fields called like properties of a form, written by hand by an author who may post script.',
	),
);
