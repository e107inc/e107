<?php

/**
 * The lists of who is online link a script's address, and do not spell out a friendly one, which can hold the name of something the reader may not see.
 */
class OnlineFriendlyAddressCest
{
	use \Test\WhoIsOnline;

	const MEMBER = 'onlinefriendlymember';

	const NAME = 'a-name-in-the-address';

	/** @var int */
	private $member;

	public function _before(AcceptanceTester $I)
	{
		$I->haveSitePrefUntilAfter('track_online', 1);
		$this->member = $I->haveMember(self::MEMBER, self::MEMBER);
	}

	public function _after(AcceptanceTester $I)
	{
		$I->restoreSitePrefs();
		$I->removeAppPath($this->onlineMenuProbe);
	}

	/**
	 * @return string[]
	 */
	private function friendlyAddresses()
	{
		return array(
			'/news/'.self::NAME,
			'/'.self::NAME,
			'/page/'.self::NAME.'?p=2',
			'/index.php/news/'.self::NAME.'.html',
			'/download/12/'.self::NAME.'/',
			'/shop/forum/'.self::NAME.'/',
			'/forum/'.self::NAME,
			'/forum/rules/'.self::NAME,
			'/news/forum_post-'.self::NAME,
			'/page/90/'.self::NAME.'.php',
		);
	}

	private function haveMemberAt(AcceptanceTester $I, $address)
	{
		$this->haveMemberOnlineAt($I, $this->member, self::MEMBER, $address);
		$I->resetAllCookies();
	}

	public function theOnlinePageDoesNotSpellOutAFriendlyAddress(AcceptanceTester $I)
	{
		foreach($this->friendlyAddresses() as $address)
		{
			$this->haveMemberAt($I, $address);
			$I->amOnPage('/online.php');
			$I->seeInSource(self::MEMBER);
			$I->dontSeeInSource(self::NAME);
			$I->dontSee('Class Restricted Page');
		}
	}

	public function theOnlinePageLinksTheFrontPageAndScripts(AcceptanceTester $I)
	{
		foreach(array('/', '/news.php?extend.1') as $address)
		{
			$this->haveMemberAt($I, $address);
			$I->amOnPage('/online.php');
			$I->seeInSource("<a href='".$address."'>");
		}
	}

	public function theOnlineMenuDoesNotSpellOutAFriendlyAddress(AcceptanceTester $I)
	{
		$this->haveOnlineMenuProbe($I);

		foreach($this->friendlyAddresses() as $address)
		{
			$this->haveMemberAt($I, $address);
			$I->amOnProbe();
			$I->seeInSource(self::MEMBER);
			$I->dontSeeInSource(self::NAME);
		}
	}
}
