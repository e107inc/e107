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

	/**
	 * Asks for a page the way IIS hands e107 a rewritten request: the header names the address, and e107 reads it on IIS only.
	 *
	 * @param \AcceptanceTester $I
	 * @param string $address the header's whole value
	 * @param string $page a script in the site's own folder, with its query
	 * @return void
	 */
	private function askOnIisAs(\AcceptanceTester $I, $address, $page)
	{
		$script = ltrim(parse_url($page, PHP_URL_PATH), '/');
		$probe = 'e107_tests_iis_'.$script;
		$I->haveProbe($probe, sprintf(<<<'PHP'
<?php
{{E107_TEST_PROBE_GUARD}}
$_SERVER['SERVER_SOFTWARE'] = 'Microsoft-IIS/10.0';
foreach(array('SCRIPT_NAME', 'PHP_SELF', 'SCRIPT_FILENAME') as $name)
{
	$_SERVER[$name] = str_replace(basename(__FILE__), '%1$s', $_SERVER[$name]);
}
require(__DIR__.'/%1$s');

PHP
			, $script));

		$I->haveHttpHeader('X-Rewrite-Url', $address);
		$I->amOnPage(str_replace($script, $probe, $page));
		$I->deleteHeader('X-Rewrite-Url');
	}

	private function seeSentToSignIn(\AcceptanceTester $I)
	{
		$I->seeResponseCodeIs(302);
		$I->seeRedirectTo('login.php');
		$I->dontSeeInSource(self::TITLE);
	}
}
