<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The comment counter e107_admin/comment.php takes down when an admin deletes a comment.
 *
 * @see https://github.com/e107inc/e107/issues/6667
 */
class commentAdminCountersTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\PageXPath;
	use \Test\ScriptClassPages;
	use \Test\RefusedStatements;

	const AUTHOR = 'commentAdminCountersTest';

	/** @var int */
	private $author = 0;

	/** @var int */
	private $comment = 0;

	protected function _before()
	{
		$this->author = (int) e107::getDb()->insert('user', \Test\Rows::user(array(
			'user_name'      => self::AUTHOR,
			'user_loginname' => self::AUTHOR,
			'user_email'     => 'comment-counters@e107help.test',
		)));

		$this->comment = (int) e107::getDb()->insert('comments', \Test\Rows::comment(array(
			'comment_author_id'   => $this->author,
			'comment_author_name' => self::AUTHOR,
			'comment_comment'     => 'A comment for the admin to delete.',
			'comment_type'        => 'page',
		)));
	}

	protected function _after()
	{
		e107::getDb()->delete('comments', 'comment_id = '.$this->comment);
		e107::getDb()->delete('user', 'user_id = '.$this->author);
	}

	public function testDeletingACommentWhoseAuthorAlreadyCountsNoneLeavesTheCountAtZeroWithoutAnError()
	{
		$page = $this->deleteTheCommentWhileItsAuthorCounts(0);

		$this->assertNoRefusalNaming($page, 'user_comments');
		self::assertSame(0, $this->authorCount());
	}

	public function testDeletingACommentTakesOneOffItsAuthorsCount()
	{
		$this->deleteTheCommentWhileItsAuthorCounts(2);

		self::assertSame(1, $this->authorCount());
	}

	/**
	 * @param int $count the author's user_comments when the admin presses delete
	 * @return string the comment list after the delete
	 */
	private function deleteTheCommentWhileItsAuthorCounts($count)
	{
		e107::getDb()->update('user', 'user_comments = '.(int) $count.' WHERE user_id = '.$this->author);

		$page = $this->openAsScriptClass(e_UC_NOBODY, 'e107_admin/comment.php', 'mode=main&action=list',
			array('etrigger_delete' => array($this->comment => $this->comment)), $this->recordStatements());

		self::assertNoRowLeft('comments', 'comment_id', array($this->comment), $page);

		return $page;
	}

	/**
	 * @return int the author's user_comments
	 */
	private function authorCount()
	{
		return (int) e107::getDb()->retrieve('user', 'user_comments', 'user_id = '.$this->author);
	}
}
