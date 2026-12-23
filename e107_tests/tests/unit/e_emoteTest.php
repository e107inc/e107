<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Emoticons turned into images and back into codes.
 */
class e_emoteTest extends \Codeception\Test\Unit
{
	/**
	 * Texts holding the default pack's smile, and what the reverse gives back: the first of the smile's codes.
	 *
	 * @return array
	 */
	public function textsWithAnEmoticon()
	{
		return array(
			'one emoticon and nothing else' => array(':)', ':)'),
			'an emoticon between words' => array('Thanks :) see you', 'Thanks :) see you'),
			'another code for the same emoticon' => array(':-)', ':)'),
		);
	}

	/**
	 * @dataProvider textsWithAnEmoticon
	 * @param string $text
	 * @param string $code
	 */
	public function testFilterEmotesRevGivesBackACodeForEachEmoticon($text, $code)
	{
		$emote = new e_emote();
		$images = $emote->filterEmotes($text);

		self::assertNotSame($text, $images);
		self::assertSame($code, $emote->filterEmotesRev($images));
	}

	/**
	 * @return array[] a stored text, and the page it makes with each of its images written as {smile}
	 */
	public function storedTextsWithAnEmoticon()
	{
		return array(
			'between words'                 => array('Thanks :) see you', 'Thanks {smile} see you'),
			'just after a tag'              => array('<b>x</b>:)', '<b>x</b>{smile}'),
			'alone in an element'           => array('<p>:)</p>', '<p>{smile}</p>'),
			'after a "<" that is text'      => array('5 < 6 :)', '5 < 6 {smile}'),
			'in the title of a link'        => array('<a href=&quot;/x&quot; title=&quot;a :) b&quot;>l :)</a> :)', '<a href="/x" title="a :) b">l {smile}</a> {smile}'),
			'in the text for a picture'     => array('<img src=&quot;/a.png&quot; alt=&quot;a :)&quot;> :)', '<img src="/a.png" alt="a :)"> {smile}'),
			'after a ">" in an address'     => array('<a href=&quot;/x?a>:)<i/lang=x>&quot;>l</a> :)', '<a href="/x?a>:)<i/lang=x>">l</a> {smile}'),
			'in a comment'                  => array('<!-- a :) --><p>b :)</p>', '<!-- a :) --><p>b {smile}</p>'),
			'in the text instead of a frame' => array('<iframe src=&quot;/x&quot;>a :)</iframe> :)', '<iframe src="/x">a :)</iframe> {smile}'),
			'in a page written as HTML'     => array('[html]<p title=&quot;a :) b&quot;>c :)</p>[/html]', '<!-- bbcode-html-start --><p title="a :) b">c {smile}</p><!-- bbcode-html-end -->'),
		);
	}

	/**
	 * @dataProvider storedTextsWithAnEmoticon
	 * @param string $stored
	 * @param string $page
	 */
	public function testAnEmoticonGoesIntoTextOnly($stored, $page)
	{
		self::assertNotEmpty(e107::getPref('smiley_activate'), 'precondition: emoticons are on, as they are once e107 is installed');

		$html = e107::getParser()->toHTML($stored, true, 'BODY');

		self::assertSame($page, preg_replace("#<img class='e-emoticon' src='[^']*/smile\.png' alt=\"smile\"  />#", '{smile}', $html));
	}
}
