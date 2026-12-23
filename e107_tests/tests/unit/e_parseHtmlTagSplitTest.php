<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The texts that are split at their HTML tags: for link words, for a wrap and for a cut.
 */
class e_parseHtmlTagSplitTest extends \Codeception\Test\Unit
{
	public function testATagEndsAtItsBracketAndALoneBracketIsText()
	{
		$tp = e107::getParser();

		self::assertSame("aaaaaa\naaaa<b c=\"dddddddd\">aaaaaa</b> < b", $tp->htmlwrap('aaaaaaaaaa<b c="dddddddd">aaaaaa</b> < b', 6));
		self::assertSame('a <b>b</b> < c', $tp->html_truncate('a <b>b</b> < c', 9));
		self::assertSame('one <b>two</b> thr...', $tp->html_truncate('one <b>two</b> three <b four', 11));
		self::assertSame('one <b>t...</b>', $tp->html_truncate('one <b>two three <b four', 5));
		self::assertSame("one <b>link</b> <\nlink", $this->linkwords()->toHTML("one <b>link</b> <\nlink", 'SUMMARY'));
		self::assertStringContainsString('<i title="link">', $this->linkwords()->toHTML('<i title="link">a</i> link <', 'BODY'));
		self::assertStringEndsWith('>link</a> <', $this->linkwords()->toHTML('<i title="link">a</i> link <', 'BODY'));
	}

	/**
	 * @dataProvider readerProvider
	 */
	public function testATextIsReadInStepWithItsLength($reader, $text)
	{
		$before = getrusage();

		self::assertNotSame('', $this->$reader($text));

		$after = getrusage();
		self::assertLessThan(5, $after['ru_utime.tv_sec'] - $before['ru_utime.tv_sec']);
	}

	public function readerProvider()
	{
		return array(
			'link words'              => array('withLinkWords', str_repeat('< ', 48000)),
			'wrap'                    => array('wrapped', str_repeat('< ', 48000)),
			'cut'                     => array('cut', str_repeat('< ', 48000)),
			'cut, with names of tags' => array('cut', str_repeat('<a', 120000)),
		);
	}

	private function withLinkWords($text)
	{
		return $this->linkwords()->toHTML($text, 'BODY');
	}

	private function wrapped($text)
	{
		return e107::getParser()->htmlwrap($text, 100);
	}

	private function cut($text)
	{
		return e107::getParser()->html_truncate($text, 100);
	}

	/**
	 * @return linkwords_parse one link word, "link", in the body only
	 */
	private function linkwords()
	{
		require_once e_PLUGIN . 'linkwords/e_parse.php';

		$linkwords = $this->make('linkwords_parse');
		$linkwords->cache(false);
		$linkwords->enable();
		$linkwords->setWordData(array(array('word' => 'link', 'link' => '/page-link', 'ext' => '', 'tip' => '', 'limit' => '3')));
		$linkwords->setAreaOpts(array('BODY' => '1'));

		return $linkwords;
	}
}
