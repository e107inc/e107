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
 * A stored poll's title as {QUESTION} prints it.
 */
class pollTitleTest extends \Codeception\Test\Unit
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
	public function titles()
	{
		return array(
			'plain'                => array('Which tea?', 'Which tea?'),
			'with entities'        => array('Tom&#039;s &quot;5 &lt; 6&quot; &amp; &#036;5 &#123;SITENAME&#125;', 'Tom\'s "5 &lt; 6" &amp; &#036;5 &#123;SITENAME&#125;'),
			'bbcode'               => array('Which [b]tea[/b]?', "Which <strong class='bbcode bold bbcode-b'>tea</strong>?"),
			'markup'               => array('<div class=&quot;big&quot;>Which <em style=&quot;color:red&quot;>tea</em> at &#036;5?</div>', '<div class="big">Which <em style="color:red">tea</em> at &#036;5?</div>'),
			'a handler'            => array('Which <em onclick=&quot;go()&quot;>tea</em>?', 'Which <em>tea</em>?'),
			'a script'             => array('Which tea?<script>go()</script>', 'Which tea?'),
			'a frame with content' => array('Which tea?<iframe><img src="tea.png" onclick="go()"></iframe>', 'Which tea?'),
		);
	}

	/**
	 * @dataProvider titles
	 */
	public function testATitleKeepsItsMarkupButNoScriptOrFrames($stored, $printed)
	{
		$restorePrefs = $this->withCorePrefs(array('post_script' => e_UC_PUBLIC));

		try
		{
			$sc = e107::getScBatch('poll');
			$sc->setVars($this->pollRow(array('poll_title' => $stored)));

			self::assertSame($printed, $sc->sc_question());
		}
		finally
		{
			$restorePrefs();
		}
	}
}
