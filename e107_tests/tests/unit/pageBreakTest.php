<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Opens the parts of a custom page that page.php splits at [newpage].
 */
class pageBreakTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ScriptClassPages;

	const TITLE = 'pageBreakTest';

	protected function _after()
	{
		e107::getDb()->delete('page', "page_title = '".self::TITLE."'");
	}

	/**
	 * @return array[] a page's text, the number of a part, and what that part shows and doesn't show
	 */
	public function pagesInParts()
	{
		return array(
			'without the html bbcode'        => array('<p>first</p>[newpage]<p>second</p>', 1, '<p>second</p>', '<p>first</p>'),
			'with it'                        => array('[html]<p>first</p>[newpage]<p>second</p>[/html]', 1, '<p>second</p>', '[/html]'),
			'with a title'                   => array('[html]<p>first</p>[newpage=More]<p>second</p>[/html]', 1, '<p>second</p>', '[newpage'),
			'its first part'                 => array('<p>first</p>[newpage]<p>second</p>', 0, '<p>first</p>', '<p>second</p>'),
			'a comment before the break'     => array('<!-- a --><p>first</p>[newpage]<p>second</p>', 1, '<p>second</p>', '<p>first</p>'),
			'a comment around the break'     => array('<p>first</p><!-- a[newpage]<b>note</b> --><p>last</p>', 1, '<p>last</p>', '<b>note</b>'),
			'the same, with a title'         => array('<p>first</p><!-- a[newpage=More]<b>note</b> --><p>last</p>', 1, '<p>last</p>', '<b>note</b>'),
			'the same, in the html bbcode'   => array('[html]<p>first</p><!-- a[newpage]<b>note</b> --><p>last</p>[/html]', 1, '<p>last</p>', '<b>note</b>'),
			'a comment and a break after it' => array('<!-- a[newpage]<b>note</b> --><p>first</p>[newpage]<p>second</p>', 1, '<p>second</p>', '<b>note</b>'),
			'an iframe around the break'     => array('<p>first</p><iframe src=&quot;/x&quot;>a[newpage]<b>note</b></iframe><p>last</p>', 1, '<p>last</p>', '<b>note</b>'),
			'a value with a break'           => array('<p>first</p><img alt=&quot;&amp;quot; lang=x [newpage]&quot;><p>last</p>', 0, '<p>last</p>', '" lang=x'),
			'a tag with a break'             => array('<p>first</p><p class=&quot;a&quot; [newpage] lang=x>last</p>', 0, 'last</p>', '<p>last</p>'),
			'a page with a "<" in its text'  => array("[b]Intro[/b]\ntext[newpage=Setup]Set it up.[newpage=Loops]Loop while i<n.[newpage=End]Done.", 1, 'Set it up.', 'Done.'),
			'the same, in its last part'     => array("[b]Intro[/b]\ntext[newpage=Setup]Set it up.[newpage=Loops]Loop while i<n.[newpage=End]Done.", 3, 'Done.', 'Set it up.'),
			'arrows around the break'        => array('a <- b[newpage]c -> d[newpage]last', 2, 'last', 'a <- b'),
			'a code sample with a "<"'       => array("Intro[newpage]Write this:\n[code]<p>Hello</p>\nfor (i=0;i<n;i++) x();[/code][newpage]Done", 2, 'Done', 'Write this'),
			'a value around the break'       => array('<p title=&quot;&{a[newpage]<b>note</b>}&quot;>last</p>', 1, 'last</p>', '<b>note</b>'),
			'a break in a tag in a noscript' => array('<noscript><a href=&quot;/x[newpage]?<i lang=x&quot;>a</a></noscript><p>last</p>', 1, '<noscript><a href="/x', '[newpage'),
			'a hide block behind an iframe'  => array('<p>first</p><iframe src=&quot;/x&quot;>a <b</iframe>[hide]x9k[/hide][newpage]<p>last</p><iframe src=&quot;/y&quot;></iframe>', 0, '<p>first</p>', 'x9k'),
			'a hide block around an iframe'  => array('<p>first</p>[hide]<iframe src=&quot;/x&quot;>a <b</iframe>x9k[/hide][newpage]<p>second</p><iframe src=&quot;/y&quot;></iframe>', 1, '<p>second</p>', 'x9k'),
			'a break between its tags'       => array('<noscript><p>first</p>[newpage]<p>second</p></noscript>', 1, '<p>second</p>', '<p>first</p>'),
		);
	}

	public function testBlockTagsAreTakenOutOfAPageReadAsAWhole()
	{
		$texts = array(
			'<p title=&quot;&{&#039;><i lang=x>}&quot;>first</p><h2>second</h2>'      => 'firstsecond',
			'<p title=&quot;a&quot;>first</p><h2>second</h2><!-- <p>a</p> --><b>c</b>' => 'firstsecond<b>c</b>',
			'<!--><i lang=x>k</i>--><p>first</p>'                                      => 'first',
		);

		foreach($texts as $text => $shown)
		{
			$page = e107::getScBatch('page', null, 'cpage')->setVars(array('page_text' => $text));

			self::assertSame($shown, $page->sc_cpagebody(array('strip' => 'blocks')), $text);
		}

		$text = '<!--><i lang=x>k</i>--><p>first</p><iframe src=&quot;/x&quot;>a <b</iframe>[hide]x9k[/hide]<iframe src=&quot;/y&quot;></iframe>';
		$html = e107::getScBatch('page', null, 'cpage')->setVars(array('page_text' => $text))->sc_cpagebody(array('strip' => 'blocks'));

		self::assertStringContainsString('first', $html);
		self::assertStringNotContainsString('x9k', $html);
	}

	/**
	 * @dataProvider pagesInParts
	 */
	public function testAPartIsReadAsAPieceOfItsWholePage($text, $part, $shown, $notShown)
	{
		$page = $this->open($text, '.'.$part);

		self::assertStringContainsString($shown, $page);
		self::assertStringNotContainsString($notShown, $page);
	}

	public function testAPartIsRenderedAsAPageWithoutBreaksIs()
	{
		$texts = array(
			'<p title=&quot;&amp;quot;a&amp;quot;&quot;>first</p>',
			'<p>[link]/a&#039;b[/link]</p>',
			'<p>[quote=a&#039;b]c[/quote]</p>',
			'<p>[code]<b>a &amp;quot; b</b>[/code]</p>',
			'<p>a &amp;quot; &amp;amp; b</p>',
		);

		foreach($texts as $text)
		{
			e107::getBB()->setClass('page');
			$once = e107::getParser()->toHTML($text, true, 'BODY');
			e107::getBB()->clearClass();

			self::assertStringContainsString($once, $this->open($text, ''), $text);
			self::assertStringContainsString($once, $this->open($text.'[newpage]<p>second</p>', '.0'), $text);
			self::assertStringContainsString($once, $this->open('<p>first</p>[newpage]'.$text, '.1'), $text);
		}
	}

	/**
	 * @param string $text
	 * @param string $part a dot and the number of the part, or ''
	 * @return string the page a visitor gets
	 */
	private function open($text, $part)
	{
		$id = e107::getDb()->insert('page', array(
			'page_title'     => self::TITLE,
			'page_sef'       => '',
			'page_text'      => $text,
			'page_author'    => 1,
			'page_datestamp' => time(),
			'page_class'     => e_UC_PUBLIC,
			'page_password'  => '',
			'page_template'  => 'default',
		));

		return $this->openAsScriptClass(e_UC_NOBODY, 'page.php', $id.$part);
	}
}
