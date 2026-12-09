<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * The name a visitor who is not signed in gives with a comment, on a site that lets guests comment.
 */
class commentGuestAuthorTest extends \Codeception\Test\Unit
{
	use \Test\BootedCli;
	use \Test\CorePrefs;

	const MEMBER = 'cmtguestmember';

	/** A member's name holding a character the parser encodes, which signup stores as typed. */
	const QUOTED_MEMBER = "cmtguest o'member";

	/** The constants of a visitor who is not signed in, defined before the child's boot could define the CLI's administrator. */
	const VISITOR = array('USER' => false, 'USERID' => 0, 'ADMIN' => false, 'ADMINPERMS' => '', 'GUEST' => true, 'USERCLASS_LIST' => '252,251,0');

	/** @var callable puts the stored core preferences back */
	private $restorePrefs;

	/** @var int */
	private $news;

	/** @var int[] */
	private $members = array();

	protected function _before()
	{
		$this->restorePrefs = $this->keepStoredCorePrefs();
		e107::getConfig()->set('anon_post', 1)->save(false, true, false);

		$db = e107::getDb();
		$this->news = (int) $db->insert('news', \Test\Rows::publishedNews('cmtguest'));

		foreach (array(self::MEMBER, self::QUOTED_MEMBER) as $name)
		{
			$this->members[$name] = (int) $db->insert('user', \Test\Rows::user(array(
				'user_name'      => $name,
				'user_loginname' => 'cmtguest'.count($this->members),
				'user_email'     => 'cmtguest'.count($this->members).'@example.com',
			)));
			self::assertGreaterThan(0, $this->members[$name]);
		}

		self::assertGreaterThan(0, $this->news);
	}

	protected function _after()
	{
		$db = e107::getDb();
		$db->delete('comments', "comment_type = '0' AND comment_item_id = ".(int) $this->news);
		$db->delete('news', 'news_id = '.(int) $this->news);
		$db->delete('user', 'user_id IN ('.implode(',', array_map('intval', $this->members)).')');
		call_user_func($this->restorePrefs);
	}

	public function testAVisitorIsNotTakenForTheMemberWhoseAddressTheyShare()
	{
		$this->enterAsVisitor(self::MEMBER, 'cmtguest shared address');
		$this->enterAsVisitor('cmtguestvisitor', 'cmtguest unregistered name');

		self::assertSame(array(), $this->commentsSaying('cmtguest shared address'),
			'a visitor who is not signed in commented as the member whose address they share');
		self::assertSame(array(array(0, 'cmtguestvisitor')), $this->commentsSaying('cmtguest unregistered name'),
			'a visitor who is not signed in could not comment under a name no member holds');
	}

	public function testAVisitorCannotTakeAMembersNameThroughTheRowForm()
	{
		$this->enterAsVisitor($this->commentRow(self::MEMBER, 'cmtguest row form'), 'cmtguest outer field');
		$this->enterAsVisitor($this->commentRow('cmtguestvisitor', 'cmtguest unregistered row'), 'cmtguest outer field');

		self::assertSame(array(), $this->commentsSaying('cmtguest row form'),
			"a visitor who is not signed in commented under a member's name by posting the name field as a comment row");
		self::assertSame(array(array(0, 'cmtguestvisitor')), $this->commentsSaying('cmtguest unregistered row'),
			'a comment row posted under a name no member holds was not entered');
	}

	public function testAVisitorCannotTakeAMembersNameThatTheParserEncodes()
	{
		$this->enterAsVisitor(self::QUOTED_MEMBER, 'cmtguest quoted name');

		self::assertSame(array(), $this->commentsSaying('cmtguest quoted name'),
			"a visitor who is not signed in commented under a member's name holding a quote");
	}

	public function testANameThatIsNotAStringIsEnteredAsAnonymous()
	{
		$this->enterAsVisitor($this->commentRow(array(self::MEMBER), 'cmtguest name not a string'), 'cmtguest outer field');

		self::assertSame(array(array(0, 'Anonymous')), $this->commentsSaying('cmtguest name not a string'),
			'a comment row whose name is not a string was not entered as anonymous');
	}

	/**
	 * Enters a comment as news.php does, in a child that is not signed in and visits from {@see self::MEMBER}'s address.
	 *
	 * @param string|array $authorName what the form's author_name field carries
	 * @param string $text
	 * @return void
	 */
	private function enterAsVisitor($authorName, $text)
	{
		$php = "e107::getDb()->update('user', array('data' => array('user_ip' => USERIP), 'WHERE' => 'user_id = ".$this->members[self::MEMBER]."')); ";
		$php .= "\$_POST = ".var_export(array('commentsubmit' => 'Submit', 'author_name' => $authorName, 'comment' => $text, 'subject' => 'cmtguest'), true)."; ";
		$php .= "fwrite(STDERR, USER ? '@@SIGNED-IN@@' : '@@VISITOR@@'); ";
		$php .= "e107::getComment()->enter_comment(\$_POST['author_name'], \$_POST['comment'], 'news', ".$this->news.", 0, \$_POST['subject']); ";

		list($output, $status) = $this->runInBootedCliDefining(self::VISITOR, $php, self::buffered());
		$printed = implode("\n", $output);

		self::assertSame(0, $status, "the child did not return:\n".$printed);
		self::assertStringContainsString('@@VISITOR@@', $printed, "the child was signed in:\n".$printed);
	}

	/**
	 * @param string|array $authorName
	 * @param string $text
	 * @return array the comment row form of {@see comment::enter_comment()}, on the item under test
	 */
	private function commentRow($authorName, $text)
	{
		return array(
			'comment_type'        => 'news',
			'comment_item_id'     => $this->news,
			'comment_pid'         => 0,
			'comment_subject'     => 'cmtguest',
			'comment_comment'     => $text,
			'comment_author_name' => $authorName,
			'comment_share'       => 0,
			'comment_datestamp'   => 0,
		);
	}

	/**
	 * @param string $text
	 * @return array the author id and name of each comment on the item holding this text
	 */
	private function commentsSaying($text)
	{
		$db = e107::getDb();
		$found = array();

		if($db->select('comments', 'comment_author_id, comment_author_name', 'comment_item_id = :id AND comment_comment = :text', array('id' => $this->news, 'text' => $text)))
		{
			while($row = $db->fetch())
			{
				$found[] = array((int) $row['comment_author_id'], $row['comment_author_name']);
			}
		}

		return $found;
	}
}
