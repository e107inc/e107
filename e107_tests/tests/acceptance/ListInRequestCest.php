<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

/**
 * A page that reads text from its address or a form answers a list there (name[]=...) as it answers the same request with nothing filled in.
 */
class ListInRequestCest
{
	const MEMBER = 'listinrequest';

	const LISTED = 'listed words';

	/** @var array ids from Helper\ForumFixture::haveForumStructure() */
	private $ids;

	public function _before(AcceptanceTester $I)
	{
		$I->stopFollowingRedirects();
		$I->resetAllCookies();
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->dropForumProbe();
		$I->dropPluginProbe();
	}

	public function theNewsPageAnswersAListOfAuthors(AcceptanceTester $I)
	{
		$this->seeListAnsweredAsNothing($I, '/news.php?', 'author');
		$I->seeResponseCodeIs(200);
	}

	public function theFileRequestPageAnswersAListOfFiles(AcceptanceTester $I)
	{
		$this->seeListAnsweredAsNothing($I, '/request.php?', 'file');
	}

	public function theFeedPageAnswersAListOfFeedsOrTopics(AcceptanceTester $I)
	{
		$this->seeListAnsweredAsNothing($I, '/e107_plugins/rss_menu/rss.php?type=2&', 'cat');

		$I->amOnPage('/e107_plugins/rss_menu/rss.php?type=2&cat=news&topic[]=1');
		$I->seeInSource('</rss>');
	}

	public function theForumPageAnswersAListOfForums(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->purgeForumPermCache();

		$this->seeListAnsweredAsNothing($I, '/e107_plugins/forum/forum_viewforum.php?', 'sef');
		$I->seeRedirectTo('/forum');
	}

	public function aGuestsReplyWithAListOfNamesIsStoredWhole(AcceptanceTester $I)
	{
		$this->haveForum($I);
		$page = '/e107_plugins/forum/forum_post.php?f=rp&id='.$this->ids['threadA'];

		$I->sendPostRequest($page, array(
			'reply' => 1, 'post' => 'A reply under a list', 'anonname' => array(self::LISTED), 'e-token' => $I->grabForumToken($page),
		));

		$I->seeInDatabase('e107_forum_post', array('post_entry' => 'A reply under a list', 'post_user_anon' => ''));
		$I->seeInDatabase('e107_forum_thread', array('thread_id' => $this->ids['threadA'], 'thread_total_replies' => 1, 'thread_lastuser_anon' => ''));
	}

	public function aQuickReplyAnswersAList(AcceptanceTester $I)
	{
		$this->haveForum($I);
		$thread = $this->ids['threadA'];

		$I->sendForumQuickReply($thread, array('thread' => $thread, 'text' => array(self::LISTED), 'anonname' => 'Guest'));
		$I->assertStringContainsString('You left required field(s) blank', $I->grabResponseBody());
		$I->seeInDatabase('e107_forum_thread', array('thread_id' => $thread, 'thread_total_replies' => 0));

		$I->sendForumQuickReply($thread, array('thread' => $thread, 'text' => 'A quick reply under a list', 'anonname' => array(self::LISTED)));
		$I->seeInDatabase('e107_forum_post', array('post_entry' => 'A quick reply under a list', 'post_user_anon' => ''));
		$I->seeInDatabase('e107_forum_thread', array('thread_id' => $thread, 'thread_total_replies' => 1, 'thread_lastuser_anon' => ''));
	}

	public function anEditHoldingAListChangesNothing(AcceptanceTester $I)
	{
		$this->haveForum($I);
		$author = $I->haveForumMember(self::MEMBER);
		$thread = $I->haveForumThread('Title as it was', $this->ids['forumA'], $author);
		$post = $I->haveForumPost('Words as they were', $thread, $this->ids['forumA'], $author);
		$I->loginToForum(self::MEMBER);
		$page = '/e107_plugins/forum/forum_post.php?f=edit&id='.$thread.'&post='.$post;

		foreach(array(
			array('post', array('update_reply' => 1)),
			array('post', array('update_thread' => 1, 'subject' => 'Another title')),
			array('subject', array('update_thread' => 1, 'post' => 'Other words')),
		) as $edit)
		{
			list($name, $fields) = $edit;
			$answers = array();

			foreach(array('', array(self::LISTED)) as $value)
			{
				$I->sendPostRequest($page, $fields + array($name => $value, 'e-token' => $I->grabForumToken($page)));
				$answers[] = array($I->grabResponseCode(), $I->grabComparableResponseBody());
			}

			$I->assertSame($answers[0], $answers[1], 'a list must be answered as an empty '.$name.' is');
			$I->seeInDatabase('e107_forum_thread', array('thread_id' => $thread, 'thread_name' => 'Title as it was'));
			$I->seeInDatabase('e107_forum_post', array('post_id' => $post, 'post_entry' => 'Words as they were'));
		}
	}

	public function aBrokenLinkReportHoldingAListIsStoredWithoutText(AcceptanceTester $I)
	{
		$I->havePluginInstalled('download');
		$I->haveSitePrefUntilAfter('download_reportbroken', '0');
		$download = $I->haveInDatabase('e107_download', array(
			'download_name' => 'Listed download', 'download_url' => 'fixture.txt', 'download_sef' => 'listed-download',
			'download_author' => 'fixture', 'download_author_email' => 'fixture@example.com', 'download_author_website' => '',
			'download_description' => 'fixture', 'download_keywords' => '', 'download_filesize' => 12, 'download_requested' => 0,
			'download_category' => 0, 'download_active' => 1, 'download_datestamp' => time() - 3600, 'download_thumb' => '',
			'download_image' => '', 'download_comment' => 0, 'download_class' => '0', 'download_mirror' => '',
			'download_mirror_type' => 0, 'download_visible' => '0',
		));
		$page = '/e107_plugins/download/download.php?action=report&id='.$download;

		$I->sendPostRequest($page, array('report_download' => 1, 'report_add' => array(self::LISTED), 'e-token' => $I->grabForumToken($page)));

		$I->see('Download has been reported');
		$I->seeInDatabase('e107_generic', array('gen_type' => 'Broken Download', 'gen_intdata' => $download, 'gen_chardata' => ''));
	}

	public function theRatingPageAnswersAListOfTables(AcceptanceTester $I)
	{
		$I->haveForumMember(self::MEMBER);
		$I->loginToForum(self::MEMBER);
		$token = $I->grabForumToken('/usersettings.php');
		$I->haveHttpHeader('X-Requested-With', 'XMLHttpRequest');

		foreach(array('table=&id=1', 'table[]=x&id=2') as $query)
		{
			$I->sendPostRequest('/rate.php?type=up&'.$query, array('mode' => 'thumb', 'e-token' => $token));
			$I->assertSame('1|0', $I->grabResponseBody());
		}
	}

	private function haveForum(AcceptanceTester $I)
	{
		$I->haveForumPluginInstalled();
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_A, 'fixture_mod_a');
		$I->haveUserClass(\Helper\ForumFixture::CLASS_MOD_B, 'fixture_mod_b');
		$this->ids = $I->haveForumStructure();
		$I->haveSitePrefUntilAfter('antiflood1', 0);
		$I->purgeForumPermCache();
		$I->logoutFromForum();
	}

	/**
	 * @param AcceptanceTester $I
	 * @param string $address the page's address up to the parameter
	 * @param string $name the parameter the page reads as text
	 * @return void
	 */
	private function seeListAnsweredAsNothing(AcceptanceTester $I, $address, $name)
	{
		$answers = array();

		foreach(array($name.'=', $name.'[]=x') as $query)
		{
			$I->amOnPage($address.$query);
			$answers[] = array(
				$I->grabResponseCode(),
				$I->grabHttpHeader('Location'),
				str_replace($query, '', $I->grabComparableResponseBody()),
			);
		}

		$I->assertSame($answers[0], $answers[1], $address.' must answer a list as it answers an empty '.$name);
	}
}
