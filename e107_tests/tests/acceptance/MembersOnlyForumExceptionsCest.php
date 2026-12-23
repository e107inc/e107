<?php

use Codeception\Example;

/**
 * On a site restricted to members, a line of the members-only exceptions that names a forum board opens that board and its topics to a guest, and no topic of another board.
 */
class MembersOnlyForumExceptionsCest
{
	use \Test\MembersOnlySite
	{
		_before as private restrictSite;
	}

	const TITLE = 'Fixture Exceptions Closed Topic';

	/** @var int[] the topics and their first posts, for the %d of an address in this order: open topic, closed topic, open post, closed post */
	private $ids;

	/** @var int[] the open board and the closed one */
	private $boards;

	public function _before(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$parent = $I->haveForum('Fixture Exceptions Boards', 'fixture-boards', 0, 254);
		$open = $I->haveForum('Fixture Open Board', 'fixture-open', $parent, 254);
		$closed = $I->haveForum('Fixture Closed Board', 'fixture-closed', $parent, 254);
		$openTopic = $I->haveForumThread('Fixture Exceptions Open Topic', $open, 1);
		$closedTopic = $I->haveForumThread(self::TITLE, $closed, 1);
		$openPost = $I->haveForumPost('Open post', $openTopic, $open, 1);
		$closedPost = $I->haveForumPost('Closed post', $closedTopic, $closed, 1);
		$this->ids = array($openTopic, $closedTopic, $openPost, $closedPost);
		$this->boards = array($open, $closed);
		$I->haveSitePrefUntilAfter('e_url_list/forum', 'forum');
		$this->restrictSite($I);
	}

	/**
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/?p=1" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&p=1" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&last=1" }
	 * @example { "line": "/forum/fixture-open/%1$d/", "address": "/forum/fixture-open/%1$d/any-title/&p=1" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/&p=1" }
	 * @example { "line": "fixture-open", "address": "/forum/fixture-open/%1$d/any-title/" }
	 * @example { "line": "fixture-exceptions-open-topic", "address": "/forum/fixture-open/%1$d/fixture-exceptions-open-topic/" }
	 * @example { "line": "forum", "address": "/forum/fixture-closed/%2$d/any-title/" }
	 * @example { "line": "forum/rules", "address": "/forum/rules" }
	 * @example { "line": "forum/new", "address": "/forum/new" }
	 */
	public function aLineOpensTheBoardOrTopicItNames(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array(vsprintf($example['line'], $this->ids)));

		$I->amOnPage(vsprintf($example['address'], $this->ids));

		$I->seeResponseCodeIs(200);
	}

	/**
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-closed/" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/?sef=fixture-closed" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%2$d/any-title/" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/?id=%2$d" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/?f=post&id=%4$d" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/?id=%4$d&dl=0" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&id=%2$d" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&p=1&id=%2$d" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&f=post&id=%4$d" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open&sef=fixture-closed" }
	 * @example { "line": "forum/fixture-open", "address": "/forum/fixture-open/%1$d/any-title/&id=%1$d&id=%2$d" }
	 * @example { "line": "fixture-exceptions-open-topic", "address": "/forum/fixture-open/%2$d/fixture-exceptions-open-topic/" }
	 * @example { "line": "forum/rules", "address": "/forum/rules?fixture" }
	 * @example { "line": "forum/rules", "address": "/forum/rules?utm_source=letter" }
	 */
	public function aLineLeavesOtherBoardsAndTheirTopicsClosed(AcceptanceTester $I, Example $example)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array($example['line']));

		$I->amOnPage(vsprintf($example['address'], $this->ids));

		$this->seeSentToSignIn($I);
	}

	public function anAttachmentOpensWithTheTopicItsPostIsIn(AcceptanceTester $I)
	{
		$I->writeAppFile($I->haveForumAttachmentDir(1).'fixture-exceptions.txt', 'Fixture attachment');
		list($openTopic, $closedTopic) = $this->ids;
		$open = $I->haveForumPostWithAttachments('Open attachment', $openTopic, $this->boards[0], 1, array('file' => array('fixture-exceptions.txt')));
		$closed = $I->haveForumPostWithAttachments('Closed attachment', $closedTopic, $this->boards[1], 1, array('file' => array('fixture-exceptions.txt')));
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('forum/fixture-open'));

		$I->amOnPage('/forum/fixture-open/'.$openTopic.'/any-title/?id='.$open.'&dl=0');
		$I->seeInSource('Fixture attachment');

		$I->amOnPage('/forum/fixture-open/'.$openTopic.'/any-title/?id='.$closed.'&dl=0');
		$this->seeSentToSignIn($I);
	}

	public function aTopicIsReadFromTheQueryOfAnAddressAServerRewrote(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('membersonly_exceptions', array('forum/fixture-open'));

		$I->haveHttpHeader('X-Rewrite-Url', $I->siteBasePath().vsprintf('/forum/fixture-open/%1$d/any-title/?id=%2$d', $this->ids));
		$I->amOnPage('/index.php');
		$I->deleteHeader('X-Rewrite-Url');

		$this->seeSentToSignIn($I);
	}
}
