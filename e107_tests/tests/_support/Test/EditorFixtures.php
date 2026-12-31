<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * Texts and names the editor tests share that are no stored body of tests/_data/editor/corpus.php, which {@see EditorCorpus} reads.
 */
final class EditorFixtures
{
	/** A body of one paragraph, for a case about what is put beside it. */
	const PARAGRAPH = '[html]<p>Before</p>[/html]';

	/** A font element, so that filtering shows, with the sequences {@see \e_parse::toForm()} decodes only before a page's first editor area. */
	const PERCENT = '[html]<p><font color=&quot;#ff0000&quot;>rate</font> 100% q=a%20b %3Cb%3E %27</p>[/html]';

	/** A body whose markup is stored encoded, so that a form shows the markup as text. */
	const ENCODED = 'A member typed &lt;b&gt;bold&lt;/b&gt; and &lt;a href=&quot;https://example.test/&quot;&gt;a link&lt;/a&gt; as text.';

	/** What {@see \e_parse::toDB()} makes of the corpus's font body: it drops the font element and keeps what was inside. */
	const FONT_FILTERED = '[html]<p>A paragraph with red text in it.</p>[/html]';

	/** The corpus's font body with "red text" edited to "edited text" in a form, as the form posts it. */
	const FONT_EDITED = '[html]<p>A paragraph with <font color="#ff0000" size="4">edited text</font> in it.</p>[/html]';

	/** What {@see \e_parse::toDB()} makes of the corpus's font body with "red text" edited to "edited text" in a form. */
	const FONT_EDITED_FILTERED = '[html]<p>A paragraph with edited text in it.</p>[/html]';

	/** A rich-text extended field of a member's: its name, its column, the name of its box, and its default where a case gives it one. */
	const EXTENDED_FIELD = 'k4w2about';

	const EXTENDED_COLUMN = 'user_k4w2about';

	const EXTENDED_BOX = 'ue[user_k4w2about]';

	const EXTENDED_DEFAULT = '[html]<p>The default.</p>[/html]';

	/** A plain extended field beside it: its name and its column. */
	const EXTENDED_PLAIN_FIELD = 'k4w2motto';

	const EXTENDED_PLAIN_COLUMN = 'user_k4w2motto';
}
