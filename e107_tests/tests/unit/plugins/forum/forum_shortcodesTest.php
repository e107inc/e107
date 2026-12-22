<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The forum's front page shortcodes, run in a booted child as a member who last called an hour ago.
 *
 * @group plugins
 */
class forum_shortcodesTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\ForumRows;

	/** @var int[] two new topics in a forum anyone may read */
	private $topics = array();

	/** @var int a new topic in a forum nobody may read */
	private $hidden;

	protected function _before()
	{
		$this->haveForumTables();

		$category = $this->haveForum('e107help info category');
		$forumId = $this->haveForum('e107help info forum', $category);

		$this->topics = array(
			$this->haveForumThread('e107help first topic', $forumId),
			$this->haveForumThread('e107help second topic', $forumId),
		);
		$this->hidden = $this->haveForumThread('e107help hidden topic', $this->haveForum('e107help info closed forum', $category, e_UC_NOBODY));
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testTheInfoLinksLeadToMarkingEveryForumReadAndToTheNewTopics()
	{
		$printed = $this->printed('$sc->sc_info()');

		self::assertCount(2, $printed['links'], $printed['html']);
		self::assertStringContainsString('e-token=', $printed['links'][0]);
		self::assertSame(array('markread f=mfar&id=0', 'new new'), $printed['routes']);
	}

	public function testTheInfoLinksReachTheForumPageWithoutFriendlyAddresses()
	{
		$printed = $this->printed('$sc->sc_info()', '', false);

		self::assertCount(2, $printed['links'], $printed['html']);
		self::assertStringEndsWith('/forum/forum.php?new', $printed['links'][1], $printed['html']);

		list($page, $query) = explode('?', html_entity_decode($printed['links'][0]), 2);
		parse_str($query, $asked);
		ksort($asked);
		self::assertStringEndsWith('/forum/forum.php', $page);
		self::assertSame(array('e-token' => 'e107help', 'f' => 'mfar', 'id' => '0'), $asked);
	}

	public function testInfoCountsTheNewTopicsTheMemberHasRead()
	{
		$printed = $this->printed('$sc->sc_info()', '999999,'.$this->hidden.','.$this->topics[0]);

		self::assertStringContainsString($printed['phrases']['read'].' 1 ', $printed['html']);
		self::assertCount(2, $printed['links'], $printed['html']);
	}

	public function testInfoOffersNothingToMarkOnceEveryNewTopicIsRead()
	{
		$printed = $this->printed('$sc->sc_info()', implode(',', $this->topics));

		self::assertStringContainsString($printed['phrases']['allRead'], $printed['html']);
		self::assertSame(array(), $printed['links'], $printed['html']);
	}

	public function testAForumsOwnMarkerLeadsToMarkingThatForumRead()
	{
		$printed = $this->printed("\"<a href='\".e107::url('forum', 'markread', array('forum_id' => 7), array('query' => array('e-token' => 'x'))).\"'>\"");

		self::assertSame(array('markread f=mfar&id=7'), $printed['routes']);
	}

	public function testATopicOnTheNewTopicsListLinksToItsLastPage()
	{
		$printed = $this->printed('$listed()');

		$expected = array('topic id='.$this->topics[0].'&last=1', 'topic id='.$this->topics[1].'&last=1');

		sort($expected);
		sort($printed['routes']);
		self::assertSame($expected, $printed['routes'], $printed['html']);
	}

	/**
	 * @param string $expression what to print, given $sc, the shortcodes, and $listed(), the names on the new-topics list
	 * @param string $viewed the ids of the topics the member has read, as user_plugin_forum_viewed holds them
	 * @param bool $friendly whether the forum's friendly addresses are on
	 * @return array the 'html', the 'links' in it, the 'routes' they take as "key query", and the 'phrases' for topics read
	 */
	private function printed($expression, $viewed = '', $friendly = true)
	{
		$php = "e107::getConfig()->setPref('plug_installed/forum', '2.0'); ";
		$php .= "e107::getConfig()->set('e_url_list', ".var_export(array('forum' => $friendly ? 'forum' : 0), true)."); ";
		$php .= "e107::getConfig()->set('url_config', array()); ";
		$php .= "e107::getPlugConfig('forum')->set('track', 0); ";
		$php .= "require_once(e_PLUGIN.'forum/forum_class.php'); ";
		$php .= "e107::getInstance()->currentUser = array('user_plugin_forum_viewed' => ".var_export($viewed, true)."); ";
		$php .= "\$sc = e107::getScBatch('forum', true); ";
		$php .= "\$listed = function() use (\$sc) { \$forum = new e107forum(); \$names = ''; foreach(\$forum->threadGetNew(10) as \$row) { \$sc->setVars(\$row); \$names .= \$sc->sc_newspostname(); } return \$names; }; ";
		$php .= "\$html = ".$expression."; ";
		$php .= "preg_match_all(\"#href='([^']*)'#\", \$html, \$found); ";
		$php .= "\$routes = array(); ";
		$php .= "foreach(\$found[1] as \$link) { ";
		$php .= self::routerFor('e107::stripBasePath($link, e_HTTP)');
		$php .= "\$route = \$url->matchRoute(); ";
		$php .= "\$routes[] = \$route['key'].' '.preg_replace('/\\?.*/', '', (string) \$route['query']); ";
		$php .= "} ";
		$php .= "echo \"\\nFORUM_SHORTCODES=\", json_encode(array('html' => \$html, 'links' => \$found[1], 'routes' => \$routes, 'phrases' => array('read' => LAN_FORUM_0027, 'allRead' => LAN_FORUM_0029))), \"\\n\"; ";

		$output = $this->outputOfBootedCli($php, self::buffered(), array('USERLV' => time() - 3600, 'e_TOKEN' => 'e107help'));

		return self::reportedAfter(explode("\n", $output), 'FORUM_SHORTCODES=', 'the child printing a forum shortcode');
	}
}
