<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * Which forums a caller may read, by the rule {@see forum_attachments::readableForumRows()} keeps for the forum and its attachments.
 *
 * @group plugins
 */
class forum_attachmentsReadTest extends \Codeception\Test\Unit
{
	use \Test\ForumRows;

	protected function _before()
	{
		require_once(e_PLUGIN.'forum/forum_attachments.php');

		$this->haveForumTables();
	}

	protected function _after()
	{
		$this->dropForumRows();
	}

	public function testAForumBelowACategoryMovedIntoAHiddenOneIsHiddenToo()
	{
		$hidden = $this->haveForum('uc probe hidden category', 0, e_UC_MEMBER);
		$moved = $this->haveForum('uc probe moved category', $hidden, e_UC_PUBLIC);
		$forum = $this->haveForum('uc probe forum below it', $moved, e_UC_PUBLIC);

		$readable = function ($classes, $column = 'forum_class')
		{
			return array_map('intval', array_column(forum_attachments::readableForumRows($classes, $column), 'forum_id'));
		};

		$this->assertNotContains((int) $forum, $readable(array(e_UC_PUBLIC, e_UC_GUEST)), 'A forum grants nothing a category above it withholds, however far above.');
		$this->assertNotContains((int) $forum, $readable(array(e_UC_PUBLIC, e_UC_GUEST), 'forum_postclass'));
		$this->assertContains((int) $forum, $readable(array(e_UC_PUBLIC, e_UC_MEMBER)));
		$this->assertContains((int) $forum, $readable(array(e_UC_PUBLIC, e_UC_MEMBER), 'forum_postclass'));
	}
}
