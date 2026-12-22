<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 *
 * Where HugeRTE 1.0.15 would save something other than TinyMCE 4.9.11 does, by the fixture of corpus.php or the action the difference shows in; a key with no entry is one where both save the same.
 *
 * hugerte: what HugeRTE would save, exactly.
 * serialisation_only: whether what e107 stores after an edited save is the same text under both engines but for how it is written.
 * reason: the engine behaviour behind the difference, with its source in the unminified packages tinymce@4.9.11 and hugerte@1.0.15.
 */

return array(
	'video' => array(
		'hugerte' => <<<'HUGERTE'
[html]<div class="video-responsive"><iframe width="560" height="315" style="background-size: 100%; background-image: url('https://i1.ytimg.com/vi/dQw4w9WgXcQ/mqdefault.jpg'); border: 0px;" class="embed-responsive-item" src="//www.youtube.com/embed/dQw4w9WgXcQ?" allowfullscreen="allowfullscreen"></iframe></div>[/html]
HUGERTE
		,
		'serialisation_only' => true,
		'reason' => 'HugeRTE\'s sanitiser, which stays on, trims the blank the media manager leaves at the end of the class attribute (line 17468 of hugerte.js), so the element keeps the same class.',
	),
	'struck_text' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Some <s>struck</s> text.</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE reads a strike element as s (lines 14919 to 14923 of hugerte.js), and e107\'s save takes an s element out and keeps its text, so once the text is edited the words are no longer struck through. TinyMCE 4 made it a span with text-decoration: line-through (lines 20176 to 20181 of tinymce.js), which the save keeps. Saved untouched, the text keeps its strike, and the Strikethrough button writes the span under both engines (the formats HugeRTE is given).',
	),
	'misnested_inline' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>One <b>bold <i>both</i></b><i> italic</i> two.</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE parses with the browser\'s HTML parser (lines 18457 and 18464 of hugerte.js), which goes on with the italic after the bold ends, as the page shows the stored text; TinyMCE 4\'s own parser ended the italic with the bold.',
	),
	'link_around_blocks' => array(
		'hugerte' => <<<'HUGERTE'
[html]<a href="/news.php">
<div class="card">
<h3>Head</h3>
<p>Text</p>
</div>
</a>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE\'s schema lets a link hold blocks (line 2823 of hugerte.js) and keeps it, where TinyMCE 4\'s lets it hold phrases alone (line 5472 of tinymce.js) and drops the link around the card.',
	),
	'nested_paragraph' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>One</p>
<div>two</div>
<p>three.</p>
<p></p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE parses with the browser\'s HTML parser (lines 18457 and 18464 of hugerte.js), which ends a paragraph where a block starts inside it and makes an empty paragraph of the end tag left over; TinyMCE 4\'s own parser dropped that tag. The e107 plugin drops such a paragraph in a quote only.',
	),
	'padded_attributes' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p class="lead" title="A title">Text.</p>[/html]
HUGERTE
		,
		'serialisation_only' => true,
		'reason' => 'HugeRTE\'s sanitiser, which stays on, trims the blanks at both ends of an attribute\'s value (line 17468 of hugerte.js). The class is the same, and so are the words of the title.',
	),
	'noscript' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Text.</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE\'s sanitiser, which stays on, removes a noscript element that holds an element, with everything in it (line 17178 of hugerte.js). A form whose save keeps an untouched text keeps it until the text is edited; a form that draws an editor area of its own loses it on any save, with nothing touched. One that holds plain text alone stays.',
	),
	'object_fallback' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p><object>
<p>No viewer.</p>
</object></p>[/html]
HUGERTE
		,
		'serialisation_only' => true,
		'reason' => 'HugeRTE writes a line break before and after a paragraph inside an object, where TinyMCE 4 wrote none.',
	),
	'template_contents' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Text.</p>
<div></div>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE builds its tree from the child nodes a browser gives an element (line 18300 of hugerte.js), and what a template element holds is not among them, so the element comes out empty; TinyMCE 4\'s own parser read it as the element\'s children. e107 takes the element out under either engine and leaves what it held: as it takes the text from the editor where the author may post script, as here, and in its save for every author. So after an edited save its words are on the page under TinyMCE 4 and gone under HugeRTE. A form that draws an editor area of its own loses them on any save, with nothing touched.',
	),
	'typed_before_a_one_letter_word' => array(
		'hugerte' => "[html]<p>xA paragraph with\xC2\xA0<strong>red text</strong> in it.</p>[/html]",
		'serialisation_only' => false,
		'reason' => 'After a typed character whose next character but one is a blank, HugeRTE\'s input handler turns the blank that ends the text node typed into, before the strong element, into a no-break space (U+00A0, between "with" and "<strong>" here): lines 26584 to 26590 of hugerte.js call normalizeNbsps (lines 11987 to 12001), which leans one character right of the caret (lines 11918 to 11934) and then rewrites the node\'s last character (lines 11974 to 11985).',
	),
	'quoted_reply_of_a_post_with_an_empty_paragraph' => array(
		'hugerte' => <<<'HUGERTE'
[html]<blockquote>
<p></p>
<p>One.</p>
<p></p>
<p>Two.</p>
<p></p>
<small><cite title="admin">admin</cite></small></blockquote>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'The quote bbcode wraps the quoted post in a paragraph (line 7 of e107_core/bbcodes/quote.bb), and HugeRTE, which parses with the browser\'s HTML parser (lines 18457 and 18464 of hugerte.js), makes an empty paragraph of each end of it, where TinyMCE 4\'s own parser repaired the nesting silently. The e107 plugin drops those two only while the text holds no empty paragraph of its own, because the parse pads them with the same <br> as an author\'s (lines 29872 to 29881 of hugerte.js); a blank line made with Enter is stored as one, so with it every empty paragraph stays.',
	),
	'inserted_a_bbcode_that_renders_as_a_block' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p><x-bbcode alt="W2NlbnRlcl14Wy9jZW50ZXJd">x</x-bbcode>Before</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'Insert > e107 BBcode wraps the rendering of the bbcode, here [center]x[/center], in an element HugeRTE knows as a kind of span, and a span holds no div, so HugeRTE takes the div off the rendering as it inserts it (lines 12718 to 12730 of hugerte.js), where TinyMCE 4 keeps it and writes a line break on each side of it. Both keep the bbcode, which is what is stored. The rendering is saved a second time, beside the element, from the first edited save after reopening under HugeRTE and from the second under TinyMCE 4.',
	),
	'typed_beside_a_top_level_bbcode_that_renders_as_a_block' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>xElsewhere.</p>
<div class="bbcode-center bbcode-center-news" style="text-align: center;">x</div>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE drops an inserted bbcode\'s element that stands outside any paragraph and whose rendering is a block, and keeps the rendering once: it takes the div out of the element, which may not hold one, and removes the element left empty (lines 12731 to 12795 of hugerte.js). TinyMCE 4 keeps the element and saves one more copy of the rendering beside it on every edited save. No e107 menu stores this shape, since Insert > e107 BBcode puts the element in a paragraph; it takes hand-written source. A form whose save keeps an untouched text keeps such an element until the text is edited; a form that draws an editor area of its own loses it on any save, with nothing touched. Letting the element hold blocks (custom_elements with the children "@flow") makes the menu\'s own insert save a second copy of the rendering at once.',
	),
	'inserted_a_no_break_space' => array(
		'hugerte' => "[html]<p>Word here<span class=\"mce-nbsp-wrap\">\xC2\xA0</span></p>[/html]",
		'serialisation_only' => false,
		'reason' => 'Insert > Nonbreaking space under HugeRTE puts the space into a span with the class mce-nbsp-wrap and contenteditable="false" while the visualchars plugin is loaded, as every bundled template loads it, whatever nonbreaking_wrap says (lines 57 to 63 of plugins/nonbreaking/plugin.js); e107 keeps the span and its class and drops contenteditable as it takes the text from the editor. Under TinyMCE 4 the same menu item leaves nothing in what it would save.',
	),
	'aligned_preformatted_text' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p style="text-align: center;">Word here</p>
<pre style="text-align: center;">Code here</pre>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE\'s alignments take a pre element (lines 21369 to 21376 of hugerte.js); TinyMCE 4\'s do not (line 19368 of tinymce.js), so its button does nothing there.',
	),
	'pressed_the_colour_button_before_choosing_a_colour' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p><span style="color: #000000;">Word</span> here</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE\'s text colour button starts with black and applies it (color_default_foreground, lines 13124 and 13220 of themes/silver/theme.js); TinyMCE 4\'s removes the colour until one has been chosen (lines 236 to 239 of plugins/textcolor/plugin.js).',
	),
	'typed_at_the_end_of_a_link' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>See <a href="/news.php">this</a>x</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'End behind a link that closes a paragraph leaves HugeRTE\'s caret after the link and TinyMCE 4\'s inside it, so what is typed next lands beside the link and not in it. Both engines have the same boundary for links (inline_boundaries_selector); no option moves the caret.',
	),
	'linked_a_www_address' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p><a href="https://www.example.test">Word</a> here</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'Both link dialogs offer to complete an address that begins with www. HugeRTE offers https:// (link_default_protocol, lines 257 to 260 of plugins/link/plugin.js), TinyMCE 4 http:// (lines 508 to 510 of plugins/link/plugin.js). The option is left at HugeRTE\'s own value.',
	),
	'inserted_a_video_address' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Word here<iframe width="560" height="314" src="https://www.youtube.com/embed/dQw4w9WgXcQ" allowfullscreen="allowfullscreen"></iframe></p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE\'s media dialog puts https:// before the address it embeds (lines 416 and 492 to 503 of plugins/media/plugin.js), where TinyMCE 4 left the scheme to the page (line 452 of plugins/media/plugin.js). The same video shows.',
	),
	'changed_the_border_of_a_table' => array(
		'hugerte' => <<<'HUGERTE'
[html]<table class="table table-striped table-bordered" style="border-collapse: collapse; border-width: 2px;" border="1">
<tbody>
<tr>
<td style="border-width: 2px;">One</td>
<td style="border-width: 2px;">Two</td>
</tr>
</tbody>
</table>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'After any change in the Table properties dialog HugeRTE writes the template\'s default attributes for a table over the table\'s own (lines 2632 to 2639 of plugins/table/plugin.js), so the class the author gave it is replaced by the default class, and a border width goes on the table and on every cell as a style (lines 2594 to 2624), where TinyMCE 4 wrote a border attribute and kept the class. Submitted with nothing changed, the dialog changes nothing.',
	),
	'pasted_text_with_tabs' => array(
		'hugerte' => "[html]<p>Word here</p>\n<p>a \xC2\xA0 \xC2\xA0b</p>\n<p>c</p>[/html]",
		'serialisation_only' => false,
		'reason' => 'HugeRTE puts four spaces for a tab in pasted plain text and keeps them apart with no-break spaces (paste_tab_spaces, lines 7397 to 7400, and lines 27367 to 27369 of hugerte.js), where TinyMCE 4 passed the tab on (lines 1622 to 1625 of plugins/paste/plugin.js), which a page shows as one blank.',
	),
	'pasted_word_markup' => array(
		'hugerte' => "[html]<p>Word here</p>\n<p class=\"MsoNormal\"><span lang=\"EN-GB\">Word text<p></p></span></p>\n<p class=\"MsoListParagraph\"><span>·\xC2\xA0\xC2\xA0 </span>Item</p>[/html]",
		'serialisation_only' => false,
		'reason' => 'HugeRTE has no filter for what Word puts on the clipboard, which TinyMCE 4\'s paste plugin had (lines 348 and 700 to 703 of plugins/paste/plugin.js), so Word\'s classes stay, a list item stays a paragraph that starts with its bullet, and e107 makes empty paragraphs of the empty o:p elements as it takes the text from the editor. No text is lost. The case pastes such markup copied from a page, not from Word itself.',
	),
	'pasted_a_link_and_a_paragraph_inside_a_link' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>See <a href="#one">s</a></p>
<p>a copied link</p>
<p>Second</p>
<p><a href="#one">tored</a> now</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'With the caret inside a link, HugeRTE parses what is pasted as if it stood in that link (lines 13206 to 13212 of hugerte.js), where a link inside a link is not valid (line 12843), so a link in a pasted paragraph loses its address and keeps its text. TinyMCE 4 splits the link around the pasted paragraphs and keeps both. Pasted as part of a line, or with the caret after the link, the link is kept by both.',
	),
	'pasted_a_link_at_the_end_of_a_link' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>See <a href="#one">stored</a><span>a </span><a href="https://example.test/">copied</a><span> link</span></p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'End behind a link that closes a paragraph leaves HugeRTE\'s caret after the link and TinyMCE 4\'s inside it, so HugeRTE pastes beside the link, where TinyMCE 4 pastes into it and makes the pasted words part of it.',
	),
	'pasted_an_address_over_a_word_as_text' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>https://example.test/ here</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'Where a paste is taken as text (the plugin\'s paste_as_text preference, Edit > Paste as text, or Ctrl+Shift+V), HugeRTE puts an address pasted over a selected word in the word\'s place, because a paste as text leaves out its smart paste (lines 27332 to 27338, 27367 to 27372 and 27495 of hugerte.js); TinyMCE 4 links the word to the address, because its paste as text goes through smart paste as any other (lines 751 to 757 and 1622 to 1626 of plugins/paste/plugin.js). An ordinary paste links the word under both.',
	),
	'inserted_a_table' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Word here</p>
<table class="table table-striped table-bordered" style="border-collapse: collapse; width: 100%;">
<tbody>
<tr>
<td style="width: 49.9527%;"></td>
<td style="width: 49.9527%;"></td>
</tr>
<tr>
<td style="width: 49.9527%;"></td>
<td style="width: 49.9527%;"></td>
</tr>
</tbody>
</table>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE measures the drawn cells of a table it inserts and writes each one\'s width as its share of the table\'s, borders left out, where TinyMCE 4 divides 100% by the number of columns (line 5830 of plugins/table/plugin.js). Both give the columns the same width on the page.',
	),
	'media_manager_video' => array(
		'hugerte' => <<<'HUGERTE'
[html]<div class="video-responsive"><video width="320" height="240" controls="controls">
			  <source src="/e107_media/000000test/videos/editor-video.mp4" type="video/mp4" data-mce-fragment="1">
		
			  Your browser does not support the video tag.
			</video></div>
<p>Before</p>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'HugeRTE marks every element it inserts with data-mce-fragment (lines 13083 to 13090 and 13223 of hugerte.js) and takes the mark off the elements in the document only (line 13274), so the source element its media plugin keeps inside the video placeholder\'s data-mce-html is saved with data-mce-fragment="1", an attribute that does nothing on the page.',
	),
	'typed_a_heading_pattern_where_textpattern_is_loaded' => array(
		'hugerte' => <<<'HUGERTE'
[html]<p>Start</p>
<h1>Heading</h1>[/html]
HUGERTE
		,
		'serialisation_only' => false,
		'reason' => 'Where a template loads textpattern, stage 3a leaves HugeRTE its own text patterns, whose block patterns fire on the Space after "#" (its default text_patterns, lines 7416 to 7431 of hugerte.js) where TinyMCE 4\'s textpattern plugin fired them on Enter (lines 579 and 580 of plugins/textpattern/plugin.js), so a heading typed and saved before Enter is a heading under HugeRTE and a paragraph starting "# " under TinyMCE 4; after Enter both hold the same heading.',
	),
);
