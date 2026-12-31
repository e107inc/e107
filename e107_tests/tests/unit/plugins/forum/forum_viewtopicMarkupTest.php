<?php
/**
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * @group plugins
 *
 * What a topic page prints under the kinds of topic template a theme can have.
 */
class forum_viewtopicMarkupTest extends \Test\Unit
{
	use \Test\ForumRows;

	/** @var string the first member's custom title as this test found it */
	private $customTitle;

	protected function _before()
	{
		$this->haveForumTables();
		$this->customTitle = e107::getDb()->createQueryBuilder()->select('user_customtitle')->from('user')->where('user_id', 1)->fetchOne();
		$this->setCustomTitle('Title');
	}

	protected function _after()
	{
		$this->setCustomTitle($this->customTitle);
		$this->dropForumRows();
	}

	private function setCustomTitle($title)
	{
		e107::getDb()->createQueryBuilder()->update('user')->set('user_customtitle', (string) $title)->where('user_id', 1)->execute();
	}

	public function testAV1ThemeGetsCoresFieldsAndKeepsItsOwnMarkupAroundTheRest()
	{
		$page = $this->topicPage(array('THEME_LEGACY' => true),
			"e107::scStyle(array('CUSTOMTITLE' => array('pre' => '<b class=own>', 'post' => '</b>'))); "
			."\$FORUMSTART = 'START'; \$FORUMTHREADSTYLE = '{CUSTOMTITLE}'; \$FORUMEND = '{QUICKREPLY}'; ");

		self::assertStringContainsString("id='forum-quickreply-text'", $page);
		self::assertStringContainsString("name='thread_id'", $page);
		self::assertStringContainsString('<b class=own>', $page);
		self::assertStringNotContainsString('forum-viewtopic-customtitle', $page);
	}

	public function testAV1ThemeWithoutATopicTemplateGetsTheForm()
	{
		$page = $this->topicPage(array('THEME_LEGACY' => true));

		self::assertStringContainsString("id='forum-quickreply-text'", $page);
	}

	public function testAV1ThemeGetsTheWholeTrailBackToTheForum()
	{
		$page = $this->topicPage(array('THEME_LEGACY' => true, 'BOOTSTRAP' => false));

		self::assertMatchesRegularExpression("#(<a class='forumlink' href='[^']*'>[^<]+</a> :: ){3}<a class='forumlink' href='[^']*'>e107help probe forum</a>#", $page);
	}

	public function testATemplateFromV1GetsLinksInItsTrail()
	{
		$template = <<<'PHP'
$FORUM_CRUMB = array(
	'sitename'  => array('value' => "<a class='forumlink' {SITENAME_HREF}>{SITENAME}</a>", 'sep' => ' :: '),
	'forums'    => array('value' => "<a class='forumlink' {FORUMS_HREF}>{FORUMS_TITLE}</a>", 'sep' => ' :: '),
	'parent'    => array('value' => '{PARENT_TITLE}', 'sep' => ' :: '),
	'subparent' => array('value' => "<a class='forumlink' {SUBPARENT_HREF}>{SUBPARENT_TITLE}</a>", 'sep' => ' :: '),
	'forum'     => array('value' => "<a class='forumlink' {FORUM_HREF}>{FORUM_TITLE}</a>"),
);
$FORUMSTART = '{BACKLINK}';
$FORUMTHREADSTYLE = 'POST';
$FORUMEND = 'END';
PHP;

		$page = $this->topicPage(array('THEME_LEGACY' => true, 'BOOTSTRAP' => false), $template);

		self::assertMatchesRegularExpression("#(<a class='forumlink' href='[^']*'>[^<]+</a> :: ){2}e107help probe category :: <a class='forumlink' href='[^']*'>e107help probe forum</a>#", $page);
	}

	public function testAThemesOwnQuickReplyBlockIsUsed()
	{
		$this->writeAppFile(ltrim(THEME, './').'templates/forum/forum_viewtopic_template.php', "<?php include(e_PLUGIN.'forum/templates/forum_viewtopic_template.php'); "
			."\$FORUM_VIEWTOPIC_TEMPLATE['quickreply'] = '<i class=own>{QR_TEXTAREA}</i>';");

		$page = $this->topicPage(array());

		self::assertStringContainsString("<i class=own><textarea", $page);
		self::assertStringContainsString("name='thread_id'", $page);
	}

	/**
	 * @param array $constants name => value, defined before the child boots
	 * @param string $seed PHP run at global scope ahead of the page, as a theme's own files would
	 * @return string the page of a topic whose first poster has a custom title
	 */
	private function topicPage(array $constants, $seed = '')
	{
		$threadId = $this->haveTopicOpenedWith('e107help probe post');

		list($output, $status) = $this->bootPluginInCli('forum', '2.0', array('id' => $threadId),
			"\$_REQUEST = \$_GET; e107::lan('forum', 'global', true); ".$seed." require_once('".addslashes(APP_PATH.'/e107_plugins/forum/forum_viewtopic.php')."'); ", $constants);
		$page = implode("\n", $output);

		self::assertSame(0, $status, $page);

		return $page;
	}
}
