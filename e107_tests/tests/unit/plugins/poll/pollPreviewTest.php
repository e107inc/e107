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
 * A poll's preview, which {@see poll::render_poll()} builds from the posted form, prints the poll as its page will once it is saved.
 */
class pollPreviewTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli, \Test\CorePrefs;

	const TYPED = 'Tom\'s "5 < 6" <i class=typed>& more</i>';
	const STORED = 'Tom&#039;s &quot;5 &lt; 6&quot; &amp; more';

	/** @var array */
	private $posted;

	/** @var array */
	private $cookies;

	protected function _before()
	{
		require_once(e_PLUGIN.'poll/poll_class.php');
		e107::plugLan('poll', 'global');

		if(!defined('SEP'))
		{
			define('SEP', ' &raquo; ');
		}

		$this->posted = $_POST;
		$this->cookies = $_COOKIE;
		\Test\CommandLineClasses::judge();
	}

	protected function _after()
	{
		$_POST = $this->posted;
		$_COOKIE = $this->cookies;
		\Test\CommandLineClasses::restore();
	}

	/**
	 * @return array
	 */
	public function previews()
	{
		return array('the forum' => array('forum'), 'the poll administration' => array('preview'));
	}

	/**
	 * @dataProvider previews
	 */
	public function testAnOptionPrintsAsItWillBeStored($type)
	{
		$page = $this->preview($type, array('poll_option' => array(self::TYPED, 'Salad')));

		self::assertStringContainsString(self::STORED, $page);
		self::assertStringContainsString('Salad', $page);
		self::assertStringNotContainsString('<i class=typed', $page);
	}

	/**
	 * The preview leaves out the choices that saving the poll leaves out, and keeps a 0.
	 *
	 * @dataProvider previews
	 */
	public function testAChoiceThatIsNotSavedIsNotPreviewed($type)
	{
		$page = $this->preview($type, array('poll_option' => array('Soup', '', '0', ' ', '<3', array('Salad'), 'Bread')));

		self::assertSame(3, preg_match_all('/name=\'votea\'/', $page), $page);
		self::assertStringContainsString("value='3' /> <span>Bread</span>", $page);
	}

	/**
	 * @dataProvider previews
	 */
	public function testATitlePrintsWithItsAuthorsRightsOnlyWhenTheFormCarriesItsToken($type)
	{
		$title = array('poll_title' => 'Which <em class="typed">soup</em>?');
		$restorePrefs = $this->withCorePrefs(array('post_html' => e_UC_MAINADMIN));

		try
		{
			$token = e107::getSession()->getFormToken();

			self::assertStringContainsString('Which <em class="typed">soup</em>?', $this->preview($type, $title + array('e-token' => $token)));

			foreach(array(array(), array('e-token' => ''), array('e-token' => strrev($token))) as $without)
			{
				$page = $this->preview($type, $title + $without);

				self::assertStringContainsString('soup', $page);
				self::assertStringNotContainsString('<em class', $page);
			}
		}
		finally
		{
			$restorePrefs();
		}
	}

	/**
	 * A theme without Bootstrap names the poll's author and links to its comments, neither of which the form asks for.
	 */
	public function testAThemeWithoutBootstrapPrintsOnlyWhatTheFormAsksFor()
	{
		$posted = array('fpreview' => 'Preview', 'poll_title' => 'Lunch?', 'poll_option' => array('Soup', 'Salad'), 'multipleChoice' => '0',
			'poll_comment' => '1', 'poll_id' => '7<i class=typed>', 'user_name' => '<i class=typed>Mia</i>', 'user_id' => '1', 'poll_votes' => '');

		$page = $this->withoutBootstrap("\$_POST = ".var_export($posted, true)."; \$poll = new poll; echo \$poll->render_poll(array('poll_admin_id' => 1) + \$_POST, 'forum', 'notvoted', true);");

		self::assertStringContainsString('<b>Soup</b>', $page);
		self::assertStringNotContainsString('comment.php', $page);
		self::assertStringNotContainsString('<i class=typed', $page);
	}

	public function testAThemeWithoutBootstrapKeepsAPostedOptionInItsField()
	{
		$posted = array('poll_option' => array(self::TYPED, 'Salad'));

		$page = $this->withoutBootstrap("\$_POST = ".var_export($posted, true)."; \$poll = new poll; echo \$poll->renderPollForm('forum');");

		self::assertSame(2, preg_match_all('/<input[^>]*name=\'poll_option\[\]\'[^>]*value="([^"]*)"/', $page, $fields), $page);
		self::assertSame(array(self::TYPED, 'Salad'), array_map(function($value) { return html_entity_decode($value, ENT_QUOTES, 'UTF-8'); }, $fields[1]));
		self::assertStringNotContainsString('<i class=typed', $page);
	}

	/**
	 * @param string $type
	 * @param array $posted what differs from a plain poll
	 * @return string
	 */
	private function preview($type, array $posted)
	{
		$_POST = $posted + array('fpreview' => 'Preview', 'poll_title' => 'Lunch?', 'poll_option' => array('Soup', 'Salad'), 'multipleChoice' => '0', 'poll_id' => '0', 'poll_comment' => '0', 'poll_votes' => '');

		$poll = new poll;

		return $poll->render_poll(array('poll_admin_id' => 1) + $_POST, $type, 'notvoted', true);
	}

	/**
	 * @param string $php statements that print what a page with a theme from before Bootstrap shows
	 * @return string
	 */
	private function withoutBootstrap($php)
	{
		return $this->outputOfBootedCli("e107::plugLan('poll', 'global'); require_once(e_PLUGIN.'poll/poll_class.php'); ".$php, '', array('BOOTSTRAP' => false));
	}
}
