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
 * In a sub-forum, {@see e107forum::set_crumb()} links the forum the sub-forum sits in, in the
 * Bootstrap breadcrumb and in the template's $FORUM_CRUMB alike, from the row the page read:
 * {@see e107forum::forumGet()} on the sub-forum and posting pages, {@see e107forum::threadGet()}
 * on a topic.
 */
class forum_classBreadcrumbTest extends \Codeception\Test\Unit
{
	use \Test\CorePrefs;
	use \Test\ForumRows;
	use \Test\Globals;

	const UPPER = 'e107help crumb upper forum';

	/** @var e107forum */
	private $forum;

	/** @var int the forum the sub-forum sits in */
	private $upperId;

	/** @var int */
	private $subId;

	/** @var int */
	private $threadId;

	/** @var callable[] what puts the preferences, the URL registry, the globals and the breadcrumb back */
	private $restores = array();

	protected function _before()
	{
		$this->haveForumTables();

		require_once(e_PLUGIN.'forum/forum_class.php');
		$this->forum = new e107forum(true);

		$categoryId = $this->haveForum('e107help crumb category');
		$this->upperId = $this->haveForum(self::UPPER, $categoryId);
		$this->subId = $this->haveForum('e107help crumb sub forum', $categoryId, e_UC_PUBLIC, $this->upperId);
		$this->threadId = $this->haveForumThread('e107help crumb thread', $this->subId);
	}

	protected function _after()
	{
		try
		{
			foreach(array_reverse($this->restores) as $restore)
			{
				$restore();
			}
		}
		finally
		{
			$this->restores = array();
			$this->dropForumRows();
		}
	}

	public function testSubForumPageLinksTheForumAboveIt()
	{
		$this->restores[] = $this->withPluginUrls('forum', true);

		$this->assertUpperForumLinkedAs(e_HTTP.'forum/'.\eHelper::title2sef(self::UPPER, 'dashl').'/', $this->forum->forumGet($this->subId));
	}

	public function testSubForumPageLinksTheForumAboveItWithSefUrlsOff()
	{
		$this->restores[] = $this->withPluginUrls('forum', false);

		$this->assertUpperForumLinkedAs(e_PLUGIN_ABS.'forum/forum_viewforum.php?id='.$this->upperId, $this->forum->forumGet($this->subId));
	}

	public function testTopicInASubForumLinksTheForumAboveIt()
	{
		$this->restores[] = $this->withPluginUrls('forum', true);

		$this->assertUpperForumLinkedAs(e_HTTP.'forum/'.\eHelper::title2sef(self::UPPER, 'dashl').'/', $this->forum->threadGet($this->threadId));
	}

	public function testTopicInASubForumLinksTheForumAboveItWithSefUrlsOff()
	{
		$this->restores[] = $this->withPluginUrls('forum', false);

		$this->assertUpperForumLinkedAs(e_PLUGIN_ABS.'forum/forum_viewforum.php?id='.$this->upperId, $this->forum->threadGet($this->threadId));
	}

	/**
	 * Builds the breadcrumb for $row and asserts that both breadcrumbs link the upper forum to $expected.
	 *
	 * @param string $expected
	 * @param array|false $row
	 * @return void
	 */
	private function assertUpperForumLinkedAs($expected, $row)
	{
		self::assertNotEmpty(deftrue('BOOTSTRAP'), 'the unit process has no Bootstrap theme, so the Bootstrap breadcrumb is never built');
		self::assertNotEmpty($row, 'the page could not read its row');

		$subparent = $this->crumbFor($row)['forum_crumb']['subparent']['value'];

		self::assertSame(1, preg_match("/href='([^']*)'/", $subparent, $matches), "the template's subparent link has no href:\n".$subparent);
		self::assertSame($expected, $matches[1], "the template's breadcrumb links the upper forum somewhere else");
		self::assertSame($expected, $this->bootstrapCrumbUrl(self::UPPER), 'the Bootstrap breadcrumb links the upper forum somewhere else');
	}

	/**
	 * Runs {@see e107forum::set_crumb()} as the sub-forum page does, with $row as the page's forum and the page's own crumb template.
	 *
	 * @param array $row
	 * @return array what set_crumb() hands back under 'breadcrumb' and 'forum_crumb'
	 */
	private function crumbFor(array $row)
	{
		$crumb = e107::getTemplate('forum', 'forum_viewforum', 'forum-crumb');

		self::assertIsArray($crumb, "the sub-forum page's crumb template could not be read");

		$this->restores[] = self::withGlobals(array(
			'forumInfo'   => $row,
			'FORUM_CRUMB' => $crumb,
			'threadInfo'  => null,
			'thread'      => null,
			'BREADCRUMB'  => null,
		));

		$crumbs = self::swapBreadcrumb(array());

		$this->restores[] = static function () use ($crumbs)
		{
			self::swapBreadcrumb($crumbs);
		};

		$vars = array();
		$this->forum->set_crumb(true, '', $vars);

		return $vars;
	}

	/**
	 * Replaces e107's breadcrumb outright, which {@see e107::breadcrumb()} cannot do with an empty one.
	 *
	 * @param array $crumbs
	 * @return array the breadcrumb it replaced
	 */
	private static function swapBreadcrumb(array $crumbs)
	{
		$swap = Closure::bind(static function () use ($crumbs)
		{
			$held = e107::$_breadcrumb;
			e107::$_breadcrumb = $crumbs;

			return $held;
		}, null, 'e107');

		return $swap();
	}

	/**
	 * @param string $text
	 * @return string|null the url of the crumb in e107's breadcrumb whose text is $text
	 */
	private function bootstrapCrumbUrl($text)
	{
		$crumbs = (array) e107::breadcrumb();

		foreach($crumbs as $crumb)
		{
			if(isset($crumb['text']) && $crumb['text'] === $text)
			{
				return $crumb['url'];
			}
		}

		self::fail("the Bootstrap breadcrumb has no crumb for ".$text.":\n".var_export($crumbs, true));

		return null;
	}
}
