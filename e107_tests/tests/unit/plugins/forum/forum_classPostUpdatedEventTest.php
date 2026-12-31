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
 * A listener of user_forum_post_updated is handed the post's text with every update: the stored text where the update leaves it alone, as an untouched edit does, and the text the update stores otherwise.
 */
class forum_classPostUpdatedEventTest extends \Test\Unit
{
	use \Test\ForumRows;

	/** @var array[] what each user_forum_post_updated event handed {@see forum_classPostUpdatedEventTest::hear()}, in order */
	private static $heard = array();

	/** @var e107forum */
	private $forum;

	/** @var array the event handler's listeners before the test */
	private $listeners;

	/** @var int */
	private $post;

	protected function _before()
	{
		$this->haveForumTables();

		require_once(e_PLUGIN.'forum/forum_class.php');
		$this->forum = new e107forum(true);

		$forumId = $this->haveForum('e107help probe forum', $this->haveForum('e107help probe category'));
		$this->post = $this->haveForumPost(\Test\EditorCorpus::stored('font'), $this->haveForumThread('e107help probe thread', $forumId), $forumId);

		self::$heard = array();
		$this->listeners = e107::getEvent()->functions;
		e107::getEvent()->register('user_forum_post_updated', array(__CLASS__, 'hear'));
	}

	protected function _after()
	{
		e107::getEvent()->functions = $this->listeners;
		$this->dropForumRows();
	}

	/**
	 * @param array $data what the event hands its listeners
	 * @return void
	 */
	public static function hear($data)
	{
		self::$heard[] = $data;
	}

	public function testAnUpdateThatLeavesThePostsTextAloneHandsTheListenerTheStoredText()
	{
		$this->forum->postUpdate($this->post, array('post_edit_datestamp' => 1700000000, 'post_edit_user' => 1));

		self::assertSame(array(array('post_edit_datestamp' => 1700000000, 'post_edit_user' => 1, 'post_id' => $this->post, 'post_entry' => \Test\EditorCorpus::stored('font'))), self::$heard);
	}

	public function testAnUpdateOfThePostsTextHandsTheListenerWhatItHandedBefore()
	{
		$this->forum->postUpdate($this->post, array('post_edit_datestamp' => 1700000000, 'post_edit_user' => 1, 'post_entry' => \Test\EditorFixtures::FONT_EDITED));

		self::assertSame(array(array('post_edit_datestamp' => 1700000000, 'post_edit_user' => 1, 'post_entry' => \Test\EditorFixtures::FONT_EDITED_FILTERED, 'post_id' => $this->post)), self::$heard);
	}
}
