<?php
/*
 * e107 website system
 *
 * Copyright (C) 2008-2026 e107 Inc (e107.org)
 * Released under the terms and conditions of the
 * GNU General Public License (http://www.gnu.org/licenses/gpl.txt)
 */

namespace Test;

/**
 * A site restricted to members, with one news item in it, for the length of each test. The class using it names that item in a TITLE constant.
 */
trait MembersOnlySite
{
	public function _before(\AcceptanceTester $I)
	{
		$I->haveInDatabase('e107_news', Rows::news(array(
			'news_title'     => self::TITLE,
			'news_sef'       => 'fixture-members-only-news',
			'news_body'      => 'Body of '.self::TITLE,
			'news_datestamp' => time() - 3600,
			'news_author'    => 1,
			'news_category'  => 1,
		)));
		$I->haveSitePrefUntilAfter('membersonly_enabled', 1);
		$I->stopFollowingRedirects();
	}

	public function _after(\AcceptanceTester $I)
	{
		$I->startFollowingRedirects();
		$I->restoreSitePrefs();
	}

	/**
	 * @param \AcceptanceTester $I
	 * @param string $title also the page's text
	 * @param string $name
	 * @return int the page's number
	 */
	private function havePage(\AcceptanceTester $I, $title, $name)
	{
		return (int) $I->haveInDatabase('e107_page', Rows::page(array('page_title' => $title, 'page_sef' => $name, 'page_text' => $title, 'page_author' => 1, 'page_datestamp' => time(), 'page_template' => 'default')));
	}

	private function seeSentToSignIn(\AcceptanceTester $I)
	{
		$I->seeResponseCodeIs(302);
		$I->seeRedirectTo('login.php');
		$I->dontSeeInSource(self::TITLE);
	}
}
