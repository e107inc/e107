<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * A stored poll's choices on the ballot and in the results.
 */
class pollChoiceTest extends \Codeception\Test\Unit
{
	use \Test\PollRows, \Test\CorePrefs;

	protected function _before()
	{
		e107::plugLan('poll', 'global');
		require_once(e_PLUGIN.'poll/poll_class.php');
	}

	/**
	 * @return array
	 */
	public function choices()
	{
		return array(
			'plain'                  => array('Soup', 'Soup'),
			'with entities'          => array('Tom&#039;s &quot;5 &lt; 6&quot; &amp; more &#036;5', 'Tom&#039;s &quot;5 &lt; 6&quot; &amp; more &#036;5'),
			'a bare ampersand'       => array('R&D', 'R&D'),
			'a less-than sign'       => array('5 < 6', '5 &lt; 6'),
			'bold and italics'       => array('<b>Tea</b> &amp; <i class="mine">milk</i>', '<b>Tea</b> &amp; <i class="mine">milk</i>'),
			'a link'                 => array('<a href="http://example.com/?a=1&amp;b=2">Tea</a>', '<a href="http://example.com/?a=1&amp;b=2">Tea</a>'),
			'an image and a handler' => array('<img src="tea.png" alt="Tea" onclick="go()">', '<img src="tea.png" alt="Tea">'),
			'a frame'                => array('<iframe src="http://example.com/"></iframe>Tea', 'Tea'),
			'a frame with content'    => array('<iframe><img src="tea.png" onclick="go()"></iframe>Tea', 'Tea'),
			'a script'               => array('<script>go()</script>Tea', 'Tea'),
			'a paragraph'            => array('<p>Tea</p>', 'Tea'),
			'a page body'            => array('<body class="wide" onload="go()">Tea</body>', 'Tea'),
		);
	}

	/**
	 * @dataProvider choices
	 */
	public function testAChoicePrintsTheSameOnTheBallotAndInTheResults($stored, $printed)
	{
		$restorePrefs = $this->withCorePrefs(array('post_script' => e_UC_PUBLIC));

		try
		{
			$one = $this->render('notvoted', array('poll_options' => $stored."\x01Water\x01"));
			$many = $this->render('notvoted', array('poll_options' => $stored."\x01Water\x01", 'poll_allow_multiple' => 1));
			$results = $this->render('oldpolls', array('poll_options' => $stored."\x01Water\x01"));
		}
		finally
		{
			$restorePrefs();
		}

		self::assertStringContainsString('<span>'.$printed.'</span>', $one);
		self::assertStringContainsString('<span>'.$printed.'</span>', $many);
		self::assertStringContainsString('<strong>'.$printed.'</strong>', $results);
	}

	/**
	 * @param string $mode
	 * @param array $values
	 * @return string
	 */
	private function render($mode, array $values)
	{
		$poll = new poll;

		return $poll->render_poll($this->pollRow($values), 'forum', $mode, true);
	}
}
