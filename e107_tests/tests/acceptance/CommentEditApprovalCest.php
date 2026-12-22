<?php

/**
 * On a site that approves comments first, a comment its author rewrites waits for approval again.
 */
class CommentEditApprovalCest
{
	const PASSWORD = 'Password1234';

	const APPROVED = 'Fixture approved text';
	const REWRITTEN = 'Fixture rewritten text';

	/** e_UC_MEMBER and e_UC_NOBODY, which the test process does not define. */
	const CLASS_MEMBER = 253;
	const CLASS_NOBODY = 255;

	/** What comment_blocked holds for a comment that is shown, one a moderator took down, and one waiting for approval. */
	const SHOWN = 0;
	const BLOCKED = 1;
	const PENDING = 2;

	/** @var int */
	private $item;

	/** @var int */
	private $author;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('allowCommentEdit', 1);
		$I->haveSitePrefUntilAfter('comments_moderate', self::CLASS_MEMBER);

		$this->item = $I->haveInDatabase('e107_news', \Test\Rows::news(array(
			'news_title' => 'Fixture approval news', 'news_sef' => 'fixture-approval-news', 'news_body' => 'fixture',
			'news_datestamp' => time() - 3600, 'news_author' => 1, 'news_category' => 1,
		)));
		$this->author = $I->haveMember('approvalauthor', self::PASSWORD);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
	}

	public function anEditOnThePageWaitsForApproval(AcceptanceTester $I)
	{
		$comment = $this->haveComment($I, self::SHOWN);
		$I->loginAsMember('approvalauthor', self::PASSWORD);

		$this->rewriteOnThePage($I, $comment);

		$this->seeComment($I, $comment, self::REWRITTEN, self::PENDING);
	}

	public function anEditThroughTheFormWaitsForApproval(AcceptanceTester $I)
	{
		$comment = $this->haveComment($I, self::SHOWN);
		$I->loginAsMember('approvalauthor', self::PASSWORD);

		$I->sendPostRequest('/comment.php?comment.news.'.$this->item.'.edit.'.$comment, array(
			'editsubmit' => 'Update',
			'comment'    => self::REWRITTEN,
			'subject'    => '',
			'table'      => 'news',
			'itemid'     => $this->item,
			'e-token'    => $I->grabForumToken('/usersettings.php'),
		));

		$I->seeInDatabase('e107_comments', array('comment_id' => $comment, 'comment_blocked' => self::PENDING));
		$I->dontSeeInDatabase('e107_comments', array('comment_id' => $comment, 'comment_comment' => self::APPROVED));
	}

	public function anEditStaysShownWhereTheAuthorNeedsNoApproval(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('comments_moderate', self::CLASS_NOBODY);
		$comment = $this->haveComment($I, self::SHOWN);
		$I->loginAsMember('approvalauthor', self::PASSWORD);

		$this->rewriteOnThePage($I, $comment);

		$this->seeComment($I, $comment, self::REWRITTEN, self::SHOWN);
	}

	public function aModeratorsEditStaysShown(AcceptanceTester $I)
	{
		$comment = $this->haveComment($I, self::SHOWN);
		$I->loginAsDelegatedAdmin('approvalmod', 'B');

		$this->rewriteOnThePage($I, $comment);

		$this->seeComment($I, $comment, self::REWRITTEN, self::SHOWN);
	}

	public function aCommentAModeratorBlockedStaysAsItWas(AcceptanceTester $I)
	{
		$comment = $this->haveComment($I, self::BLOCKED);
		$I->loginAsMember('approvalauthor', self::PASSWORD);

		$this->rewriteOnThePage($I, $comment);

		$this->seeComment($I, $comment, self::APPROVED, self::BLOCKED);
	}

	public function anAuthorIsOfferedNoEditOfACommentAModeratorBlocked(AcceptanceTester $I)
	{
		$shown = $this->haveComment($I, self::SHOWN);
		$blocked = $this->haveComment($I, self::BLOCKED);
		$I->loginAsMember('approvalauthor', self::PASSWORD);

		$I->amOnPage('/comment.php?comment.news.'.$this->item);

		$I->seeElement('#e-comment-edit-'.$shown);
		$I->seeElement('#comment-status-'.$blocked);
		$I->dontSeeElement('#e-comment-edit-'.$blocked);
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $comment
	 */
	private function rewriteOnThePage(AcceptanceTester $I, $comment)
	{
		$I->sendAjaxPostRequest('/comment.php?ajax_used=1&mode=edit', array(
			'itemid'  => $comment,
			'comment' => self::REWRITTEN,
			'e-token' => $I->grabForumToken('/usersettings.php'),
		));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $blocked
	 * @return int id of the author's comment on the news item
	 */
	private function haveComment(AcceptanceTester $I, $blocked)
	{
		return (int) $I->haveInDatabase('e107_comments', \Test\Rows::comment(array(
			'comment_item_id' => $this->item, 'comment_type' => '0', 'comment_comment' => self::APPROVED,
			'comment_author_id' => $this->author, 'comment_author_name' => 'approvalauthor',
			'comment_datestamp' => time() - 600, 'comment_blocked' => $blocked,
		)));
	}

	/**
	 * @param AcceptanceTester $I
	 * @param int $comment
	 * @param string $text
	 * @param int $blocked
	 */
	private function seeComment(AcceptanceTester $I, $comment, $text, $blocked)
	{
		$I->seeInDatabase('e107_comments', array('comment_id' => $comment, 'comment_comment' => $text, 'comment_blocked' => $blocked));
	}
}
